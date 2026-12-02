<?php
/**
 * Privacy tools (personal data exporter / eraser, privacy policy text) and the daily cleanup
 * of designs that never became an order.
 *
 * @package Mugvio
 */

defined( 'ABSPATH' ) || exit;

/**
 * Privacy and retention.
 */
final class Mugvio_Privacy {

	/**
	 * Orders handled per exporter / eraser page.
	 */
	const PER_PAGE = 10;

	/**
	 * Files removed per cleanup run.
	 */
	const CLEANUP_LIMIT = 1000;

	/**
	 * Registers hooks.
	 */
	public static function init() {
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'register_eraser' ) );
		add_action( 'admin_init', array( __CLASS__, 'policy_content' ) );
		add_action( 'admin_init', array( __CLASS__, 'ensure_schedule' ) );
		add_action( Mugvio_Plugin::CLEANUP_HOOK, array( __CLASS__, 'cleanup' ) );
	}

	/**
	 * Adds the exporter.
	 *
	 * @param array<string, array<string, mixed>> $exporters Exporters.
	 * @return array<string, array<string, mixed>>
	 */
	public static function register_exporter( $exporters ) {
		$exporters['mugvio'] = array(
			'exporter_friendly_name' => __( 'Mugvio personalized mug designs', 'mugvio' ),
			'callback'               => array( __CLASS__, 'export' ),
		);
		return $exporters;
	}

	/**
	 * Adds the eraser.
	 *
	 * @param array<string, array<string, mixed>> $erasers Erasers.
	 * @return array<string, array<string, mixed>>
	 */
	public static function register_eraser( $erasers ) {
		$erasers['mugvio'] = array(
			'eraser_friendly_name' => __( 'Mugvio personalized mug designs', 'mugvio' ),
			'callback'             => array( __CLASS__, 'erase' ),
		);
		return $erasers;
	}

	/**
	 * Orders of a customer email (billing email or account email).
	 *
	 * @param string $email Email.
	 * @param int    $page  Page.
	 * @return WC_Order[]
	 */
	private static function orders( $email, $page ) {
		$args = array(
			'limit'    => self::PER_PAGE,
			'page'     => max( 1, (int) $page ),
			'customer' => array( $email ),
			'type'     => 'shop_order',
			'orderby'  => 'ID',
			'order'    => 'ASC',
		);
		$user = get_user_by( 'email', $email );
		if ( $user ) {
			$args['customer'][] = $user->ID;
		}
		$orders = wc_get_orders( $args );
		return is_array( $orders ) ? $orders : array();
	}

	/**
	 * Exports the designs of a customer's orders.
	 *
	 * @param string $email Email.
	 * @param int    $page  Page.
	 * @return array{data: array<int, array<string, mixed>>, done: bool}
	 */
	public static function export( $email, $page = 1 ) {
		$orders = self::orders( $email, $page );
		$data   = array();
		foreach ( $orders as $order ) {
			foreach ( $order->get_items() as $item_id => $item ) {
				$design = Mugvio_Orders::item_design( $item );
				if ( ! $design ) {
					continue;
				}
				$rows = array(
					array(
						'name'  => __( 'Order', 'mugvio' ),
						'value' => $order->get_order_number(),
					),
				);
				foreach ( Mugvio_Design::summary( $design ) as $row ) {
					$rows[] = array(
						'name'  => $row['key'],
						'value' => $row['value'],
					);
				}
				$preview = (string) $item->get_meta( Mugvio_Cart::ITEM_PREVIEW );
				if ( $preview ) {
					$rows[] = array(
						'name'  => __( 'Design preview', 'mugvio' ),
						'value' => $preview,
					);
				}
				$data[] = array(
					'group_id'    => 'mugvio-designs',
					'group_label' => __( 'Personalized mug designs', 'mugvio' ),
					'item_id'     => 'mugvio-design-' . $item_id,
					'data'        => $rows,
				);
			}
		}
		return array(
			'data' => $data,
			'done' => count( $orders ) < self::PER_PAGE,
		);
	}

	/**
	 * Removes design files and texts from a customer's orders (when WooCommerce is set to remove
	 * order data on erasure requests).
	 *
	 * @param string $email Email.
	 * @param int    $page  Page.
	 * @return array{items_removed: bool, items_retained: bool, messages: string[], done: bool}
	 */
	public static function erase( $email, $page = 1 ) {
		$orders   = self::orders( $email, $page );
		$remove   = 'yes' === get_option( 'woocommerce_erasure_request_removes_order_data', 'no' );
		$response = array(
			'items_removed'  => false,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => count( $orders ) < self::PER_PAGE,
		);

		foreach ( $orders as $order ) {
			foreach ( $order->get_items() as $item ) {
				$design = Mugvio_Orders::item_design( $item );
				if ( ! $design ) {
					continue;
				}
				if ( ! $remove ) {
					$response['items_retained'] = true;
					continue;
				}
				self::erase_item( $item, $design );
				$response['items_removed'] = true;
			}
		}
		if ( $response['items_retained'] ) {
			$response['messages'][] = __( 'Personalized mug designs were kept because WooCommerce is set to keep order data on erasure requests.', 'mugvio' );
		}
		return $response;
	}

	/**
	 * Deletes the files and texts of one personalized line item.
	 *
	 * @param WC_Order_Item_Product $item   Item.
	 * @param array<string, mixed>  $design Design.
	 */
	private static function erase_item( $item, $design ) {
		$token = (string) $item->get_meta( Mugvio_Cart::ITEM_TOKEN );
		foreach ( Mugvio_Design::photo_ids( $design ) as $id ) {
			wp_delete_file( (string) Mugvio_Storage::find( array( 'ordered', 'photos' ), $id ) );
		}
		wp_delete_file( (string) Mugvio_Storage::find_print( (string) $item->get_meta( Mugvio_Cart::ITEM_PRINT ) ) );
		if ( Mugvio_Storage::is_id( $token ) ) {
			wp_delete_file( Mugvio_Storage::dir( 'ordered-previews' ) . $token . '.jpg' );
			wp_delete_file( Mugvio_Storage::dir( 'previews' ) . $token . '.jpg' );
		}
		foreach ( Mugvio_Design::summary( $design ) as $row ) {
			$item->delete_meta_data( $row['key'] );
		}
		$item->delete_meta_data( Mugvio_Cart::ITEM_DESIGN );
		$item->delete_meta_data( Mugvio_Cart::ITEM_PREVIEW );
		$item->add_meta_data( __( 'Personalization', 'mugvio' ), __( 'Removed on request', 'mugvio' ), true );
		$item->save();
	}

	/**
	 * Suggested privacy policy text.
	 */
	public static function policy_content() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$text  = '<p>' . esc_html__( 'When you design a personalized mug, the photos you upload and the texts you write are stored on this website so we can show you a preview and print your mug. Photos are checked and re-saved, and location data (EXIF/GPS) is removed in your browser before upload.', 'mugvio' ) . '</p>';
		$text .= '<p>' . esc_html__( 'Designs that are not ordered are deleted automatically after a limited time. Designs in an order are kept with the order for as long as order records are kept. These files are not shared with third parties by the personalization tool.', 'mugvio' ) . '</p>';
		wp_add_privacy_policy_content( 'Mugvio – Mug Personalizer for WooCommerce', wp_kses_post( $text ) );
	}

	/**
	 * Re-creates the cleanup schedule if it went missing (e.g. after a migration).
	 */
	public static function ensure_schedule() {
		if ( ! wp_next_scheduled( Mugvio_Plugin::CLEANUP_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', Mugvio_Plugin::CLEANUP_HOOK );
		}
	}

	/**
	 * Deletes photos, print files and previews that never became part of an order.
	 *
	 * @return int Number of deleted files.
	 */
	public static function cleanup() {
		$days    = max( 1, (int) Mugvio_Settings::get( 'retention_days' ) );
		$cutoff  = time() - $days * DAY_IN_SECONDS;
		$deleted = 0;
		foreach ( Mugvio_Storage::TEMPORARY as $folder ) {
			$files = glob( Mugvio_Storage::base_dir() . $folder . '/*.*' );
			foreach ( (array) $files as $file ) {
				if ( ! in_array( strtolower( pathinfo( $file, PATHINFO_EXTENSION ) ), array( 'jpg', 'png', 'webp' ), true ) ) {
					continue;
				}
				if ( $deleted >= self::CLEANUP_LIMIT ) {
					return $deleted;
				}
				if ( Mugvio_Storage::is_id( pathinfo( $file, PATHINFO_FILENAME ) ) && filemtime( $file ) < $cutoff ) {
					wp_delete_file( $file );
					++$deleted;
				}
			}
		}
		return $deleted;
	}
}
