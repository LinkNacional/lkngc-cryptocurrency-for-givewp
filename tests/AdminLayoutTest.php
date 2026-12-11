<?php
/**
 * Testes do layout da tela de configuração (cards + sidebar), no mesmo padrão
 * visual do plugin Pix QR Code.
 *
 * Estes testes travam: existência dos assets, o enqueue na seção correta, a
 * marcação do card lateral e o contrato mínimo do CSS/JS de layout.
 *
 * @package Lkngc\CryptocurrencyForGivewp\Tests
 */

namespace Lkngc\CryptocurrencyForGivewp\Tests;

use Lkngc\CryptocurrencyForGivewp\Admin\LkngcCryptocurrencyForGivewpAdmin;

/**
 * @covers \Lkngc\CryptocurrencyForGivewp\Admin\LkngcCryptocurrencyForGivewpAdmin
 */
final class AdminLayoutTest extends TestCase {
    private const SECTION = 'lkngc-cryptocurrency-for-givewp';
    private const STYLE_HANDLE = 'lkngc-cryptocurrency-for-givewp-admin-settings';
    private const SCRIPT_HANDLE = 'lkngc-cryptocurrency-for-givewp-admin-settings-js';

    private function admin(): LkngcCryptocurrencyForGivewpAdmin {
        return new LkngcCryptocurrencyForGivewpAdmin( self::SECTION, LKNGC_GIVE_CRYPTOCURRENCY_FOR_GIVEWP_VERSION );
    }

    private function plugin_file( string $relative ): string {
        return LKNGC_GIVE_CRYPTOCURRENCY_FOR_GIVEWP_DIR . $relative;
    }

    /**
     * A tela só deve carregar os assets quando a seção do plugin está aberta.
     */
    private function open_section(): void {
        $_GET['page']    = 'give-settings';
        $_GET['tab']     = 'gateways';
        $_GET['section'] = self::SECTION;
    }

    protected function tearDown(): void {
        unset( $_GET['page'], $_GET['tab'], $_GET['section'] );

        parent::tearDown();
    }

    public function test_os_assets_de_layout_existem_no_admin(): void {
        $this->assertFileExists( $this->plugin_file( 'Admin/css/lkngc-admin-settings.css' ) );
        $this->assertFileExists( $this->plugin_file( 'Admin/js/lkngc-admin-settings.js' ) );
        $this->assertFileExists( $this->plugin_file( 'Admin/templates/lkngc-admin-sidebar-card.php' ) );
    }

    public function test_existe_o_metodo_de_enqueue_de_estilos(): void {
        $this->assertTrue(
            method_exists( $this->admin(), 'enqueue_styles' ),
            'A classe de admin precisa expor enqueue_styles() para carregar o CSS do layout.'
        );
    }

    public function test_enqueue_de_estilos_so_na_secao_do_plugin(): void {
        $admin = $this->admin();

        // Fora da seção: nada enfileirado.
        $admin->enqueue_styles();
        $this->assertFalse( wp_style_is( self::STYLE_HANDLE, 'enqueued' ) );

        // Dentro da seção: o CSS entra.
        $this->open_section();
        $admin->enqueue_styles();
        $this->assertTrue( wp_style_is( self::STYLE_HANDLE, 'enqueued' ) );

        $registered = wp_styles()->registered[ self::STYLE_HANDLE ];
        $this->assertStringContainsString( 'Admin/css/lkngc-admin-settings.css', $registered->src );
        $this->assertSame( LKNGC_GIVE_CRYPTOCURRENCY_FOR_GIVEWP_VERSION, $registered->ver );
    }

    public function test_enqueue_de_scripts_so_na_secao_do_plugin(): void {
        $admin = $this->admin();

        $admin->enqueue_scripts();
        $this->assertFalse( wp_script_is( self::SCRIPT_HANDLE, 'enqueued' ) );

        $this->open_section();
        $admin->enqueue_scripts();
        $this->assertTrue( wp_script_is( self::SCRIPT_HANDLE, 'enqueued' ) );

        $registered = wp_scripts()->registered[ self::SCRIPT_HANDLE ];
        $this->assertStringContainsString( 'Admin/js/lkngc-admin-settings.js', $registered->src );
        $this->assertSame( LKNGC_GIVE_CRYPTOCURRENCY_FOR_GIVEWP_VERSION, $registered->ver );
    }

    public function test_o_script_recebe_o_card_lateral_localizado(): void {
        $this->open_section();
        $this->admin()->enqueue_scripts();

        $data = wp_scripts()->get_data( self::SCRIPT_HANDLE, 'data' );

        $this->assertIsString( $data );
        $this->assertStringContainsString( 'lkngcAdminTranslations', $data );
        $this->assertStringContainsString( 'sidebarCardHTML', $data );
        $this->assertStringContainsString( 'lkn-card-container', $data );
        $this->assertStringContainsString( 'lkngcSideCard', $data );
    }

    public function test_o_css_traz_os_blocos_do_layout(): void {
        $css = (string) file_get_contents( $this->plugin_file( 'Admin/css/lkngc-admin-settings.css' ) );

        foreach ( array(
            '#lkngcSettingsFlexContainer',
            '.lkngc-settings-container',
            '.lkn-card-container',
            '#lkngcSideCard',
            '.lkngc-settings-block',
        ) as $seletor ) {
            $this->assertStringContainsString( $seletor, $css, "CSS de layout sem o seletor {$seletor}." );
        }
    }

    public function test_o_js_transforma_a_tabela_em_cards(): void {
        $js = (string) file_get_contents( $this->plugin_file( 'Admin/js/lkngc-admin-settings.js' ) );

        foreach ( array(
            'lkngc-settings-container',
            'lkngcSettingsFlexContainer',
            'lkngc-settings-block',
            'sidebarCardHTML',
        ) as $token ) {
            $this->assertStringContainsString( $token, $js, "JS de layout sem o token {$token}." );
        }
    }

    public function test_tem_menu_de_abas_no_topo(): void
    {
        $php = (string) file_get_contents( $this->plugin_file( 'Admin/LkngcCryptocurrencyForGivewpAdmin.php' ) );
        $js  = (string) file_get_contents( $this->plugin_file( 'Admin/js/lkngc-admin-settings.js' ) );
        $css = (string) file_get_contents( $this->plugin_file( 'Admin/css/lkngc-admin-settings.css' ) );

        $this->assertStringContainsString( 'lkngc-crypto-menu', $php, 'Menu de abas ausente na definição dos campos.' );
        $this->assertStringContainsString( 'lkngc-crypto-menu', $js, 'JS não trata o menu de abas.' );
        $this->assertStringContainsString( '.lkngc-crypto-menu', $css, 'CSS do menu de abas ausente.' );
    }

    /**
     * O nav interno tem duas abas (Geral e Depuracao) e cada uma mostra
     * apenas os campos do seu grupo, como no Pix.
     */
    public function test_menu_tem_abas_de_carteiras_margem_e_depuracao(): void
    {
        $php = (string) file_get_contents( $this->plugin_file( 'Admin/LkngcCryptocurrencyForGivewpAdmin.php' ) );

        $this->assertMatchesRegularExpression( "/'carteiras'\s*=>/", $php, 'Aba Carteiras ausente no mapa.' );
        $this->assertMatchesRegularExpression( "/'margem'\s*=>/", $php, 'Aba da margem de erro ausente no mapa.' );
        $this->assertMatchesRegularExpression( "/'debug'\s*=>/", $php, 'Aba Depuracao ausente no mapa.' );
        /* "Geral" nao descreve enable_error_margin/error_margin. */
        $this->assertDoesNotMatchRegularExpression( "/'geral'\s*=>/", $php, 'A aba "Geral" precisa sair do mapa.' );
        $this->assertStringContainsString( 'data-tab="', $php, 'O menu precisa renderizar o data-tab.' );
        $this->assertStringNotContainsString( 'data-target=', $php, 'O menu antigo (scroll por campo) precisa sair.' );
    }

    /**
     * Cada campo pertence a uma aba; a aba Geral nao pode engolir a depuracao.
     */
    public function test_cada_campo_esta_na_aba_correta(): void
    {
        /* O mapa mora no PHP; o JS so consome. */
        $js = (string) file_get_contents( $this->plugin_file( 'Admin/LkngcCryptocurrencyForGivewpAdmin.php' ) );

        foreach ( array(
            'lkn_give_cryptocurrency_bitcoin_wallet',
            'lkn_give_cryptocurrency_ethereum_wallet',
        ) as $field ) {
            $this->assertMatchesRegularExpression(
                "/'carteiras'\s*=>\s*array\(.*?'" . preg_quote( $field, '/' ) . "'/s",
                $js,
                "Campo {$field} deveria estar na aba Carteiras."
            );
        }

        foreach ( array(
            'lkn_give_cryptocurrency_enable_error_margin',
            'lkn_give_cryptocurrency_error_margin',
        ) as $field ) {
            $this->assertMatchesRegularExpression(
                "/'margem'\s*=>\s*array\(.*?'" . preg_quote( $field, '/' ) . "'/s",
                $js,
                "Campo {$field} deveria estar na aba Margem de erro."
            );
        }

        foreach ( array(
            'lkn_give_cryptocurrency_debug',
            'lkn_give_cryptocurrency_debug_advanced',
        ) as $field ) {
            $this->assertMatchesRegularExpression(
                "/'debug'\s*=>\s*array\(.*?'" . preg_quote( $field, '/' ) . "'/s",
                $js,
                "Campo {$field} deveria estar na aba Depuracao."
            );
        }
    }

    /**
     * Aba propria para as carteiras: com a unificacao dos gateways o FREE
     * entrega Bitcoin/Ethereum e o PRO entrega Waves, entao as carteiras
     * ganham um lugar so delas em vez de ficarem espalhadas na Geral.
     */
    public function test_existe_aba_de_carteiras_com_as_carteiras_do_free(): void
    {
        $php = (string) file_get_contents( $this->plugin_file( 'Admin/LkngcCryptocurrencyForGivewpAdmin.php' ) );

        $this->assertMatchesRegularExpression( "/'carteiras'\\s*=>\\s*array\\(/", $php, 'Aba Carteiras ausente no mapa.' );
        $this->assertMatchesRegularExpression(
            "/'carteiras'\\s*=>\\s*array\\(.*?'lkn_give_cryptocurrency_bitcoin_wallet'/s",
            $php,
            'Bitcoin deveria estar na aba Carteiras.'
        );
        $this->assertMatchesRegularExpression(
            "/'carteiras'\\s*=>\\s*array\\(.*?'lkn_give_cryptocurrency_ethereum_wallet'/s",
            $php,
            'Ethereum deveria estar na aba Carteiras.'
        );
        /*
         * Nao pode continuar duplicada na Geral: senao o campo some do filtro.
         * O bloco da Geral e isolado antes de olhar, porque o mesmo id aparece
         * legitimamente nos mapas de subtitles/descriptions mais abaixo.
         */
        $margem = '';
        if ( preg_match( "/'margem'\\s*=>\\s*array\\((.*?)\\),/s", $php, $m ) ) {
            $margem = $m[1];
        }

        $this->assertNotSame( '', $margem, 'Nao consegui isolar o bloco da aba Margem de erro.' );
        $this->assertStringNotContainsString(
            'lkn_give_cryptocurrency_bitcoin_wallet',
            $margem,
            'Bitcoin nao pode continuar na aba Margem de erro.'
        );
    }

    /**
     * Clicar na aba esconde as linhas das outras abas e mantem o form valido.
     */
    public function test_a_aba_filtra_as_linhas_sem_quebrar_o_formulario(): void
    {
        $js  = (string) file_get_contents( $this->plugin_file( 'Admin/js/lkngc-admin-settings.js' ) );
        $css = (string) file_get_contents( $this->plugin_file( 'Admin/css/lkngc-admin-settings.css' ) );

        $this->assertStringContainsString( 'data-lkngc-tab', $js, 'As linhas precisam ser marcadas com a aba.' );
        $this->assertStringContainsString( 'lkngc-tab-hidden', $css, 'CSS da linha escondida ausente.' );
        $this->assertStringContainsString( 'lkngc-tab-hidden', $js, 'JS precisa aplicar a classe de linha escondida.' );
        $this->assertStringContainsString( 'applyTab', $js, 'JS precisa de uma funcao que aplica a aba ativa.' );
    }

    /**
     * As abas nascem de um mapa filtavel: o PRO injeta a aba dele sem que o
     * FREE precise conhecer os campos do PRO.
     */
    public function test_as_abas_vem_de_um_mapa_filtravel(): void
    {
        $php = (string) file_get_contents( $this->plugin_file( 'Admin/LkngcCryptocurrencyForGivewpAdmin.php' ) );

        $this->assertStringContainsString( 'lkngc_cryptocurrency_tab_fields', $php, 'Filtro das abas ausente.' );
        $this->assertMatchesRegularExpression( "/'margem'\s*=>\s*array\(/", $php, 'Aba Margem de erro ausente no mapa.' );
        $this->assertMatchesRegularExpression( "/'debug'\s*=>\s*array\(/", $php, 'Aba Depuracao ausente no mapa.' );
        $this->assertStringContainsString( 'data-tab="', $php, 'O menu precisa renderizar o data-tab.' );
    }

    /**
     * O PRO anexa os campos dele ANTES do sectionend; depois dele a tabela do
     * Give ja fechou e os campos apareceriam fora do card.
     */
    public function test_campos_do_pro_entram_antes_do_sectionend(): void
    {
        $php = (string) file_get_contents( $this->plugin_file( 'Admin/LkngcCryptocurrencyForGivewpAdmin.php' ) );

        $this->assertStringContainsString( 'lkngc_cryptocurrency_settings_fields', $php, 'Filtro de campos do PRO ausente.' );

        $filter_at = strpos( $php, 'lkngc_cryptocurrency_settings_fields' );
        $sectionend_at = strpos( $php, "'type' => 'sectionend'" );

        $this->assertNotFalse( $filter_at );
        $this->assertNotFalse( $sectionend_at );
        $this->assertLessThan( $sectionend_at, $filter_at, 'O filtro precisa rodar antes do sectionend.' );
    }

    /**
     * O JS nao mantem lista paralela de campos: consome o mapa que o PHP
     * mandou, senao a aba PRO nunca existiria para ele.
     */
    public function test_o_js_consome_o_mapa_de_abas_do_php(): void
    {
        $js = (string) file_get_contents( $this->plugin_file( 'Admin/js/lkngc-admin-settings.js' ) );

        $this->assertStringContainsString( 'translations.tabs', $js, 'JS precisa ler as abas localizadas.' );
        $this->assertMatchesRegularExpression(
            '/Object\.keys\(\s*TABS\s*\)/',
            $js,
            'JS precisa percorrer as abas dinamicamente.'
        );
        $this->assertStringNotContainsString(
            "'lkn_give_cryptocurrency_debug'",
            $js,
            'O JS nao pode manter lista paralela de campos.'
        );
    }

    /**
     * O botao do PRO substitui o <input> do campo por um <button>. Sem o
     * input, o JS nao consegue descobrir o id e a linha vaza para TODAS as
     * abas. O <label for> do th continua apontando para o id: e o fallback.
     */
    public function test_a_linha_sem_input_ainda_descobre_o_id_pelo_label(): void
    {
        $js = (string) file_get_contents( $this->plugin_file( 'Admin/js/lkngc-admin-settings.js' ) );

        $this->assertMatchesRegularExpression(
            '/th\s+label\[for\]/',
            $js,
            'Sem input, o JS precisa cair no label[for] do th.'
        );
        $this->assertMatchesRegularExpression(
            "/getAttribute\\(\\s*['\"]for['\"]\\s*\\)/",
            $js,
            'O fallback precisa ler o atributo for do label.'
        );
    }

    /**
     * O subtitulo do card e o texto da coluna lateral tambem precisam ser
     * filtravels: os campos que o PRO injeta (licenca, botao) nao existem
     * aqui, e sem o filtro eles aparecem sem descricao nenhuma.
     */
    public function test_os_subtitulos_dos_cards_sao_filtraveis(): void
    {
        $php = (string) file_get_contents( $this->plugin_file( 'Admin/LkngcCryptocurrencyForGivewpAdmin.php' ) );

        $this->assertStringContainsString(
            'lkngc_cryptocurrency_field_subtitles',
            $php,
            'Falta o filtro dos subtitulos: campos do PRO ficam sem descricao no card.'
        );
        $this->assertMatchesRegularExpression(
            "/'subtitles'\s*=>\s*apply_filters\(/",
            $php,
            'O mapa de subtitulos precisa passar pelo filtro.'
        );
    }

    /**
     * Terceira camada de texto, como o block_description do Pix: uma
     * descricao ABAIXO do input, dentro do card, para todo tipo de campo
     * (text, number, radio). Nao e o subtitulo nem a coluna lateral.
     */
    public function test_existe_descricao_abaixo_do_input_em_todos_os_tipos(): void
    {
        $php = (string) file_get_contents( $this->plugin_file( 'Admin/LkngcCryptocurrencyForGivewpAdmin.php' ) );
        $js  = (string) file_get_contents( $this->plugin_file( 'Admin/js/lkngc-admin-settings.js' ) );
        $css = (string) file_get_contents( $this->plugin_file( 'Admin/css/lkngc-admin-settings.css' ) );

        $this->assertStringContainsString(
            'lkngc_cryptocurrency_field_descriptions',
            $php,
            'Falta o filtro das descricoes de input.'
        );
        $this->assertMatchesRegularExpression(
            "/'descriptions'\\s*=>\\s*apply_filters\\(/",
            $php,
            'O mapa de descricoes precisa passar pelo filtro.'
        );
        $this->assertStringContainsString( 'translations.descriptions', $js, 'JS precisa ler as descricoes.' );
        $this->assertStringContainsString( 'lkngc-card-description', $js, 'JS precisa criar o elemento da descricao.' );
        $this->assertStringContainsString( 'cell.appendChild(cardDescription)', $js, 'A descricao vai ao fim do card (abaixo do input).' );
        $this->assertStringContainsString( '.lkngc-card-description', $css, 'CSS da descricao abaixo do input ausente.' );
    }

    public function test_usa_logo_e_icones_reais(): void
    {
        $tpl = (string) file_get_contents( $this->plugin_file( 'Admin/templates/lkngc-admin-sidebar-card.php' ) );

        $this->assertStringContainsString( 'linkNacionalLogo.webp', $tpl, 'Logo do card lateral não é a imagem.' );
        $this->assertStringContainsString( 'whatsapp-icon.svg', $tpl );
        $this->assertStringContainsString( 'telegram-icon.svg', $tpl );
        $this->assertFileExists( $this->plugin_file( 'Admin/images/linkNacionalLogo.webp' ) );
        $this->assertFileExists( $this->plugin_file( 'Admin/images/whatsapp-icon.svg' ) );
        $this->assertFileExists( $this->plugin_file( 'Admin/images/telegram-icon.svg' ) );
        $this->assertFileExists( $this->plugin_file( 'Admin/images/backgroundCardLeft.svg' ) );
    }

    public function test_tem_cards_verdes_de_novidades(): void
    {
        $tpl = (string) file_get_contents( $this->plugin_file( 'Admin/templates/lkngc-admin-sidebar-card.php' ) );
        $css = (string) file_get_contents( $this->plugin_file( 'Admin/css/lkngc-admin-settings.css' ) );

        $this->assertStringContainsString( 'custom-feature-message', $tpl );
        $this->assertStringContainsString( '.custom-feature-message', $css );
        $this->assertStringContainsString( 'ATUALIZADO', $tpl );
        $this->assertStringContainsString( 'NOVO', $tpl );
    }

    public function test_tem_card_promocional_roxo_no_aside(): void
    {
        $tpl = (string) file_get_contents( $this->plugin_file( 'Admin/templates/lkngc-admin-sidebar-card.php' ) );
        $css = (string) file_get_contents( $this->plugin_file( 'Admin/css/lkngc-admin-settings.css' ) );

        $this->assertStringContainsString( 'lkngc-promo-card', $tpl );
        $this->assertStringContainsString( '.lkngc-promo-card', $css );
        $this->assertStringContainsString( 'Turbine o GiveWP', $tpl );
    }

    /**
     * O bloco 'title' nao pode trazer a chave 'title': o Give imprime um
     * <div><h2>..</h2><hr></div> quando ela existe (bug visual duplicado).
     */
    public function test_o_bloco_de_titulo_nao_imprime_heading(): void
    {
        $php = (string) file_get_contents( $this->plugin_file( 'Admin/LkngcCryptocurrencyForGivewpAdmin.php' ) );

        $this->assertDoesNotMatchRegularExpression(
            "/'type'\s*=>\s*'title'[^;]*?(?<!id')'title'\s*=>/s",
            $php,
            'O bloco de tipo title nao deve ter a chave title: o Give desenha um heading vazio.'
        );
        $this->assertStringNotContainsString(
            "Cryptocurrency Settings",
            $php,
            'O heading "Cryptocurrency Settings" precisa sair do PHP.'
        );
    }

    /**
     * Paridade com o Pix: o card escuro usa as imagens decorativas do pacote.
     */
    public function test_o_card_lateral_usa_o_fundo_decorativo_do_pix(): void
    {
        $css = (string) file_get_contents( $this->plugin_file( 'Admin/css/lkngc-admin-settings.css' ) );

        $this->assertStringContainsString( 'backgroundCardRight.svg', $css, 'Fundo decorativo direito ausente no card lateral.' );
        $this->assertStringContainsString( 'backgroundCardLeft.svg', $css, 'Fundo decorativo esquerdo ausente no card lateral.' );
    }

    /**
     * Paridade com o Pix: o logo mantém a largura do arquivo (125px), sem esticar.
     */
    public function test_o_logo_nao_estica_no_card_lateral(): void
    {
        $css = (string) file_get_contents( $this->plugin_file( 'Admin/css/lkngc-admin-settings.css' ) );

        $this->assertMatchesRegularExpression(
            '/\.plugin-logo\s*\{[^}]*max-width\s*:\s*125px/s',
            $css,
            'O logo precisa de max-width: 125px para nao esticar como no Pix.'
        );
    }

    /**
     * Paridade com o Pix: estrelas e icones de contato na mesma linha.
     */
    public function test_estrelas_e_contatos_ficam_na_mesma_linha(): void
    {
        $css = (string) file_get_contents( $this->plugin_file( 'Admin/css/lkngc-admin-settings.css' ) );

        $this->assertMatchesRegularExpression(
            '/\.lkngcSupportLinks\s*\{[^}]*flex-direction\s*:\s*row/s',
            $css,
            'A area de estrelas/contatos precisa ser uma linha, como no Pix.'
        );
        $this->assertMatchesRegularExpression(
            '/\.lkngcSupportLinks\s*\{[^}]*justify-content\s*:\s*space-between/s',
            $css,
            'Estrelas a esquerda e contatos a direita, como no Pix.'
        );
    }

    /**
     * Sem heading no PHP, o CSS/JS que escondia a secao vira codigo morto.
     */
    public function test_nao_sobra_codigo_para_esconder_o_heading(): void
    {
        $js = (string) file_get_contents( $this->plugin_file( 'Admin/js/lkngc-admin-settings.js' ) );
        $css = (string) file_get_contents( $this->plugin_file( 'Admin/css/lkngc-admin-settings.css' ) );

        $this->assertStringNotContainsString( 'lkngc-section-title-hidden', $js, 'JS nao precisa mais esconder o heading.' );
        $this->assertStringNotContainsString( 'lkngc-section-title-hidden', $css, 'CSS nao precisa mais esconder o heading.' );
    }

    /**
     * Layout de duas colunas como no Pix: texto a esquerda, card branco a direita.
     */
    public function test_o_card_tem_duas_colunas_como_o_pix(): void
    {
        $css = (string) file_get_contents( $this->plugin_file( 'Admin/css/lkngc-admin-settings.css' ) );

        $this->assertMatchesRegularExpression(
            '/\.lkngc-settings-block\s*\{[^}]*flex-direction\s*:\s*row/s',
            $css,
            'A linha do card precisa ser flex em linha (duas colunas), como no Pix.'
        );
        $this->assertMatchesRegularExpression(
            '/\.lkngc-settings-block\s*>\s*th\s*\{[^}]*min-width\s*:\s*\d+px/s',
            $css,
            'A coluna lateral (th) precisa de largura fixa, como no Pix.'
        );
        $this->assertMatchesRegularExpression(
            '/\.lkngc-settings-block\s*>\s*td[^{]*\{[^}]*background-color\s*:\s*#fff/s',
            $css,
            'O card (td) precisa ser branco com borda, como no Pix.'
        );
    }

    /**
     * A descricao nativa (com link) vai para a coluna lateral e sai do card,
     * sem duplicar em nenhum tipo de campo.
     */
    public function test_o_js_move_a_descricao_para_a_coluna_lateral(): void
    {
        $js = (string) file_get_contents( $this->plugin_file( 'Admin/js/lkngc-admin-settings.js' ) );

        $this->assertStringContainsString( 'leftDescription', $js, 'JS precisa criar a descricao da coluna lateral.' );
        $this->assertStringContainsString( 'leftDescription.innerHTML', $js, 'Copia com innerHTML para preservar o link.' );
        $this->assertStringContainsString( 'head.appendChild(leftDescription)', $js, 'Descricao precisa ir para o th.' );
        $this->assertStringContainsString( 'description.parentNode.removeChild(description)', $js, 'A descricao sai do card.' );
    }

    /**
     * O card branco repete o titulo e ganha o divisor, como no modelo Pix.
     */
    public function test_o_card_repete_o_titulo_e_tem_divisor(): void
    {
        $js = (string) file_get_contents( $this->plugin_file( 'Admin/js/lkngc-admin-settings.js' ) );
        $css = (string) file_get_contents( $this->plugin_file( 'Admin/css/lkngc-admin-settings.css' ) );

        $this->assertStringContainsString( "cardTitle.className = 'lkngc-card-title'", $js );
        $this->assertStringContainsString( "divider.className = 'title-hr'", $js );
        $this->assertStringContainsString( 'cell.insertBefore(header', $js );
        $this->assertStringContainsString( '.lkngc-card-title', $css );
    }

    /**
     * A descricao lateral precisa manter o <a> (o Pix usa innerHTML).
     */
    public function test_a_descricao_lateral_preserva_o_link(): void
    {
        $js = (string) file_get_contents( $this->plugin_file( 'Admin/js/lkngc-admin-settings.js' ) );
        $css = (string) file_get_contents( $this->plugin_file( 'Admin/css/lkngc-admin-settings.css' ) );

        $this->assertStringContainsString( 'leftDescription.innerHTML', $js, 'A descricao deve ser copiada com innerHTML para manter o link.' );
        $this->assertStringNotContainsString( 'leftDescription.textContent', $js, 'textContent apaga o link da descricao.' );
        $this->assertMatchesRegularExpression(
            '/\.lkngc-left-description\s+a\s*\{[^}]*(text-decoration|color)\s*:/s',
            $css,
            'O link dentro da descricao lateral precisa de estilo proprio.'
        );
    }

    /**
     * Nada de duplicar: a descricao sai do card em todos os tipos (o card ja
     * mostra o subtitulo do campo). O radio tambem precisa do seu subtitulo.
     */
    /**
     * A descricao NATIVA do Give nao pode ser duplicada: ela vai para a coluna
     * lateral e sai do card. A classe lkngc-card-description e outra coisa (a
     * descricao de apoio abaixo do input, vinda de translations.descriptions),
     * entao a assercao olha o elemento nativo, nao o nome da classe.
     */
    public function test_a_descricao_nativa_nao_e_duplicada_no_card(): void
    {
        $js = (string) file_get_contents( $this->plugin_file( 'Admin/js/lkngc-admin-settings.js' ) );

        $this->assertStringContainsString( 'description.parentNode.removeChild(description)', $js, 'A descricao nativa deve sair do card.' );
        $this->assertStringNotContainsString( 'description.cloneNode', $js, 'A descricao nativa nao deve ser clonada para o card.' );
        $this->assertStringContainsString( 'translations.descriptions', $js, 'A descricao do card vem de translations, nao do elemento nativo.' );
    }

    /**
     * A coluna lateral tem largura fixa e teto de linhas para padronizar o espaco.
     */
    public function test_a_coluna_lateral_padroniza_o_espaco(): void
    {
        $css = (string) file_get_contents( $this->plugin_file( 'Admin/css/lkngc-admin-settings.css' ) );

        $this->assertMatchesRegularExpression(
            '/\.lkngc-settings-block\s*>\s*th\s*\{[^}]*width\s*:\s*210px/s',
            $css,
            'A coluna lateral precisa de largura fixa, como no Pix.'
        );
        $this->assertMatchesRegularExpression(
            '/\.lkngc-settings-block\s*>\s*th\s*\{[^}]*min-height\s*:\s*\d+px/s',
            $css,
            'A coluna lateral precisa de altura minima para padronizar o espaco entre os cards.'
        );
        $this->assertStringNotContainsString(
            '-webkit-line-clamp',
            $css,
            'Nada de clamp: ele corta o link da licenca.'
        );
    }
}
