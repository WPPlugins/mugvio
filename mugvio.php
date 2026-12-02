<?php

/**
 * Plugin Name:          Mugvio – Mug Personalizer for WooCommerce
 * Plugin URI:           https://berkayyavuz.com/mugvio
 * Description:          Let customers design personalized mugs with live preview, photos and text. Print-ready files for every order.
 * Version:              1.0.2
 * Requires at least:    6.4
 * Requires PHP:         7.4
 * Requires Plugins:     woocommerce
 * Author:               Berkay Yavuz
 * Author URI:           https://berkayyavuz.com
 * License:              GPLv2 or later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          mugvio
 * Domain Path:          /languages
 * WC requires at least: 8.0
 * WC tested up to:      11.3
 *
 * @package Mugvio
 */
defined( 'ABSPATH' ) || exit;
if ( function_exists( 'mugvio_fs' ) ) {
    // Another copy (Free or Pro) is already active: let Freemius switch between them.
    mugvio_fs()->set_basename( false, __FILE__ );
} else {
    define( 'MUGVIO_VERSION', '1.0.2' );
    define( 'MUGVIO_FILE', __FILE__ );
    define( 'MUGVIO_DIR', plugin_dir_path( __FILE__ ) );
    define( 'MUGVIO_URL', plugin_dir_url( __FILE__ ) );
    define( 'MUGVIO_BASENAME', plugin_basename( __FILE__ ) );
    define( 'MUGVIO_MIN_WC', '8.0' );
    /**
     * Freemius SDK bootstrap.
     *
     * Product ID and Public Key are placeholders until the Freemius product is created.
     * The Secret Key must NEVER be placed in this code base.
     *
     * Freemius' deployment processor turns this single source into two builds:
     * - Free (WordPress.org): `is_premium` becomes false and every `__premium_only` file/block is stripped.
     * - Pro: full code, updates served by Freemius.
     *
     * @return Freemius
     */
    function mugvio_fs() {
        global $mugvio_fs;
        if ( !isset( $mugvio_fs ) ) {
            require_once MUGVIO_DIR . 'vendor/freemius/start.php';
            $mugvio_fs = fs_dynamic_init( array(
                'id'               => '46347',
                'slug'             => 'mugvio',
                'premium_slug'     => 'mugvio-pro',
                'type'             => 'plugin',
                'public_key'       => 'pk_43f00d7bcf81980180870172bf757',
                'is_premium'       => false,
                'premium_suffix'   => 'Pro',
                'has_addons'       => false,
                'has_paid_plans'   => true,
                'is_org_compliant' => true,
                'trial'            => array(
                    'days'               => 7,
                    'is_require_payment' => false,
                ),
                'menu'             => array(
                    'slug'        => 'mugvio',
                    'first-path'  => 'admin.php?page=mugvio',
                    'contact'     => false,
                    'pricing'     => false,
                    'support'     => false,
                    'affiliation' => false,
                    'addons'      => false,
                ),
                'is_live'          => true,
            ) );
        }
        return $mugvio_fs;
    }

    mugvio_fs();
    /**
     * Freemius notices (trial offers, license messages) appear only on Mugvio screens and the
     * Plugins screen — never across the rest of the dashboard.
     *
     * @param bool $show Whether Freemius wants to show the notice.
     * @return bool
     */
    function mugvio_fs_notice_scope(  $show  ) {
        if ( !$show || !function_exists( 'get_current_screen' ) ) {
            return $show;
        }
        $screen = get_current_screen();
        return $screen && ('plugins' === $screen->id || false !== strpos( (string) $screen->id, 'mugvio' ));
    }

    mugvio_fs()->add_filter( 'show_admin_notice', 'mugvio_fs_notice_scope' );
    // Data removal on delete runs through Freemius (it registers the uninstall hook), so there is no uninstall.php.
    require_once MUGVIO_DIR . 'includes/class-mugvio-uninstaller.php';
    mugvio_fs()->add_action( 'after_uninstall', array('Mugvio_Uninstaller', 'run') );
    // phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Prefixed hook name.
    do_action( 'mugvio_fs_loaded' );
    // phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound
    require_once MUGVIO_DIR . 'includes/class-mugvio-plugin.php';
    /**
     * Declare compatibility with WooCommerce HPOS and Cart/Checkout Blocks.
     */
    add_action( 'before_woocommerce_init', static function () {
        if ( class_exists( '\\Automattic\\WooCommerce\\Utilities\\FeaturesUtil' ) ) {
            \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', MUGVIO_FILE, true );
            \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', MUGVIO_FILE, true );
        }
    } );
    register_activation_hook( __FILE__, array('Mugvio_Plugin', 'activate') );
    register_deactivation_hook( __FILE__, array('Mugvio_Plugin', 'deactivate') );
    add_action( 'plugins_loaded', array('Mugvio_Plugin', 'instance'), 20 );
}