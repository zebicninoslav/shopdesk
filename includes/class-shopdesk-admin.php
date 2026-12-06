<?php
/**
 * The ShopDesk admin page and its assets.
 *
 * @package ShopDesk
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin page.
 */
final class ShopDesk_Admin {

	const SLUG   = 'shopdesk';
	const HANDLE = 'shopdesk-app';

	/**
	 * Screen hook suffixes of the ShopDesk pages, keyed by view.
	 *
	 * @var array<string,string>
	 */
	private static $hooks = array();

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ), 9 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_filter( 'admin_body_class', array( __CLASS__, 'body_class' ) );
	}

	/**
	 * The ShopDesk screens: view => slug, menu label, page title, capability.
	 *
	 * @return array<string,array>
	 */
	public static function views() {
		return array(
			'overview'  => array( self::SLUG, __( 'Overview', 'shopdesk' ), __( 'Store overview', 'shopdesk' ), 'view_woocommerce_reports' ),
			'orders'    => array( 'shopdesk-orders', __( 'Orders', 'shopdesk' ), __( 'Orders', 'shopdesk' ), 'edit_shop_orders' ),
			'products'  => array( 'shopdesk-products', __( 'Products', 'shopdesk' ), __( 'Products', 'shopdesk' ), 'edit_products' ),
			'customers' => array( 'shopdesk-customers', __( 'Customers', 'shopdesk' ), __( 'Customers', 'shopdesk' ), 'view_woocommerce_reports' ),
			'reports'   => array( 'shopdesk-reports', __( 'Reports', 'shopdesk' ), __( 'Reports', 'shopdesk' ), 'view_woocommerce_reports' ),
		);
	}

	/**
	 * Adds ShopDesk next to the WooCommerce menus, with its screens and Settings.
	 */
	public static function register_menu() {
		// The count goes on the Orders item: a count in the top-level title would change the screen IDs.
		$count = current_user_can( 'edit_shop_orders' ) ? (int) wc_orders_count( 'processing' ) : 0;

		self::$hooks['overview'] = (string) add_menu_page(
			__( 'ShopDesk', 'shopdesk' ),
			__( 'ShopDesk', 'shopdesk' ),
			'view_woocommerce_reports',
			self::SLUG,
			array( __CLASS__, 'render' ),
			'dashicons-store',
			'58.5'
		);

		foreach ( self::views() as $view => $page ) {
			$label = $page[1];
			if ( 'orders' === $view && $count > 0 ) {
				$label .= sprintf(
					' <span class="awaiting-mod count-%1$d"><span class="pending-count">%2$s</span></span>',
					$count,
					esc_html( number_format_i18n( $count ) )
				);
			}
			$hook = add_submenu_page( self::SLUG, $page[2], $label, $page[3], $page[0], array( __CLASS__, 'render' ) );
			if ( $hook ) {
				self::$hooks[ $view ] = (string) $hook;
			}
		}

		add_submenu_page(
			self::SLUG,
			__( 'ShopDesk settings', 'shopdesk' ),
			__( 'Settings', 'shopdesk' ),
			'manage_options',
			ShopDesk_Settings::PAGE,
			array( 'ShopDesk_Settings', 'render_page' )
		);
	}

	/**
	 * View for a screen hook suffix, or an empty string for other screens.
	 *
	 * @param string $hook_suffix Hook suffix.
	 * @return string
	 */
	private static function view_for( $hook_suffix ) {
		$view = array_search( $hook_suffix, self::$hooks, true );
		return false === $view ? '' : (string) $view;
	}

	/**
	 * Whether the current screen is one of the ShopDesk screens.
	 *
	 * @param string $hook_suffix Current hook suffix.
	 * @return bool
	 */
	private static function is_dashboard( $hook_suffix ) {
		return '' !== self::view_for( $hook_suffix );
	}

	/**
	 * Lets the stylesheet give the page a calmer background.
	 *
	 * @param string $classes Space-separated classes.
	 * @return string
	 */
	public static function body_class( $classes ) {
		$screen = get_current_screen();
		if ( $screen && self::is_dashboard( $screen->id ) ) {
			$classes .= ' shopdesk-screen';
		}
		return $classes;
	}

	/**
	 * Page markup: the React app mounts into #shopdesk-root.
	 */
	public static function render() {
		$view  = self::view_for( (string) get_current_screen()->id );
		$views = self::views();
		$page  = isset( $views[ $view ] ) ? $views[ $view ] : $views['overview'];

		if ( ! current_user_can( $page[3] ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to view this page.', 'shopdesk' ) );
		}
		?>
		<div class="wrap shopdesk-wrap">
			<h1 class="screen-reader-text"><?php echo esc_html( $page[2] ); ?></h1>
			<div id="shopdesk-root" class="shopdesk-root">
				<p class="shopdesk-boot"><?php esc_html_e( 'Loading your store…', 'shopdesk' ); ?></p>
			</div>
			<noscript>
				<div class="notice notice-warning"><p><?php esc_html_e( 'ShopDesk needs JavaScript. Please enable it in your browser to see your store overview.', 'shopdesk' ); ?></p></div>
			</noscript>
		</div>
		<?php
	}

	/**
	 * Loads the app on the ShopDesk screen only.
	 *
	 * @param string $hook_suffix Current admin page.
	 */
	public static function enqueue( $hook_suffix ) {
		$view = self::view_for( $hook_suffix );
		if ( '' === $view ) {
			return;
		}

		if ( 'products' === $view && current_user_can( 'upload_files' ) ) {
			wp_enqueue_media();
		}

		$asset_file = SHOPDESK_PATH . 'build/index.asset.php';
		$asset      = file_exists( $asset_file ) ? require $asset_file : array(
			'dependencies' => array( 'wp-api-fetch', 'wp-element', 'wp-i18n' ),
			'version'      => SHOPDESK_VERSION,
		);

		wp_enqueue_script(
			self::HANDLE,
			SHOPDESK_URL . 'build/index.js',
			$asset['dependencies'],
			$asset['version'],
			array( 'in_footer' => true )
		);

		wp_enqueue_style( self::HANDLE, SHOPDESK_URL . 'build/index.css', array(), $asset['version'] );

		wp_add_inline_script(
			self::HANDLE,
			'window.shopdeskSettings = ' . wp_json_encode( self::app_data( $view ), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE ) . ';',
			'before'
		);

		wp_set_script_translations( self::HANDLE, 'shopdesk' );
	}

	/**
	 * Settings the app needs on first paint.
	 *
	 * @param string $view Current view.
	 * @return array
	 */
	private static function app_data( $view ) {
		$nav = array();
		foreach ( self::views() as $key => $page ) {
			if ( current_user_can( $page[3] ) ) {
				$nav[] = array(
					'view'  => $key,
					'label' => $page[1],
					'url'   => admin_url( 'admin.php?page=' . $page[0] ),
				);
			}
		}

		$user      = wp_get_current_user();
		$shop_page = wc_get_page_permalink( 'shop' );
		$can_store = current_user_can( 'manage_woocommerce' );

		return array(
			'view'        => $view,
			'nav'         => $nav,
			'branding'    => ShopDesk_Branding::data(),
			'preferences' => ShopDesk_Rest::preferences(),
			'categories'  => 'products' === $view ? ShopDesk_Products::categories() : array(),
			'lowStock'    => absint( get_option( 'woocommerce_notify_low_stock_amount', 2 ) ),
			'user'     => array(
				'name' => '' !== trim( $user->first_name ) ? $user->first_name : $user->display_name,
			),
			'store'    => array(
				'name' => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
				'url'  => $shop_page ? $shop_page : home_url( '/' ),
			),
			'currency' => array(
				'symbol'            => html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' ),
				'position'          => (string) get_option( 'woocommerce_currency_pos', 'left' ),
				'decimals'          => wc_get_price_decimals(),
				'decimalSeparator'  => wc_get_price_decimal_separator(),
				'thousandSeparator' => wc_get_price_thousand_separator(),
			),
			'locale'   => str_replace( '_', '-', get_user_locale() ),
			'timezone' => wp_timezone_string(),
			'links'    => array(
				'newProduct' => admin_url( 'post-new.php?post_type=product' ),
				'products'   => admin_url( 'edit.php?post_type=product' ),
				'orders'     => admin_url( 'admin.php?page=shopdesk-orders' ),
				'wcOrders'   => ShopDesk_Stats::orders_url(),
				'payments'   => $can_store ? admin_url( 'admin.php?page=wc-settings&tab=checkout' ) : '',
				'shipping'   => $can_store ? admin_url( 'admin.php?page=wc-settings&tab=shipping' ) : '',
				'settings'   => current_user_can( 'manage_options' ) ? admin_url( 'admin.php?page=' . ShopDesk_Settings::PAGE ) : '',
			),
			'can'      => array(
				'editOrders'      => current_user_can( 'edit_shop_orders' ),
				'editProducts'    => current_user_can( 'edit_products' ),
				'publishProducts' => current_user_can( 'publish_products' ),
				'uploadFiles'     => current_user_can( 'upload_files' ),
			),
			'mode'     => ShopDesk_Simple_Mode::app_data(),
		);
	}
}
