<?php
/**
 * Global settings storage.
 *
 * @package Mugvio
 */

defined( 'ABSPATH' ) || exit;

/**
 * Reads and writes the `mugvio_settings` option.
 */
final class Mugvio_Settings {

	/**
	 * Option name.
	 */
	const OPTION = 'mugvio_settings';

	/**
	 * Default values for every setting.
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults() {
		$defaults = array(
			'accent_color'        => '', // Empty = inherit the theme accent color.
			'corner_radius'       => 'rounded', // sharp | rounded | pill.
			'panel_theme'         => 'light', // light | dark | auto.
			'editor_position'     => 'gallery', // gallery | after_summary | before_add_to_cart | shortcode_only.
			'max_upload_mb'       => 15,
			'uploads_per_hour'    => 30,
			'retention_days'      => 30,
			'delete_on_uninstall' => false,
			'hide_pro_link'       => false,
		);
		/**
		 * Filters the default settings (extensions add their own keys).
		 *
		 * @param array<string, mixed> $defaults Defaults.
		 */
		return apply_filters( 'mugvio_settings_defaults', $defaults );
	}

	/**
	 * Adds the option with defaults if it does not exist yet.
	 */
	public static function install_defaults() {
		if ( false === get_option( self::OPTION ) ) {
			add_option( self::OPTION, self::defaults(), '', false );
		}
	}

	/**
	 * All settings merged with defaults.
	 *
	 * @return array<string, mixed>
	 */
	public static function all() {
		$saved = get_option( self::OPTION, array() );
		return wp_parse_args( is_array( $saved ) ? $saved : array(), self::defaults() );
	}

	/**
	 * One setting value.
	 *
	 * @param string $key Setting key.
	 * @return mixed
	 */
	public static function get( $key ) {
		$all = self::all();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}
}
