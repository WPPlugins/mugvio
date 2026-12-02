<?php
/**
 * Cart, checkout (classic + blocks) and order line items.
 *
 * @package Mugvio
 */

defined( 'ABSPATH' ) || exit;

/**
 * Attaches designs to cart items and orders.
 */
final class Mugvio_Cart {

	/**
	 * Order item meta keys.
	 */
	const ITEM_DESIGN  = '_mugvio_design';
	const ITEM_TOKEN   = '_mugvio_token';
	const ITEM_PREVIEW = '_mugvio_preview';
	const ITEM_PRINT   = '_mugvio_print';

	/**
	 * Registers hooks.
	 */
	public static function init() {
		add_filter( 'woocommerce_add_to_cart_validation', array( __CLASS__, 'validate' ), 10, 3 );
		add_filter( 'woocommerce_add_cart_item_data', array( __CLASS__, 'add_item_data' ), 10, 2 );
		add_filter( 'woocommerce_get_item_data', array( __CLASS__, 'item_data' ), 10, 2 );
		add_filter( 'woocommerce_cart_item_thumbnail', array( __CLASS__, 'thumbnail' ), 10, 2 );
		add_filter( 'woocommerce_store_api_cart_item_images', array( __CLASS__, 'store_api_images' ), 10, 2 );
		add_action( 'woocommerce_checkout_create_order_line_item', array( __CLASS__, 'order_item' ), 10, 3 );
	}

	/**
	 * Token posted with the add-to-cart form.
	 *
	 * @return string
	 */
	private static function posted_token() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce add-to-cart form; the token itself is checked against the visitor's session.
		return isset( $_POST['mugvio_token'] ) ? sanitize_key( wp_unslash( $_POST['mugvio_token'] ) ) : '';
	}

	/**
	 * Saved design for a token from the visitor's session.
	 *
	 * @param string $token Token.
	 * @return array<string, mixed>|null
	 */
	private static function session_design( $token ) {
		if ( ! Mugvio_Storage::is_id( $token ) ) {
			return null;
		}
		$designs = Mugvio_Ajax::session_get( Mugvio_Ajax::SESSION_DESIGNS );
		return isset( $designs[ $token ] ) ? $designs[ $token ] : null;
	}

	/**
	 * Blocks adding a personalized mug without a design.
	 *
	 * @param bool $passed     Current result.
	 * @param int  $product_id Product id.
	 * @param int  $quantity   Quantity.
	 * @return bool
	 */
	public static function validate( $passed, $product_id, $quantity ) {
		unset( $quantity );
		if ( ! $passed || ! Mugvio_Product::is_enabled( $product_id ) ) {
			return $passed;
		}
		if ( ! self::session_design( self::posted_token() ) ) {
			wc_add_notice( __( 'Please design your mug before adding it to the cart.', 'mugvio' ), 'error' );
			return false;
		}
		return $passed;
	}

	/**
	 * Stores the design with the cart item (each design becomes its own cart line).
	 *
	 * @param array<string, mixed> $data       Cart item data.
	 * @param int                  $product_id Product id.
	 * @return array<string, mixed>
	 */
	public static function add_item_data( $data, $product_id ) {
		if ( ! Mugvio_Product::is_enabled( $product_id ) ) {
			return $data;
		}
		$token = self::posted_token();
		$saved = self::session_design( $token );
		if ( $saved ) {
			$data['mugvio'] = array(
				'token'  => $token,
				'design' => $saved['design'],
				'print'  => isset( $saved['print'] ) && Mugvio_Storage::is_id( $saved['print'] ) ? $saved['print'] : '',
			);
		}
		return $data;
	}

	/**
	 * Readable design summary under the cart / checkout item (classic and Store API).
	 *
	 * @param array<int, array<string, string>> $rows Existing rows.
	 * @param array<string, mixed>              $item Cart item.
	 * @return array<int, array<string, string>>
	 */
	public static function item_data( $rows, $item ) {
		if ( empty( $item['mugvio']['design'] ) ) {
			return $rows;
		}
		foreach ( Mugvio_Design::summary( $item['mugvio']['design'] ) as $row ) {
			$rows[] = array(
				'key'   => $row['key'],
				'value' => $row['value'],
			);
		}
		return $rows;
	}

	/**
	 * Design thumbnail in the classic cart / mini cart.
	 *
	 * @param string               $html Thumbnail HTML.
	 * @param array<string, mixed> $item Cart item.
	 * @return string
	 */
	public static function thumbnail( $html, $item ) {
		if ( empty( $item['mugvio']['token'] ) ) {
			return $html;
		}
		return sprintf(
			'<img src="%1$s" alt="%2$s" width="300" height="300" class="mugvio-cart-thumb attachment-woocommerce_thumbnail" loading="lazy" decoding="async" />',
			esc_url( Mugvio_Storage::preview_url( $item['mugvio']['token'] ) ),
			esc_attr__( 'Your personalized mug', 'mugvio' )
		);
	}

	/**
	 * Design thumbnail in the block cart / checkout (Store API).
	 *
	 * @param array<int, object>   $images Images.
	 * @param array<string, mixed> $item   Cart item.
	 * @return array<int, object>
	 */
	public static function store_api_images( $images, $item ) {
		if ( empty( $item['mugvio']['token'] ) ) {
			return $images;
		}
		$url = Mugvio_Storage::preview_url( $item['mugvio']['token'] );
		return array(
			(object) array(
				'id'        => 0,
				'src'       => $url,
				'thumbnail' => $url,
				'srcset'    => '',
				'sizes'     => '',
				'name'      => __( 'Your personalized mug', 'mugvio' ),
				'alt'       => __( 'Your personalized mug', 'mugvio' ),
			),
		);
	}

	/**
	 * Copies the design to the order line item (classic and block checkout).
	 *
	 * @param WC_Order_Item_Product $order_item Line item.
	 * @param string                $key        Cart item key.
	 * @param array<string, mixed>  $values     Cart item.
	 */
	public static function order_item( $order_item, $key, $values ) {
		unset( $key );
		if ( empty( $values['mugvio']['design'] ) ) {
			return;
		}
		$design  = $values['mugvio']['design'];
		$token   = $values['mugvio']['token'];
		$print   = isset( $values['mugvio']['print'] ) && Mugvio_Storage::is_id( $values['mugvio']['print'] ) ? $values['mugvio']['print'] : Mugvio_Storage::new_id();
		$preview = Mugvio_Orders::adopt_files( $token, $design, $print );
		$order_item->add_meta_data( self::ITEM_DESIGN, wp_json_encode( $design ), true );
		$order_item->add_meta_data( self::ITEM_TOKEN, $token, true );
		$order_item->add_meta_data( self::ITEM_PRINT, $print, true );
		$order_item->add_meta_data( self::ITEM_PREVIEW, $preview, true );
		foreach ( Mugvio_Design::summary( $design ) as $row ) {
			$order_item->add_meta_data( $row['key'], $row['value'] );
		}
	}
}
