<?php
/**
 * Testes da verificação automática de doações em cripto.
 *
 * @package Lkngc\CryptocurrencyForGivewp\Tests
 */

namespace Lkngc\CryptocurrencyForGivewp\Tests;

use Lkngc\CryptocurrencyForGivewp\Includes\CryptoVerifier;
use Lkngc_Give_Stub_Store;

/**
 * @covers \Lkngc\CryptocurrencyForGivewp\Includes\CryptoVerifier
 */
final class CryptoVerifierTest extends TestCase {
    private const WALLET_BTC = '1BoatSLRHtKNngkdXEeobR76b53LETtpyT';

    private const DONATION = 7001;

    protected function setUp(): void {
        parent::setUp();
        $this->given_default_configs();
        \Lkngc_AS_Stub_Store::reset();
    }

    protected function tearDown(): void {
        remove_all_filters( 'lkngc_crypto_hash_owner' );
        parent::tearDown();
    }

    /**
     * Resposta da BlockCypher com valor POR SAÍDA (é o que a carteira recebe).
     *
     * @param array<int, array{hash:string, total:int, fees:int, outputs:array<int, array{address:string, value:int}>}> $txs Transações.
     *
     * @return string
     */
    private function verifier_body( array $txs ): string {
        $formatted = array();

        foreach ( $txs as $tx ) {
            $outputs = array();

            foreach ( $tx['outputs'] as $output ) {
                $outputs[] = array(
                    'addresses' => array( $output['address'] ),
                    'value'     => $output['value'],
                );
            }

            $formatted[] = array(
                'total'   => $tx['total'],
                'fees'    => $tx['fees'],
                'hash'    => $tx['hash'],
                'outputs' => $outputs,
            );
        }

        return wp_json_encode( array(
            'n_tx' => count( $formatted ),
            'txs'  => $formatted,
        ) );
    }

    /**
     * Grava a meta de resposta como o gateway grava.
     *
     * @param string $totalCrypto Valor legível ("0,00009126").
     * @param string $crypto      btc|eth.
     * @param string $wallet      Carteira.
     * @param int    $donationId  ID.
     *
     * @return void
     */
    private function given_pending_donation(
        string $totalCrypto = '0,00009126',
        string $crypto = 'btc',
        string $wallet = self::WALLET_BTC,
        int $donationId = self::DONATION
    ): void {
        $this->given_donation( $donationId );

        give_update_payment_meta( $donationId, CryptoVerifier::RESPONSE_META, wp_json_encode( array(
            'wallet'        => $wallet,
            'status'        => 'Pending payment',
            'transactionId' => '0',
            'totalCrypto'   => $totalCrypto,
            'crypto'        => $crypto,
        ) ) );
    }

    /**
     * O agendamento é idempotente: criar a doação duas vezes não empilha ações.
     */
    public function test_agendamento_e_idempotente(): void {
        CryptoVerifier::schedule( 9001 );
        CryptoVerifier::schedule( 9001 );

        $this->assertCount( 1, \Lkngc_AS_Stub_Store::$actions, 'Agendar duas vezes a mesma doacao deve manter uma acao.' );
        $this->assertSame( CryptoVerifier::HOOK, \Lkngc_AS_Stub_Store::$actions[0]['hook'] );
        $this->assertSame( array( 9001 ), \Lkngc_AS_Stub_Store::$actions[0]['args'] );

        // Acao unica que se reagenda: o intervalo vem do reagendamento, nao
        // de uma recorrencia do Action Scheduler.
        $this->assertGreaterThanOrEqual(
            time() + CryptoVerifier::INTERVAL - 5,
            \Lkngc_AS_Stub_Store::$actions[0]['timestamp'],
            'A primeira consulta precisa ser agendada para daqui a um intervalo.'
        );
    }

    /**
     * ID inválido não agenda nada.
     */
    public function test_agendamento_ignora_id_invalido(): void {
        CryptoVerifier::schedule( 0 );

        $this->assertCount( 0, \Lkngc_AS_Stub_Store::$actions );
    }

    /**
     * O caso que hoje falha em produção: meta "0,00009126" contra a API em
     * satoshis. A comparação tem que casar.
     */
    public function test_pagamento_com_valor_do_meta_conclui_a_doacao(): void {
        $this->given_pending_donation( '0,00009126' );
        CryptoVerifier::schedule( self::DONATION );

        $this->mock_http( array(
            'api.blockcypher.com' => array(
                'code' => 200,
                'body' => $this->verifier_body( array(
                    array(
                        'hash'    => 'tx-valido-btc',
                        'total'   => 10000,
                        'fees'    => 874,
                        'outputs' => array(
                            array( 'address' => self::WALLET_BTC, 'value' => 9126 ),
                        ),
                    ),
                ) ),
            ),
        ) );

        CryptoVerifier::verify( self::DONATION );

        $meta = $this->stored_payment_response( self::DONATION );

        $this->assertSame( 'Completed', $meta['status'] );
        $this->assertSame( 'tx-valido-btc', $meta['transactionId'] );
        $this->assertSame( 'tx-valido-btc', $this->stored_meta( self::DONATION, CryptoVerifier::TX_HASH_META ) );
        $this->assertNotEmpty( Lkngc_Give_Stub_Store::$status_updates, 'A doacao precisa ir para complete.' );
        $this->assertSame( 'complete', Lkngc_Give_Stub_Store::$status_updates[0]['status'] );
        $this->assertCount( 0, \Lkngc_AS_Stub_Store::$actions, 'Concluida: a acao precisa morrer.' );
    }

    /**
     * O valor que conta é o que a carteira recebeu, não `total + fees`
     * (que é o que o pagador gastou).
     */
    public function test_compara_saida_da_carteira_e_nao_total_mais_taxa(): void {
        $this->given_pending_donation( '0,00009126' );

        $this->mock_http( array(
            'api.blockcypher.com' => array(
                'code' => 200,
                'body' => $this->verifier_body( array(
                    array(
                        'hash'    => 'tx-total-fees',
                        // total+fees = 10874, mas a carteira recebeu 9126.
                        'total'   => 10000,
                        'fees'    => 874,
                        'outputs' => array(
                            array( 'address' => self::WALLET_BTC, 'value' => 9126 ),
                        ),
                    ),
                ) ),
            ),
        ) );

        CryptoVerifier::verify( self::DONATION );

        $this->assertSame( 'Completed', $this->stored_payment_response( self::DONATION )['status'] );
    }

    /**
     * Saída para OUTRA carteira não conclui, mesmo com valor igual.
     */
    public function test_saida_para_outra_carteira_nao_conclui(): void {
        $this->given_pending_donation( '0,00009126' );

        $this->mock_http( array(
            'api.blockcypher.com' => array(
                'code' => 200,
                'body' => $this->verifier_body( array(
                    array(
                        'hash'    => 'tx-outra-carteira',
                        'total'   => 9126,
                        'fees'    => 0,
                        'outputs' => array(
                            array( 'address' => '1OutraCarteiraQualquerXXXXXXXXXXXXXX', 'value' => 9126 ),
                        ),
                    ),
                ) ),
            ),
        ) );

        CryptoVerifier::verify( self::DONATION );

        $this->assertSame( 'Pending payment', $this->stored_payment_response( self::DONATION )['status'] );
        $this->assertEmpty( Lkngc_Give_Stub_Store::$status_updates );
    }

    /**
     * Valor diferente (fora da margem) não conclui.
     */
    public function test_valor_menor_nao_conclui(): void {
        $this->given_pending_donation( '0,00009126' );

        $this->mock_http( array(
            'api.blockcypher.com' => array(
                'code' => 200,
                'body' => $this->verifier_body( array(
                    array(
                        'hash'    => 'tx-curta',
                        'total'   => 5000,
                        'fees'    => 0,
                        'outputs' => array(
                            array( 'address' => self::WALLET_BTC, 'value' => 5000 ),
                        ),
                    ),
                ) ),
            ),
        ) );

        CryptoVerifier::verify( self::DONATION );

        $this->assertSame( 'Pending payment', $this->stored_payment_response( self::DONATION )['status'] );
    }

    /**
     * Margem de erro ligada aceita um pouco menos.
     */
    public function test_margem_de_erro_aceita_valor_proximo(): void {
        $this->given_options( array(
            'lkn_give_cryptocurrency_enable_error_margin' => 'enabled',
            'lkn_give_cryptocurrency_error_margin'        => 2,
        ) );

        $this->given_pending_donation( '0,00009126' );

        $this->mock_http( array(
            'api.blockcypher.com' => array(
                'code' => 200,
                'body' => $this->verifier_body( array(
                    array(
                        'hash'    => 'tx-margem',
                        'total'   => 9000,
                        'fees'    => 0,
                        'outputs' => array(
                            // 9000 vs 9126 = -1.38%, dentro da margem de 2%.
                            array( 'address' => self::WALLET_BTC, 'value' => 9000 ),
                        ),
                    ),
                ) ),
            ),
        ) );

        CryptoVerifier::verify( self::DONATION );

        $this->assertSame( 'Completed', $this->stored_payment_response( self::DONATION )['status'] );
    }

    /**
     * Sem transação: continua agendada e conta a tentativa.
     */
    public function test_sem_transacao_mantem_agendada_e_conta_tentativa(): void {
        $this->given_pending_donation();
        CryptoVerifier::schedule( self::DONATION );

        $this->mock_http( array(
            'api.blockcypher.com' => array(
                'code' => 200,
                'body' => wp_json_encode( array( 'n_tx' => 0, 'txs' => array() ) ),
            ),
        ) );

        // Executa a acao como o Action Scheduler faria: tira da fila e dispara.
        \Lkngc_AS_Stub_Store::run( CryptoVerifier::HOOK, array( self::DONATION ) );

        $this->assertSame( '1', (string) $this->stored_meta( self::DONATION, CryptoVerifier::ATTEMPTS_META ) );
        $this->assertCount( 1, \Lkngc_AS_Stub_Store::$actions, 'Ainda pendente: precisa se reagendar.' );
    }

    /**
     * Erro HTTP não pode ser engolido em silêncio: mantém agendada e loga.
     */
    public function test_erro_http_mantem_agendada_e_registra_log(): void {
        $this->given_pending_donation();
        $this->given_options( array( 'lkn_give_cryptocurrency_debug' => 'enabled' ) );
        CryptoVerifier::schedule( self::DONATION );

        $this->mock_http( array(
            'api.blockcypher.com' => array(
                'code' => 400,
                'body' => wp_json_encode( array( 'error' => 'Address is invalid' ) ),
            ),
        ) );

        \Lkngc_AS_Stub_Store::run( CryptoVerifier::HOOK, array( self::DONATION ) );

        $this->assertCount( 1, \Lkngc_AS_Stub_Store::$actions, 'Falha de API nao pode desistir na primeira.' );
        $this->assertNotEmpty( Lkngc_Give_Stub_Store::$logs, 'Erro de API precisa deixar rastro no log.' );
        $this->assertSame( 'Pending payment', $this->stored_payment_response( self::DONATION )['status'] );
    }

    /**
     * Ao estourar o orçamento de tentativas, desiste.
     */
    public function test_apos_max_attempts_desiste(): void {
        $this->given_pending_donation();
        give_update_payment_meta( self::DONATION, CryptoVerifier::ATTEMPTS_META, CryptoVerifier::MAX_ATTEMPTS );
        CryptoVerifier::schedule( self::DONATION );

        CryptoVerifier::verify( self::DONATION );

        $this->assertCount( 0, \Lkngc_AS_Stub_Store::$actions, 'Estourou o orcamento: precisa desistir.' );
        $this->assertSame( 0, $this->http_request_count(), 'Nao deve consultar a API depois do limite.' );
    }

    /**
     * Doação já concluída não gasta requisição.
     */
    public function test_doacao_ja_concluida_nao_consulta_api(): void {
        $this->given_donation( self::DONATION );
        give_update_payment_meta( self::DONATION, CryptoVerifier::RESPONSE_META, wp_json_encode( array(
            'wallet'      => self::WALLET_BTC,
            'status'      => 'Completed',
            'totalCrypto' => '0,00009126',
            'crypto'      => 'btc',
        ) ) );
        CryptoVerifier::schedule( self::DONATION );

        CryptoVerifier::verify( self::DONATION );

        $this->assertSame( 0, $this->http_request_count() );
        $this->assertCount( 0, \Lkngc_AS_Stub_Store::$actions );
    }

    /**
     * Doação sem meta de resposta não é doação cripto: desagenda e não consulta.
     */
    public function test_doacao_sem_meta_nao_e_verificada(): void {
        $this->given_donation( 7002 );
        CryptoVerifier::schedule( 7002 );

        CryptoVerifier::verify( 7002 );

        $this->assertSame( 0, $this->http_request_count() );
        $this->assertCount( 0, \Lkngc_AS_Stub_Store::$actions );
    }

    /**
     * Dedup: o mesmo hash não pode concluir duas doações.
     */
    public function test_hash_ja_usado_nao_conclui_outra_doacao(): void {
        $this->given_pending_donation( '0,00009126', 'btc', self::WALLET_BTC, 7003 );
        $this->given_pending_donation( '0,00009126', 'btc', self::WALLET_BTC, 7004 );

        // O hash já pertence à doação 7003.
        add_filter( 'lkngc_crypto_hash_owner', function ( $owner, $hash ) {
            return 'tx-repetido' === $hash ? 7003 : $owner;
        }, 10, 2 );

        $this->mock_http( array(
            'api.blockcypher.com' => array(
                'code' => 200,
                'body' => $this->verifier_body( array(
                    array(
                        'hash'    => 'tx-repetido',
                        'total'   => 9126,
                        'fees'    => 0,
                        'outputs' => array(
                            array( 'address' => self::WALLET_BTC, 'value' => 9126 ),
                        ),
                    ),
                ) ),
            ),
        ) );

        CryptoVerifier::verify( 7004 );

        $this->assertSame( 'Pending payment', $this->stored_payment_response( 7004 )['status'], 'Hash de outra doacao nao pode fechar esta.' );
        $this->assertEmpty( Lkngc_Give_Stub_Store::$status_updates );
    }

    /**
     * A mesma doação pode reconfirmar o próprio hash (idempotência).
     */
    public function test_mesma_doacao_pode_usar_o_proprio_hash(): void {
        $this->given_pending_donation( '0,00009126', 'btc', self::WALLET_BTC, 7005 );

        add_filter( 'lkngc_crypto_hash_owner', function ( $owner, $hash ) {
            return 'tx-dela-mesma' === $hash ? 7005 : $owner;
        }, 10, 2 );

        $this->mock_http( array(
            'api.blockcypher.com' => array(
                'code' => 200,
                'body' => $this->verifier_body( array(
                    array(
                        'hash'    => 'tx-dela-mesma',
                        'total'   => 9126,
                        'fees'    => 0,
                        'outputs' => array(
                            array( 'address' => self::WALLET_BTC, 'value' => 9126 ),
                        ),
                    ),
                ) ),
            ),
        ) );

        CryptoVerifier::verify( 7005 );

        $this->assertSame( 'Completed', $this->stored_payment_response( 7005 )['status'] );
    }

    /**
     * ETH tem 18 casas: converter com float perderia precisão.
     */
    public function test_converte_valor_eth_sem_perder_precisao(): void {
        // 18 casas: um float não representa esse inteiro fielmente.
        $units = CryptoVerifier::to_units( '1,234567890123456789', 18 );

        $this->assertSame( '1234567890123456789', (string) $units );
    }

    /**
     * Separador de milhar não pode virar decimal.
     */
    public function test_converte_valor_btc_com_virgula_decimal(): void {
        $this->assertSame( 9126, CryptoVerifier::to_units( '0,00009126', 8 ) );
        $this->assertSame( 100000000, CryptoVerifier::to_units( '1', 8 ) );
        $this->assertSame( 0, CryptoVerifier::to_units( '', 8 ) );
    }

    /**
     * Passado o prazo final (24h + folga), nao consulta mais e encerra.
     */
    public function test_apos_prazo_final_nao_consulta_e_encerra(): void {
        $this->given_pending_donation();

        $created = time() - CryptoVerifier::FINAL_OFFSET - CryptoVerifier::FINAL_GRACE - 60;
        give_update_payment_meta( self::DONATION, CryptoVerifier::CREATED_META, $created );

        CryptoVerifier::schedule( self::DONATION );

        CryptoVerifier::verify( self::DONATION );

        $this->assertSame( 0, $this->http_request_count(), 'Passou do prazo final: nao pode consultar.' );
        $this->assertCount( 0, \Lkngc_AS_Stub_Store::$actions, 'Passou do prazo final: a acao precisa morrer.' );
    }

    /**
     * Dentro da janela densa, mantem o ritmo de minuto em minuto.
     */
    public function test_janela_densa_agenda_um_minuto(): void {
        $this->given_pending_donation();
        give_update_payment_meta( self::DONATION, CryptoVerifier::CREATED_META, time() );

        $next = CryptoVerifier::next_run_at( self::DONATION, 1 );

        $this->assertNotNull( $next );
        $this->assertLessThanOrEqual( time() + 61, $next, 'Dentro da janela densa o intervalo e de um minuto.' );
    }

    /**
     * Passada a janela densa, a proxima visita e em 1 hora — nao em 5 min.
     * E o caso da pessoa idosa que demora para pagar.
     */
    public function test_fase_esparsa_primeira_visita_em_uma_hora(): void {
        $this->given_pending_donation();

        $created = time() - CryptoVerifier::DENSE_WINDOW - 60;
        give_update_payment_meta( self::DONATION, CryptoVerifier::CREATED_META, $created );

        $this->assertSame( $created + 3600, CryptoVerifier::next_run_at( self::DONATION, 9 ) );
    }

    /**
     * Depois da visita de 1h, a seguinte e em 3h.
     */
    public function test_fase_esparsa_segunda_visita_em_tres_horas(): void {
        $this->given_pending_donation();

        $created = time() - 3600 - 60;
        give_update_payment_meta( self::DONATION, CryptoVerifier::CREATED_META, $created );

        $this->assertSame( $created + 10800, CryptoVerifier::next_run_at( self::DONATION, 10 ) );
    }

    /**
     * Depois de 3h, a ultima visita: 24h.
     */
    public function test_fase_esparsa_ultima_visita_em_24_horas(): void {
        $this->given_pending_donation();

        $created = time() - 10800 - 60;
        give_update_payment_meta( self::DONATION, CryptoVerifier::CREATED_META, $created );

        $this->assertSame( $created + CryptoVerifier::FINAL_OFFSET, CryptoVerifier::next_run_at( self::DONATION, 11 ) );
    }

    /**
     * Depois da visita de 24h nao ha proxima: encerra.
     */
    public function test_apos_visita_de_24h_nao_agenda_mais(): void {
        $this->given_pending_donation();

        $created = time() - CryptoVerifier::FINAL_OFFSET - 60;
        give_update_payment_meta( self::DONATION, CryptoVerifier::CREATED_META, $created );

        $this->assertNull(
            CryptoVerifier::next_run_at( self::DONATION, 12 ),
            'Depois de 24h nao existe proxima visita.'
        );
    }

    /**
     * A visita de 24h, sem pagamento, encerra com nota.
     */
    public function test_visita_de_24h_sem_pagamento_encerra_com_nota(): void {
        $this->given_pending_donation();

        $created = time() - CryptoVerifier::FINAL_OFFSET - 60;
        give_update_payment_meta( self::DONATION, CryptoVerifier::CREATED_META, $created );
        \Lkngc_Give_Stub_Store::$notes = array();

        $this->mock_http( array(
            'api.blockcypher.com' => array(
                'code' => 200,
                'body' => wp_json_encode( array( 'n_tx' => 0, 'txs' => array() ) ),
            ),
        ) );

        CryptoVerifier::verify( self::DONATION );

        $this->assertNotEmpty( \Lkngc_Give_Stub_Store::$notes, 'A ultima visita precisa encerrar com nota.' );
        $this->assertCount( 0, \Lkngc_AS_Stub_Store::$actions, 'Nao pode reagendar depois de 24h.' );
    }

    /**
     * O agendamento grava um prazo absoluto, uma unica vez.
     */
    public function test_agendamento_grava_prazo_limite(): void {
        CryptoVerifier::schedule( 9101 );

        $deadline = (int) $this->stored_meta( 9101, CryptoVerifier::DEADLINE_META );

        $this->assertGreaterThan( time(), $deadline, 'O prazo precisa estar no futuro.' );
        $this->assertLessThanOrEqual(
            time() + CryptoVerifier::DEADLINE + 5,
            $deadline,
            'O prazo nao pode passar do limite configurado.'
        );
    }

    /**
     * Teto global por hora: sem isso, um mutirao de doacoes estoura a cota da
     * API (BlockCypher free = 100/h) e a verificacao morre com HTTP 429.
     */
    public function test_cota_horaria_esgotada_nao_consulta(): void {
        add_filter( 'lkngc_crypto_hourly_budget', function () {
            return 1;
        } );

        $this->given_pending_donation();
        CryptoVerifier::schedule( self::DONATION );

        // Primeira consulta: sem transacao, gasta a unica chamada da cota.
        $this->mock_http( array(
            'api.blockcypher.com' => array(
                'code' => 200,
                'body' => wp_json_encode( array( 'n_tx' => 0, 'txs' => array() ) ),
            ),
        ) );

        \Lkngc_AS_Stub_Store::run( CryptoVerifier::HOOK, array( self::DONATION ) );
        $this->assertSame( 1, $this->http_request_count() );

        // Segunda: a cota acabou, nao pode bater na API de novo.
        \Lkngc_AS_Stub_Store::run( CryptoVerifier::HOOK, array( self::DONATION ) );

        $this->assertSame( 1, $this->http_request_count(), 'Cota esgotada: nao pode consultar.' );
        $this->assertCount( 1, \Lkngc_AS_Stub_Store::$actions, 'Cota esgotada: precisa tentar mais tarde.' );
    }

    /**
     * A cota esgotada NAO pode consumir o orcamento de tentativas da doacao:
     * ela nao foi verificada de verdade.
     */
    public function test_cota_esgotada_nao_gasta_tentativa(): void {
        add_filter( 'lkngc_crypto_hourly_budget', function () {
            return 1;
        } );

        $this->given_pending_donation();
        CryptoVerifier::schedule( self::DONATION );

        $this->mock_http( array(
            'api.blockcypher.com' => array(
                'code' => 200,
                'body' => wp_json_encode( array( 'n_tx' => 0, 'txs' => array() ) ),
            ),
        ) );

        \Lkngc_AS_Stub_Store::run( CryptoVerifier::HOOK, array( self::DONATION ) );
        \Lkngc_AS_Stub_Store::run( CryptoVerifier::HOOK, array( self::DONATION ) );

        $this->assertSame( '1', (string) $this->stored_meta( self::DONATION, CryptoVerifier::ATTEMPTS_META ), 'A chamada bloqueada pela cota nao conta como tentativa.' );
    }

    /**
     * Backoff: insiste de minuto em minuto no comeco (quando a pessoa esta
     * pagando) e afrouxa depois, para nao gastar cota a esmo.
     */
    public function test_backoff_afrouxa_depois_das_primeiras_tentativas(): void {
        $this->assertSame( 60, CryptoVerifier::next_delay( 1 ) );
        $this->assertSame( 60, CryptoVerifier::next_delay( 3 ) );
        $this->assertSame( 120, CryptoVerifier::next_delay( 5 ) );
        $this->assertSame( 180, CryptoVerifier::next_delay( 8 ) );
        $this->assertSame( 300, CryptoVerifier::next_delay( 12 ) );
    }

    /**
     * Quando o prazo vence sem pagamento, a doacao NAO pode morrer em silencio:
     * alguem precisa ver no historico da doacao que a verificacao parou.
     */
    public function test_prazo_vencido_deixa_nota_na_doacao(): void {
        $this->given_pending_donation();
        CryptoVerifier::schedule( self::DONATION );

        give_update_payment_meta(
            self::DONATION,
            CryptoVerifier::CREATED_META,
            time() - CryptoVerifier::FINAL_OFFSET - CryptoVerifier::FINAL_GRACE - 60
        );
        \Lkngc_Give_Stub_Store::$notes = array();

        CryptoVerifier::verify( self::DONATION );

        $this->assertNotEmpty( \Lkngc_Give_Stub_Store::$notes, 'Prazo vencido precisa deixar nota na doacao.' );

        $note = \Lkngc_Give_Stub_Store::$notes[0];

        $this->assertSame( self::DONATION, $note['donationId'] );
        $this->assertStringContainsString( 'prazo', strtolower( (string) $note['content'] ), 'A nota precisa dizer que o prazo venceu.' );
        $this->assertStringContainsString( 'consultar transação', strtolower( (string) $note['content'] ), 'A nota precisa apontar a conferencia manual.' );

        // Nao pode afirmar que nao houve pagamento: paramos de olhar, isso e
        // diferente de nao existir pagamento.
        $this->assertStringNotContainsString( 'sem pagamento', strtolower( (string) $note['content'] ) );
    }

    /**
     * A nota e criada UMA vez, nao a cada carregamento.
     */
    public function test_nota_de_prazo_vencido_nao_duplica(): void {
        $this->given_pending_donation();
        CryptoVerifier::schedule( self::DONATION );
        give_update_payment_meta(
            self::DONATION,
            CryptoVerifier::CREATED_META,
            time() - CryptoVerifier::FINAL_OFFSET - CryptoVerifier::FINAL_GRACE - 60
        );

        \Lkngc_Give_Stub_Store::$notes = array();

        CryptoVerifier::verify( self::DONATION );
        CryptoVerifier::verify( self::DONATION );

        $this->assertCount( 1, \Lkngc_Give_Stub_Store::$notes, 'A nota de expiracao nao pode duplicar.' );
    }
}
