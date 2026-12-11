<?php
/**
 * Testes da rota REST usada pelo botão "Consult Transaction" do wp-admin
 * (`lkngc-cryptocurrency-for-givewp-verification/v1/notification`).
 *
 * @package Lkngc\CryptocurrencyForGivewp\Tests
 */

namespace Lkngc\CryptocurrencyForGivewp\Tests;

use Lkngc_Give_Stub_Store;
use WP_REST_Request;

/**
 * @covers \Lkngc\CryptocurrencyForGivewp\Includes\CryptoApi::btn_transaction_verification
 * @covers \Lkngc\CryptocurrencyForGivewp\Includes\LkngcCryptocurrencyForGivewp::lkngc_give_crypto_register_routes
 */
final class RestNotificationTest extends TestCase {
    private const ROUTE = '/lkngc-cryptocurrency-for-givewp-verification/v1/notification';

    private const WALLET_BTC = '1BoatSLRHtKNngkdXEeobR76b53LETtpyT';

    protected function setUp(): void {
        parent::setUp();
        $this->given_default_configs();

        /*
         * A rota passou a exigir `view_give_payments`. Os testes que querem
         * exercitar a verificacao (e nao a barreira de permissao) precisam de
         * um usuario legitimo logado.
         */
        $this->acting_as_admin();

        unset( $_GET['nonce'], $_GET['_wpnonce'] );
    }

    /**
     * Loga um usuario com permissao de ver doacoes.
     *
     * @return void
     */
    private function acting_as_admin(): void {
        $userId = self::factory()->user->create( array( 'role' => 'administrator' ) );

        /*
         * Os testes rodam com stubs do Give, entao as caps registradas por
         * `Class_Give_Roles` nao existem. Concedemos a cap real do Give a mao
         * para exercitar a rota como um admin legitimo faria.
         */
        $user = get_user_by( 'id', $userId );
        $user->add_cap( 'view_give_payments' );

        wp_set_current_user( $userId );
    }

    /**
     * Dispara a rota com os parâmetros informados.
     *
     * @param array<string, mixed> $params Parâmetros do corpo.
     *
     * @return mixed Dados da resposta.
     */
    private function dispatch( array $params ) {
        $request = new WP_REST_Request( 'POST', self::ROUTE );
        $request->set_body_params( $params );

        $response = rest_do_request( $request );

        if ( $response->is_error() ) {
            return $response->as_error();
        }

        return $response->get_data();
    }

    public function test_a_rota_e_registrada_como_post(): void {
        $routes = rest_get_server()->get_routes();

        $this->assertArrayHasKey( self::ROUTE, $routes );
        $this->assertArrayHasKey( 'POST', $routes[ self::ROUTE ][0]['methods'] );
        $this->assertArrayNotHasKey( 'GET', $routes[ self::ROUTE ][0]['methods'] );
    }

    public function test_sem_nonce_a_requisicao_e_recusada(): void {
        $data = $this->dispatch( array( 'donation_id' => '1' ) );

        $this->assertSame( 'Unauthenticated session', $data['return_response'] );
        $this->assertSame( 0, $this->http_request_count(), 'Não deve consultar a API sem nonce válido.' );
    }

    public function test_nonce_de_outra_acao_e_recusado(): void {
        $this->given_donation( 1 );

        $data = $this->dispatch( array(
            'donation_id' => '1',
            'nonce'       => wp_create_nonce( 'outra-acao' ),
        ) );

        $this->assertSame( 'Unauthenticated session', $data['return_response'] );
        $this->assertSame( 0, $this->http_request_count() );
    }

    /**
     * Nonce atrelado a UMA doacao (nao a hora do relogio): assim o token nao
     * serve para outra doacao nem para o site inteiro.
     *
     * @param int $donationId ID da doacao.
     *
     * @return string
     */
    private function nonce_for( int $donationId ): string {
        return wp_create_nonce( 'lkngc_verify_donation_' . $donationId );
    }

    /**
     * Grava o meta de resposta que o handler agora usa como fonte da verdade.
     *
     * @param int    $donationId ID da doacao.
     * @param string $wallet     Carteira.
     * @param string $crypto     btc|eth.
     * @param string $value      Valor em cripto.
     *
     * @return void
     */
    private function given_response_meta( int $donationId, string $wallet, string $crypto, string $value ): void {
        Lkngc_Give_Stub_Store::$meta[ $donationId ]['lkngc_cryptocurrency_for_givewp_response'] = wp_json_encode( array(
            'gatewayId'   => 'lkngc-cryptocurrencyforgivewp-' . ( 'btc' === $crypto ? 'bitcoin' : 'ethereum' ),
            'status'      => 'Pending payment',
            'transactionId' => '0',
            'totalCrypto' => $value,
            'wallet'      => $wallet,
            'crypto'      => $crypto,
        ) );
    }

    /**
     * Um anonimo nao pode fechar doacao. Antes da correcao a rota era publica
     * (`permission_callback => __return_empty_string()`), entao qualquer um
     * mandava a propria carteira e marcava a doacao como completa.
     */
    public function test_anonimo_nao_consegue_verificar(): void {
        $donation = $this->given_donation( 70 );
        $this->given_response_meta( 70, self::WALLET_BTC, 'btc', '0.00010000' );

        wp_set_current_user( 0 );

        $request = new WP_REST_Request( 'POST', self::ROUTE );
        $request->set_body_params( array(
            'donation_id' => '70',
            'nonce'       => $this->nonce_for( 70 ),
        ) );

        $response = rest_do_request( $request );

        $this->assertTrue( $response->is_error(), 'Requisicao anonima precisa ser recusada.' );
        $this->assertSame( 0, $this->http_request_count(), 'Sem permissao nao pode consultar a API.' );
        $this->assertNull( $donation->status, 'Doacao nao pode ser concluida por anonimo.' );
    }

    /**
     * Usuario logado sem a permissao da tela de doacoes tambem nao passa.
     */
    public function test_usuario_sem_permissao_de_doacoes_nao_consegue_verificar(): void {
        $donation = $this->given_donation( 71 );
        $this->given_response_meta( 71, self::WALLET_BTC, 'btc', '0.00010000' );

        $userId = self::factory()->user->create( array( 'role' => 'subscriber' ) );
        wp_set_current_user( $userId );

        $request = new WP_REST_Request( 'POST', self::ROUTE );
        $request->set_body_params( array(
            'donation_id' => '71',
            'nonce'       => $this->nonce_for( 71 ),
        ) );

        $response = rest_do_request( $request );

        $this->assertTrue( $response->is_error(), 'Sem view_give_payments precisa ser recusado.' );
        $this->assertNull( $donation->status );
    }

    /**
     * Usuario com permissao, mas sem nonce valido, nao passa (CSRF).
     */
    public function test_sem_nonce_valido_e_recusado_mesmo_com_permissao(): void {
        $this->given_donation( 72 );
        $this->given_response_meta( 72, self::WALLET_BTC, 'btc', '0.00010000' );

        $this->acting_as_admin();

        $data = $this->dispatch( array(
            'donation_id' => '72',
            'nonce'       => 'nonce-invalido',
        ) );

        $this->assertSame( 'Unauthenticated session', $data['return_response'] );
        $this->assertSame( 0, $this->http_request_count() );
    }

    /**
     * O nonce de uma doacao nao serve para outra. Este era o furo do token por
     * hora: valia para o site inteiro, inclusive para doacoes de terceiros.
     */
    public function test_nonce_de_outra_doacao_nao_serve(): void {
        $this->given_donation( 73 );
        $this->given_response_meta( 73, self::WALLET_BTC, 'btc', '0.00010000' );
        $this->given_donation( 74 );
        $this->given_response_meta( 74, self::WALLET_BTC, 'btc', '0.00010000' );

        $this->acting_as_admin();

        $data = $this->dispatch( array(
            'donation_id' => '73',
            'nonce'       => $this->nonce_for( 74 ),
        ) );

        $this->assertSame( 'Unauthenticated session', $data['return_response'] );
        $this->assertSame( 0, $this->http_request_count() );
    }

    /**
     * A carteira vem do meta da doacao, nunca do request. Mandar carteira
     * propria nao pode confirmar a doacao.
     */
    public function test_carteira_vem_do_meta_e_nao_do_request(): void {
        $donation = $this->given_donation( 75 );
        $this->given_response_meta( 75, self::WALLET_BTC, 'btc', '0.00010000' );

        $this->acting_as_admin();

        // API responde com transacao para a carteira DO ATACANTE.
        $this->mock_http( array(
            'api.blockcypher.com' => array(
                'code' => 200,
                'body' => $this->blockcypher_body( array(
                    array(
                        'total'     => 10000,
                        'fees'      => 0,
                        'addresses' => array( 'carteira-do-atacante' ),
                    ),
                ) ),
            ),
        ) );

        $data = $this->dispatch( array(
            'donation_id'   => '75',
            'nonce'         => $this->nonce_for( 75 ),
            'wallet_regist' => 'carteira-do-atacante',
            'crypt_value'   => '0.00010000',
            'crypto_type'   => 'btc',
        ) );

        $this->assertSame(
            '[Query result]: Unrecognized transaction on blockchain',
            $data['return_response'],
            'Carteira do request nao pode confirmar a doacao.'
        );
        $this->assertNull( $donation->status );

        // E a consulta foi feita para a carteira do META, nao a do request.
        $this->assertStringContainsString( self::WALLET_BTC, (string) $this->last_http_url() );
    }

    public function test_pagamento_confirmado_marca_a_doacao_como_completa(): void {
        $donation = $this->given_donation( 55 );

        Lkngc_Give_Stub_Store::$meta[55]['_give_payment_gateway'] = 'lkngc-cryptocurrencyforgivewp-bitcoin';
        $this->given_response_meta( 55, self::WALLET_BTC, 'btc', '0.00010000' );

        $this->mock_http( array(
            'api.blockcypher.com' => array(
                'code' => 200,
                'body' => $this->blockcypher_body( array(
                    array(
                        'total'     => 10000,
                        'fees'      => 0,
                        'addresses' => array( self::WALLET_BTC ),
                    ),
                ) ),
            ),
        ) );

        $data = $this->dispatch( array(
            'donation_id' => '55',
            'nonce'       => $this->nonce_for( 55 ),
        ) );

        $this->assertSame( '[Query result]: Payment confirmed', $data['return_response'] );
        $this->assertSame( 'complete', $donation->status->getValue() );
    }

    public function test_transacao_nao_encontrada_devolve_mensagem_de_erro(): void {
        $this->given_donation( 56 );
        $this->given_response_meta( 56, self::WALLET_BTC, 'btc', '0.00010000' );

        $this->mock_http( array(
            'api.blockcypher.com' => array(
                'code' => 200,
                'body' => $this->blockcypher_body( array(
                    array(
                        'total'     => 999,
                        'fees'      => 0,
                        'addresses' => array( 'outra-carteira' ),
                    ),
                ) ),
            ),
        ) );

        $data = $this->dispatch( array(
            'donation_id' => '56',
            'nonce'       => $this->nonce_for( 56 ),
        ) );

        $this->assertSame(
            '[Query result]: Unrecognized transaction on blockchain',
            $data['return_response']
        );
    }

    public function test_sem_transacoes_devolve_mensagem_de_erro(): void {
        $this->given_donation( 57 );
        $this->given_response_meta( 57, self::WALLET_BTC, 'btc', '0.00010000' );

        $this->mock_http( array(
            'api.blockcypher.com' => array(
                'code' => 200,
                'body' => $this->blockcypher_body( array() ),
            ),
        ) );

        $data = $this->dispatch( array(
            'donation_id' => '57',
            'nonce'       => $this->nonce_for( 57 ),
        ) );

        $this->assertSame(
            '[Query result]: Unrecognized transaction on blockchain',
            $data['return_response']
        );
    }

    /**
     * Sem os parâmetros obrigatórios a rota precisa responder (antes havia um
     * `exit` que matava o processo e deixava a resposta vazia).
     */
    public function test_requisicao_sem_parametros_obrigatorios_responde_json(): void {
        // Sem `donation_id` nao existe nonce a validar: recusa, mas responde.
        $data = $this->dispatch( array() );

        $this->assertSame( 'Unauthenticated session', $data['return_response'] );
        $this->assertSame( 0, $this->http_request_count() );
    }

    /**
     * A API fora do ar não pode quebrar a resposta: a doação simplesmente não
     * é confirmada.
     */
    public function test_api_fora_do_ar_responde_sem_confirmar(): void {
        $donation = $this->given_donation( 58 );
        $this->given_response_meta( 58, self::WALLET_BTC, 'btc', '0.00010000' );

        $data = $this->dispatch( array(
            'donation_id' => '58',
            'nonce'       => $this->nonce_for( 58 ),
        ) );

        $this->assertSame(
            '[Query result]: Unrecognized transaction on blockchain',
            $data['return_response']
        );
        // Sem resposta da API a doação nunca é confirmada.
        $this->assertNull( $donation->status );
    }
}
