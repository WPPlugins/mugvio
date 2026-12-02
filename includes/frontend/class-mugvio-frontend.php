<?php

/**
 * Product page integration: assets, editor placement and shortcode.
 *
 * @package Mugvio
 */
defined( 'ABSPATH' ) || exit;
/**
 * Puts the "Design your mug" editor on Mugvio-enabled product pages.
 */
final class Mugvio_Frontend {
    /**
     * Script handle of the product page entry module.
     */
    const HANDLE = 'mugvio-product';

    /**
     * Editor modules that contain translatable strings (relative to assets/js/).
     */
    const I18N_MODULES = array(
        'mugvio-product.js',
        'editor/editor.js',
        'editor/templates.js',
        'editor/canvas-tools.js'
    );

    /**
     * Whether the editor container was printed on this request.
     *
     * @var bool
     */
    private static $rendered = false;

    /**
     * Product whose editor is shown.
     *
     * @var WC_Product|null
     */
    private static $product = null;

    /**
     * Registers hooks.
     */
    public static function init() {
        add_action( 'template_redirect', array(__CLASS__, 'prepare') );
        add_action( 'wp_enqueue_scripts', array(__CLASS__, 'enqueue') );
        add_filter(
            'script_loader_tag',
            array(__CLASS__, 'module_tag'),
            10,
            2
        );
        add_shortcode( 'mugvio_designer', array(__CLASS__, 'shortcode') );
        $position = Mugvio_Settings::get( 'editor_position' );
        if ( 'gallery' === $position ) {
            add_action( 'woocommerce_before_single_product_summary', array(__CLASS__, 'replace_gallery'), 1 );
            add_filter(
                'render_block_woocommerce/product-image-gallery',
                array(__CLASS__, 'block_gallery'),
                10,
                1
            );
            add_filter(
                'render_block_woocommerce/product-gallery',
                array(__CLASS__, 'block_gallery'),
                10,
                1
            );
        } elseif ( 'before_add_to_cart' === $position ) {
            add_action( 'woocommerce_before_add_to_cart_form', array(__CLASS__, 'print_editor'), 5 );
        } elseif ( 'shortcode_only' !== $position ) {
            add_action( 'woocommerce_after_single_product_summary', array(__CLASS__, 'print_editor'), 1 );
        }
        // Block themes: fall back to the Add to Cart form block when the classic hook did not run.
        if ( 'shortcode_only' !== $position ) {
            add_filter(
                'render_block_woocommerce/add-to-cart-form',
                array(__CLASS__, 'block_fallback'),
                10,
                1
            );
            add_filter(
                'render_block_woocommerce/add-to-cart-with-options',
                array(__CLASS__, 'block_fallback'),
                10,
                1
            );
        }
        add_action( 'woocommerce_before_add_to_cart_button', array(__CLASS__, 'hidden_fields') );
        add_filter( 'body_class', array(__CLASS__, 'body_class') );
    }

    /**
     * Product of the current page when it has the designer enabled.
     *
     * @return WC_Product|null
     */
    private static function current_product() {
        if ( null !== self::$product ) {
            return self::$product;
        }
        if ( function_exists( 'is_product' ) && is_product() ) {
            $product = wc_get_product( get_queried_object_id() );
            if ( $product && Mugvio_Product::is_enabled( $product ) ) {
                self::$product = $product;
            }
        }
        return self::$product;
    }

    /**
     * Starts the guest session before output (nonces of guests depend on it).
     */
    public static function prepare() {
        if ( self::current_product() ) {
            Mugvio_Ajax::ensure_session();
        }
    }

    /**
     * Enqueues assets only on product pages that use Mugvio (or pages with the shortcode).
     */
    public static function enqueue() {
        $product = self::current_product();
        if ( !$product ) {
            $post = get_post();
            if ( !$post || !has_shortcode( $post->post_content, 'mugvio_designer' ) ) {
                return;
            }
            $product = self::shortcode_product( array() );
            if ( !$product ) {
                return;
            }
            self::$product = $product;
        }
        wp_enqueue_style(
            'mugvio-editor',
            MUGVIO_URL . 'assets/css/mugvio-editor.css',
            array(),
            MUGVIO_VERSION
        );
        wp_register_script(
            self::HANDLE,
            MUGVIO_URL . 'assets/js/mugvio-product.js',
            array('wp-i18n'),
            MUGVIO_VERSION,
            array(
                'in_footer' => true,
            )
        );
        wp_add_inline_script( self::HANDLE, self::translations_script(), 'before' );
        wp_add_inline_script( self::HANDLE, 'window.mugvioProduct = ' . wp_json_encode( self::config( $product ), JSON_HEX_TAG | JSON_HEX_AMP ) . ';', 'before' );
        wp_enqueue_script( self::HANDLE );
    }

    /**
     * Loads JS translations of every editor module (ES modules import each other, so
     * wp_set_script_translations() alone would only cover the entry file).
     *
     * @return string Inline JavaScript.
     */
    private static function translations_script() {
        $script = '';
        /**
         * Filters the JS modules (relative to assets/js/) whose translations are loaded.
         *
         * @param string[] $modules Module paths.
         */
        $modules = apply_filters( 'mugvio_i18n_modules', self::I18N_MODULES );
        foreach ( $modules as $i => $module ) {
            $handle = 'mugvio-i18n-' . $i;
            wp_register_script(
                $handle,
                MUGVIO_URL . 'assets/js/' . $module,
                array(),
                MUGVIO_VERSION,
                true
            );
            $path = '';
            $json = load_script_textdomain( $handle, 'mugvio', $path );
            $data = ( $json ? json_decode( $json, true ) : null );
            if ( is_array( $data ) ) {
                // Re-encoded with JSON_HEX_TAG so no translation can close the inline script.
                $script .= '( function( d ) { if ( d && d.locale_data ) { wp.i18n.setLocaleData( d.locale_data.messages || d.locale_data.mugvio, "mugvio" ); } } )( ' . wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP ) . ' );' . "\n";
            }
        }
        return $script;
    }

    /**
     * Configuration passed to the editor.
     *
     * @param WC_Product $product Product.
     * @return array<string, mixed>
     */
    private static function config( $product ) {
        $config = Mugvio_Product::config( $product );
        $fonts = Mugvio_Design::fonts();
        if ( $config['fonts'] ) {
            $fonts = array_values( array_filter( $fonts, static function ( $font ) use($config) {
                return in_array( $font['id'], $config['fonts'], true );
            } ) );
        }
        $print = array();
        foreach ( $config['print_sizes'] as $size => $dims ) {
            $print[$size] = array(
                'printWidthIn'  => $dims['w'],
                'printHeightIn' => $dims['h'],
            );
        }
        $data = array(
            'ajaxUrl'      => admin_url( 'admin-ajax.php' ),
            'nonce'        => wp_create_nonce( Mugvio_Ajax::NONCE ),
            'productId'    => $product->get_id(),
            'editor'       => array(
                'title'        => __( 'Design your mug', 'mugvio' ),
                'assetsUrl'    => MUGVIO_URL . 'assets/',
                'fonts'        => $fonts,
                'clipart'      => Mugvio_Clipart::catalog(),
                'sizes'        => $config['sizes'],
                'defaultSize'  => $config['default_size'],
                'printSize'    => $print,
                'templateId'   => $config['template'],
                'maxChars'     => $config['max_chars'],
                'maxUploadMb'  => max( 1, (int) Mugvio_Settings::get( 'max_upload_mb' ) ),
                'requirePhoto' => $config['require_photo'],
                'requireText'  => $config['require_text'],
                'storageKey'   => 'mugvio_design_' . $product->get_id(),
                'textColors'   => $config['text_colors'],
                'customColor'  => $config['custom_color'],
                'mugStyles'    => $config['mug_styles'],
                'mugColors'    => $config['mug_colors'],
            ),
            'variationMap' => self::variation_map( $product, $config ),
            'extensions'   => array(),
        );
        /**
         * Filters the product page editor configuration.
         * Extensions can add ES module URLs to `extensions`; each module's default export receives the editor.
         *
         * @param array<string, mixed> $data    Configuration.
         * @param WC_Product           $product Product.
         */
        return apply_filters( 'mugvio_editor_config', $data, $product );
    }

    /**
     * Variation attribute ↔ mug size / style map for the front end.
     *
     * @param WC_Product           $product Product.
     * @param array<string, mixed> $config  Mugvio config.
     * @return array<string, mixed>
     */
    private static function variation_map( $product, $config ) {
        if ( !$product->is_type( 'variable' ) ) {
            return array();
        }
        $map = array();
        if ( $config['var_size_attr'] && $config['var_size_map'] ) {
            $map['size'] = array(
                'attribute' => 'attribute_' . $config['var_size_attr'],
                'values'    => $config['var_size_map'],
            );
        }
        if ( $config['var_mug_attr'] && $config['var_mug_map'] ) {
            $map['mug'] = array(
                'attribute' => 'attribute_' . $config['var_mug_attr'],
                'values'    => $config['var_mug_map'],
            );
        }
        return $map;
    }

    /**
     * Adds type="module" to the editor script tag.
     *
     * @param string $tag    Script tag.
     * @param string $handle Handle.
     * @return string
     */
    public static function module_tag( $tag, $handle ) {
        if ( self::HANDLE === $handle && false === strpos( $tag, 'type="module"' ) ) {
            // Only the tag with a src attribute; inline before/after tags have none.
            // phpcs:disable WordPress.WP.EnqueuedResources.NonEnqueuedScript -- Rewrites the tag of a script enqueued with wp_enqueue_script().
            $tag = preg_replace(
                '/<script\\b([^>]*)\\ssrc=/',
                '<script type="module"$1 src=',
                $tag,
                1
            );
            // phpcs:enable WordPress.WP.EnqueuedResources.NonEnqueuedScript
        }
        return $tag;
    }

    /**
     * Editor container markup.
     *
     * @return string
     */
    public static function editor_html() {
        $settings = Mugvio_Settings::all();
        $theme = ( in_array( $settings['panel_theme'], array('light', 'dark', 'auto'), true ) ? $settings['panel_theme'] : 'light' );
        $corners = ( in_array( $settings['corner_radius'], array('sharp', 'rounded', 'pill'), true ) ? $settings['corner_radius'] : 'rounded' );
        $accent = sanitize_hex_color( $settings['accent_color'] );
        return sprintf(
            '<div id="mugvio-designer" class="mugvio mugvio-designer" data-theme="%1$s" data-corners="%2$s"%3$s><div class="mv-skeleton" aria-hidden="true"></div><noscript><p>%4$s</p></noscript></div>',
            esc_attr( $theme ),
            esc_attr( $corners ),
            ( $accent ? ' style="' . esc_attr( '--mugvio-accent:' . $accent ) . '"' : '' ),
            esc_html__( 'Please enable JavaScript to design your mug.', 'mugvio' )
        );
    }

    /**
     * Prints the editor once (classic hooks).
     */
    public static function print_editor() {
        if ( self::$rendered || !self::current_product() ) {
            return;
        }
        self::$rendered = true;
        // phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in editor_html().
        echo self::editor_html();
        // phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
    }

    /**
     * Classic themes: show the editor where the product images would be.
     */
    public static function replace_gallery() {
        if ( !self::current_product() ) {
            return;
        }
        remove_action( 'woocommerce_before_single_product_summary', 'woocommerce_show_product_images', 20 );
        add_action( 'woocommerce_before_single_product_summary', array(__CLASS__, 'print_gallery_editor'), 20 );
    }

    /**
     * Prints the editor inside a gallery-sized wrapper (classic themes).
     */
    public static function print_gallery_editor() {
        if ( self::$rendered ) {
            return;
        }
        self::$rendered = true;
        // phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in editor_html().
        echo '<div class="images mugvio-gallery">' . self::editor_html() . '</div>';
        // phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
    }

    /**
     * Block themes: replace the product image gallery block with the editor.
     *
     * @param string $content Block HTML.
     * @return string
     */
    public static function block_gallery( $content ) {
        if ( self::$rendered || !self::current_product() ) {
            return $content;
        }
        self::$rendered = true;
        return '<div class="mugvio-gallery">' . self::editor_html() . '</div>';
    }

    /**
     * Block themes: prepend the editor to the Add to Cart form block if no hook printed it.
     *
     * @param string $content Block HTML.
     * @return string
     */
    public static function block_fallback( $content ) {
        if ( self::$rendered || !self::current_product() ) {
            return $content;
        }
        self::$rendered = true;
        return self::editor_html() . $content;
    }

    /**
     * Shortcode [mugvio_designer product_id="123"].
     *
     * @param array<string, string>|string $atts Attributes.
     * @return string
     */
    public static function shortcode( $atts ) {
        if ( self::$rendered || !self::shortcode_product( ( is_array( $atts ) ? $atts : array() ) ) ) {
            return '';
        }
        self::$rendered = true;
        return self::editor_html();
    }

    /**
     * Product used by the shortcode.
     *
     * @param array<string, string> $atts Attributes.
     * @return WC_Product|null
     */
    private static function shortcode_product( $atts ) {
        $atts = shortcode_atts( array(
            'product_id' => 0,
        ), $atts, 'mugvio_designer' );
        $id = absint( $atts['product_id'] );
        if ( $id ) {
            $found = wc_get_product( $id );
        } else {
            $found = self::current_product();
            if ( !$found && isset( $GLOBALS['product'] ) ) {
                $found = $GLOBALS['product'];
            }
        }
        return ( $found instanceof WC_Product && Mugvio_Product::is_enabled( $found ) ? $found : null );
    }

    /**
     * Hidden field filled by the editor before add to cart.
     */
    public static function hidden_fields() {
        if ( self::current_product() ) {
            echo '<input type="hidden" name="mugvio_token" value="" />';
        }
    }

    /**
     * Body class for theme-specific tweaks.
     *
     * @param string[] $classes Classes.
     * @return string[]
     */
    public static function body_class( $classes ) {
        if ( self::current_product() ) {
            $classes[] = 'mugvio-product';
        }
        return $classes;
    }

}
