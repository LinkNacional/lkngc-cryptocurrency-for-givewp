<?php

namespace Lkngc\CryptocurrencyForGivewp\Includes;

use Give\Donations\Models\DonationNote;
use WP_Error;

/**
 * Verificação automática de doações em cripto.
 *
 * Uma ação agendada POR DOAÇÃO (Action Scheduler) consulta a blockchain em
 * duas fases ancoradas na criacao: densa (0-15 min, backoff) e esparsa
 * (1h, 3h, 24h), sempre dentro de uma cota horaria compartilhada. A acao
 * morre sozinha ao completar, ao encerrar ou quando a doacao deixa de ser
 * verificavel — e deixa nota quando encerra.
 *
 * Regras que a implementação respeita:
 * - carteira, valor e moeda saem do META da doação, nunca do request;
 * - valores são normalizados para a menor unidade (satoshi / wei), porque o
 *   meta guarda a quantidade legível ("0,00009126") e a API responde inteiro;
 * - o valor recebido é a soma das saídas para a carteira, não `total + fees`,
 *   que é o que o pagador gastou, não o que o beneficiário recebeu;
 * - um mesmo hash de transação não pode concluir duas doações.
 *
 * @since 4.2.0
 */
final class CryptoVerifier {
    /** Hook da ação agendada. */
    public const HOOK = 'lkngc_crypto_verify_donation';

    /** Grupo das ações no Action Scheduler. */
    public const GROUP = 'lkngc-crypto';

    /** Intervalo entre consultas, em segundos. */
    public const INTERVAL = 60;

    /**
     * Teto de tentativas, como rede de seguranca. Quem manda e o DEADLINE:
     * com o backoff, cabem ~8 tentativas nos 15 minutos.
     */
    public const MAX_ATTEMPTS = 20;

    /** Meta onde a resposta do gateway é gravada. */
    public const RESPONSE_META = 'lkngc_cryptocurrency_for_givewp_response';

    /** Meta com o hash da transação que concluiu a doação. */
    public const TX_HASH_META = '_lkngc_crypto_tx_hash';

    /** Meta com o contador de tentativas. */
    public const ATTEMPTS_META = '_lkngc_crypto_verify_attempts';

    /** Meta com o prazo absoluto da verificacao (timestamp). */
    public const DEADLINE_META = '_lkngc_crypto_deadline';

    /** Meta que marca que a nota de expiracao ja foi criada. */
    public const EXPIRED_META = '_lkngc_crypto_expired_note';

    /**
     * Janela densa, em segundos: periodo em que vale a pena espiar de minuto
     * em minuto, porque a pessoa esta com o QR na tela.
     */
    public const DEADLINE = 900;

    /** Alias semantico da janela densa. */
    public const DENSE_WINDOW = 900;

    /**
     * Visitas esparsas depois da janela densa, contadas a partir da criacao.
     * Existe porque quem paga devagar (idoso, conexao ruim) nao paga em 15
     * minutos — mas tambem nao justifica espiar de minuto em minuto o dia
     * inteiro.
     */
    public const SPARSE_OFFSETS = array(3600, 10800, 86400);

    /** Ultima visita, em segundos apos a criacao (24h). */
    public const FINAL_OFFSET = 86400;

    /** Folga apos a ultima visita antes de encerrar de vez. */
    public const FINAL_GRACE = 900;

    /** Meta com o instante de criacao da verificacao. */
    public const CREATED_META = '_lkngc_crypto_created';

    /**
     * Teto de consultas por hora. O plano gratuito da BlockCypher permite
     * 100/h; ficar abaixo evita HTTP 429 e a verificacao morrer em silencio.
     * Zero desliga o teto.
     */
    public const HOURLY_BUDGET = 90;

    /**
     * Agenda a verificação de uma doação (idempotente).
     *
     * @param int $donationId ID da doação.
     *
     * @return void
     */
    public static function schedule(int $donationId): void {
        if ($donationId <= 0 || ! function_exists('as_schedule_single_action')) {
            return;
        }

        // Instante de criacao: ancora da janela densa e da cauda esparsa.
        if ('' === (string) give_get_payment_meta($donationId, self::CREATED_META)) {
            give_update_payment_meta($donationId, self::CREATED_META, time());
        }

        // Prazo da janela densa, mantido para leitura/compatibilidade.
        if ('' === (string) give_get_payment_meta($donationId, self::DEADLINE_META)) {
            give_update_payment_meta($donationId, self::DEADLINE_META, time() + self::DEADLINE);
        }

        if (function_exists('as_has_scheduled_action')
            && as_has_scheduled_action(self::HOOK, array($donationId), self::GROUP)) {
            return;
        }

        /*
         * Acao UNICA que se reagenda. Uma acao recorrente se recria DEPOIS do
         * `unschedule()` chamado de dentro dela, deixando um zumbi consultando
         * a blockchain para sempre.
         */
        as_schedule_single_action(
            time() + self::INTERVAL,
            self::HOOK,
            array($donationId),
            self::GROUP
        );
    }

    /**
     * Remove a verificação de uma doação.
     *
     * @param int $donationId ID da doação.
     *
     * @return void
     */
    public static function unschedule(int $donationId): void {
        if (! function_exists('as_unschedule_all_actions')) {
            return;
        }

        as_unschedule_all_actions(self::HOOK, array($donationId), self::GROUP);
    }

    /**
     * Callback da ação agendada.
     *
     * @param int $donationId ID da doação.
     *
     * @return void
     */
    public static function verify(int $donationId): void {
        $donationId = (int) $donationId;

        if ($donationId <= 0) {
            return;
        }

        $meta = self::response_meta($donationId);

        // Sem meta de resposta não há o que verificar: não é doação cripto.
        if (null === $meta) {
            self::unschedule($donationId);
            return;
        }

        // Já concluída: nada a fazer.
        if (self::is_completed($meta)) {
            self::unschedule($donationId);
            return;
        }

        $wallet = isset($meta['wallet']) ? (string) $meta['wallet'] : '';
        $totalCrypto = isset($meta['totalCrypto']) ? (string) $meta['totalCrypto'] : '';
        $cryptoType = isset($meta['crypto']) ? (string) $meta['crypto']
            : (isset($meta['cripto']) ? (string) $meta['cripto'] : '');

        if ('' === $wallet || '' === $totalCrypto || '' === $cryptoType) {
            self::unschedule($donationId);
            return;
        }

        /*
         * Prazo final: 24h depois da criacao, com folga para cron atrasado.
         * Passou disso, encerra sem nem consultar.
         */
        $created = (int) give_get_payment_meta($donationId, self::CREATED_META);
        $finalAt = $created > 0 ? $created + self::FINAL_OFFSET : 0;

        if ($finalAt > 0 && time() > $finalAt + self::FINAL_GRACE) {
            LkngcCryptocurrencyForGivewpHelper::log($donationId, array(
                '[Verificação automática] Prazo final vencido' => gmdate('Y-m-d H:i:s', $finalAt),
            ));
            self::note_expired($donationId);
            self::unschedule($donationId);
            return;
        }

        // Orçamento de tentativas: doação esquecida não consulta para sempre.
        $attempts = (int) give_get_payment_meta($donationId, self::ATTEMPTS_META) + 1;

        if ($attempts > self::MAX_ATTEMPTS) {
            self::unschedule($donationId);
            return;
        }

        /*
         * Cota horaria ANTES de gastar tentativa: uma chamada bloqueada pela
         * cota nao verificou nada, entao nao pode consumir o orcamento.
         */
        if (! self::quota_available()) {
            LkngcCryptocurrencyForGivewpHelper::log($donationId, array(
                '[Verificação automática] Cota horária esgotada' => gmdate('YmdH'),
            ));
            self::reschedule($donationId, $attempts);
            return;
        }

        give_update_payment_meta($donationId, self::ATTEMPTS_META, $attempts);

        $response = self::fetch($wallet, $cryptoType);

        // Falha de rede/API: mantém agendado, registra e tenta de novo.
        if (is_wp_error($response)) {
            LkngcCryptocurrencyForGivewpHelper::log($donationId, array(
                '[Verificação automática] Erro na consulta' => $response->get_error_message(),
                'tentativa' => $attempts,
            ));
            self::reschedule($donationId, $attempts);
            return;
        }

        $txs = isset($response['txs']) && is_array($response['txs']) ? $response['txs'] : array();

        if (empty($txs)) {
            self::finish_or_reschedule($donationId, $attempts, $finalAt);
            return;
        }

        $decimals = ('btc' === $cryptoType) ? 8 : 18;
        $expected = self::to_units($totalCrypto, $decimals);

        if ($expected <= 0) {
            self::unschedule($donationId);
            return;
        }

        $margin = self::margin();

        foreach ($txs as $tx) {
            if (! is_array($tx)) {
                continue;
            }

            $received = self::received_by($tx, $wallet);

            if ($received <= 0 || ! self::within_margin($received, $expected, $margin)) {
                continue;
            }

            $hash = isset($tx['hash']) ? sanitize_text_field((string) $tx['hash']) : '';

            if ('' === $hash) {
                continue;
            }

            // Dedup: um pagamento não pode fechar duas doações.
            $owner = self::hash_owner($hash);

            if ($owner > 0 && $owner !== $donationId) {
                LkngcCryptocurrencyForGivewpHelper::log($donationId, array(
                    '[Verificação automática] Hash já usou outra doação' => $hash,
                    'dono' => $owner,
                ));
                self::finish_or_reschedule($donationId, $attempts, $finalAt);
                return;
            }

            self::complete($donationId, $meta, $hash);
            return;
        }

        // Nenhuma transacao casou ainda.
        self::finish_or_reschedule($donationId, $attempts, $finalAt);
    }

    /**
     * Reagenda, ou encerra com nota se ja era a visita final.
     *
     * Um unico ponto de saida evita o bug classico: um caminho encerrar em
     * silencio enquanto os outros agendam.
     *
     * @param int $donationId ID da doacao.
     * @param int $attempts   Tentativas usadas.
     * @param int $finalAt    Instante da visita final (0 = desconhecido).
     *
     * @return void
     */
    private static function finish_or_reschedule(int $donationId, int $attempts, int $finalAt): void {
        if ($finalAt > 0 && time() >= $finalAt) {
            self::note_expired($donationId);
            self::unschedule($donationId);
            return;
        }

        self::reschedule($donationId, $attempts);
    }

    /**
     * Agenda a proxima tentativa, se ainda houver orcamento.
     *
     * @param int $donationId ID da doacao.
     * @param int $attempts   Tentativas ja usadas.
     *
     * @return void
     */
    private static function reschedule(int $donationId, int $attempts): void {
        if ($attempts >= self::MAX_ATTEMPTS || ! function_exists('as_schedule_single_action')) {
            return;
        }

        $next = self::next_run_at($donationId, $attempts);

        if (null === $next) {
            return;
        }

        as_schedule_single_action(
            $next,
            self::HOOK,
            array($donationId),
            self::GROUP
        );
    }

    /**
     * Instante da proxima visita, ou null quando nao ha mais.
     *
     * Duas fases, ancoradas na criacao da doacao:
     * - densa (0-15 min): de minuto em minuto, com backoff. E quando a pessoa
     *   esta com o QR na tela.
     * - esparsa (1h, 3h, 24h): quem paga devagar — idoso, conexao ruim —
     *   ainda e pego, sem espiar o dia inteiro.
     *
     * @param int $donationId ID da doacao.
     * @param int $attempts   Tentativas ja usadas.
     *
     * @return int|null
     */
    public static function next_run_at(int $donationId, int $attempts): ?int {
        $created = (int) give_get_payment_meta($donationId, self::CREATED_META);

        if ($created <= 0) {
            $created = time();
            give_update_payment_meta($donationId, self::CREATED_META, $created);
        }

        $now = time();
        $denseUntil = $created + self::DENSE_WINDOW;

        if ($now < $denseUntil) {
            $candidate = $now + self::next_delay($attempts);

            // Nao vale marcar consulta exatamente na borda: a janela densa ja
            // acabou nesse instante. Pula direto para a cauda esparsa.
            if ($candidate < $denseUntil) {
                return $candidate;
            }
        }

        foreach (self::SPARSE_OFFSETS as $offset) {
            $at = $created + $offset;

            if ($at > $now) {
                return $at;
            }
        }

        return null;
    }

    /**
     * Deixa registro na doacao quando a verificacao expira.
     *
     * Parar de verificar e aceitavel; parar em silencio nao. Sem isso a
     * doacao fica pendente sem ninguem saber por que.
     *
     * @param int $donationId ID da doacao.
     *
     * @return void
     */
    private static function note_expired(int $donationId): void {
        if ('yes' === (string) give_get_payment_meta($donationId, self::EXPIRED_META)) {
            return;
        }

        give_update_payment_meta($donationId, self::EXPIRED_META, 'yes');

        DonationNote::create(array(
            'donationId' => $donationId,
            'content' => esc_html(sprintf(
                /* translators: %d: minutos de espera. */
                __('Verificação automática encerrada: o prazo de %d minutos venceu. Se o pagamento foi realizado, confirme manualmente com o botão "Consultar transação".', 'lkngc-cryptocurrency-for-givewp'),
                (int) round(self::DEADLINE / 60)
            )),
        ));
    }

    /**
     * Intervalo ate a proxima consulta.
     *
     * Insiste de minuto em minuto enquanto a pessoa esta pagando e afrouxa
     * depois: a janela util e curta, e cota de API e recurso escasso.
     *
     * @param int $attempts Tentativa que acabou de rodar.
     *
     * @return int Segundos.
     */
    public static function next_delay(int $attempts): int {
        if ($attempts <= 4) {
            return 60;
        }

        if ($attempts <= 7) {
            return 120;
        }

        if ($attempts <= 10) {
            return 180;
        }

        return 300;
    }

    /**
     * Reserva uma consulta da cota horaria.
     *
     * @return bool Se ainda havia cota.
     */
    private static function quota_available(): bool {
        $budget = (int) apply_filters('lkngc_crypto_hourly_budget', self::HOURLY_BUDGET);

        if ($budget <= 0) {
            return true;
        }

        $key = 'lkngc_crypto_quota_' . gmdate('YmdH');
        $used = (int) get_transient($key);

        if ($used >= $budget) {
            return false;
        }

        set_transient($key, $used + 1, HOUR_IN_SECONDS);

        return true;
    }

    /**
     * Conclui a doação: meta, hash e status.
     *
     * @param int                  $donationId ID da doação.
     * @param array<string, mixed> $meta       Meta de resposta atual.
     * @param string               $hash       Hash da transação.
     *
     * @return void
     */
    private static function complete(int $donationId, array $meta, string $hash): void {
        $meta['status'] = __('Completed', 'lkngc-cryptocurrency-for-givewp');
        $meta['transactionId'] = $hash;

        give_update_payment_meta($donationId, self::RESPONSE_META, wp_json_encode($meta));
        give_update_payment_meta($donationId, self::TX_HASH_META, $hash);
        give_update_payment_status($donationId, 'complete');

        self::unschedule($donationId);
    }

    /**
     * Meta de resposta decodificada, ou null.
     *
     * @param int $donationId ID da doação.
     *
     * @return array<string, mixed>|null
     */
    private static function response_meta(int $donationId): ?array {
        $raw = give_get_payment_meta($donationId, self::RESPONSE_META);

        if (! is_string($raw) || '' === $raw) {
            return null;
        }

        $decoded = json_decode($raw, true);

        return is_array($decoded) ? $decoded : null;
    }

    /**
     * @param array<string, mixed> $meta Meta de resposta.
     *
     * @return bool
     */
    private static function is_completed(array $meta): bool {
        $status = isset($meta['status']) ? (string) $meta['status'] : '';

        return in_array($status, array(
            __('Completed', 'lkngc-cryptocurrency-for-givewp'),
            __('Completed payment', 'lkngc-cryptocurrency-for-givewp'),
        ), true);
    }

    /**
     * Consulta a BlockCypher checando status HTTP.
     *
     * @param string $wallet     Carteira.
     * @param string $cryptoType btc|eth.
     *
     * @return array<string, mixed>|WP_Error
     */
    private static function fetch(string $wallet, string $cryptoType) {
        $url = "https://api.blockcypher.com/v1/{$cryptoType}/main/addrs/{$wallet}/full?limit=50";

        $response = wp_remote_get($url, array(
            'headers' => array('Content-Type: application/json'),
            'timeout' => 10,
            'redirection' => 5,
            'httpversion' => '1.1',
        ));

        if (is_wp_error($response)) {
            return $response;
        }

        $code = (int) wp_remote_retrieve_response_code($response);

        if ($code < 200 || $code >= 300) {
            return new WP_Error(
                'lkngc_crypto_http',
                sprintf('BlockCypher respondeu HTTP %d', $code)
            );
        }

        $body = json_decode(wp_remote_retrieve_body($response), true);

        if (! is_array($body)) {
            return new WP_Error('lkngc_crypto_json', 'Resposta inválida da BlockCypher');
        }

        return $body;
    }

    /**
     * Soma o que a carteira recebeu na transação.
     *
     * @param array<string, mixed> $tx     Transação.
     * @param string               $wallet Carteira.
     *
     * @return int Unidades mínimas recebidas.
     */
    private static function received_by(array $tx, string $wallet): int {
        $outputs = isset($tx['outputs']) && is_array($tx['outputs']) ? $tx['outputs'] : array();
        $received = 0;

        foreach ($outputs as $output) {
            if (! is_array($output)) {
                continue;
            }

            $addresses = isset($output['addresses']) && is_array($output['addresses'])
                ? $output['addresses']
                : array();

            if (! in_array($wallet, $addresses, true)) {
                continue;
            }

            $received += isset($output['value']) ? (int) $output['value'] : 0;
        }

        return $received;
    }

    /**
     * Converte a quantidade legível ("0,00009126") para a menor unidade.
     *
     * Feito com string de propósito: float perde precisão em 18 casas.
     *
     * @param string $amount   Quantidade legível.
     * @param int    $decimals Casas da moeda.
     *
     * @return int
     */
    public static function to_units(string $amount, int $decimals): int {
        $normalized = str_replace(array(' ', ','), array('', '.'), trim($amount));

        if ('' === $normalized || ! preg_match('/^\d*(\.\d*)?$/', $normalized)) {
            return 0;
        }

        $parts = explode('.', $normalized, 2);
        $integer = '' === $parts[0] ? '0' : $parts[0];
        $fraction = isset($parts[1]) ? $parts[1] : '';

        $fraction = substr(str_pad($fraction, $decimals, '0'), 0, $decimals);
        $units = ltrim($integer . $fraction, '0');

        return '' === $units ? 0 : (int) $units;
    }

    /**
     * Margem de erro configurada, como fração (0.02 = 2%).
     *
     * @return float
     */
    private static function margin(): float {
        $configs = LkngcCryptocurrencyForGivewpHelper::get_configs();

        if (! isset($configs['enable_error_margin']) || 'enabled' !== $configs['enable_error_margin']) {
            return 0.0;
        }

        $margin = isset($configs['error_margin']) ? (float) $configs['error_margin'] : 0.0;

        return $margin > 0 ? $margin / 100 : 0.0;
    }

    /**
     * @param int   $received Valor recebido.
     * @param int   $expected Valor esperado.
     * @param float $margin   Margem como fração.
     *
     * @return bool
     */
    private static function within_margin(int $received, int $expected, float $margin): bool {
        if ($margin <= 0) {
            return $received === $expected;
        }

        $bottom = (int) ($expected * (1 - $margin));
        $top = (int) ($expected * (1 + $margin));

        return $received >= $bottom && $received <= $top;
    }

    /**
     * Doação que já usou este hash, ou 0.
     *
     * O filtro `lkngc_crypto_hash_owner` permite resolver o dono sem consultar
     * o banco (usado nos testes e em armazenamento customizado).
     *
     * @param string $hash Hash da transação.
     *
     * @return int
     */
    private static function hash_owner(string $hash): int {
        $resolved = apply_filters('lkngc_crypto_hash_owner', null, $hash);

        if (null !== $resolved) {
            return (int) $resolved;
        }

        global $wpdb;

        $table = $wpdb->prefix . 'give_donationmeta';

        // Em ambiente sem a tabela (testes, Give ausente) nao ha o que buscar.
        static $hasTable = null;

        if (null === $hasTable) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $hasTable = ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) === $table);
        }

        if (! $hasTable) {
            return 0;
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- índice (meta_key, meta_value).
        $owner = $wpdb->get_var($wpdb->prepare(
            "SELECT donation_id FROM {$table} WHERE meta_key = %s AND meta_value = %s LIMIT 1",
            self::TX_HASH_META,
            $hash
        ));

        return (int) $owner;
    }
}
