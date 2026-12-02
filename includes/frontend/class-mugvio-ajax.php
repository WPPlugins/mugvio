<?php
/**
 * Shopper requests: photo upload, design saving and serving protected photos.
 *
 * Every request is protected by a nonce, a per-visitor rate limit and size limits.
 * Photos are validated as real images, re-encoded with the WordPress image editor and
 * stored under random names. A visitor can only use photos uploaded in their own session.
 *
 * @package Mugvio
 */

defined( 'ABSPATH' ) || exit;

/**
 * AJAX endpoints for the product page editor.
 */
final class Mugvio_Ajax {

	/**
	 * Nonce action.
	 */
	const NONCE = 'mugvio_frontend';

	/**
	 * Session key: photo ids uploaded by this visitor.
	 */
	const SESSION_PHOTOS = 'mugvio_photos';

	/**
	 * Session key: saved designs (token => data).
	 */
	const SESSION_DESIGNS = 'mugvio_designs';

	/**
	 * Largest side of a stored photo, in pixels.
	 */
	const MAX_SIDE = 4000;

	/**
	 * Registers hooks.
	 */
	public static function init() {
		foreach ( array(
			'mugvio_upload_photo' => 'upload_photo',
			'mugvio_save_design'  => 'save_design',
		) as $action => $method ) {
			add_action( 'wp_ajax_' . $action, array( __CLASS__, $method ) );
			add_action( 'wp_ajax_nopriv_' . $action, array( __CLASS__, $method ) );
		}
		add_action( 'template_redirect', array( __CLASS__, 'maybe_serve_photo' ), 1 );
	}

	/**
	 * Allowed photo types.
	 *
	 * @return array<string, string>
	 */
	private static function photo_mimes() {
		return array(
			'jpg|jpeg|jpe' => 'image/jpeg',
			'png'          => 'image/png',
			'webp'         => 'image/webp',
		);
	}

	/**
	 * Makes sure guests have a WooCommerce session (needed to own uploads).
	 */
	public static function ensure_session() {
		if ( function_exists( 'WC' ) && WC()->session && ! WC()->session->has_session() ) {
			WC()->session->set_customer_session_cookie( true );
		}
	}

	/**
	 * Values stored in the session.
	 *
	 * @param string $key Session key.
	 * @return array<mixed>
	 */
	public static function session_get( $key ) {
		$value = ( function_exists( 'WC' ) && WC()->session ) ? WC()->session->get( $key ) : array();
		return is_array( $value ) ? $value : array();
	}

	/**
	 * Stores a value in the session.
	 *
	 * @param string       $key   Session key.
	 * @param array<mixed> $value Value.
	 */
	private static function session_set( $key, $value ) {
		if ( function_exists( 'WC' ) && WC()->session ) {
			WC()->session->set( $key, $value );
		}
	}

	/**
	 * Sends a JSON error and stops.
	 *
	 * @param string $message Message shown to the shopper.
	 * @param int    $status  HTTP status.
	 */
	private static function fail( $message, $status = 400 ) {
		wp_send_json_error( array( 'message' => $message ), $status );
	}

	/**
	 * Validates the product id and returns its Mugvio configuration.
	 *
	 * @return array<string, mixed>
	 */
	private static function product_config() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified by the calling handler.
		$product_id = isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : 0;
		if ( ! $product_id || ! Mugvio_Product::is_enabled( $product_id ) ) {
			self::fail( __( 'This product cannot be personalized.', 'mugvio' ) );
		}
		return Mugvio_Product::config( $product_id );
	}

	/**
	 * Simple per-visitor rate limit.
	 *
	 * @param string $bucket Name.
	 * @param int    $limit  Requests per hour.
	 */
	private static function rate_limit( $bucket, $limit ) {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		// Keyed by IP address only: a visitor cannot reset the limit by starting a new session.
		$key   = 'mugvio_rl_' . $bucket . '_' . md5( $ip );
		$count = (int) get_transient( $key );
		if ( $count >= $limit ) {
			self::fail( __( 'You have uploaded a lot in a short time. Please wait a few minutes and try again.', 'mugvio' ), 429 );
		}
		set_transient( $key, $count + 1, HOUR_IN_SECONDS );
	}

	/**
	 * Validates one uploaded file entry.
	 *
	 * @param string               $field  $_FILES key.
	 * @param int                  $max    Maximum bytes.
	 * @param array<string,string> $mimes  Allowed types.
	 * @param bool                 $needed Whether the file is required.
	 * @return array{tmp: string, mime: string, width: int, height: int}|null
	 */
	private static function uploaded_image( $field, $max, $mimes, $needed = true ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verified by the calling handler.
		if ( empty( $_FILES[ $field ] ) || ! is_array( $_FILES[ $field ] ) ) {
			if ( $needed ) {
				self::fail( __( 'No file was received. Please try again.', 'mugvio' ) );
			}
			return null;
		}
		$error = isset( $_FILES[ $field ]['error'] ) ? absint( $_FILES[ $field ]['error'] ) : UPLOAD_ERR_NO_FILE;
		$tmp   = isset( $_FILES[ $field ]['tmp_name'] ) ? sanitize_text_field( (string) $_FILES[ $field ]['tmp_name'] ) : '';
		$name  = isset( $_FILES[ $field ]['name'] ) ? sanitize_file_name( (string) $_FILES[ $field ]['name'] ) : '';
		$size  = isset( $_FILES[ $field ]['size'] ) ? absint( $_FILES[ $field ]['size'] ) : 0;
		// phpcs:enable

		if ( UPLOAD_ERR_INI_SIZE === $error || UPLOAD_ERR_FORM_SIZE === $error || $size > $max ) {
			/* translators: %d: maximum file size in megabytes. */
			self::fail( sprintf( __( 'This file is too large. The limit is %d MB.', 'mugvio' ), (int) ceil( $max / MB_IN_BYTES ) ), 413 );
		}
		if ( UPLOAD_ERR_OK !== $error || ! $tmp || ! is_uploaded_file( $tmp ) ) {
			self::fail( __( 'The upload did not finish. Please try again.', 'mugvio' ) );
		}

		$check = wp_check_filetype_and_ext( $tmp, $name, $mimes );
		$info  = wp_getimagesize( $tmp );
		if ( empty( $check['type'] ) || ! $info || ! in_array( $info['mime'], $mimes, true ) ) {
			self::fail( __( 'Please choose a JPG, PNG or WEBP image.', 'mugvio' ) );
		}
		if ( $info[0] < 1 || $info[1] < 1 || $info[0] > 12000 || $info[1] > 12000 || $info[0] * $info[1] > 60000000 ) {
			self::fail( __( 'This image is too large to process. Please use a smaller photo.', 'mugvio' ) );
		}
		return array(
			'tmp'    => $tmp,
			'mime'   => $info['mime'],
			'width'  => (int) $info[0],
			'height' => (int) $info[1],
		);
	}

	/**
	 * AJAX: uploads a customer photo.
	 */
	public static function upload_photo() {
		check_ajax_referer( self::NONCE, 'nonce' );
		self::product_config();
		self::ensure_session();
		self::rate_limit( 'photo', max( 1, (int) Mugvio_Settings::get( 'uploads_per_hour' ) ) );

		$max   = max( 1, (int) Mugvio_Settings::get( 'max_upload_mb' ) ) * MB_IN_BYTES;
		$image = self::uploaded_image( 'photo', $max, self::photo_mimes() );

		$editor = wp_get_image_editor( $image['tmp'] );
		if ( is_wp_error( $editor ) ) {
			self::fail( __( 'This file could not be read as an image.', 'mugvio' ) );
		}
		if ( max( $image['width'], $image['height'] ) > self::MAX_SIDE ) {
			$editor->resize( self::MAX_SIDE, self::MAX_SIDE, false );
		}
		$editor->set_quality( 92 );

		$id    = Mugvio_Storage::new_id();
		$png   = 'image/png' === $image['mime'];
		$saved = $editor->save( Mugvio_Storage::dir( 'photos' ) . $id . ( $png ? '.png' : '.jpg' ), $png ? 'image/png' : 'image/jpeg' );
		if ( is_wp_error( $saved ) ) {
			self::fail( __( 'Your photo could not be saved. Please try again.', 'mugvio' ), 500 );
		}

		$photos   = self::session_get( self::SESSION_PHOTOS );
		$photos[] = $id;
		self::session_set( self::SESSION_PHOTOS, array_slice( array_values( array_unique( $photos ) ), -50 ) );

		wp_send_json_success(
			array(
				'id'     => $id,
				'url'    => Mugvio_Storage::photo_url( $id ),
				'width'  => (int) $saved['width'],
				'height' => (int) $saved['height'],
			)
		);
	}

	/**
	 * AJAX: stores a finished design (JSON + preview + print file) and returns its token.
	 */
	public static function save_design() {
		check_ajax_referer( self::NONCE, 'nonce' );
		$config = self::product_config();
		self::ensure_session();
		self::rate_limit( 'design', 120 );

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON is decoded and fully sanitized by Mugvio_Design::sanitize().
		$json = isset( $_POST['design'] ) ? wp_unslash( $_POST['design'] ) : '';
		if ( ! is_string( $json ) || strlen( $json ) > 200000 ) {
			self::fail( __( 'Your design could not be read. Please try again.', 'mugvio' ) );
		}
		$data = json_decode( $json, true );
		if ( ! is_array( $data ) ) {
			self::fail( __( 'Your design could not be read. Please try again.', 'mugvio' ) );
		}
		// Every value is validated against a whitelist and sanitized (sanitize_text_field, absint, sanitize_hex_color, ...).
		$design = Mugvio_Design::sanitize( $data, $config, self::session_get( self::SESSION_PHOTOS ) );
		if ( is_wp_error( $design ) ) {
			self::fail( $design->get_error_message() );
		}

		$token = Mugvio_Storage::new_id();

		// Mug thumbnail (public, re-encoded JPEG).
		$preview = self::uploaded_image( 'preview', 4 * MB_IN_BYTES, array( 'jpg|jpeg|jpe' => 'image/jpeg' ) );
		$editor  = wp_get_image_editor( $preview['tmp'] );
		if ( is_wp_error( $editor ) ) {
			self::fail( __( 'Your design preview could not be saved. Please try again.', 'mugvio' ) );
		}
		$editor->resize( 800, 800, false );
		$editor->set_quality( 88 );
		$saved = $editor->save( Mugvio_Storage::dir( 'previews' ) . $token . '.jpg', 'image/jpeg' );
		if ( is_wp_error( $saved ) ) {
			self::fail( __( 'Your design preview could not be saved. Please try again.', 'mugvio' ), 500 );
		}

		// Print file (optional: it can always be re-created from the design in the admin).
		// The print file gets its own random id, unrelated to the public preview name ($token).
		$print_id  = Mugvio_Storage::new_id();
		$has_print = false;
		$print     = self::uploaded_image( 'print', 40 * MB_IN_BYTES, array( 'png' => 'image/png' ), false );
		if ( $print ) {
			list( $want_w, $want_h ) = Mugvio_Product::print_pixels( $config, $design['size'] );
			if ( abs( $print['width'] - $want_w ) <= 2 && abs( $print['height'] - $want_h ) <= 2 ) {
				$has_print = self::store_print( $print_id );
			}
		}

		$designs           = self::session_get( self::SESSION_DESIGNS );
		$designs[ $token ] = array(
			'design'  => $design,
			'preview' => $token,
			'print'   => $has_print ? $print_id : '',
			'time'    => time(),
		);
		self::session_set( self::SESSION_DESIGNS, array_slice( $designs, -10, null, true ) );

		wp_send_json_success( array( 'token' => $token ) );
	}

	/**
	 * Moves the uploaded print file into the protected prints folder with WordPress' upload handler.
	 *
	 * @param string $print_id Print file id (file name).
	 * @return bool
	 */
	private static function store_print( $print_id ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce checked in save_design().
		if ( empty( $_FILES['print'] ) ) {
			// phpcs:enable WordPress.Security.NonceVerification.Missing
			return false;
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		$dir    = untrailingslashit( Mugvio_Storage::dir( 'prints' ) );
		$url    = Mugvio_Storage::base_url() . 'prints'; // Computed before the filter: wp_upload_dir() would call it again.
		$folder = static function ( $dirs ) use ( $dir, $url ) {
			$dirs['path']   = $dir;
			$dirs['url']    = $url;
			$dirs['subdir'] = '';
			return $dirs;
		};
		add_filter( 'upload_dir', $folder );
		// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce checked in save_design(); file validated by uploaded_image() and wp_handle_upload().
		$result = wp_handle_upload(
			$_FILES['print'],
			array(
				'test_form'                => false,
				'mimes'                    => array( 'png' => 'image/png' ),
				'unique_filename_callback' => static function () use ( $print_id ) {
					return $print_id . '.png';
				},
			)
		);
		// phpcs:enable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		remove_filter( 'upload_dir', $folder );
		return is_array( $result ) && empty( $result['error'] );
	}

	/**
	 * Serves a protected customer photo to its owner (or a shop manager).
	 */
	public static function maybe_serve_photo() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only; access is checked against the visitor's own session below.
		$id = isset( $_GET['mugvio_file'] ) ? sanitize_key( wp_unslash( $_GET['mugvio_file'] ) ) : '';
		if ( ! $id ) {
			return;
		}
		$own  = in_array( $id, self::session_get( self::SESSION_PHOTOS ), true );
		$path = Mugvio_Storage::find( array( 'photos', 'ordered' ), $id );
		if ( ! $path || ! ( $own || current_user_can( 'manage_woocommerce' ) ) ) {
			status_header( 404 );
			nocache_headers();
			exit;
		}
		$type = wp_check_filetype( $path );
		header( 'Content-Type: ' . ( $type['type'] ? $type['type'] : 'application/octet-stream' ) );
		header( 'Content-Length: ' . filesize( $path ) );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'X-Robots-Tag: noindex, nofollow' );
		header( 'Cache-Control: private, max-age=3600' );
		// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- Streams a validated local file.
		readfile( $path );
		// phpcs:enable WordPress.WP.AlternativeFunctions.file_system_operations_readfile
		exit;
	}
}
