<?php
/**
 * Storage for customer photos, print files and previews.
 *
 * Layout inside wp-content/uploads/mugvio/:
 *   photos/    Customer photos (re-encoded).     Protected: served only through Mugvio.
 *   prints/    300 DPI print files.               Protected: served only through Mugvio.
 *   previews/  Mug thumbnails for cart & emails.  Public, random 32-character names.
 *   clipart/   Clipart added by the store owner.  Public.
 *   ordered/   Photos + print files of placed orders (never auto-deleted). Protected.
 *   ordered-previews/  Thumbnails of placed orders (emails, order screens). Public.
 *
 * Files in photos/, prints/ and previews/ that never became part of an order are removed by
 * the daily cleanup after the retention period.
 *
 * "Protected" folders deny direct access on Apache/LiteSpeed (.htaccess). On every server (also
 * Nginx, which ignores .htaccess) their files use unguessable 128-bit names that are never part
 * of a public URL: photos and print files have their own random ids, unrelated to the public
 * preview name.
 *
 * @package Mugvio
 */

defined( 'ABSPATH' ) || exit;

/**
 * Manages wp-content/uploads/mugvio/.
 */
final class Mugvio_Storage {

	/**
	 * Sub-folder name inside the uploads directory.
	 */
	const DIR_NAME = 'mugvio';

	/**
	 * Sub-folders and whether they are protected.
	 *
	 * @var array<string, bool>
	 */
	const FOLDERS = array(
		'photos'           => true,
		'prints'           => true,
		'previews'         => false,
		'clipart'          => false,
		'ordered'          => true,
		'ordered-previews' => false,
		'fonts'            => false,
	);

	/**
	 * Folders cleaned by the retention cron.
	 */
	const TEMPORARY = array( 'photos', 'prints', 'previews' );

	/**
	 * Absolute path of the Mugvio upload folder (with trailing slash).
	 *
	 * @return string
	 */
	public static function base_dir() {
		$uploads = wp_upload_dir( null, false );
		return trailingslashit( $uploads['basedir'] ) . self::DIR_NAME . '/';
	}

	/**
	 * Public URL of the Mugvio upload folder (with trailing slash).
	 *
	 * @return string
	 */
	public static function base_url() {
		$uploads = wp_upload_dir( null, false );
		return trailingslashit( $uploads['baseurl'] ) . self::DIR_NAME . '/';
	}

	/**
	 * Path of a sub-folder (created and protected on demand).
	 *
	 * @param string $folder One of self::FOLDERS.
	 * @return string Path with trailing slash.
	 */
	public static function dir( $folder ) {
		$path = self::base_dir() . $folder . '/';
		if ( ! is_dir( $path ) ) {
			self::ensure_upload_dir();
		}
		return $path;
	}

	/**
	 * Creates every folder and its protection files.
	 *
	 * @return bool True when the folders exist.
	 */
	public static function ensure_upload_dir() {
		$base = self::base_dir();
		if ( ! wp_mkdir_p( $base ) ) {
			return false;
		}
		self::protect( $base, false );
		foreach ( self::FOLDERS as $folder => $protected ) {
			if ( wp_mkdir_p( $base . $folder ) ) {
				self::protect( $base . $folder . '/', $protected );
			}
		}
		return true;
	}

	/**
	 * Writes index and .htaccess files into a folder.
	 *
	 * @param string $dir       Folder with trailing slash.
	 * @param bool   $deny_all  Block every direct request (Apache/LiteSpeed).
	 */
	private static function protect( $dir, $deny_all ) {
		$htaccess = $deny_all
			? "Require all denied\n<IfModule !mod_authz_core.c>\n\tDeny from all\n</IfModule>\n"
			: "Options -Indexes\n<FilesMatch \"\\.(php|phtml|phar|php\\d)$\">\n\tRequire all denied\n</FilesMatch>\n";
		$files    = array(
			'index.php'  => "<?php\n// Silence is golden.\n",
			'index.html' => '',
			'.htaccess'  => $htaccess,
		);
		foreach ( $files as $name => $content ) {
			if ( ! file_exists( $dir . $name ) ) {
				// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Small static protection files.
				file_put_contents( $dir . $name, $content );
				// phpcs:enable WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			}
		}
	}

	/**
	 * New random file id (32 hex characters).
	 *
	 * @return string
	 */
	public static function new_id() {
		return bin2hex( random_bytes( 16 ) );
	}

	/**
	 * Finds a print file (ordered or temporary) by its own random id.
	 *
	 * @param string $print_id Print file id (stored with the design / order item, never public).
	 * @return string|null Absolute path.
	 */
	public static function find_print( $print_id ) {
		return self::find( array( 'ordered', 'prints' ), $print_id );
	}

	/**
	 * Whether a string is a valid file id.
	 *
	 * @param string $id Candidate.
	 * @return bool
	 */
	public static function is_id( $id ) {
		return is_string( $id ) && 1 === preg_match( '/^[a-f0-9]{32}$/', $id );
	}

	/**
	 * Finds a stored file by id.
	 *
	 * @param string $folder Folder.
	 * @param string $id     File id.
	 * @return string|null Absolute path.
	 */
	public static function find( $folder, $id ) {
		if ( ! self::is_id( $id ) ) {
			return null;
		}
		foreach ( (array) $folder as $dir ) {
			if ( ! isset( self::FOLDERS[ $dir ] ) ) {
				continue;
			}
			foreach ( array( 'jpg', 'png', 'webp' ) as $ext ) {
				$path = self::base_dir() . $dir . '/' . $id . '.' . $ext;
				if ( file_exists( $path ) ) {
					return $path;
				}
			}
		}
		return null;
	}

	/**
	 * Moves a file into another Mugvio folder (keeps its name).
	 *
	 * @param string $path   Current absolute path.
	 * @param string $folder Target folder.
	 * @return string|null New path.
	 */
	public static function move( $path, $folder ) {
		if ( ! $path || ! file_exists( $path ) ) {
			return null;
		}
		$target = self::dir( $folder ) . basename( $path );
		if ( $path === $target ) {
			return $target;
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		if ( ! WP_Filesystem() ) {
			return null;
		}
		global $wp_filesystem;
		return $wp_filesystem->move( $path, $target, true ) ? $target : null;
	}

	/**
	 * Public URL of an ordered preview.
	 *
	 * @param string $token Design token.
	 * @return string
	 */
	public static function ordered_preview_url( $token ) {
		return self::base_url() . 'ordered-previews/' . $token . '.jpg';
	}

	/**
	 * URL through which a protected file is served.
	 *
	 * @param string $id File id.
	 * @return string
	 */
	public static function photo_url( $id ) {
		return add_query_arg( 'mugvio_file', $id, home_url( '/' ) );
	}

	/**
	 * Public URL of a preview image.
	 *
	 * @param string $id Preview id.
	 * @return string
	 */
	public static function preview_url( $id ) {
		return self::base_url() . 'previews/' . $id . '.jpg';
	}
}
