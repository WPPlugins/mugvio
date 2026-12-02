<?php
/**
 * Per-product Mugvio configuration.
 *
 * @package Mugvio
 */

defined( 'ABSPATH' ) || exit;

/**
 * Reads and writes the Mugvio settings stored on a product.
 */
final class Mugvio_Product {

	/**
	 * Meta key: "yes" when the designer is enabled.
	 */
	const META_ENABLED = '_mugvio_enabled';

	/**
	 * Meta key: configuration array.
	 */
	const META_CONFIG = '_mugvio_config';

	/**
	 * Supported mug sizes with their default print wrap in inches.
	 *
	 * @return array<string, array{w: float, h: float}>
	 */
	public static function sizes() {
		return array(
			'11oz' => array(
				'w' => 8.5,
				'h' => 3.5,
			),
			'15oz' => array(
				'w' => 8.5,
				'h' => 4.0,
			),
		);
	}

	/**
	 * Free template ids.
	 *
	 * @return string[]
	 */
	public static function template_ids() {
		return array( 'name', 'photo', 'birthday', 'mothers-day', 'love', 'coffee' );
	}

	/**
	 * Mug styles.
	 *
	 * @return string[]
	 */
	public static function mug_styles() {
		return array( 'white', 'black', 'inside', 'handle' );
	}

	/**
	 * Default text color palette.
	 *
	 * @return string[]
	 */
	public static function default_text_colors() {
		return array( '#1F2937', '#FFFFFF', '#E11D48', '#DB2777', '#F59E0B', '#16A34A', '#2563EB', '#7C3AED', '#7C5A43', '#0F766E' );
	}

	/**
	 * Default accent colors for colored mug insides / handles.
	 *
	 * @return string[]
	 */
	public static function default_mug_colors() {
		return array( '#E11D48', '#F472B6', '#F59E0B', '#16A34A', '#2563EB', '#7DD3FC', '#7C3AED', '#1C1C1F' );
	}

	/**
	 * Default configuration.
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults() {
		return array(
			'sizes'         => array( '11oz', '15oz' ),
			'default_size'  => '11oz',
			'print_sizes'   => self::sizes(),
			'template'      => 'name',
			'require_photo' => false,
			'require_text'  => false,
			'max_chars'     => 40,
			'fonts'         => array(),
			'text_colors'   => self::default_text_colors(),
			'custom_color'  => true,
			'mug_styles'    => self::mug_styles(),
			'mug_colors'    => self::default_mug_colors(),
			'var_size_attr' => '',
			'var_size_map'  => array(),
			'var_mug_attr'  => '',
			'var_mug_map'   => array(),
		);
	}

	/**
	 * Resolves the product that holds the Mugvio settings (variations use their parent).
	 *
	 * @param WC_Product|int|null $product Product or id.
	 * @return WC_Product|null
	 */
	public static function resolve( $product ) {
		if ( ! $product instanceof WC_Product ) {
			$product = $product ? wc_get_product( $product ) : null;
		}
		if ( $product && $product->is_type( 'variation' ) ) {
			$product = wc_get_product( $product->get_parent_id() );
		}
		return $product ? $product : null;
	}

	/**
	 * Whether the mug designer is enabled for a product.
	 *
	 * @param WC_Product|int|null $product Product or id.
	 * @return bool
	 */
	public static function is_enabled( $product ) {
		$product = self::resolve( $product );
		return $product && 'yes' === $product->get_meta( self::META_ENABLED );
	}

	/**
	 * Configuration merged with defaults and validated.
	 *
	 * @param WC_Product|int|null $product Product or id.
	 * @return array<string, mixed>
	 */
	public static function config( $product ) {
		$product = self::resolve( $product );
		$saved   = $product ? $product->get_meta( self::META_CONFIG ) : array();
		return self::sanitize_config( is_array( $saved ) ? $saved : array() );
	}

	/**
	 * Validates a configuration array.
	 *
	 * @param array<string, mixed> $raw Raw values.
	 * @return array<string, mixed>
	 */
	public static function sanitize_config( $raw ) {
		$defaults = self::defaults();
		$all      = array_keys( self::sizes() );
		$config   = wp_parse_args( $raw, $defaults );

		$sizes = array_values( array_intersect( (array) $config['sizes'], $all ) );
		if ( ! $sizes ) {
			$sizes = array( '11oz' );
		}
		$config['sizes'] = $sizes;
		if ( ! in_array( $config['default_size'], $sizes, true ) ) {
			$config['default_size'] = $sizes[0];
		}

		$print = array();
		foreach ( self::sizes() as $size => $dims ) {
			$given          = isset( $config['print_sizes'][ $size ] ) ? (array) $config['print_sizes'][ $size ] : array();
			$print[ $size ] = array(
				'w' => isset( $given['w'] ) ? min( 12.0, max( 4.0, (float) $given['w'] ) ) : $dims['w'],
				'h' => isset( $given['h'] ) ? min( 6.0, max( 1.5, (float) $given['h'] ) ) : $dims['h'],
			);
		}
		$config['print_sizes'] = $print;

		if ( ! in_array( $config['template'], self::template_ids(), true ) ) {
			$config['template'] = $defaults['template'];
		}
		$config['require_photo'] = ! empty( $config['require_photo'] );
		$config['require_text']  = ! empty( $config['require_text'] );
		$config['max_chars']     = min( 200, max( 1, absint( $config['max_chars'] ) ) );
		$config['fonts']         = array_values( array_filter( array_map( 'sanitize_key', (array) $config['fonts'] ) ) );
		$config['text_colors']   = self::colors( $config['text_colors'], self::default_text_colors() );
		$config['custom_color']  = ! empty( $config['custom_color'] );
		$config['mug_colors']    = self::colors( $config['mug_colors'], self::default_mug_colors() );
		$styles                  = array_values( array_intersect( (array) $config['mug_styles'], self::mug_styles() ) );
		$config['mug_styles']    = $styles ? $styles : array( 'white' );

		$config['var_size_attr'] = sanitize_title( (string) $config['var_size_attr'] );
		$size_map                = array();
		foreach ( (array) $config['var_size_map'] as $value => $size ) {
			if ( in_array( $size, $all, true ) ) {
				$size_map[ sanitize_text_field( (string) $value ) ] = $size;
			}
		}
		$config['var_size_map'] = $size_map;

		$config['var_mug_attr'] = sanitize_title( (string) $config['var_mug_attr'] );
		$mug_map                = array();
		foreach ( (array) $config['var_mug_map'] as $value => $entry ) {
			$entry = (array) $entry;
			if ( isset( $entry['style'] ) && in_array( $entry['style'], self::mug_styles(), true ) ) {
				$color = isset( $entry['color'] ) ? sanitize_hex_color( $entry['color'] ) : '';
				$mug_map[ sanitize_text_field( (string) $value ) ] = array(
					'style' => $entry['style'],
					'color' => $color ? strtoupper( $color ) : '',
				);
			}
		}
		$config['var_mug_map'] = $mug_map;

		return $config;
	}

	/**
	 * Cleans a color list (array or comma separated string).
	 *
	 * @param mixed    $value    Raw list.
	 * @param string[] $fallback Used when nothing valid remains.
	 * @return string[]
	 */
	private static function colors( $value, $fallback ) {
		$list = is_array( $value ) ? $value : preg_split( '/[\s,]+/', (string) $value );
		$out  = array();
		foreach ( $list as $color ) {
			$hex = sanitize_hex_color( trim( (string) $color ) );
			if ( $hex && 7 === strlen( $hex ) ) {
				$out[] = strtoupper( $hex );
			}
		}
		$out = array_slice( array_values( array_unique( $out ) ), 0, 24 );
		return $out ? $out : $fallback;
	}

	/**
	 * Print size in pixels at 300 DPI for a mug size of a product.
	 *
	 * @param array<string, mixed> $config Product config.
	 * @param string               $size   Mug size.
	 * @return array{0: int, 1: int}
	 */
	public static function print_pixels( $config, $size ) {
		$dims = isset( $config['print_sizes'][ $size ] ) ? $config['print_sizes'][ $size ] : self::sizes()['11oz'];
		return array( (int) round( $dims['w'] * 300 ), (int) round( $dims['h'] * 300 ) );
	}
}
