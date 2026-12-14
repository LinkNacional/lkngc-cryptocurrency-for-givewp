<?php

namespace Lkngc\CryptocurrencyForGivewp\Admin;

/**
 * The admin-specific functionality of the plugin.
 *
 * @package    Lkngc_Give_CryptoCurrency
 * @subpackage Lkngc_Give_CryptoCurrency/admin
 * @author     Link Nacional <ticket@linknacional.com>
 */
final class LkngcCryptocurrencyForGivewpAdmin {
    /**
     * The ID of this plugin.
     *
     * @since    1.0.0
     * @access   private
     * @var      string    $plugin_name
     */
    private $plugin_name;

    /**
     * The version of this plugin.
     *
     * @since    1.0.0
     * @access   private
     * @var      string    $version
     */
    private $version;

    /**
     * Initialize the class and set its properties.
     *
     * @since    1.0.0
     * @param    string    $plugin_name    The ID of this plugin.
     * @param    string    $version        The current version of this plugin.
     */
    public function __construct($plugin_name, $version) {
        $this->plugin_name = $plugin_name;
        $this->version = $version;
    }

    /**
     * Function to set the admin settings of plugin, and merge with pro plugin settings.
     *
     * @param    array    $settings
     * @return   array    $settings
     */
    public function lkngc_add_setting_into_new_section($settings) {
        switch (give_get_current_setting_section()) {
            case 'lkngc-cryptocurrency-for-givewp':

                /*
                 * O menu e as abas vem do mapa filtravel `get_tab_map()`: o PRO
                 * anexa a aba dele por filtro e o FREE nao precisa conhecer os
                 * campos do PRO. Cada <li> carrega o slug da aba em data-tab.
                 */
                $lkngc_menu = '<div class="lkn-container-menu"><ul class="lkngc-crypto-menu" id="lkngc-crypto-menu">';
                $lkngc_first = true;

                foreach ($this->get_tab_map() as $lkngc_tab_slug => $lkngc_tab) {
                    $lkngc_menu .= sprintf(
                        '<li class="%1$s" data-tab="%2$s">%3$s</li>',
                        $lkngc_first ? 'lkngc-crypto-menu-ativo' : '',
                        esc_attr($lkngc_tab_slug),
                        esc_html($lkngc_tab['label'])
                    );
                    $lkngc_first = false;
                }

                $lkngc_menu .= '</ul></div>';

                $settings[] = array(
                    'type' => 'checkbox',
                    'id' => 'lkngc-crypto-menu',
                    'name' => $lkngc_menu,
                );

                // Sem a chave 'title': o Give imprime um <div><h2>..</h2><hr></div>
                // duplicado quando ela existe. O 'id' mantem o wrapper da tabela.
                $settings[] = array(
                    'type' => 'title',
                    'id' => 'lkn_give_cryptocurrency',
                );

                $settings[] = array(
                    'name' => __('Bitcoin Wallet', 'lkngc-cryptocurrency-for-givewp'),
                    'id' => 'lkn_give_cryptocurrency_bitcoin_wallet',
                    'desc' => __('The wallet where the Bitcoins received from the form will be stored', 'lkngc-cryptocurrency-for-givewp'),
                    'type' => 'text',
                );

                $settings[] = array(
                    'name' => __('Ethereum Wallet', 'lkngc-cryptocurrency-for-givewp'),
                    'id' => 'lkn_give_cryptocurrency_ethereum_wallet',
                    'desc' => __('The wallet where the Ether received from the form will be stored', 'lkngc-cryptocurrency-for-givewp'),
                    'type' => 'text',
                );

                $settings[] = array(
                    'name' => __('Enable error margin', 'lkngc-cryptocurrency-for-givewp'),
                    'id' => 'lkn_give_cryptocurrency_enable_error_margin',
                    'desc' => __('Enable error margin for transaction verification.', 'lkngc-cryptocurrency-for-givewp'),
                    'type' => 'radio',
                    'default' => 'disabled',
                    'options' => array(
                        'enabled' => __('Enable', 'lkngc-cryptocurrency-for-givewp'),
                        'disabled' => __('Disable', 'lkngc-cryptocurrency-for-givewp'),
                    ),
                );

                $settings[] = array(
                    'name' => __('Error margin', 'lkngc-cryptocurrency-for-givewp'),
                    'id' => 'lkn_give_cryptocurrency_error_margin',
                    'desc' => __('Define the error margin for transaction verification (ex: 2, for 2%).', 'lkngc-cryptocurrency-for-givewp'),
                    'type' => 'number',
                );

                $settings[] = array(
                    'name' => __('Debug Mode', 'lkngc-cryptocurrency-for-givewp'),
                    'id' => 'lkn_give_cryptocurrency_debug',
                    'desc' => __('Enable environment for Debug.', 'lkngc-cryptocurrency-for-givewp'),
                    'type' => 'radio',
                    'default' => 'disabled',
                    'options' => array(
                        'enabled' => __('Enable', 'lkngc-cryptocurrency-for-givewp'),
                        'disabled' => __('Disable', 'lkngc-cryptocurrency-for-givewp'),
                    ),
                );

                $settings[] = array(
                    'name' => __('Advanced Debug Mode', 'lkngc-cryptocurrency-for-givewp'),
                    'id' => 'lkn_give_cryptocurrency_debug_advanced',
                    'desc' => __('Enable environment for Debug in console JS', 'lkngc-cryptocurrency-for-givewp'),
                    'type' => 'radio',
                    'default' => 'disabled',
                    'options' => array(
                        'enabled' => __('Enable', 'lkngc-cryptocurrency-for-givewp'),
                        'disabled' => __('Disable', 'lkngc-cryptocurrency-for-givewp'),
                    ),
                );

                /*
                 * O PRO injeta os campos dele por aqui (aba PRO: licenca e
                 * botao validar). Tem que ser ANTES do sectionend: depois dele
                 * o Give ja fechou a <table> e os campos cairiam fora do card.
                 */
                foreach (apply_filters('lkngc_cryptocurrency_settings_fields', array()) as $lkngc_extra_field) {
                    $settings[] = $lkngc_extra_field;
                }

                $settings[] = array(
                    'id' => 'lkn_give_cryptocurrency',
                    'type' => 'sectionend',
                );

                // $pro_settings = apply_filters('lkn_give_cryptocurrency_pro_settings', array());

                // if (! empty($pro_settings)) {
                //     $settings = array_merge($pro_settings, $settings);
                // }

                break;
        }// // End switch()

        return $settings;
    }

    /**
     * Add new section to "General" setting tab
     *
     * @param $sections
     *
     * @return array
     */
    public function lkngc_new_setting_section($sections) {
        $sections['lkngc-cryptocurrency-for-givewp'] = 'CriptoCurrencies';
        return $sections;
    }

    /**
     * Function to show the Donation Details in Donation Area.
     *
     * @param    int    $payment_id
     * @return   void
     */
    public function lkngc_cryptocurrency_for_givewp_donation_details(int $payment_id): void {
        $metadata = json_decode(give_get_meta($payment_id, 'lkngc_cryptocurrency_for_givewp_response', true));

        if ( ! is_object($metadata)) {
            return;
        }

        $lkngc_template = LKNGC_GIVE_CRYPTOCURRENCY_FOR_GIVEWP_DIR . 'Admin/partials/DonationDetailsTemplate.php';

        if ( ! file_exists($lkngc_template)) {
            return;
        }

        /*
         * O `load_template()` do core não extrai o terceiro argumento no escopo
         * do template (ele só repassa em `wp_before/after_load_template`), então
         * o partial recebe `$args` por um include direto neste escopo.
         */
        $args = array(
            'box_title' => __('Donation Details', 'lkngc-cryptocurrency-for-givewp'),
            'return_msg_label' => __('Return Message:', 'lkngc-cryptocurrency-for-givewp'),
            'return_msg' => isset($metadata->status) ? $metadata->status : '',
            'return_id_label' => __('Return identifier:', 'lkngc-cryptocurrency-for-givewp'),
            'return_id' => isset($metadata->transactionId) ? $metadata->transactionId : '',
            'crypto_value_label' => __('Criptocurrency value:', 'lkngc-cryptocurrency-for-givewp'),
            'crypto_value' => isset($metadata->totalCrypto) ? $metadata->totalCrypto : '',
            'wallet_label' => __('Wallet:', 'lkngc-cryptocurrency-for-givewp'),
            'wallet' => isset($metadata->wallet) ? $metadata->wallet : '',
            'button_label' => __('Consult Transaction', 'lkngc-cryptocurrency-for-givewp'),
            'cripto_label' => __('Criptocurrency:', 'lkngc-cryptocurrency-for-givewp'),
            'crypto_type' => isset($metadata->crypto) ? $metadata->crypto : '',
        );

        require $lkngc_template;

        unset($args);
    }

    /**
     * Notice for No Core Activation.
     *
     * @since 1.0.0
     */
    public static function give_inactive_notice(): void {
        // Admin notice.
        $message = sprintf(
            '<div class="notice notice-error"><p><strong>%1$s</strong> %2$s <a href="%3$s" target="_blank">%4$s</a> %5$s.</p></div>',
            __('Activation Error:', 'lkngc-cryptocurrency-for-givewp'),
            __('You must have', 'lkngc-cryptocurrency-for-givewp'),
            'https://givewp.com',
            'Give',
            __('plugin installed and activated for the Give Cryptocurrency add-on to activate', 'lkngc-cryptocurrency-for-givewp')
        );

        echo wp_kses_post($message);
    }

    /**
     * Verifica se a página atual é a seção de configuração do plugin.
     *
     * @return bool
     */
    /**
     * Nonce da doacao aberta na tela de detalhe, ou string vazia.
     *
     * O botao "Consult Transaction" so existe nessa tela; em qualquer outra
     * nao ha doacao a verificar.
     *
     * @return string
     */
    private function current_donation_nonce(): string {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- leitura read-only para montar o nonce.
        $page = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- idem acima.
        $view = isset($_GET['view']) ? sanitize_key(wp_unslash($_GET['view'])) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- idem acima.
        $donationId = isset($_GET['id']) ? absint(wp_unslash($_GET['id'])) : 0;

        if ('give-payment-history' !== $page || 'view-payment-details' !== $view || $donationId <= 0) {
            return '';
        }

        return wp_create_nonce('lkngc_verify_donation_' . $donationId);
    }

    private function is_plugin_settings_page(): bool {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- leitura read-only usada apenas para decidir enqueue de asset.
        $page = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- idem acima.
        $section = isset($_GET['section']) ? sanitize_key(wp_unslash($_GET['section'])) : '';

        return 'give-settings' === $page && 'lkngc-cryptocurrency-for-givewp' === $section;
    }

    /**
     * Mapa das abas do painel: slug => label + campos.
     *
     * Fica em um filtro para o PRO anexar a aba dele sem que o FREE precise
     * conhecer os campos do PRO. O JS consome este mesmo mapa, entao nao ha
     * lista paralela de campos para dessincronizar.
     *
     * @return array<string, array{label: string, fields: string[]}>
     */
    public function get_tab_map(): array {
        $tabs = array(
            /*
             * Carteiras ganharam aba propria: com os gateways unificados o FREE
             * entrega Bitcoin/Ethereum e o PRO entra apenas com Waves, entao as
             * carteiras ficam num lugar so em vez de espalhadas na Geral.
             */
            'carteiras' => array(
                'label' => __('Carteiras', 'lkngc-cryptocurrency-for-givewp'),
                'fields' => array(
                    'lkn_give_cryptocurrency_bitcoin_wallet',
                    'lkn_give_cryptocurrency_ethereum_wallet',
                ),
            ),
            /*
             * "Geral" nao dizia nada sobre o conteudo: estes dois campos sao a
             * tolerancia de valor aceita entre o esperado e o recebido.
             */
            'margem' => array(
                'label' => __('Margem de erro', 'lkngc-cryptocurrency-for-givewp'),
                'fields' => array(
                    'lkn_give_cryptocurrency_enable_error_margin',
                    'lkn_give_cryptocurrency_error_margin',
                ),
            ),
            'debug' => array(
                'label' => __('Depuração', 'lkngc-cryptocurrency-for-givewp'),
                'fields' => array(
                    'lkn_give_cryptocurrency_debug',
                    'lkn_give_cryptocurrency_debug_advanced',
                ),
            ),
        );

        /**
         * Permite que o PRO registre a aba dele (licenca + botao validar).
         *
         * @param array $tabs Mapa slug => label + fields.
         */
        return apply_filters('lkngc_cryptocurrency_tab_fields', $tabs);
    }

    /**
     * Renderiza o card lateral da tela de configuração.
     *
     * @return string
     */
    private function render_admin_sidebar_card(): string {
        ob_start();
        include __DIR__ . '/templates/lkngc-admin-sidebar-card.php';

        return (string) ob_get_clean();
    }

    /**
     * Register the stylesheets for the admin area.
     *
     * @since    4.0.5
     */
    public function enqueue_styles(): void {
        if (! $this->is_plugin_settings_page()) {
            return;
        }

        wp_enqueue_style(
            'lkngc-cryptocurrency-for-givewp-admin-settings',
            plugin_dir_url(__FILE__) . 'css/lkngc-admin-settings.css',
            array(),
            $this->version,
            'all'
        );
    }

    /**
     * Register the JavaScript for the admin area.
     *
     * @since    1.0.0
     */
    public function enqueue_scripts(): void {
        /**
         * This function is provided for demonstration purposes only.
         *
         * An instance of this class should be passed to the run() function
         * defined in Lkn_Form_Customization_for_Give_Loader as all of the hooks are defined
         * in that particular class.
         *
         * The Lkn_Form_Customization_for_Give_Loader will then create the relationship
         * between the defined hooks and the functions defined in this
         * class.
         */
        wp_enqueue_script($this->plugin_name, plugin_dir_url(__FILE__) . 'js/lkngc-cryptocurrency-for-givewp-admin.js', array('jquery'), $this->version, true);

        /*
         * Nonce atrelado a doacao aberta na tela. Antes era um hash da hora do
         * relogio: valia para o site inteiro e servia para fechar doacao de
         * terceiros.
         */
        $lknCryptoArray = array(
            'nonce' => $this->current_donation_nonce(),
            'msg_error' => __('[Query result]: Request error - Unable to verify', 'lkngc-cryptocurrency-for-givewp')
        );

        wp_localize_script($this->plugin_name, 'lknCryptoGlobal', $lknCryptoArray);

        if (! $this->is_plugin_settings_page()) {
            return;
        }

        wp_enqueue_script(
            'lkngc-cryptocurrency-for-givewp-admin-settings-js',
            plugin_dir_url(__FILE__) . 'js/lkngc-admin-settings.js',
            array(),
            $this->version,
            true
        );

        wp_localize_script(
            'lkngc-cryptocurrency-for-givewp-admin-settings-js',
            'lkngcAdminTranslations',
            array(
                'sidebarCardHTML' => $this->render_admin_sidebar_card(),
                'tabs' => $this->get_tab_map(),
                /*
                 * Filtravel: o PRO injeta campos que o FREE nao conhece e
                 * tambem precisa dar subtitulo a eles.
                 */
                /*
                 * Descricao que aparece ABAIXO do input, dentro do card, para
                 * todo tipo de campo (text, number, radio). No Pix e o
                 * `block_description`; aqui vem de um mapa filtravel.
                 */
                'descriptions' => apply_filters('lkngc_cryptocurrency_field_descriptions', array(
                    'lkn_give_cryptocurrency_bitcoin_wallet' => __('Paste the full Bitcoin address that will receive the donations.', 'lkngc-cryptocurrency-for-givewp'),
                    'lkn_give_cryptocurrency_ethereum_wallet' => __('Paste the full Ethereum address that will receive the donations.', 'lkngc-cryptocurrency-for-givewp'),
                    'lkn_give_cryptocurrency_enable_error_margin' => __('When enabled, small differences between the expected and the received amount are accepted.', 'lkngc-cryptocurrency-for-givewp'),
                    'lkn_give_cryptocurrency_error_margin' => __('Type a percentage between 1 and 100. Example: 2 means a 2% tolerance.', 'lkngc-cryptocurrency-for-givewp'),
                    'lkn_give_cryptocurrency_debug' => __('Writes the gateway steps to the Give logs. Keep it disabled on production.', 'lkngc-cryptocurrency-for-givewp'),
                    'lkn_give_cryptocurrency_debug_advanced' => __('Also prints the gateway details to the browser console.', 'lkngc-cryptocurrency-for-givewp'),
                )),
                'subtitles' => apply_filters('lkngc_cryptocurrency_field_subtitles', array(
                    'lkn_give_cryptocurrency_bitcoin_wallet' => __('Enter the Bitcoin wallet that will receive the donations.', 'lkngc-cryptocurrency-for-givewp'),
                    'lkn_give_cryptocurrency_ethereum_wallet' => __('Enter the Ethereum wallet that will receive the donations.', 'lkngc-cryptocurrency-for-givewp'),
                    'lkn_give_cryptocurrency_enable_error_margin' => __('Tolerate small differences between the expected and the received amount.', 'lkngc-cryptocurrency-for-givewp'),
                    'lkn_give_cryptocurrency_error_margin' => __('Percentage of tolerance applied when matching transactions.', 'lkngc-cryptocurrency-for-givewp'),
                    'lkn_give_cryptocurrency_debug' => __('Saves the transaction history to the logs.', 'lkngc-cryptocurrency-for-givewp'),
                    'lkn_give_cryptocurrency_debug_advanced' => __('Prints gateway details in the browser console.', 'lkngc-cryptocurrency-for-givewp'),
                )),
            )
        );
    }
}
