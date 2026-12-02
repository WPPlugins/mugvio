<?php
/**
 * Clipart library: bundled starter set + images uploaded by the store owner.
 *
 * Store owners can add PNG files and (administrators only) SVG files. SVGs are rebuilt from
 * a strict whitelist of elements and attributes, so scripts, event handlers, external
 * references and embedded HTML are removed. Shoppers can never upload SVG.
 *
 * @package Mugvio
 */

defined( 'ABSPATH' ) || exit;

/**
 * Clipart catalog and custom uploads.
 */
final class Mugvio_Clipart {

	/**
	 * Option holding custom clipart entries.
	 */
	const OPTION = 'mugvio_clipart';

	/**
	 * Largest custom PNG side in pixels.
	 */
	const PNG_MAX = 1600;

	/**
	 * Translated names of bundled categories and items.
	 *
	 * @return array<string, string>
	 */
	public static function names() {
		return array(
			'love'        => __( 'Love', 'mugvio' ),
			'celebration' => __( 'Celebration', 'mugvio' ),
			'coffee'      => __( 'Coffee', 'mugvio' ),
			'nature'      => __( 'Nature', 'mugvio' ),
			'custom'      => __( 'My clipart', 'mugvio' ),
			'heart'       => __( 'Heart', 'mugvio' ),
			'hearts'      => __( 'Hearts', 'mugvio' ),
			'sparkle'     => __( 'Sparkle', 'mugvio' ),
			'star'        => __( 'Star', 'mugvio' ),
			'cake'        => __( 'Cake', 'mugvio' ),
			'balloon'     => __( 'Balloon', 'mugvio' ),
			'crown'       => __( 'Crown', 'mugvio' ),
			'cup'         => __( 'Coffee cup', 'mugvio' ),
			'bean'        => __( 'Coffee bean', 'mugvio' ),
			'flower'      => __( 'Flower', 'mugvio' ),
			'sun'         => __( 'Sun', 'mugvio' ),
			'paw'         => __( 'Paw', 'mugvio' ),
		);
	}

	/**
	 * Bundled catalog (assets/clipart/clipart.json).
	 *
	 * @return array{categories: array<int, array<string, string>>, items: array<int, array<string, mixed>>}
	 */
	public static function bundled() {
		$data = wp_json_file_decode( MUGVIO_DIR . 'assets/clipart/clipart.json', array( 'associative' => true ) );
		if ( ! is_array( $data ) || empty( $data['items'] ) ) {
			return array(
				'categories' => array(),
				'items'      => array(),
			);
		}
		$names = self::names();
		foreach ( array( 'categories', 'items' ) as $group ) {
			foreach ( $data[ $group ] as &$entry ) {
				if ( isset( $names[ $entry['id'] ] ) ) {
					$entry['name'] = $names[ $entry['id'] ];
				}
			}
			unset( $entry );
		}
		return $data;
	}

	/**
	 * Custom clipart entries.
	 *
	 * @return array<int, array{id: string, name: string, category: string, ext: string}>
	 */
	public static function custom() {
		$list = get_option( self::OPTION, array() );
		return is_array( $list ) ? array_values( $list ) : array();
	}

	/**
	 * Public URL of a custom clipart file.
	 *
	 * @param array<string, string> $item Entry.
	 * @return string
	 */
	public static function custom_url( $item ) {
		return Mugvio_Storage::base_url() . 'clipart/' . $item['id'] . '.' . $item['ext'];
	}

	/**
	 * Full catalog for the editor (bundled + custom, with absolute URLs for custom items).
	 *
	 * @return array<string, array<int, array<string, mixed>>>
	 */
	public static function catalog() {
		$data   = self::bundled();
		$custom = self::custom();
		if ( $custom ) {
			$names = self::names();
			$cats  = wp_list_pluck( $data['categories'], 'id' );
			foreach ( $custom as $item ) {
				$category = in_array( $item['category'], $cats, true ) ? $item['category'] : 'custom';
				if ( 'custom' === $category && ! in_array( 'custom', $cats, true ) ) {
					$data['categories'][] = array(
						'id'   => 'custom',
						'name' => $names['custom'],
					);
					$cats[]               = 'custom';
				}
				$data['items'][] = array(
					'id'       => $item['id'],
					'name'     => $item['name'],
					'category' => $category,
					'url'      => self::custom_url( $item ),
				);
			}
		}
		return $data;
	}

	/**
	 * Validates a clipart URL from a design and returns its stored path
	 * ("love/heart.svg" for bundled, "custom/<id>.png" for uploads).
	 *
	 * @param string $src URL.
	 * @return string Empty when invalid.
	 */
	public static function path_from_url( $src ) {
		$bundled = MUGVIO_URL . 'assets/clipart/';
		if ( 0 === strpos( $src, $bundled ) ) {
			$path = substr( $src, strlen( $bundled ) );
			return ( preg_match( '#^[a-z0-9-]+/[a-z0-9-]+\.svg$#', $path ) && file_exists( MUGVIO_DIR . 'assets/clipart/' . $path ) ) ? $path : '';
		}
		foreach ( self::custom() as $item ) {
			if ( self::custom_url( $item ) === $src ) {
				return 'custom/' . $item['id'] . '.' . $item['ext'];
			}
		}
		return '';
	}

	/**
	 * URL of a stored clipart path.
	 *
	 * @param string $path Path from path_from_url().
	 * @return string
	 */
	public static function url_from_path( $path ) {
		if ( 0 === strpos( $path, 'custom/' ) ) {
			return Mugvio_Storage::base_url() . 'clipart/' . substr( $path, 7 );
		}
		return MUGVIO_URL . 'assets/clipart/' . $path;
	}

	/**
	 * Stores an uploaded clipart file.
	 *
	 * @param string $tmp      Uploaded temp file.
	 * @param string $name     Original file name.
	 * @param string $title    Display name.
	 * @param string $category Category id.
	 * @return array<string, string>|WP_Error
	 */
	public static function add( $tmp, $name, $title, $category ) {
		$check = wp_check_filetype(
			$name,
			array(
				'png' => 'image/png',
				'svg' => 'image/svg+xml',
			)
		);
		$id    = Mugvio_Storage::new_id();
		$dir   = Mugvio_Storage::dir( 'clipart' );

		if ( 'svg' === $check['ext'] ) {
			if ( ! current_user_can( 'manage_options' ) ) {
				return new WP_Error( 'mugvio_svg', __( 'Only administrators can add SVG files.', 'mugvio' ) );
			}
			if ( filesize( $tmp ) > 300 * KB_IN_BYTES ) {
				return new WP_Error( 'mugvio_svg', __( 'SVG files must be smaller than 300 KB.', 'mugvio' ) );
			}
			// phpcs:disable WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reads a local uploaded temp file.
			$clean = self::sanitize_svg( (string) file_get_contents( $tmp ) );
			// phpcs:enable WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			if ( ! $clean ) {
				return new WP_Error( 'mugvio_svg', __( 'This SVG file could not be used. Please export it again as a simple SVG.', 'mugvio' ) );
			}
			// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Writes the sanitized SVG.
			file_put_contents( $dir . $id . '.svg', $clean );
			// phpcs:enable WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			$ext = 'svg';
		} elseif ( 'png' === $check['ext'] ) {
			$info = wp_getimagesize( $tmp );
			if ( ! $info || 'image/png' !== $info['mime'] ) {
				return new WP_Error( 'mugvio_png', __( 'Please choose a PNG or SVG file.', 'mugvio' ) );
			}
			$editor = wp_get_image_editor( $tmp );
			if ( is_wp_error( $editor ) ) {
				return $editor;
			}
			if ( max( $info[0], $info[1] ) > self::PNG_MAX ) {
				$editor->resize( self::PNG_MAX, self::PNG_MAX, false );
			}
			$saved = $editor->save( $dir . $id . '.png', 'image/png' );
			if ( is_wp_error( $saved ) ) {
				return $saved;
			}
			$ext = 'png';
		} else {
			return new WP_Error( 'mugvio_type', __( 'Please choose a PNG or SVG file.', 'mugvio' ) );
		}

		$item   = array(
			'id'       => $id,
			'name'     => $title ? $title : __( 'Clipart', 'mugvio' ),
			'category' => sanitize_key( $category ),
			'ext'      => $ext,
		);
		$list   = self::custom();
		$list[] = $item;
		update_option( self::OPTION, $list, false );
		return $item;
	}

	/**
	 * Removes a custom clipart.
	 *
	 * @param string $id Item id.
	 */
	public static function delete( $id ) {
		$list = self::custom();
		foreach ( $list as $i => $item ) {
			if ( $item['id'] === $id ) {
				wp_delete_file( Mugvio_Storage::dir( 'clipart' ) . $item['id'] . '.' . $item['ext'] );
				unset( $list[ $i ] );
			}
		}
		update_option( self::OPTION, array_values( $list ), false );
	}

	/**
	 * Rebuilds an SVG from whitelisted elements and attributes.
	 *
	 * @param string $svg Raw SVG markup.
	 * @return string|false Clean SVG or false.
	 */
	public static function sanitize_svg( $svg ) {
		// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHP DOM API property names.
		if ( '' === trim( $svg ) || preg_match( '/<!(DOCTYPE|ENTITY)/i', $svg ) || ! class_exists( 'DOMDocument' ) ) {
			return false;
		}
		$elements   = array( 'svg', 'g', 'path', 'circle', 'ellipse', 'rect', 'line', 'polyline', 'polygon', 'defs', 'lineargradient', 'radialgradient', 'stop', 'clippath', 'mask', 'title', 'desc', 'use' );
		$attributes = array( 'viewbox', 'width', 'height', 'x', 'y', 'x1', 'y1', 'x2', 'y2', 'cx', 'cy', 'r', 'rx', 'ry', 'fx', 'fy', 'd', 'points', 'transform', 'fill', 'fill-opacity', 'fill-rule', 'clip-rule', 'stroke', 'stroke-width', 'stroke-linecap', 'stroke-linejoin', 'stroke-miterlimit', 'stroke-dasharray', 'stroke-dashoffset', 'stroke-opacity', 'opacity', 'id', 'offset', 'stop-color', 'stop-opacity', 'gradientunits', 'gradienttransform', 'spreadmethod', 'clip-path', 'mask', 'clippathunits', 'maskunits', 'preserveaspectratio', 'href', 'xlink:href', 'xmlns', 'xmlns:xlink', 'version' );

		$doc      = new DOMDocument();
		$previous = libxml_use_internal_errors( true );
		$loaded   = $doc->loadXML( $svg, LIBXML_NONET | LIBXML_NOBLANKS );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );
		if ( ! $loaded || ! $doc->documentElement || 'svg' !== strtolower( $doc->documentElement->localName ) ) {
			return false;
		}

		// Same attribute rules for the root <svg> and every child element.
		$clean = static function ( DOMElement $element ) use ( $attributes ) {
			foreach ( iterator_to_array( $element->attributes ) as $attr ) {
				$name  = strtolower( $attr->nodeName );
				$value = trim( $attr->nodeValue );
				$bad   = ! in_array( $name, $attributes, true )
					|| preg_match( '/(javascript|data|vbscript)\s*:/i', $value )
					|| ( preg_match( '/url\s*\(/i', $value ) && ! preg_match( '/^url\(\s*#[\w-]+\s*\)$/i', $value ) )
					|| ( in_array( $name, array( 'href', 'xlink:href' ), true ) && 0 !== strpos( $value, '#' ) )
					|| ( in_array( $name, array( 'xmlns', 'xmlns:xlink' ), true ) && ! in_array( $value, array( 'http://www.w3.org/2000/svg', 'http://www.w3.org/1999/xlink' ), true ) );
				if ( $bad ) {
					$element->removeAttributeNode( $attr );
				}
			}
		};

		$walk = static function ( DOMNode $node ) use ( &$walk, $elements, $clean ) {
			foreach ( iterator_to_array( $node->childNodes ) as $child ) {
				if ( XML_ELEMENT_NODE !== $child->nodeType ) {
					if ( XML_TEXT_NODE !== $child->nodeType || ! in_array( strtolower( $node->localName ), array( 'title', 'desc' ), true ) ) {
						$node->removeChild( $child );
					}
					continue;
				}
				if ( ! in_array( strtolower( $child->localName ), $elements, true ) ) {
					$node->removeChild( $child );
					continue;
				}
				$clean( $child );
				$walk( $child );
			}
		};

		$root = $doc->documentElement;
		$clean( $root );
		$walk( $root );
		if ( ! $root->hasAttribute( 'viewBox' ) && $root->hasAttribute( 'width' ) && $root->hasAttribute( 'height' ) ) {
			$root->setAttribute( 'viewBox', '0 0 ' . (float) $root->getAttribute( 'width' ) . ' ' . (float) $root->getAttribute( 'height' ) );
		}
		$out = $doc->saveXML( $root );
		// phpcs:enable
		if ( ! $out ) {
			return false;
		}
		// Namespace declarations are not DOM attributes: replace whatever was declared with the two standard ones.
		$out = preg_replace( '/\sxmlns(:[\w.-]+)?\s*=\s*("[^"]*"|\'[^\']*\')/i', '', $out );
		return (string) preg_replace( '/^<svg\b/i', '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink"', $out, 1 );
	}
}
