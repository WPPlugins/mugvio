<?php
/**
 * Admin menu, settings page, quick start guide and clipart library.
 *
 * @package Mugvio
 */

defined( 'ABSPATH' ) || exit;

/**
 * Mugvio admin screens. Freemius adds Account / Upgrade pages under the same menu.
 */
final class Mugvio_Admin {

	/**
	 * Menu slug (must match the Freemius `menu.slug`).
	 */
	const MENU_SLUG = 'mugvio';

	/**
	 * User meta: the shop manager hid the "Explore Pro" link.
	 */
	const META_PRO_HIDDEN = 'mugvio_hide_pro_link';

	/**
	 * User meta: the shop manager hid the feedback card.
	 */
	const META_FEEDBACK_HIDDEN = 'mugvio_hide_feedback';

	/**
	 * WordPress.org links: write a review, open a support topic (feature requests / help).
	 */
	const URL_REVIEW  = 'https://wordpress.org/support/plugin/mugvio/reviews/#new-post';
	const URL_FORUM   = 'https://wordpress.org/support/plugin/mugvio/#new-topic-0';
	const URL_SUPPORT = 'https://wordpress.org/support/plugin/mugvio/';

	/**
	 * Option: the quick start guide was dismissed.
	 */
	const OPTION_GUIDE = 'mugvio_guide_dismissed';

	/**
	 * Settings page hook suffix.
	 *
	 * @var string
	 */
	private $hook = '';

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_filter( 'plugin_action_links_' . MUGVIO_BASENAME, array( $this, 'action_links' ) );
		add_filter( 'plugin_row_meta', array( $this, 'row_meta' ), 10, 2 );
		foreach ( array( 'create_sample', 'clipart_upload', 'clipart_delete', 'hide_pro', 'hide_guide', 'hide_feedback' ) as $action ) {
			add_action( 'admin_post_mugvio_' . $action, array( $this, 'handle_' . $action ) );
		}
	}

	/**
	 * Adds the top-level "Mugvio" menu.
	 */
	public function register_menu() {
		$this->hook = (string) add_menu_page(
			__( 'Mugvio', 'mugvio' ),
			__( 'Mugvio', 'mugvio' ),
			'manage_woocommerce',
			self::MENU_SLUG,
			array( $this, 'render' ),
			'dashicons-coffee',
			56
		);
		add_submenu_page( self::MENU_SLUG, __( 'Mugvio Settings', 'mugvio' ), __( 'Settings', 'mugvio' ), 'manage_woocommerce', self::MENU_SLUG, array( $this, 'render' ) );
	}

	/**
	 * Registers the settings option.
	 */
	public function register_settings() {
		register_setting(
			'mugvio_settings',
			Mugvio_Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize' ),
				'default'           => Mugvio_Settings::defaults(),
			)
		);
	}

	/**
	 * Sanitizes settings. Values of tabs not shown in the form are kept.
	 *
	 * @param mixed $input Submitted values.
	 * @return array<string, mixed>
	 */
	public function sanitize( $input ) {
		$current = Mugvio_Settings::all();
		$input   = is_array( $input ) ? $input : array();
		$out     = $current;
		$tab     = isset( $input['_tab'] ) ? sanitize_key( $input['_tab'] ) : 'general';

		if ( 'general' === $tab ) {
			$accent                 = isset( $input['accent_color'] ) ? sanitize_hex_color( $input['accent_color'] ) : '';
			$out['accent_color']    = $accent ? $accent : '';
			$out['corner_radius']   = isset( $input['corner_radius'] ) && in_array( $input['corner_radius'], array( 'sharp', 'rounded', 'pill' ), true ) ? $input['corner_radius'] : 'rounded';
			$out['panel_theme']     = isset( $input['panel_theme'] ) && in_array( $input['panel_theme'], array( 'light', 'dark', 'auto' ), true ) ? $input['panel_theme'] : 'light';
			$out['editor_position'] = isset( $input['editor_position'] ) && in_array( $input['editor_position'], array( 'gallery', 'after_summary', 'before_add_to_cart', 'shortcode_only' ), true ) ? $input['editor_position'] : 'gallery';
		} elseif ( 'uploads' === $tab ) {
			$out['max_upload_mb']       = isset( $input['max_upload_mb'] ) ? min( 50, max( 1, absint( $input['max_upload_mb'] ) ) ) : 15;
			$out['uploads_per_hour']    = isset( $input['uploads_per_hour'] ) ? min( 500, max( 1, absint( $input['uploads_per_hour'] ) ) ) : 30;
			$out['retention_days']      = isset( $input['retention_days'] ) ? min( 365, max( 1, absint( $input['retention_days'] ) ) ) : 30;
			$out['delete_on_uninstall'] = ! empty( $input['delete_on_uninstall'] );
		}
		/**
		 * Filters sanitized settings (extensions sanitize their own keys).
		 *
		 * @param array<string, mixed> $out   Sanitized settings.
		 * @param array<string, mixed> $input Submitted values.
		 * @param string               $tab   Settings tab.
		 */
		return apply_filters( 'mugvio_sanitize_settings', $out, $input, $tab );
	}

	/**
	 * Loads admin assets on Mugvio screens and the product editor.
	 *
	 * @param string $hook Current admin page.
	 */
	public function enqueue( $hook ) {
		$screen  = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$product = $screen && 'product' === $screen->id;
		if ( $hook !== $this->hook && ! $product ) {
			return;
		}
		wp_enqueue_style( 'mugvio-admin', MUGVIO_URL . 'assets/css/mugvio-admin.css', array( 'wp-color-picker' ), MUGVIO_VERSION );
		wp_enqueue_script( 'mugvio-admin', MUGVIO_URL . 'assets/js/mugvio-admin.js', array( 'wp-color-picker' ), MUGVIO_VERSION, true );
		if ( $hook === $this->hook && 'fonts' === $this->current_tab() ) {
			wp_add_inline_style( 'mugvio-admin', $this->font_face_css() );
		}
	}

	/**
	 * Adds a "Settings" link on the Plugins screen.
	 *
	 * @param string[] $links Existing links.
	 * @return string[]
	 */
	public function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( $this->url() ) . '">' . esc_html__( 'Settings', 'mugvio' ) . '</a>' );
		return $links;
	}

	/**
	 * Adds review / feature request / support links below the plugin description on the Plugins screen.
	 *
	 * @param string[] $links Existing meta links.
	 * @param string   $file  Plugin basename of the row.
	 * @return string[]
	 */
	public function row_meta( $links, $file ) {
		if ( MUGVIO_BASENAME !== $file ) {
			return $links;
		}
		$links[] = '<a href="' . esc_url( self::URL_REVIEW ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Rate Mugvio ★★★★★', 'mugvio' ) . '</a>';
		$links[] = '<a href="' . esc_url( self::URL_FORUM ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Request a feature', 'mugvio' ) . '</a>';
		$links[] = '<a href="' . esc_url( self::URL_SUPPORT ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Support', 'mugvio' ) . '</a>';
		return $links;
	}

	/**
	 * Settings page URL.
	 *
	 * @param string $tab Tab.
	 * @return string
	 */
	private function url( $tab = '' ) {
		$url = admin_url( 'admin.php?page=' . self::MENU_SLUG );
		return $tab ? add_query_arg( 'tab', $tab, $url ) : $url;
	}

	/**
	 * Current tab.
	 *
	 * @return string
	 */
	private function current_tab() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation parameter.
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'general';
		return in_array( $tab, array( 'general', 'uploads', 'fonts', 'clipart' ), true ) ? $tab : 'general';
	}

	/**
	 * Settings screen.
	 */
	public function render() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'mugvio' ) );
		}
		$tab  = $this->current_tab();
		$tabs = array(
			'general' => __( 'Appearance', 'mugvio' ),
			'uploads' => __( 'Uploads & privacy', 'mugvio' ),
			'fonts'   => __( 'Fonts', 'mugvio' ),
			'clipart' => __( 'Clipart', 'mugvio' ),
		);
		?>
		<div class="wrap mugvio-admin">
			<header class="mugvio-admin__head">
				<div class="mugvio-admin__brand">
					<img src="<?php echo esc_url( MUGVIO_URL . 'assets/mugs/mugvio-mark.svg' ); ?>" width="40" height="40" alt="" />
					<div>
						<h1><?php esc_html_e( 'Mugvio', 'mugvio' ); ?></h1>
						<p><?php esc_html_e( 'Personalized mugs with a live preview and print-ready files.', 'mugvio' ); ?></p>
					</div>
				</div>
			</header>
			<?php $this->render_notices(); ?>
			<?php $this->render_guide(); ?>
			<?php $this->render_pro_card(); ?>
			<nav class="nav-tab-wrapper mugvio-admin__tabs" aria-label="<?php esc_attr_e( 'Mugvio settings sections', 'mugvio' ); ?>">
				<?php foreach ( $tabs as $id => $label ) : ?>
					<a href="<?php echo esc_url( $this->url( $id ) ); ?>" class="nav-tab <?php echo $tab === $id ? 'nav-tab-active' : ''; ?>" <?php echo $tab === $id ? 'aria-current="page"' : ''; ?>><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
			</nav>
			<div class="mugvio-admin__body">
				<?php
				if ( 'fonts' === $tab ) {
					$this->render_fonts();
				} elseif ( 'clipart' === $tab ) {
					$this->render_clipart();
				} else {
					$this->render_form( $tab );
				}
				?>
			</div>
			<?php $this->render_feedback(); ?>
		</div>
		<?php
	}

	/**
	 * Quiet, dismissible card at the bottom of the settings page: review, feature request, help.
	 * All links open the plugin's WordPress.org pages; nothing is sent from the site.
	 */
	private function render_feedback() {
		if ( get_user_meta( get_current_user_id(), self::META_FEEDBACK_HIDDEN, true ) ) {
			return;
		}
		$hide = wp_nonce_url( admin_url( 'admin-post.php?action=mugvio_hide_feedback' ), 'mugvio_hide_feedback' );
		?>
		<section class="mugvio-feedback" aria-labelledby="mugvio-feedback-title">
			<a class="mugvio-feedback__hide" href="<?php echo esc_url( $hide ); ?>" aria-label="<?php esc_attr_e( 'Hide this card', 'mugvio' ); ?>">&times;</a>
			<div class="mugvio-feedback__text">
				<h2 id="mugvio-feedback-title"><?php esc_html_e( 'Enjoying Mugvio?', 'mugvio' ); ?></h2>
				<p><?php esc_html_e( 'A short review on WordPress.org helps other shops find Mugvio. Missing something? Tell us which feature you would like next.', 'mugvio' ); ?></p>
			</div>
			<p class="mugvio-feedback__actions">
				<a class="button button-primary" href="<?php echo esc_url( self::URL_REVIEW ); ?>" target="_blank" rel="noopener noreferrer"><span aria-hidden="true">★</span> <?php esc_html_e( 'Leave a review', 'mugvio' ); ?></a>
				<a class="button" href="<?php echo esc_url( self::URL_FORUM ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Request a feature', 'mugvio' ); ?></a>
				<a class="button-link" href="<?php echo esc_url( self::URL_SUPPORT ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Get help', 'mugvio' ); ?></a>
			</p>
		</section>
		<?php
	}

	/**
	 * Result notices after admin-post actions.
	 */
	private function render_notices() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only selects which fixed message to show.
		$msg      = isset( $_GET['mugvio_msg'] ) ? sanitize_key( wp_unslash( $_GET['mugvio_msg'] ) ) : '';
		$messages = array(
			'sample'          => array( 'success', __( 'Your sample mug product is ready. Open it to see the editor in action.', 'mugvio' ) ),
			'clipart_added'   => array( 'success', __( 'Clipart added.', 'mugvio' ) ),
			'clipart_deleted' => array( 'success', __( 'Clipart removed.', 'mugvio' ) ),
			'clipart_error'   => array( 'error', __( 'The clipart could not be added. Please use a PNG file (or a simple SVG if you are an administrator).', 'mugvio' ) ),
			'error'           => array( 'error', __( 'Something went wrong. Please try again.', 'mugvio' ) ),
		);
		if ( isset( $messages[ $msg ] ) ) {
			printf( '<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>', esc_attr( $messages[ $msg ][0] ), esc_html( $messages[ $msg ][1] ) );
		}
	}

	/**
	 * The single, dismissible Pro card (only on this page, only for non-paying users).
	 * Shows a short looping video of the Pro 3D view.
	 */
	private function render_pro_card() {
		if ( get_user_meta( get_current_user_id(), self::META_PRO_HIDDEN, true ) || ! function_exists( 'mugvio_fs' ) || ! mugvio_fs()->is_not_paying() ) {
			return;
		}
		$hide      = wp_nonce_url( admin_url( 'admin-post.php?action=mugvio_hide_pro' ), 'mugvio_hide_pro' );
		$trial_url = '';
		if ( method_exists( mugvio_fs(), 'has_trial_plan' ) && mugvio_fs()->has_trial_plan() && ! mugvio_fs()->is_trial_utilized() ) {
			$trial_url = mugvio_fs()->get_trial_url();
		}
		?>
		<section class="mugvio-pro" aria-labelledby="mugvio-pro-title">
			<a class="mugvio-pro__hide" href="<?php echo esc_url( $hide ); ?>" aria-label="<?php esc_attr_e( 'Hide this card', 'mugvio' ); ?>">&times;</a>
			<div class="mugvio-pro__media">
				<video class="mugvio-pro__video" src="<?php echo esc_url( MUGVIO_URL . 'assets/images/pro-3d-preview.mp4' ); ?>" poster="<?php echo esc_url( MUGVIO_URL . 'assets/images/pro-3d-preview.jpg' ); ?>" autoplay muted loop playsinline preload="metadata" aria-hidden="true"></video>
			</div>
			<div class="mugvio-pro__body">
				<h2 id="mugvio-pro-title"><?php esc_html_e( 'Let shoppers spin their mug in 3D', 'mugvio' ); ?></h2>
				<p><?php esc_html_e( 'With Mugvio Pro, customers see their own design on a realistic 3D mug, turn it with a finger and zoom in — the moment they fall in love with it.', 'mugvio' ); ?></p>
				<ul>
					<li><?php esc_html_e( '3D mug view and auto-rotating showcase', 'mugvio' ); ?></li>
					<li><?php esc_html_e( '"Save image" for shoppers to share their mug', 'mugvio' ); ?></li>
					<li><?php esc_html_e( '12 extra templates and your own fonts', 'mugvio' ); ?></li>
					<li><?php esc_html_e( 'PDF print files and bulk ZIP downloads', 'mugvio' ); ?></li>
				</ul>
				<p class="mugvio-pro__actions">
					<a class="button button-primary" href="<?php echo esc_url( mugvio_fs()->get_upgrade_url() ); ?>"><?php esc_html_e( 'Explore Pro', 'mugvio' ); ?></a>
					<?php if ( $trial_url ) : ?>
						<a class="button" href="<?php echo esc_url( $trial_url ); ?>"><?php esc_html_e( 'Try Pro free for 7 days', 'mugvio' ); ?></a>
					<?php endif; ?>
				</p>
			</div>
		</section>
		<?php
	}

	/**
	 * Products with Mugvio enabled.
	 *
	 * @return int[]
	 */
	private function mug_products() {
		// phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Admin-only, limited query.
		return get_posts(
			array(
				'post_type'      => 'product',
				'post_status'    => array( 'publish', 'draft', 'private' ),
				'posts_per_page' => 5,
				'fields'         => 'ids',
				'meta_key'       => Mugvio_Product::META_ENABLED,
				'meta_value'     => 'yes',
			)
		);
		// phpcs:enable WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value
	}

	/**
	 * Quick start guide: "Create your first personalized mug".
	 */
	private function render_guide() {
		if ( get_option( self::OPTION_GUIDE ) ) {
			return;
		}
		$products = $this->mug_products();
		$first    = $products ? (int) $products[0] : 0;
		$sample   = wp_nonce_url( admin_url( 'admin-post.php?action=mugvio_create_sample' ), 'mugvio_create_sample' );
		$hide     = wp_nonce_url( admin_url( 'admin-post.php?action=mugvio_hide_guide' ), 'mugvio_hide_guide' );
		$steps    = array(
			array(
				'done'  => (bool) $products,
				'title' => __( 'Create your first personalized mug', 'mugvio' ),
				'text'  => __( 'Create a ready-made sample product, or open any product and tick "Personalized mug" in the Mugvio tab.', 'mugvio' ),
				'links' => $products
					? array( array( get_edit_post_link( $first, 'url' ), __( 'Edit product', 'mugvio' ) ) )
					: array(
						array( $sample, __( 'Create a sample mug product', 'mugvio' ), true ),
						array( admin_url( 'edit.php?post_type=product' ), __( 'Choose a product', 'mugvio' ) ),
					),
			),
			array(
				'done'  => false,
				'title' => __( 'Make it match your store', 'mugvio' ),
				'text'  => __( 'Pick the accent color, corner style and where the editor appears.', 'mugvio' ),
				'links' => array( array( $this->url( 'general' ), __( 'Appearance settings', 'mugvio' ) ) ),
			),
			array(
				'done'  => false,
				'title' => __( 'Try it like a customer', 'mugvio' ),
				'text'  => __( 'Design a mug, add it to the cart and place a test order. The print file waits for you on the order screen.', 'mugvio' ),
				'links' => $first ? array( array( get_permalink( $first ), __( 'View the product', 'mugvio' ) ) ) : array(),
			),
		);
		?>
		<section class="mugvio-guide" aria-labelledby="mugvio-guide-title">
			<div class="mugvio-guide__head">
				<h2 id="mugvio-guide-title"><?php esc_html_e( 'Quick start', 'mugvio' ); ?></h2>
				<a class="mugvio-guide__hide" href="<?php echo esc_url( $hide ); ?>"><?php esc_html_e( 'Hide guide', 'mugvio' ); ?></a>
			</div>
			<ol class="mugvio-guide__steps">
				<?php foreach ( $steps as $i => $step ) : ?>
					<li class="<?php echo $step['done'] ? 'is-done' : ''; ?>">
						<span class="mugvio-guide__num" aria-hidden="true"><?php echo $step['done'] ? '&#10003;' : esc_html( (string) ( $i + 1 ) ); ?></span>
						<div>
							<h3><?php echo esc_html( $step['title'] ); ?><?php echo $step['done'] ? ' <span class="screen-reader-text">' . esc_html__( '(done)', 'mugvio' ) . '</span>' : ''; ?></h3>
							<p><?php echo esc_html( $step['text'] ); ?></p>
							<p class="mugvio-guide__links">
								<?php foreach ( $step['links'] as $link ) : ?>
									<a class="button <?php echo ! empty( $link[2] ) ? 'button-primary' : ''; ?>" href="<?php echo esc_url( $link[0] ); ?>"><?php echo esc_html( $link[1] ); ?></a>
								<?php endforeach; ?>
							</p>
						</div>
					</li>
				<?php endforeach; ?>
			</ol>
		</section>
		<?php
	}

	/**
	 * Appearance and Uploads & privacy forms.
	 *
	 * @param string $tab Tab.
	 */
	private function render_form( $tab ) {
		$s    = Mugvio_Settings::all();
		$name = Mugvio_Settings::OPTION;
		?>
		<form method="post" action="options.php" class="mugvio-form">
			<?php settings_fields( 'mugvio_settings' ); ?>
			<input type="hidden" name="<?php echo esc_attr( $name ); ?>[_tab]" value="<?php echo esc_attr( $tab ); ?>" />
			<?php if ( 'general' === $tab ) : ?>
				<div class="mugvio-card">
					<h2><?php esc_html_e( 'Editor look', 'mugvio' ); ?></h2>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><label for="mugvio-accent"><?php esc_html_e( 'Accent color', 'mugvio' ); ?></label></th>
							<td>
								<input type="text" id="mugvio-accent" class="mugvio-color" name="<?php echo esc_attr( $name ); ?>[accent_color]" value="<?php echo esc_attr( $s['accent_color'] ); ?>" />
								<p class="description"><?php esc_html_e( 'Leave empty to use your theme’s accent color.', 'mugvio' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Corners', 'mugvio' ); ?></th>
							<td>
								<?php
								$this->choices(
									$name . '[corner_radius]',
									$s['corner_radius'],
									array(
										'sharp'   => array( __( 'Sharp', 'mugvio' ), '' ),
										'rounded' => array( __( 'Rounded', 'mugvio' ), '' ),
										'pill'    => array( __( 'Extra round', 'mugvio' ), '' ),
									),
									__( 'Corners', 'mugvio' )
								);
								?>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Panel', 'mugvio' ); ?></th>
							<td>
								<?php
								$this->choices(
									$name . '[panel_theme]',
									$s['panel_theme'],
									array(
										'light' => array( __( 'Light', 'mugvio' ), '' ),
										'dark'  => array( __( 'Dark', 'mugvio' ), '' ),
										'auto'  => array( __( 'Match device', 'mugvio' ), '' ),
									),
									__( 'Panel', 'mugvio' )
								);
								?>
							</td>
						</tr>
					</table>
				</div>
				<div class="mugvio-card">
					<h2><?php esc_html_e( 'Editor position on the product page', 'mugvio' ); ?></h2>
					<?php
					$this->choices(
						$name . '[editor_position]',
						$s['editor_position'],
						array(
							'gallery'            => array( __( 'Instead of the product images', 'mugvio' ), __( 'Recommended. The live mug preview takes the place of the gallery, next to the price and Add to cart.', 'mugvio' ) ),
							'after_summary'      => array( __( 'Full width below the product summary', 'mugvio' ), __( 'Best for wide layouts.', 'mugvio' ) ),
							'before_add_to_cart' => array( __( 'Above the Add to cart button', 'mugvio' ), __( 'Inside the product summary column.', 'mugvio' ) ),
							'shortcode_only'     => array( __( 'Only where I place the shortcode', 'mugvio' ), __( 'Use [mugvio_designer] or [mugvio_designer product_id="123"].', 'mugvio' ) ),
						),
						__( 'Editor position on the product page', 'mugvio' ),
						true
					);
					?>
				</div>
				<?php
				/**
				 * Fires after the Appearance settings cards.
				 *
				 * @param array<string, mixed> $s    Settings.
				 * @param string               $name Option name for field names.
				 */
				do_action( 'mugvio_settings_general_after', $s, $name );
				?>
			<?php else : ?>
				<div class="mugvio-card">
					<h2><?php esc_html_e( 'Customer photos', 'mugvio' ); ?></h2>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><label for="mugvio-max"><?php esc_html_e( 'Maximum photo size', 'mugvio' ); ?></label></th>
							<td><input type="number" id="mugvio-max" min="1" max="50" class="small-text" name="<?php echo esc_attr( $name ); ?>[max_upload_mb]" value="<?php echo esc_attr( (string) $s['max_upload_mb'] ); ?>" /> <?php esc_html_e( 'MB', 'mugvio' ); ?>
								<p class="description"><?php esc_html_e( 'Large photos are resized in the browser before upload, so most phone photos stay well below this.', 'mugvio' ); ?></p></td>
						</tr>
						<tr>
							<th scope="row"><label for="mugvio-rate"><?php esc_html_e( 'Uploads per visitor per hour', 'mugvio' ); ?></label></th>
							<td><input type="number" id="mugvio-rate" min="1" max="500" class="small-text" name="<?php echo esc_attr( $name ); ?>[uploads_per_hour]" value="<?php echo esc_attr( (string) $s['uploads_per_hour'] ); ?>" />
								<p class="description"><?php esc_html_e( 'Protects your server from abuse.', 'mugvio' ); ?></p></td>
						</tr>
					</table>
				</div>
				<div class="mugvio-card">
					<h2><?php esc_html_e( 'Privacy', 'mugvio' ); ?></h2>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><label for="mugvio-retention"><?php esc_html_e( 'Delete unused designs after', 'mugvio' ); ?></label></th>
							<td><input type="number" id="mugvio-retention" min="1" max="365" class="small-text" name="<?php echo esc_attr( $name ); ?>[retention_days]" value="<?php echo esc_attr( (string) $s['retention_days'] ); ?>" /> <?php esc_html_e( 'days', 'mugvio' ); ?>
								<p class="description"><?php esc_html_e( 'Photos and designs that never became an order are removed automatically. Designs in orders are kept with the order.', 'mugvio' ); ?></p></td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'When deleting the plugin', 'mugvio' ); ?></th>
							<td><label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[delete_on_uninstall]" value="1" <?php checked( $s['delete_on_uninstall'] ); ?> /> <?php esc_html_e( 'Also delete all Mugvio data (settings, customer photos, previews and print files)', 'mugvio' ); ?></label></td>
						</tr>
					</table>
				</div>
			<?php endif; ?>
			<?php submit_button(); ?>
		</form>
		<?php
	}

	/**
	 * Radio "cards".
	 *
	 * @param string                                  $name    Field name.
	 * @param string                                  $current Current value.
	 * @param array<string, array{0:string,1:string}> $options Value => [label, description].
	 * @param string                                  $legend  Group label.
	 * @param bool                                    $stack   One per row.
	 */
	private function choices( $name, $current, $options, $legend, $stack = false ) {
		echo '<fieldset class="mugvio-choices' . ( $stack ? ' is-stacked' : '' ) . '"><legend class="screen-reader-text">' . esc_html( $legend ) . '</legend>';
		foreach ( $options as $value => $info ) {
			printf(
				'<label class="mugvio-choice"><input type="radio" name="%1$s" value="%2$s" %3$s /><span><strong>%4$s</strong>%5$s</span></label>',
				esc_attr( $name ),
				esc_attr( $value ),
				checked( $current, $value, false ),
				esc_html( $info[0] ),
				$info[1] ? '<small>' . esc_html( $info[1] ) . '</small>' : ''
			);
		}
		echo '</fieldset>';
	}

	/**
	 * CSS font-face rules for the font preview grid (Latin subset only).
	 *
	 * @return string
	 */
	private function font_face_css() {
		$css = '';
		foreach ( Mugvio_Design::fonts() as $font ) {
			foreach ( $font['faces'] as $face ) {
				if ( 'latin' === $face['subset'] && 400 === (int) $face['weight'] ) {
					$css .= sprintf( '@font-face{font-family:"Mugvio %1$s";src:url("%2$s") format("woff2");font-display:swap;}', esc_attr( $font['id'] ), esc_url( preg_match( '#^(https?:)?//#', $face['file'] ) ? $face['file'] : MUGVIO_URL . 'assets/fonts/' . $face['file'] ) );
				}
			}
		}
		return $css;
	}

	/**
	 * Fonts tab: bundled library.
	 */
	private function render_fonts() {
		$labels = array(
			'latin'     => __( 'Latin', 'mugvio' ),
			'latin-ext' => __( 'Extended Latin (Turkish, Polish …)', 'mugvio' ),
			'japanese'  => __( 'Japanese', 'mugvio' ),
		);
		?>
		<div class="mugvio-card">
			<h2><?php esc_html_e( 'Font library', 'mugvio' ); ?></h2>
			<p><?php esc_html_e( 'All fonts are open-licensed (SIL Open Font License), included with the plugin and loaded only when a shopper uses them. Choose which fonts each product offers in its Mugvio tab.', 'mugvio' ); ?></p>
			<ul class="mugvio-fonts">
				<?php foreach ( Mugvio_Design::fonts() as $font ) : ?>
					<li>
						<span class="mugvio-fonts__sample" style="font-family:'Mugvio <?php echo esc_attr( $font['id'] ); ?>', sans-serif">Best Mom Ever</span>
						<strong><?php echo esc_html( $font['name'] ); ?></strong>
						<span class="mugvio-fonts__meta">
							<?php
							echo esc_html(
								implode(
									' · ',
									array_map(
										static function ( $script ) use ( $labels ) {
											return isset( $labels[ $script ] ) ? $labels[ $script ] : $script;
										},
										$font['scripts']
									)
								)
							);
							?>
						</span>
					</li>
				<?php endforeach; ?>
			</ul>
		</div>
		<?php
		/**
		 * Fires after the font library on the Fonts tab.
		 */
		do_action( 'mugvio_settings_fonts_after' );
	}

	/**
	 * Clipart tab: starter set + custom uploads.
	 */
	private function render_clipart() {
		$catalog = Mugvio_Clipart::bundled();
		$custom  = Mugvio_Clipart::custom();
		?>
		<div class="mugvio-card">
			<h2><?php esc_html_e( 'Add your own clipart', 'mugvio' ); ?></h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data" class="mugvio-upload">
				<?php wp_nonce_field( 'mugvio_clipart_upload' ); ?>
				<input type="hidden" name="action" value="mugvio_clipart_upload" />
				<p>
					<label for="mugvio-clip-file"><?php esc_html_e( 'File', 'mugvio' ); ?></label>
					<input type="file" id="mugvio-clip-file" name="clipart" accept="<?php echo current_user_can( 'manage_options' ) ? 'image/png,image/svg+xml,.svg' : 'image/png'; ?>" required />
				</p>
				<p>
					<label for="mugvio-clip-name"><?php esc_html_e( 'Name', 'mugvio' ); ?></label>
					<input type="text" id="mugvio-clip-name" name="name" maxlength="60" class="regular-text" />
				</p>
				<p>
					<label for="mugvio-clip-cat"><?php esc_html_e( 'Category', 'mugvio' ); ?></label>
					<select id="mugvio-clip-cat" name="category">
						<option value="custom"><?php esc_html_e( 'My clipart', 'mugvio' ); ?></option>
						<?php foreach ( $catalog['categories'] as $cat ) : ?>
							<option value="<?php echo esc_attr( $cat['id'] ); ?>"><?php echo esc_html( $cat['name'] ); ?></option>
						<?php endforeach; ?>
					</select>
				</p>
				<p class="description">
					<?php
					echo esc_html(
						current_user_can( 'manage_options' )
							? __( 'PNG with a transparent background, or SVG. SVG files are cleaned for security; SVGs drawn with "currentColor" can be recolored by shoppers.', 'mugvio' )
							: __( 'PNG with a transparent background.', 'mugvio' )
					);
					?>
				</p>
				<?php submit_button( __( 'Add clipart', 'mugvio' ), 'primary', 'submit', false ); ?>
			</form>
		</div>

		<?php if ( $custom ) : ?>
			<div class="mugvio-card">
				<h2><?php esc_html_e( 'Your clipart', 'mugvio' ); ?></h2>
				<ul class="mugvio-clipart">
					<?php foreach ( $custom as $item ) : ?>
						<li>
							<img src="<?php echo esc_url( Mugvio_Clipart::custom_url( $item ) ); ?>" alt="" />
							<span><?php echo esc_html( $item['name'] ); ?></span>
							<a class="button-link button-link-delete" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=mugvio_clipart_delete&id=' . rawurlencode( $item['id'] ) ), 'mugvio_clipart_delete' ) ); ?>"><?php esc_html_e( 'Remove', 'mugvio' ); ?><span class="screen-reader-text"> <?php echo esc_html( $item['name'] ); ?></span></a>
						</li>
					<?php endforeach; ?>
				</ul>
			</div>
		<?php endif; ?>

		<div class="mugvio-card">
			<h2><?php esc_html_e( 'Starter set', 'mugvio' ); ?></h2>
			<ul class="mugvio-clipart">
				<?php foreach ( $catalog['items'] as $item ) : ?>
					<li><img src="<?php echo esc_url( MUGVIO_URL . 'assets/clipart/' . $item['file'] ); ?>" alt="" /><span><?php echo esc_html( $item['name'] ); ?></span></li>
				<?php endforeach; ?>
			</ul>
		</div>
		<?php
	}

	/**
	 * Redirects back to the settings page with a message.
	 *
	 * @param string $msg Message key.
	 * @param string $tab Tab.
	 */
	private function back( $msg, $tab = '' ) {
		wp_safe_redirect( add_query_arg( 'mugvio_msg', $msg, $this->url( $tab ) ) );
		exit;
	}

	/**
	 * Checks capability and nonce for an admin-post action.
	 *
	 * @param string $action Nonce action.
	 */
	private function guard( $action ) {
		check_admin_referer( $action );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'mugvio' ), 403 );
		}
	}

	/**
	 * Creates a published sample product with Mugvio enabled.
	 */
	public function handle_create_sample() {
		$this->guard( 'mugvio_create_sample' );
		if ( ! current_user_can( 'publish_products' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'mugvio' ), 403 );
		}
		$product = new WC_Product_Simple();
		$product->set_name( __( 'Personalized Mug', 'mugvio' ) );
		$product->set_status( 'publish' );
		$product->set_regular_price( '19.90' );
		$product->set_short_description( __( 'Glossy ceramic mug, personalized by you. Add names, photos and text — see it live before you order.', 'mugvio' ) );
		$product->set_description( __( 'Dishwasher and microwave safe ceramic mug, printed in high definition. Design yours with the live preview above.', 'mugvio' ) );
		$product->update_meta_data( Mugvio_Product::META_ENABLED, 'yes' );
		$product->update_meta_data( Mugvio_Product::META_CONFIG, Mugvio_Product::sanitize_config( array( 'template' => 'mothers-day' ) ) );
		$id = $product->save();

		$image = $this->sample_image( $id );
		if ( $image ) {
			$product->set_image_id( $image );
			$product->save();
		}
		update_option( self::OPTION_GUIDE . '_sample', $id, false );
		wp_safe_redirect( add_query_arg( 'mugvio_msg', 'sample', get_edit_post_link( $id, 'url' ) ) );
		exit;
	}

	/**
	 * Adds the bundled sample mug picture to the media library.
	 *
	 * @param int $product_id Parent product.
	 * @return int Attachment id or 0.
	 */
	private function sample_image( $product_id ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$tmp = wp_tempnam( 'mugvio-sample.jpg' );
		if ( ! $tmp || ! copy( MUGVIO_DIR . 'assets/mugs/sample-mug.jpg', $tmp ) ) {
			return 0;
		}
		$id = media_handle_sideload(
			array(
				'name'     => 'personalized-mug.jpg',
				'tmp_name' => $tmp,
			),
			$product_id,
			__( 'Personalized mug', 'mugvio' )
		);
		if ( is_wp_error( $id ) ) {
			wp_delete_file( $tmp );
			return 0;
		}
		return (int) $id;
	}

	/**
	 * Handles clipart uploads.
	 */
	public function handle_clipart_upload() {
		check_admin_referer( 'mugvio_clipart_upload' );
		$this->guard( 'mugvio_clipart_upload' );
		$tmp   = isset( $_FILES['clipart']['tmp_name'] ) ? sanitize_text_field( (string) $_FILES['clipart']['tmp_name'] ) : '';
		$error = isset( $_FILES['clipart']['error'] ) ? absint( $_FILES['clipart']['error'] ) : UPLOAD_ERR_NO_FILE;
		if ( ! $tmp || ! is_uploaded_file( $tmp ) || UPLOAD_ERR_OK !== $error ) {
			$this->back( 'clipart_error', 'clipart' );
		}
		$name     = isset( $_FILES['clipart']['name'] ) ? sanitize_file_name( (string) $_FILES['clipart']['name'] ) : '';
		$title    = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
		$category = isset( $_POST['category'] ) ? sanitize_key( wp_unslash( $_POST['category'] ) ) : 'custom';
		$result   = Mugvio_Clipart::add( $tmp, $name, $title, $category );
		$this->back( is_wp_error( $result ) ? 'clipart_error' : 'clipart_added', 'clipart' );
	}

	/**
	 * Removes a custom clipart.
	 */
	public function handle_clipart_delete() {
		check_admin_referer( 'mugvio_clipart_delete' );
		$this->guard( 'mugvio_clipart_delete' );
		$id = isset( $_GET['id'] ) ? sanitize_key( wp_unslash( $_GET['id'] ) ) : '';
		if ( Mugvio_Storage::is_id( $id ) ) {
			Mugvio_Clipart::delete( $id );
		}
		$this->back( 'clipart_deleted', 'clipart' );
	}

	/**
	 * Hides the "Explore Pro" link for the current user.
	 */
	public function handle_hide_pro() {
		$this->guard( 'mugvio_hide_pro' );
		update_user_meta( get_current_user_id(), self::META_PRO_HIDDEN, 1 );
		$this->back( '' );
	}

	/**
	 * Hides the feedback card for the current user.
	 */
	public function handle_hide_feedback() {
		$this->guard( 'mugvio_hide_feedback' );
		update_user_meta( get_current_user_id(), self::META_FEEDBACK_HIDDEN, 1 );
		$this->back( '' );
	}

	/**
	 * Hides the quick start guide.
	 */
	public function handle_hide_guide() {
		$this->guard( 'mugvio_hide_guide' );
		update_option( self::OPTION_GUIDE, 1, false );
		$this->back( '' );
	}
}
