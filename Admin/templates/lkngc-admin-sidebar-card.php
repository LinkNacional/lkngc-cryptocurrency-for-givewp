<?php

if (! defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

/**
 * Card lateral + avisos da tela de configuração do
 * Cryptocurrency Payment for GiveWP.
 *
 * @package    Lkngc_CryptocurrencyForGivewp
 * @subpackage Admin/templates
 */

$lkngc_plugin_url = defined('LKNGC_GIVE_CRYPTOCURRENCY_FOR_GIVEWP_URL')
    ? LKNGC_GIVE_CRYPTOCURRENCY_FOR_GIVEWP_URL
    : plugin_dir_url(dirname(dirname(__FILE__)));

$lkngc_img = $lkngc_plugin_url . 'Admin/images/';

$lkngc_version = 'Crypto v' . LKNGC_GIVE_CRYPTOCURRENCY_FOR_GIVEWP_VERSION;

if (defined('GIVE_CRYPTO_PRO_VERSION')) {
    $lkngc_version .= ' | Crypto Pro v' . GIVE_CRYPTO_PRO_VERSION;
} elseif (defined('GIVE_VERSION')) {
    $lkngc_version .= ' | GiveWP v' . GIVE_VERSION;
}

$lkngc_features = array(
    array(
        'label' => __('ATUALIZADO:', 'lkngc-cryptocurrency-for-givewp'),
        'text' => __('Transaction verification now supports an error margin, tolerating small differences between the expected and the received amount.', 'lkngc-cryptocurrency-for-givewp'),
    ),
    array(
        'label' => __('NOVO:', 'lkngc-cryptocurrency-for-givewp'),
        'text' => __('Automatic confirmation by reading the blockchain, with QR Code and wallet copy on the donation screen.', 'lkngc-cryptocurrency-for-givewp'),
    ),
    array(
        'label' => __('NOVO:', 'lkngc-cryptocurrency-for-givewp'),
        'text' => __('Exchange rate updated on the fly, so the donor always pays the right amount in Bitcoin or Ethereum.', 'lkngc-cryptocurrency-for-givewp'),
    ),
);
?>
<div class="lkn-card-container">
    <div id="lkngcSideCard">
        <div id="lkngcDivLogo">
            <img src="<?php echo esc_url($lkngc_img . 'linkNacionalLogo.webp'); ?>" alt="Link Nacional" class="plugin-logo">
            <p class="version-text"><?php echo esc_html($lkngc_version); ?></p>
        </div>
        <div id="lkngcDivContent">
            <div id="lkngcDivLinks">
                <div class="link-column">
                    <a target="_blank" rel="noopener noreferrer" href="https://www.linknacional.com.br/wordpress/givewp/criptomoedas/?utm=plugin">
                        <b class="bullet">•</b> <?php esc_html_e('Documentação', 'lkngc-cryptocurrency-for-givewp'); ?>
                    </a>
                    <a target="_blank" rel="noopener noreferrer" href="https://www.linknacional.com.br/wordpress/">
                        <b class="bullet">•</b> <?php esc_html_e('Hosting', 'lkngc-cryptocurrency-for-givewp'); ?>
                    </a>
                </div>
                <div class="link-column">
                    <a target="_blank" rel="noopener noreferrer" href="https://www.linknacional.com.br/wordpress/plugins/">
                        <b class="bullet">•</b> <?php esc_html_e('WP Plugin', 'lkngc-cryptocurrency-for-givewp'); ?>
                    </a>
                    <a target="_blank" rel="noopener noreferrer" href="https://www.linknacional.com.br/wordpress/suporte/">
                        <b class="bullet">•</b> <?php esc_html_e('Suporte WP', 'lkngc-cryptocurrency-for-givewp'); ?>
                    </a>
                </div>
            </div>
            <div class="lkngcSupportLinks">
                <div id="lkngcStarsDiv">
                    <a target="_blank" rel="noopener noreferrer" href="https://wordpress.org/plugins/lkngc-cryptocurrency-for-givewp/#reviews" class="stars-link">
                        <p class="rate-text"><?php esc_html_e('Avaliar o plugin', 'lkngc-cryptocurrency-for-givewp'); ?></p>
                        <div class="lkngcStarRating">
                            <span class="dashicons dashicons-star-filled"></span>
                            <span class="dashicons dashicons-star-filled"></span>
                            <span class="dashicons dashicons-star-filled"></span>
                            <span class="dashicons dashicons-star-filled"></span>
                            <span class="dashicons dashicons-star-filled"></span>
                        </div>
                    </a>
                </div>
                <div class="lkngcContactLinks">
                    <a href="https://www.linknacional.com.br/assets/whatsapp-grupo-wordpress" target="_blank" rel="noopener noreferrer" class="contact-link">
                        <img src="<?php echo esc_url($lkngc_img . 'whatsapp-icon.svg'); ?>" alt="WhatsApp" class="contact-icon">
                    </a>
                    <a href="https://t.me/wpprobr" target="_blank" rel="noopener noreferrer" class="contact-link">
                        <img src="<?php echo esc_url($lkngc_img . 'telegram-icon.svg'); ?>" alt="Telegram" class="contact-icon">
                    </a>
                </div>
            </div>
        </div>
    </div>

    <?php foreach ($lkngc_features as $lkngc_feature) : ?>
        <div class="custom-feature-message">
            <span class="feature-icon">&#10004;</span>
            <div class="feature-text-container">
                <span class="feature-text-line">
                    <strong><?php echo esc_html($lkngc_feature['label']); ?></strong>
                    <?php echo esc_html($lkngc_feature['text']); ?>
                </span>
            </div>
        </div>
    <?php endforeach; ?>

    <div class="lkngc-promo-card">
        <div class="lkngc-promo-decor"></div>
        <div class="lkngc-promo-content">
            <h3 class="lkngc-promo-title"><?php esc_html_e('Turbine o GiveWP com Plugins', 'lkngc-cryptocurrency-for-givewp'); ?></h3>
            <hr class="lkngc-promo-divider">
            <p class="lkngc-promo-description">
                <?php esc_html_e('Leve suas doações para o próximo nível com soluções completas. Aceite PagSeguro, Mercado Pago, Criptomoedas e PIX. Ofereça suporte a multimoedas e muito mais, tudo integrado diretamente ao seu WordPress!', 'lkngc-cryptocurrency-for-givewp'); ?>
            </p>
            <div class="lkngc-promo-buttons">
                <a class="lkngc-promo-button install" href="https://www.linknacional.com.br/wordpress/" target="_blank" rel="noopener noreferrer"><?php esc_html_e('Suporte', 'lkngc-cryptocurrency-for-givewp'); ?></a>
                <a class="lkngc-promo-button learn-more" href="https://www.linknacional.com.br/wordpress/givewp/" target="_blank" rel="noopener noreferrer"><?php esc_html_e('Saiba mais', 'lkngc-cryptocurrency-for-givewp'); ?></a>
            </div>
        </div>
    </div>
</div>
