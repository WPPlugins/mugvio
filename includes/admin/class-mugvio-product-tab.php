<?php
/**
 * "Mugvio" tab in the WooCommerce product data box.
 *
 * @package Mugvio
 */

defined( 'ABSPATH' ) || exit;

/**
 * Product-level settings UI.
 */
final class Mugvio_Product_Tab {

	/**
	 * Registers hooks.
	 */
	public static function init() {
		add_filter( 'woocommerce_product_data_tabs', array( __CLASS__, 'tab' ) );
		add_action( 'woocommerce_product_data_panels', array( __CLASS__, 'panel' ) );
		add_action( 'woocommerce_admin_process_product_object', array( __CLASS__, 'save' ) );
	}

	/**
	 * Adds the tab.
	 *
	 * @param array<string, array<string, mixed>> $tabs Tabs.
	 * @return array<string, array<string, mixed>>
	 */
	public static function tab( $tabs ) {
		$tabs['mugvio'] = array(
			'label'    => __( 'Mugvio', 'mugvio' ),
			'target'   => 'mugvio_product_data',
			'class'    => array( 'show_if_simple', 'show_if_variable' ),
			'priority' => 65,
		);
		return $tabs;
	}

	/**
	 * Template labels.
	 *
	 * @return array<string, string>
	 */
	public static function template_labels() {
		return array(
			'name'        => __( 'Name mug', 'mugvio' ),
			'photo'       => __( 'Photo mug', 'mugvio' ),
			'birthday'    => __( 'Birthday', 'mugvio' ),
			'mothers-day' => __( "Mother's Day", 'mugvio' ),
			'love'        => __( 'Love', 'mugvio' ),
			'coffee'      => __( 'Coffee quote', 'mugvio' ),
		);
	}

	/**
	 * Mug style labels.
	 *
	 * @return array<string, string>
	 */
	public static function style_labels() {
		return array(
			'white'  => __( 'White', 'mugvio' ),
			'black'  => __( 'Black', 'mugvio' ),
			'inside' => __( 'Color inside', 'mugvio' ),
			'handle' => __( 'Color inside & handle', 'mugvio' ),
		);
	}

	/**
	 * Size label.
	 *
	 * @param string $size Size id.
	 * @return string
	 */
	private static function size_label( $size ) {
		return '15oz' === $size ? __( '15 oz', 'mugvio' ) : __( '11 oz', 'mugvio' );
	}

	/**
	 * Prints the panel.
	 */
	public static function panel() {
		global $product_object;
		$product = $product_object instanceof WC_Product ? $product_object : null;
		$config  = Mugvio_Product::config( $product );
		$enabled = $product && Mugvio_Product::is_enabled( $product );
		$fonts   = Mugvio_Design::fonts();
		$cats    = array(
			'script'      => __( 'Script', 'mugvio' ),
			'serif'       => __( 'Serif', 'mugvio' ),
			'sans'        => __( 'Sans', 'mugvio' ),
			'display'     => __( 'Display', 'mugvio' ),
			'handwriting' => __( 'Handwriting', 'mugvio' ),
		);
		?>
		<div id="mugvio_product_data" class="panel woocommerce_options_panel hidden mugvio-product-panel">
			<div class="options_group">
				<?php
				woocommerce_wp_checkbox(
					array(
						'id'          => 'mugvio_enabled',
						'label'       => __( 'Personalized mug', 'mugvio' ),
						'description' => __( 'Show the "Design your mug" editor on this product.', 'mugvio' ),
						'value'       => $enabled ? 'yes' : 'no',
						'cbvalue'     => 'yes',
					)
				);
				?>
			</div>

			<div class="options_group">
				<p class="form-field mugvio-heading"><strong><?php esc_html_e( 'Mug sizes and print area', 'mugvio' ); ?></strong></p>
				<?php foreach ( Mugvio_Product::sizes() as $size => $dims ) : ?>
					<?php $print = $config['print_sizes'][ $size ]; ?>
					<p class="form-field mugvio-size-row">
						<label>
							<input type="checkbox" name="mugvio_sizes[]" value="<?php echo esc_attr( $size ); ?>" <?php checked( in_array( $size, $config['sizes'], true ) ); ?> />
							<?php echo esc_html( self::size_label( $size ) ); ?>
						</label>
						<span class="mugvio-dims">
							<input type="number" step="0.05" min="4" max="12" name="mugvio_print[<?php echo esc_attr( $size ); ?>][w]" value="<?php echo esc_attr( $print['w'] ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: mug size. */ __( 'Print width in inches for %s', 'mugvio' ), self::size_label( $size ) ) ); ?>" />
							×
							<input type="number" step="0.05" min="1.5" max="6" name="mugvio_print[<?php echo esc_attr( $size ); ?>][h]" value="<?php echo esc_attr( $print['h'] ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: mug size. */ __( 'Print height in inches for %s', 'mugvio' ), self::size_label( $size ) ) ); ?>" />
							<?php esc_html_e( 'in', 'mugvio' ); ?>
							<span class="description">
								<?php
								/* translators: 1: width in inches, 2: height in inches, 3: width in pixels, 4: height in pixels. */
								echo esc_html( sprintf( __( 'Default %1$s × %2$s in (%3$d × %4$d px at 300 DPI)', 'mugvio' ), $dims['w'], $dims['h'], (int) round( $dims['w'] * 300 ), (int) round( $dims['h'] * 300 ) ) );
								?>
							</span>
						</span>
					</p>
				<?php endforeach; ?>
				<?php
				woocommerce_wp_select(
					array(
						'id'      => 'mugvio_default_size',
						'label'   => __( 'Default size', 'mugvio' ),
						'value'   => $config['default_size'],
						'options' => array(
							'11oz' => self::size_label( '11oz' ),
							'15oz' => self::size_label( '15oz' ),
						),
					)
				);
				woocommerce_wp_select(
					array(
						'id'      => 'mugvio_template',
						'label'   => __( 'Starting template', 'mugvio' ),
						'value'   => $config['template'],
						'options' => self::template_labels(),
					)
				);
				?>
			</div>

			<div class="options_group">
				<?php
				woocommerce_wp_checkbox(
					array(
						'id'          => 'mugvio_require_photo',
						'label'       => __( 'Photo required', 'mugvio' ),
						'description' => __( 'Shoppers must add at least one photo.', 'mugvio' ),
						'value'       => $config['require_photo'] ? 'yes' : 'no',
						'cbvalue'     => 'yes',
					)
				);
				woocommerce_wp_checkbox(
					array(
						'id'          => 'mugvio_require_text',
						'label'       => __( 'Text required', 'mugvio' ),
						'description' => __( 'Shoppers must add some text.', 'mugvio' ),
						'value'       => $config['require_text'] ? 'yes' : 'no',
						'cbvalue'     => 'yes',
					)
				);
				woocommerce_wp_text_input(
					array(
						'id'                => 'mugvio_max_chars',
						'label'             => __( 'Character limit per text', 'mugvio' ),
						'type'              => 'number',
						'value'             => (string) $config['max_chars'],
						'custom_attributes' => array(
							'min'  => '1',
							'max'  => '200',
							'step' => '1',
						),
					)
				);
				?>
			</div>

			<div class="options_group">
				<p class="form-field mugvio-heading">
					<strong><?php esc_html_e( 'Fonts', 'mugvio' ); ?></strong>
					<span class="description"><?php esc_html_e( 'Leave all unchecked to offer every font.', 'mugvio' ); ?></span>
				</p>
				<div class="mugvio-font-grid">
					<?php foreach ( $cats as $cat => $label ) : ?>
						<div class="mugvio-font-group" role="group" aria-labelledby="mugvio-fonts-<?php echo esc_attr( $cat ); ?>">
							<h4 id="mugvio-fonts-<?php echo esc_attr( $cat ); ?>"><?php echo esc_html( $label ); ?></h4>
							<?php foreach ( $fonts as $font ) : ?>
								<?php
								if ( $font['category'] !== $cat ) {
									continue;
								}
								?>
								<label><input type="checkbox" name="mugvio_fonts[]" value="<?php echo esc_attr( $font['id'] ); ?>" <?php checked( in_array( $font['id'], $config['fonts'], true ) ); ?> /> <?php echo esc_html( $font['name'] ); ?></label>
							<?php endforeach; ?>
						</div>
					<?php endforeach; ?>
				</div>
			</div>

			<div class="options_group">
				<?php
				woocommerce_wp_text_input(
					array(
						'id'          => 'mugvio_text_colors',
						'label'       => __( 'Text & clipart colors', 'mugvio' ),
						'value'       => implode( ', ', $config['text_colors'] ),
						'description' => __( 'Hex colors separated by commas.', 'mugvio' ),
						'class'       => 'mugvio-color-list',
					)
				);
				woocommerce_wp_checkbox(
					array(
						'id'          => 'mugvio_custom_color',
						'label'       => __( 'Any color', 'mugvio' ),
						'description' => __( 'Let shoppers pick any color, not only the list above.', 'mugvio' ),
						'value'       => $config['custom_color'] ? 'yes' : 'no',
						'cbvalue'     => 'yes',
					)
				);
				?>
				<p class="form-field">
					<label id="mugvio-styles-label"><?php esc_html_e( 'Mug styles', 'mugvio' ); ?></label>
					<span class="mugvio-checks" role="group" aria-labelledby="mugvio-styles-label">
						<?php foreach ( self::style_labels() as $style => $label ) : ?>
							<label class="mugvio-inline"><input type="checkbox" name="mugvio_mug_styles[]" value="<?php echo esc_attr( $style ); ?>" <?php checked( in_array( $style, $config['mug_styles'], true ) ); ?> /> <?php echo esc_html( $label ); ?></label>
						<?php endforeach; ?>
					</span>
				</p>
				<?php
				woocommerce_wp_text_input(
					array(
						'id'          => 'mugvio_mug_colors',
						'label'       => __( 'Inside & handle colors', 'mugvio' ),
						'value'       => implode( ', ', $config['mug_colors'] ),
						'description' => __( 'Hex colors separated by commas.', 'mugvio' ),
						'class'       => 'mugvio-color-list',
					)
				);
				?>
			</div>

			<?php self::variation_fields( $product, $config ); ?>
		</div>
		<?php
	}

	/**
	 * Variation mapping (variable products only).
	 *
	 * @param WC_Product|null      $product Product.
	 * @param array<string, mixed> $config  Config.
	 */
	private static function variation_fields( $product, $config ) {
		?>
		<div class="options_group show_if_variable">
			<p class="form-field mugvio-heading">
				<strong><?php esc_html_e( 'Link to variations', 'mugvio' ); ?></strong>
				<span class="description"><?php esc_html_e( 'When a shopper picks a variation, the mug preview follows (and the other way around). Save the product after adding attributes to see their values here.', 'mugvio' ); ?></span>
			</p>
			<?php
			$attributes = ( $product && $product->is_type( 'variable' ) ) ? $product->get_variation_attributes() : array();
			if ( ! $attributes ) {
				echo '<p class="form-field description">' . esc_html__( 'No variation attributes yet.', 'mugvio' ) . '</p></div>';
				return;
			}
			$options = array( '' => __( '— Not linked —', 'mugvio' ) );
			foreach ( array_keys( $attributes ) as $name ) {
				$options[ sanitize_title( $name ) ] = wc_attribute_label( $name, $product );
			}
			woocommerce_wp_select(
				array(
					'id'      => 'mugvio_var_size_attr',
					'label'   => __( 'Size attribute', 'mugvio' ),
					'value'   => $config['var_size_attr'],
					'options' => $options,
					'class'   => 'mugvio-attr-select',
				)
			);
			foreach ( $attributes as $name => $values ) :
				$key = sanitize_title( $name );
				?>
				<div class="mugvio-attr-map" data-for="mugvio_var_size_attr" data-attr="<?php echo esc_attr( $key ); ?>">
					<?php foreach ( $values as $value ) : ?>
						<p class="form-field">
							<label><?php echo esc_html( self::term_label( $name, $value ) ); ?></label>
							<select name="mugvio_var_size_map[<?php echo esc_attr( $key ); ?>][<?php echo esc_attr( $value ); ?>]">
								<option value=""><?php esc_html_e( '— Ignore —', 'mugvio' ); ?></option>
								<?php foreach ( array_keys( Mugvio_Product::sizes() ) as $size ) : ?>
									<option value="<?php echo esc_attr( $size ); ?>" <?php selected( isset( $config['var_size_map'][ $value ] ) && $key === $config['var_size_attr'] ? $config['var_size_map'][ $value ] : '', $size ); ?>><?php echo esc_html( self::size_label( $size ) ); ?></option>
								<?php endforeach; ?>
							</select>
						</p>
					<?php endforeach; ?>
				</div>
				<?php
			endforeach;

			woocommerce_wp_select(
				array(
					'id'      => 'mugvio_var_mug_attr',
					'label'   => __( 'Mug color attribute', 'mugvio' ),
					'value'   => $config['var_mug_attr'],
					'options' => $options,
					'class'   => 'mugvio-attr-select',
				)
			);
		foreach ( $attributes as $name => $values ) :
			$key = sanitize_title( $name );
			?>
				<div class="mugvio-attr-map" data-for="mugvio_var_mug_attr" data-attr="<?php echo esc_attr( $key ); ?>">
				<?php foreach ( $values as $value ) : ?>
						<?php
						$current = ( $key === $config['var_mug_attr'] && isset( $config['var_mug_map'][ $value ] ) ) ? $config['var_mug_map'][ $value ] : array(
							'style' => '',
							'color' => '',
						);
						?>
						<p class="form-field">
							<label><?php echo esc_html( self::term_label( $name, $value ) ); ?></label>
							<select name="mugvio_var_mug_map[<?php echo esc_attr( $key ); ?>][<?php echo esc_attr( $value ); ?>][style]">
								<option value=""><?php esc_html_e( '— Ignore —', 'mugvio' ); ?></option>
								<?php foreach ( self::style_labels() as $style => $label ) : ?>
									<option value="<?php echo esc_attr( $style ); ?>" <?php selected( $current['style'], $style ); ?>><?php echo esc_html( $label ); ?></option>
								<?php endforeach; ?>
							</select>
							<input type="text" class="short" placeholder="#E11D48" name="mugvio_var_mug_map[<?php echo esc_attr( $key ); ?>][<?php echo esc_attr( $value ); ?>][color]" value="<?php echo esc_attr( $current['color'] ); ?>" aria-label="<?php esc_attr_e( 'Accent color', 'mugvio' ); ?>" />
						</p>
					<?php endforeach; ?>
				</div>
			<?php endforeach; ?>
		</div>
		<?php
	}

	/**
	 * Label of an attribute value (term name for taxonomy attributes).
	 *
	 * @param string $attribute Attribute name.
	 * @param string $value     Value / slug.
	 * @return string
	 */
	private static function term_label( $attribute, $value ) {
		if ( taxonomy_exists( $attribute ) ) {
			$term = get_term_by( 'slug', $value, $attribute );
			if ( $term && ! is_wp_error( $term ) ) {
				return $term->name;
			}
		}
		return $value;
	}

	/**
	 * Saves the panel. WooCommerce verifies the product edit nonce and capability before this hook.
	 *
	 * @param WC_Product $product Product being saved.
	 */
	public static function save( $product ) {
		if ( ! current_user_can( 'edit_product', $product->get_id() ) ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verified by WooCommerce (woocommerce_meta_nonce) before this action runs.
		$post = wp_unslash( $_POST );

		$print = array();
		if ( isset( $post['mugvio_print'] ) && is_array( $post['mugvio_print'] ) ) {
			foreach ( $post['mugvio_print'] as $size => $dims ) {
				$print[ sanitize_key( $size ) ] = array(
					'w' => isset( $dims['w'] ) ? (float) $dims['w'] : 0,
					'h' => isset( $dims['h'] ) ? (float) $dims['h'] : 0,
				);
			}
		}

		$size_attr = isset( $post['mugvio_var_size_attr'] ) ? sanitize_title( $post['mugvio_var_size_attr'] ) : '';
		$mug_attr  = isset( $post['mugvio_var_mug_attr'] ) ? sanitize_title( $post['mugvio_var_mug_attr'] ) : '';
		$size_map  = ( $size_attr && isset( $post['mugvio_var_size_map'][ $size_attr ] ) ) ? array_filter( (array) $post['mugvio_var_size_map'][ $size_attr ] ) : array();
		$mug_map   = ( $mug_attr && isset( $post['mugvio_var_mug_map'][ $mug_attr ] ) ) ? (array) $post['mugvio_var_mug_map'][ $mug_attr ] : array();

		$config = Mugvio_Product::sanitize_config(
			array(
				'sizes'         => isset( $post['mugvio_sizes'] ) ? array_map( 'sanitize_key', (array) $post['mugvio_sizes'] ) : array(),
				'default_size'  => isset( $post['mugvio_default_size'] ) ? sanitize_key( $post['mugvio_default_size'] ) : '11oz',
				'print_sizes'   => $print,
				'template'      => isset( $post['mugvio_template'] ) ? sanitize_key( $post['mugvio_template'] ) : 'name',
				'require_photo' => isset( $post['mugvio_require_photo'] ),
				'require_text'  => isset( $post['mugvio_require_text'] ),
				'max_chars'     => isset( $post['mugvio_max_chars'] ) ? absint( $post['mugvio_max_chars'] ) : 40,
				'fonts'         => isset( $post['mugvio_fonts'] ) ? array_map( 'sanitize_key', (array) $post['mugvio_fonts'] ) : array(),
				'text_colors'   => isset( $post['mugvio_text_colors'] ) ? sanitize_text_field( $post['mugvio_text_colors'] ) : '',
				'custom_color'  => isset( $post['mugvio_custom_color'] ),
				'mug_styles'    => isset( $post['mugvio_mug_styles'] ) ? array_map( 'sanitize_key', (array) $post['mugvio_mug_styles'] ) : array(),
				'mug_colors'    => isset( $post['mugvio_mug_colors'] ) ? sanitize_text_field( $post['mugvio_mug_colors'] ) : '',
				'var_size_attr' => $size_attr,
				'var_size_map'  => $size_map,
				'var_mug_attr'  => $mug_attr,
				'var_mug_map'   => $mug_map,
			)
		);
		// phpcs:enable

		$enabled = isset( $post['mugvio_enabled'] ) && 'yes' === $post['mugvio_enabled'];
		$product->update_meta_data( Mugvio_Product::META_ENABLED, $enabled ? 'yes' : 'no' );
		$product->update_meta_data( Mugvio_Product::META_CONFIG, $config );
	}
}
