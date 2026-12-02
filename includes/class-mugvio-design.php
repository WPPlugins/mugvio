<?php
/**
 * Design document validation and human-readable summaries.
 *
 * Designs arrive from the browser as JSON. Everything is whitelisted and clamped here before
 * it is stored with a cart item or order, so the admin side can safely re-render it.
 *
 * @package Mugvio
 */

defined( 'ABSPATH' ) || exit;

/**
 * Sanitizes designs and builds summaries.
 */
final class Mugvio_Design {

	/**
	 * Maximum number of layers.
	 */
	const MAX_LAYERS = 30;

	/**
	 * Photo masks.
	 */
	const MASKS = array( 'none', 'rounded', 'circle', 'heart' );

	/**
	 * Bundled font catalog.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function fonts() {
		static $fonts = null;
		if ( null === $fonts ) {
			$data = wp_json_file_decode( MUGVIO_DIR . 'assets/fonts/fonts.json', array( 'associative' => true ) );
			/**
			 * Filters the font catalog (extensions can add fonts).
			 *
			 * @param array<int, array<string, mixed>> $fonts Fonts.
			 */
			$fonts = apply_filters( 'mugvio_fonts', is_array( $data ) ? $data : array() );
		}
		return $fonts;
	}

	/**
	 * Font id → display name.
	 *
	 * @return array<string, string>
	 */
	public static function font_names() {
		$names = array();
		foreach ( self::fonts() as $font ) {
			$names[ $font['id'] ] = $font['name'];
		}
		return $names;
	}

	/**
	 * Validates a design.
	 *
	 * @param mixed                $raw        Decoded JSON.
	 * @param array<string, mixed> $config     Product config.
	 * @param string[]             $own_photos Photo ids uploaded in this session.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function sanitize( $raw, $config, $own_photos ) {
		if ( ! is_array( $raw ) || empty( $raw['layers'] ) || ! is_array( $raw['layers'] ) ) {
			return new WP_Error( 'mugvio_design', __( 'Your design could not be read. Please try again.', 'mugvio' ) );
		}

		$size = isset( $raw['size'] ) ? sanitize_key( $raw['size'] ) : '';
		if ( ! in_array( $size, $config['sizes'], true ) ) {
			$size = $config['default_size'];
		}
		list( $width, $height ) = Mugvio_Product::print_pixels( $config, $size );

		$mug    = isset( $raw['mug'] ) && is_array( $raw['mug'] ) ? $raw['mug'] : array();
		$design = array(
			'v'        => 1,
			'size'     => $size,
			'mug'      => array(
				'body'   => self::color( isset( $mug['body'] ) ? $mug['body'] : '', '#F6F6F4' ),
				'inside' => self::color( isset( $mug['inside'] ) ? $mug['inside'] : '', '#F6F6F4' ),
				'handle' => self::color( isset( $mug['handle'] ) ? $mug['handle'] : '', '#F6F6F4' ),
			),
			'template' => isset( $raw['template'] ) ? sanitize_key( $raw['template'] ) : '',
			'layers'   => array(),
		);

		$fonts = array_keys( self::font_names() );
		foreach ( array_slice( $raw['layers'], 0, self::MAX_LAYERS ) as $layer ) {
			if ( ! is_array( $layer ) || empty( $layer['type'] ) ) {
				continue;
			}
			$clean = array(
				'id'       => substr( sanitize_key( isset( $layer['id'] ) ? $layer['id'] : '' ), 0, 40 ),
				'type'     => '',
				'x'        => self::num( $layer, 'x', -$width, $width * 2, $width / 4 ),
				'y'        => self::num( $layer, 'y', -$height, $height * 2, $height / 2 ),
				'rotation' => self::num( $layer, 'rotation', -360, 360, 0 ),
				'opacity'  => self::num( $layer, 'opacity', 0, 1, 1 ),
				'hidden'   => ! empty( $layer['hidden'] ),
			);

			switch ( $layer['type'] ) {
				case 'text':
					$text          = isset( $layer['text'] ) ? sanitize_textarea_field( (string) $layer['text'] ) : '';
					$font          = isset( $layer['font'] ) ? sanitize_key( $layer['font'] ) : '';
					$clean        += array(
						'type'    => 'text',
						'text'    => mb_substr( $text, 0, $config['max_chars'] ),
						'font'    => in_array( $font, $fonts, true ) ? $font : 'montserrat',
						'size'    => self::num( $layer, 'size', 10, $height * 1.5, 120 ),
						'color'   => self::color( isset( $layer['color'] ) ? $layer['color'] : '', '#1F2937' ),
						'align'   => isset( $layer['align'] ) && in_array( $layer['align'], array( 'left', 'center', 'right' ), true ) ? $layer['align'] : 'center',
						'bold'    => ! empty( $layer['bold'] ),
						'italic'  => ! empty( $layer['italic'] ),
						'spacing' => self::num( $layer, 'spacing', -200, 1000, 0 ),
						'curve'   => self::num( $layer, 'curve', -100, 100, 0 ),
					);
					$clean['type'] = 'text';
					break;

				case 'image':
					$file        = isset( $layer['file'] ) ? (string) $layer['file'] : '';
					$placeholder = ! empty( $layer['placeholder'] );
					if ( ! $placeholder && ( ! Mugvio_Storage::is_id( $file ) || ! in_array( $file, $own_photos, true ) ) ) {
						return new WP_Error( 'mugvio_photo', __( 'One of your photos is missing. Please add it again.', 'mugvio' ) );
					}
					$crop          = isset( $layer['crop'] ) && is_array( $layer['crop'] ) ? $layer['crop'] : array();
					$clean        += array(
						'file'          => $placeholder ? '' : $file,
						'placeholder'   => $placeholder,
						'naturalWidth'  => max( 1, absint( isset( $layer['naturalWidth'] ) ? $layer['naturalWidth'] : 1 ) ),
						'naturalHeight' => max( 1, absint( isset( $layer['naturalHeight'] ) ? $layer['naturalHeight'] : 1 ) ),
						'w'             => self::num( $layer, 'w', 10, $width * 2, 600 ),
						'h'             => self::num( $layer, 'h', 10, $height * 3, 600 ),
						'crop'          => array(
							'x' => self::num( $crop, 'x', 0, 1, 0 ),
							'y' => self::num( $crop, 'y', 0, 1, 0 ),
							'w' => self::num( $crop, 'w', 0.01, 1, 1 ),
							'h' => self::num( $crop, 'h', 0.01, 1, 1 ),
						),
						'mask'          => isset( $layer['mask'] ) && in_array( $layer['mask'], self::MASKS, true ) ? $layer['mask'] : 'none',
						'flipX'         => ! empty( $layer['flipX'] ),
					);
					$clean['type'] = 'image';
					break;

				case 'clipart':
					$path = Mugvio_Clipart::path_from_url( isset( $layer['src'] ) ? (string) $layer['src'] : '' );
					if ( ! $path ) {
						continue 2;
					}
					$clean        += array(
						'clipart' => $path,
						'color'   => self::color( isset( $layer['color'] ) ? $layer['color'] : '', '#E11D48' ),
						'w'       => self::num( $layer, 'w', 10, $width * 2, 300 ),
						'h'       => self::num( $layer, 'h', 10, $height * 3, 300 ),
						'flipX'   => ! empty( $layer['flipX'] ),
					);
					$clean['type'] = 'clipart';
					break;

				default:
					continue 2;
			}
			$design['layers'][] = $clean;
		}

		if ( ! $design['layers'] ) {
			return new WP_Error( 'mugvio_empty', __( 'Your mug is still empty. Add some text or a photo first.', 'mugvio' ) );
		}
		return $design;
	}

	/**
	 * Adds browser-usable `src` URLs to image and clipart layers.
	 *
	 * @param array<string, mixed> $design Sanitized design.
	 * @return array<string, mixed>
	 */
	public static function with_urls( $design ) {
		foreach ( $design['layers'] as &$layer ) {
			if ( 'image' === $layer['type'] ) {
				$layer['src'] = $layer['placeholder'] ? MUGVIO_URL . 'assets/mugs/photo-placeholder.svg' : Mugvio_Storage::photo_url( $layer['file'] );
			} elseif ( 'clipart' === $layer['type'] ) {
				$layer['src'] = Mugvio_Clipart::url_from_path( $layer['clipart'] );
			}
		}
		unset( $layer );
		return $design;
	}

	/**
	 * Photo ids used by a design.
	 *
	 * @param array<string, mixed> $design Sanitized design.
	 * @return string[]
	 */
	public static function photo_ids( $design ) {
		$ids = array();
		foreach ( $design['layers'] as $layer ) {
			if ( 'image' === $layer['type'] && ! empty( $layer['file'] ) ) {
				$ids[] = $layer['file'];
			}
		}
		return $ids;
	}

	/**
	 * Readable summary rows, e.g. "Text: Best Mom Ever (Pacifico)".
	 *
	 * @param array<string, mixed> $design Sanitized design.
	 * @return array<int, array{key: string, value: string}>
	 */
	public static function summary( $design ) {
		$rows   = array();
		$names  = self::font_names();
		$size   = '15oz' === $design['size'] ? __( '15 oz', 'mugvio' ) : __( '11 oz', 'mugvio' );
		$rows[] = array(
			'key'   => __( 'Mug', 'mugvio' ),
			/* translators: 1: mug size (e.g. 11 oz), 2: mug style (e.g. White). */
			'value' => sprintf( __( '%1$s · %2$s', 'mugvio' ), $size, self::mug_style_label( $design['mug'] ) ),
		);

		$photos  = 0;
		$clipart = 0;
		foreach ( $design['layers'] as $layer ) {
			if ( ! empty( $layer['hidden'] ) ) {
				continue;
			}
			if ( 'text' === $layer['type'] && '' !== trim( $layer['text'] ) ) {
				$font   = isset( $names[ $layer['font'] ] ) ? $names[ $layer['font'] ] : $layer['font'];
				$rows[] = array(
					'key'   => __( 'Text', 'mugvio' ),
					/* translators: 1: text written by the customer, 2: font name. */
					'value' => sprintf( __( '%1$s (%2$s)', 'mugvio' ), preg_replace( '/\s+/', ' ', $layer['text'] ), $font ),
				);
			} elseif ( 'image' === $layer['type'] && empty( $layer['placeholder'] ) ) {
				++$photos;
			} elseif ( 'clipart' === $layer['type'] ) {
				++$clipart;
			}
		}
		if ( $photos ) {
			$rows[] = array(
				'key'   => __( 'Photos', 'mugvio' ),
				'value' => (string) $photos,
			);
		}
		if ( $clipart ) {
			$rows[] = array(
				'key'   => __( 'Clipart', 'mugvio' ),
				'value' => (string) $clipart,
			);
		}
		return $rows;
	}

	/**
	 * Mug style label from its colors.
	 *
	 * @param array<string, string> $mug Colors.
	 * @return string
	 */
	public static function mug_style_label( $mug ) {
		if ( '#1C1C1F' === strtoupper( $mug['body'] ) ) {
			return __( 'Black', 'mugvio' );
		}
		if ( $mug['handle'] !== $mug['body'] ) {
			return __( 'Color inside & handle', 'mugvio' );
		}
		if ( $mug['inside'] !== $mug['body'] ) {
			return __( 'Color inside', 'mugvio' );
		}
		return __( 'White', 'mugvio' );
	}


	/**
	 * Clamped number from an array.
	 *
	 * @param array<string, mixed> $src     Source.
	 * @param string               $key     Key.
	 * @param float                $min     Minimum.
	 * @param float                $max     Maximum.
	 * @param float                $fallback Fallback.
	 * @return float
	 */
	private static function num( $src, $key, $min, $max, $fallback ) {
		if ( ! isset( $src[ $key ] ) || ! is_numeric( $src[ $key ] ) ) {
			return (float) $fallback;
		}
		return round( min( $max, max( $min, (float) $src[ $key ] ) ), 3 );
	}

	/**
	 * Hex color or fallback.
	 *
	 * @param string $value    Candidate.
	 * @param string $fallback Fallback.
	 * @return string
	 */
	private static function color( $value, $fallback ) {
		$hex = sanitize_hex_color( is_string( $value ) ? $value : '' );
		return $hex ? strtoupper( $hex ) : $fallback;
	}
}
