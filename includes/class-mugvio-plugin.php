<?php

/**
 * Main plugin controller.
 *
 * @package Mugvio
 */
defined( 'ABSPATH' ) || exit;
require_once MUGVIO_DIR . 'includes/class-mugvio-settings.php';
require_once MUGVIO_DIR . 'includes/class-mugvio-storage.php';
require_once MUGVIO_DIR . 'includes/class-mugvio-product.php';
require_once MUGVIO_DIR . 'includes/class-mugvio-design.php';
require_once MUGVIO_DIR . 'includes/class-mugvio-clipart.php';
/**
 * Boots every Mugvio component once WooCommerce is available.
 */
final class Mugvio_Plugin {
    /**
     * WP-Cron hook that removes abandoned designs and uploads.
     */
    const CLEANUP_HOOK = 'mugvio_cleanup_abandoned';

    /**
     * Singleton instance.
     *
     * @var Mugvio_Plugin|null
     */
    private static $instance = null;

    /**
     * Returns the singleton instance (hooked to `plugins_loaded`).
     *
     * @return Mugvio_Plugin
     */
    public static function instance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Constructor.
     */
    private function __construct() {
        if ( !self::is_woocommerce_ready() ) {
            add_action( 'admin_notices', array($this, 'woocommerce_missing_notice') );
            return;
        }
        require_once MUGVIO_DIR . 'includes/frontend/class-mugvio-ajax.php';
        require_once MUGVIO_DIR . 'includes/class-mugvio-cart.php';
        require_once MUGVIO_DIR . 'includes/class-mugvio-orders.php';
        require_once MUGVIO_DIR . 'includes/class-mugvio-privacy.php';
        Mugvio_Ajax::init();
        Mugvio_Cart::init();
        Mugvio_Orders::init();
        Mugvio_Privacy::init();
        if ( is_admin() ) {
            require_once MUGVIO_DIR . 'includes/admin/class-mugvio-admin.php';
            require_once MUGVIO_DIR . 'includes/admin/class-mugvio-product-tab.php';
            new Mugvio_Admin();
            Mugvio_Product_Tab::init();
        } else {
            require_once MUGVIO_DIR . 'includes/frontend/class-mugvio-frontend.php';
            Mugvio_Frontend::init();
        }
    }

    /**
     * Whether a supported WooCommerce version is active.
     *
     * @return bool
     */
    public static function is_woocommerce_ready() {
        return defined( 'WC_VERSION' ) && version_compare( WC_VERSION, MUGVIO_MIN_WC, '>=' );
    }

    /**
     * Shows a notice on the Plugins screen only, when WooCommerce is missing or too old.
     */
    public function woocommerce_missing_notice() {
        $screen = ( function_exists( 'get_current_screen' ) ? get_current_screen() : null );
        if ( !$screen || 'plugins' !== $screen->id || !current_user_can( 'activate_plugins' ) ) {
            return;
        }
        printf( '<div class="notice notice-warning"><p>%s</p></div>', esc_html( sprintf( 
            /* translators: %s: minimum WooCommerce version. */
            __( 'Mugvio needs WooCommerce %s or newer to be installed and active.', 'mugvio' ),
            MUGVIO_MIN_WC
         ) ) );
    }

    /**
     * Activation: default settings, protected upload folder and cleanup schedule.
     */
    public static function activate() {
        Mugvio_Settings::install_defaults();
        Mugvio_Storage::ensure_upload_dir();
        if ( !wp_next_scheduled( self::CLEANUP_HOOK ) ) {
            wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CLEANUP_HOOK );
        }
    }

    /**
     * Deactivation: remove scheduled events. Data is kept until uninstall.
     */
    public static function deactivate() {
        wp_clear_scheduled_hook( self::CLEANUP_HOOK );
    }

}
