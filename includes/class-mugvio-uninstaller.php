<?php
/**
 * Uninstall routine, run by the Freemius SDK's `after_uninstall` action when the plugin is deleted.
 *
 * Plugin data is removed only when the store owner enabled
 * "Delete all Mugvio data when the plugin is deleted" in the settings.
 *
 * @package Mugvio
 */

defined( 'ABSPATH' ) || exit;

/**
 * Removes Mugvio data on uninstall.
 */
class Mugvio_Uninstaller {

	/**
	 * Runs the cleanup.
	 */
	public static function run() {
		wp_clear_scheduled_hook( 'mugvio_cleanup_abandoned' );

		$settings = get_option( 'mugvio_settings', array() );
		if ( empty( $settings['delete_on_uninstall'] ) ) {
			return;
		}

		// Remove the upload folder (customer photos, previews, print files).
		$uploads = wp_upload_dir( null, false );
		$dir     = trailingslashit( $uploads['basedir'] ) . 'mugvio';
		if ( is_dir( $dir ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			if ( WP_Filesystem() ) {
				global $wp_filesystem;
				$wp_filesystem->delete( $dir, true );
			}
		}

		// Remove options and per-user preferences.
		foreach ( array( 'mugvio_settings', 'mugvio_version', 'mugvio_clipart', 'mugvio_guide_dismissed', 'mugvio_guide_dismissed_sample', 'mugvio_custom_fonts' ) as $option ) {
			delete_option( $option );
		}
		delete_metadata( 'user', 0, 'mugvio_hide_pro_link', '', true );
		delete_metadata( 'user', 0, 'mugvio_hide_feedback', '', true );

		// Remove product meta created by Mugvio.
		delete_post_meta_by_key( '_mugvio_enabled' );
		delete_post_meta_by_key( '_mugvio_config' );
	}
}
