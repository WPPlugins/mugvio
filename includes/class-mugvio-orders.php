<?php
/**
 * Orders: keeps design files with the order, order screen tools, downloads and thumbnails
 * in emails / customer order pages.
 *
 * @package Mugvio
 */

defined( 'ABSPATH' ) || exit;

/**
 * Order-side features.
 */
final class Mugvio_Orders {

	/**
	 * Registers hooks.
	 */
	public static function init() {
		add_action( 'woocommerce_after_order_itemmeta', array( __CLASS__, 'admin_item' ), 10, 3 );
		add_filter( 'woocommerce_hidden_order_itemmeta', array( __CLASS__, 'hidden_meta' ) );
		add_filter( 'woocommerce_admin_order_item_thumbnail', array( __CLASS__, 'admin_thumbnail' ), 10, 3 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'admin_assets' ) );
		add_action( 'admin_post_mugvio_download', array( __CLASS__, 'download' ) );
		add_action( 'wp_ajax_mugvio_store_print', array( __CLASS__, 'store_print' ) );

		add_filter( 'woocommerce_email_order_items_args', array( __CLASS__, 'email_args' ) );
		add_filter( 'woocommerce_order_item_thumbnail', array( __CLASS__, 'email_thumbnail' ), 10, 2 );
		add_action( 'woocommerce_order_item_meta_start', array( __CLASS__, 'customer_thumbnail' ), 10, 4 );
	}

	/**
	 * Design stored on an order item.
	 *
	 * @param WC_Order_Item $item Item.
	 * @return array<string, mixed>|null
	 */
	public static function item_design( $item ) {
		if ( ! $item instanceof WC_Order_Item_Product ) {
			return null;
		}
		$json   = $item->get_meta( Mugvio_Cart::ITEM_DESIGN );
		$design = $json ? json_decode( $json, true ) : null;
		return is_array( $design ) && ! empty( $design['layers'] ) ? $design : null;
	}

	/**
	 * Moves the files of a design into the order folders (called when the order line is created),
	 * so the retention cleanup never removes them.
	 *
	 * @param string               $token  Design token.
	 * @param array<string, mixed> $design Design.
	 * @param string               $print_id Print file id.
	 * @return string Preview URL to store with the order.
	 */
	public static function adopt_files( $token, $design, $print_id ) {
		Mugvio_Storage::move( Mugvio_Storage::find( 'prints', $print_id ), 'ordered' );
		foreach ( Mugvio_Design::photo_ids( $design ) as $id ) {
			Mugvio_Storage::move( Mugvio_Storage::find( 'photos', $id ), 'ordered' );
		}
		$preview = Mugvio_Storage::move( Mugvio_Storage::find( 'previews', $token ), 'ordered-previews' );
		return $preview ? Mugvio_Storage::ordered_preview_url( $token ) : Mugvio_Storage::preview_url( $token );
	}

	/**
	 * Hides the internal item meta from the order screen.
	 *
	 * @param string[] $keys Hidden keys.
	 * @return string[]
	 */
	public static function hidden_meta( $keys ) {
		return array_merge( $keys, array( Mugvio_Cart::ITEM_DESIGN, Mugvio_Cart::ITEM_TOKEN, Mugvio_Cart::ITEM_PREVIEW, Mugvio_Cart::ITEM_PRINT ) );
	}

	/**
	 * Design preview as the line item thumbnail on the order screen.
	 *
	 * @param string        $image   Image HTML.
	 * @param int           $item_id Item id.
	 * @param WC_Order_Item $item    Item.
	 * @return string
	 */
	public static function admin_thumbnail( $image, $item_id, $item ) {
		unset( $item_id );
		$url = ( $item instanceof WC_Order_Item_Product ) ? (string) $item->get_meta( Mugvio_Cart::ITEM_PREVIEW ) : '';
		return $url ? sprintf( '<img src="%1$s" width="150" height="150" alt="%2$s" />', esc_url( $url ), esc_attr__( 'Design preview', 'mugvio' ) ) : $image;
	}

	/**
	 * Whether the current user may manage order files.
	 *
	 * @return bool
	 */
	private static function can_manage() {
		return current_user_can( 'edit_shop_orders' ) || current_user_can( 'manage_woocommerce' );
	}

	/**
	 * Download URL for an item file.
	 *
	 * @param int    $item_id Order item id.
	 * @param string $type    print | photos.
	 * @return string
	 */
	private static function download_url( $item_id, $type ) {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action' => 'mugvio_download',
					'item'   => $item_id,
					'type'   => $type,
				),
				admin_url( 'admin-post.php' )
			),
			'mugvio_download_' . $item_id
		);
	}

	/**
	 * Design tools under a personalized line item on the order screen.
	 *
	 * @param int             $item_id Item id.
	 * @param WC_Order_Item   $item    Item.
	 * @param WC_Product|null $product Product.
	 */
	public static function admin_item( $item_id, $item, $product ) {
		unset( $product );
		$design = self::item_design( $item );
		if ( ! $design || ! self::can_manage() ) {
			return;
		}
		$token         = (string) $item->get_meta( Mugvio_Cart::ITEM_TOKEN );
		$preview       = (string) $item->get_meta( Mugvio_Cart::ITEM_PREVIEW );
		$print         = Mugvio_Storage::find_print( (string) $item->get_meta( Mugvio_Cart::ITEM_PRINT ) );
		$photos        = Mugvio_Design::photo_ids( $design );
		$config        = Mugvio_Product::config( $item->get_product_id() );
		list( $w, $h ) = Mugvio_Product::print_pixels( $config, $design['size'] );
		$browser       = Mugvio_Design::with_urls( $design );
		?>
		<div class="mugvio-order-item" data-item="<?php echo esc_attr( (string) $item_id ); ?>">
			<?php if ( $preview ) : ?>
				<a href="<?php echo esc_url( $preview ); ?>" target="_blank" rel="noopener" class="mugvio-order-item__thumb">
					<img src="<?php echo esc_url( $preview ); ?>" width="96" height="96" alt="<?php esc_attr_e( 'Design preview', 'mugvio' ); ?>" />
				</a>
			<?php endif; ?>
			<div class="mugvio-order-item__body">
				<strong><?php esc_html_e( 'Personalized design', 'mugvio' ); ?></strong>
				<span class="mugvio-order-item__status" data-status>
					<?php
					if ( $print ) {
						/* translators: 1: width in px, 2: height in px. */
						echo esc_html( sprintf( __( 'Print file ready · %1$d × %2$d px · 300 DPI', 'mugvio' ), $w, $h ) );
					} else {
						esc_html_e( 'The print file is not on the server yet. Create it from the saved design below.', 'mugvio' );
					}
					?>
				</span>
				<span class="mugvio-order-item__actions">
					<a class="button button-primary" data-download href="<?php echo esc_url( self::download_url( $item_id, 'print' ) ); ?>" <?php echo $print ? '' : 'hidden'; ?>><?php esc_html_e( 'Download print file', 'mugvio' ); ?></a>
					<?php if ( $photos ) : ?>
						<a class="button" href="<?php echo esc_url( self::download_url( $item_id, 'photos' ) ); ?>">
							<?php
							/* translators: %d: number of photos. */
							echo esc_html( sprintf( _n( 'Download original photo (%d)', 'Download original photos (%d)', count( $photos ), 'mugvio' ), count( $photos ) ) );
							?>
						</a>
					<?php endif; ?>
					<?php
					/**
					 * Fires inside the action row of a personalized order item.
					 *
					 * @param int                   $item_id Item id.
					 * @param WC_Order_Item_Product $item    Item.
					 * @param array<string, mixed>  $browser Design with browser URLs.
					 */
					do_action( 'mugvio_order_item_actions', $item_id, $item, $browser );
					?>
					<button type="button" class="button-link" data-recreate data-design="<?php echo esc_attr( wp_json_encode( $browser ) ); ?>" data-print-size="
					<?php
					echo esc_attr(
						wp_json_encode(
							array(
								'printWidthIn'  => $config['print_sizes'][ $design['size'] ]['w'],
								'printHeightIn' => $config['print_sizes'][ $design['size'] ]['h'],
							)
						)
					);
					?>
																							">
						<?php echo $print ? esc_html__( 'Re-create print file', 'mugvio' ) : esc_html__( 'Create print file', 'mugvio' ); ?>
					</button>
				</span>
			</div>
		</div>
		<?php
	}

	/**
	 * Loads the order screen module (re-creating print files with the same render engine).
	 *
	 * @param string $hook Admin page.
	 */
	public static function admin_assets( $hook ) {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$orders = $screen && in_array( $screen->id, array( 'shop_order', 'woocommerce_page_wc-orders' ), true );
		if ( ! $orders || ! self::can_manage() ) {
			return;
		}
		unset( $hook );
		wp_enqueue_style( 'mugvio-admin', MUGVIO_URL . 'assets/css/mugvio-admin.css', array(), MUGVIO_VERSION );
		wp_register_script( 'mugvio-order', MUGVIO_URL . 'assets/js/mugvio-order.js', array( 'wp-i18n' ), MUGVIO_VERSION, array( 'in_footer' => true ) );
		wp_add_inline_script(
			'mugvio-order',
			'window.mugvioOrder = ' . wp_json_encode(
				array(
					'ajaxUrl'    => admin_url( 'admin-ajax.php' ),
					'nonce'      => wp_create_nonce( 'mugvio_store_print' ),
					'fontsUrl'   => MUGVIO_URL . 'assets/fonts/',
					'fonts'      => Mugvio_Design::fonts(),
					'creating'   => __( 'Creating the print file…', 'mugvio' ),
					'done'       => __( 'Print file ready.', 'mugvio' ),
					'failed'     => __( 'The print file could not be created. Please try again.', 'mugvio' ),
					/**
					 * Filters ES module URLs loaded on the order screen (default export receives the config).
					 *
					 * @param string[] $modules Module URLs.
					 */
					'extensions' => apply_filters( 'mugvio_order_extensions', array() ),
				),
				JSON_HEX_TAG | JSON_HEX_AMP
			) . ';',
			'before'
		);
		wp_enqueue_script( 'mugvio-order' );
		add_filter(
			'script_loader_tag',
			static function ( $tag, $handle ) {
				if ( 'mugvio-order' === $handle ) {
					// phpcs:disable WordPress.WP.EnqueuedResources.NonEnqueuedScript -- Rewrites the tag of an enqueued script.
					$tag = preg_replace( '/<script\b([^>]*)\ssrc=/', '<script type="module"$1 src=', $tag, 1 );
					// phpcs:enable WordPress.WP.EnqueuedResources.NonEnqueuedScript
				}
				return $tag;
			},
			10,
			2
		);
	}

	/**
	 * Order item from a request, after nonce and capability checks.
	 *
	 * @param int $item_id Item id.
	 * @return WC_Order_Item_Product
	 */
	private static function checked_item( $item_id ) {
		if ( ! self::can_manage() ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'mugvio' ), 403 );
		}
		$item = $item_id ? WC_Order_Factory::get_order_item( $item_id ) : null;
		if ( ! $item instanceof WC_Order_Item_Product || ! self::item_design( $item ) ) {
			wp_die( esc_html__( 'This order item has no personalized design.', 'mugvio' ), 404 );
		}
		return $item;
	}

	/**
	 * Streams a print file or the original photos of an order item.
	 */
	public static function download() {
		$item_id = isset( $_GET['item'] ) ? absint( $_GET['item'] ) : 0;
		check_admin_referer( 'mugvio_download_' . $item_id );
		$item   = self::checked_item( $item_id );
		$type   = isset( $_GET['type'] ) ? sanitize_key( wp_unslash( $_GET['type'] ) ) : 'print';
		$design = self::item_design( $item );
		$base   = sprintf( 'order-%d-item-%d', $item->get_order_id(), $item_id );

		if ( 'print' === $type ) {
			$path = Mugvio_Storage::find_print( (string) $item->get_meta( Mugvio_Cart::ITEM_PRINT ) );
			if ( ! $path ) {
				wp_die( esc_html__( 'The print file is not on the server yet. Use "Create print file" on the order screen.', 'mugvio' ), 404 );
			}
			self::send( $path, $base . '-' . $design['size'] . '-print.png' );
		}

		$files = array();
		foreach ( Mugvio_Design::photo_ids( $design ) as $i => $id ) {
			$path = Mugvio_Storage::find( array( 'ordered', 'photos' ), $id );
			if ( $path ) {
				$files[ $base . '-photo-' . ( $i + 1 ) . '.' . pathinfo( $path, PATHINFO_EXTENSION ) ] = $path;
			}
		}
		if ( ! $files ) {
			wp_die( esc_html__( 'The original photos are no longer on the server.', 'mugvio' ), 404 );
		}
		if ( 1 === count( $files ) || ! class_exists( 'ZipArchive' ) ) {
			self::send( reset( $files ), key( $files ) );
		}
		$zip_path = wp_tempnam( $base . '-photos.zip' );
		$zip      = new ZipArchive();
		if ( true !== $zip->open( $zip_path, ZipArchive::OVERWRITE ) ) {
			self::send( reset( $files ), key( $files ) );
		}
		foreach ( $files as $name => $path ) {
			$zip->addFile( $path, $name );
		}
		$zip->close();
		self::send( $zip_path, $base . '-photos.zip', true );
	}

	/**
	 * Sends a file as a download and stops.
	 *
	 * @param string $path   File.
	 * @param string $name   Download name.
	 * @param bool   $delete Delete after sending (temporary files).
	 */
	private static function send( $path, $name, $delete = false ) {
		$type = wp_check_filetype( $name );
		nocache_headers();
		header( 'Content-Type: ' . ( $type['type'] ? $type['type'] : 'application/zip' ) );
		header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $name ) . '"' );
		header( 'Content-Length: ' . filesize( $path ) );
		header( 'X-Content-Type-Options: nosniff' );
		// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- Streams a validated local file.
		readfile( $path );
		// phpcs:enable WordPress.WP.AlternativeFunctions.file_system_operations_readfile
		if ( $delete ) {
			wp_delete_file( $path );
		}
		exit;
	}

	/**
	 * AJAX: stores a print file re-created on the order screen.
	 */
	public static function store_print() {
		check_ajax_referer( 'mugvio_store_print', 'nonce' );
		$item_id = isset( $_POST['item'] ) ? absint( $_POST['item'] ) : 0;
		if ( ! self::can_manage() ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do this.', 'mugvio' ) ), 403 );
		}
		$item   = WC_Order_Factory::get_order_item( $item_id );
		$design = $item ? self::item_design( $item ) : null;
		if ( ! $design || empty( $_FILES['print']['tmp_name'] ) ) {
			wp_send_json_error( array( 'message' => __( 'This order item has no personalized design.', 'mugvio' ) ), 400 );
		}
		$tmp           = sanitize_text_field( (string) $_FILES['print']['tmp_name'] );
		$info          = is_uploaded_file( $tmp ) ? wp_getimagesize( $tmp ) : false;
		list( $w, $h ) = Mugvio_Product::print_pixels( Mugvio_Product::config( $item->get_product_id() ), $design['size'] );
		if ( ! $info || 'image/png' !== $info['mime'] || abs( $info[0] - $w ) > 2 || abs( $info[1] - $h ) > 2 ) {
			wp_send_json_error( array( 'message' => __( 'The print file could not be created. Please try again.', 'mugvio' ) ), 400 );
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		if ( ! WP_Filesystem() ) {
			wp_send_json_error( array( 'message' => __( 'The print file could not be saved.', 'mugvio' ) ), 500 );
		}
		global $wp_filesystem;
		$print = (string) $item->get_meta( Mugvio_Cart::ITEM_PRINT );
		if ( ! Mugvio_Storage::is_id( $print ) ) {
			$print = Mugvio_Storage::new_id();
			$item->update_meta_data( Mugvio_Cart::ITEM_PRINT, $print );
			$item->save();
		}
		$saved = $wp_filesystem->move( $tmp, Mugvio_Storage::dir( 'ordered' ) . $print . '.png', true );
		if ( ! $saved ) {
			wp_send_json_error( array( 'message' => __( 'The print file could not be saved.', 'mugvio' ) ), 500 );
		}
		wp_send_json_success(
			array(
				/* translators: 1: width in px, 2: height in px. */
				'status' => sprintf( __( 'Print file ready · %1$d × %2$d px · 300 DPI', 'mugvio' ), $w, $h ),
				'url'    => html_entity_decode( self::download_url( $item_id, 'print' ) ),
			)
		);
	}

	/**
	 * Shows product images in emails of orders that contain a personalized mug.
	 *
	 * @param array<string, mixed> $args Email table args.
	 * @return array<string, mixed>
	 */
	public static function email_args( $args ) {
		$order = isset( $args['order'] ) ? $args['order'] : null;
		if ( $order instanceof WC_Order ) {
			foreach ( $order->get_items() as $item ) {
				if ( self::item_design( $item ) ) {
					$args['show_image'] = true;
					$args['image_size'] = array( 96, 96 );
					break;
				}
			}
		}
		return $args;
	}

	/**
	 * Email thumbnail of a personalized mug.
	 *
	 * @param string        $image Image HTML.
	 * @param WC_Order_Item $item  Item.
	 * @return string
	 */
	public static function email_thumbnail( $image, $item ) {
		$url = ( $item instanceof WC_Order_Item_Product ) ? (string) $item->get_meta( Mugvio_Cart::ITEM_PREVIEW ) : '';
		if ( ! $url ) {
			return $image;
		}
		return sprintf(
			'<img src="%1$s" alt="%2$s" width="96" height="96" style="width:96px;height:96px;border-radius:8px;margin-right:8px;vertical-align:middle;" />',
			esc_url( $url ),
			esc_attr__( 'Your personalized mug', 'mugvio' )
		);
	}

	/**
	 * Thumbnail on the thank-you page and in My Account order details (not in emails).
	 *
	 * @param int           $item_id    Item id.
	 * @param WC_Order_Item $item       Item.
	 * @param WC_Order      $order      Order.
	 * @param bool          $plain_text Plain text email.
	 */
	public static function customer_thumbnail( $item_id, $item, $order, $plain_text = false ) {
		unset( $item_id, $order );
		$in_email = did_action( 'woocommerce_email_header' ) > did_action( 'woocommerce_email_footer' );
		if ( $plain_text || $in_email || is_admin() ) {
			return;
		}
		$url = ( $item instanceof WC_Order_Item_Product ) ? (string) $item->get_meta( Mugvio_Cart::ITEM_PREVIEW ) : '';
		if ( $url ) {
			printf(
				'<img class="mugvio-order-thumb" src="%1$s" alt="%2$s" width="72" height="72" style="display:block;width:72px;height:72px;border-radius:8px;margin:6px 0;" loading="lazy" />',
				esc_url( $url ),
				esc_attr__( 'Your personalized mug', 'mugvio' )
			);
		}
	}
}
