<?php
/**
 * Simple mode: ShopDesk as the start page and a short, focused admin menu
 * (ShopDesk plus the items chosen in ShopDesk → Settings) for the chosen roles.
 *
 * Simple mode only changes navigation. It never adds or removes capabilities,
 * so it is a convenience, not an access control.
 *
 * @package ShopDesk
 */

defined( 'ABSPATH' ) || exit;

/**
 * Simple mode.
 */
final class ShopDesk_Simple_Mode {

	const USER_META = 'shopdesk_full_menu';
	const ACTION    = 'shopdesk_toggle_menu';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_filter( 'login_redirect', array( __CLASS__, 'login_redirect' ), 20, 3 );
		add_action( 'load-index.php', array( __CLASS__, 'redirect_dashboard' ) );
		add_action( 'admin_menu', array( __CLASS__, 'simplify_menu' ), PHP_INT_MAX );
		add_filter( 'parent_file', array( __CLASS__, 'parent_file' ) );
		add_filter( 'submenu_file', array( __CLASS__, 'submenu_file' ) );
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'toggle' ) );
		add_action( 'admin_bar_menu', array( __CLASS__, 'admin_bar' ), 100 );
	}

	/**
	 * Whether a user has one of the ShopDesk roles and can open the page.
	 *
	 * @param WP_User|null $user User, defaults to the current user.
	 * @return bool
	 */
	public static function uses_shopdesk( $user = null ) {
		$user = $user instanceof WP_User ? $user : wp_get_current_user();
		if ( ! $user->exists() || ! user_can( $user, 'view_woocommerce_reports' ) ) {
			return false;
		}
		return (bool) array_intersect( (array) $user->roles, ShopDesk_Settings::get()['roles'] );
	}

	/**
	 * Whether the current user sees the short menu right now.
	 *
	 * @return bool
	 */
	public static function is_simple() {
		return ShopDesk_Settings::get()['simple_menu']
			&& self::uses_shopdesk()
			&& ! get_user_meta( get_current_user_id(), self::USER_META, true );
	}

	/**
	 * Admins in a ShopDesk role may switch between the short and the full menu.
	 *
	 * @return bool
	 */
	public static function can_toggle() {
		return ShopDesk_Settings::get()['simple_menu']
			&& self::uses_shopdesk()
			&& current_user_can( 'manage_options' );
	}

	/**
	 * Sends ShopDesk users to ShopDesk after logging in, unless a specific page was requested.
	 *
	 * @param string           $redirect_to Destination.
	 * @param string           $requested   Destination requested by the login form.
	 * @param WP_User|WP_Error $user        User that logged in.
	 * @return string
	 */
	public static function login_redirect( $redirect_to, $requested, $user ) {
		if ( ! $user instanceof WP_User || ! ShopDesk_Settings::get()['start_page'] || ! self::uses_shopdesk( $user ) ) {
			return $redirect_to;
		}

		$requested = (string) $requested;
		if ( '' !== $requested && untrailingslashit( $requested ) !== untrailingslashit( admin_url() ) ) {
			return $redirect_to;
		}

		return admin_url( 'admin.php?page=' . ShopDesk_Admin::SLUG );
	}

	/**
	 * Replaces the WordPress Dashboard with ShopDesk for ShopDesk users.
	 */
	public static function redirect_dashboard() {
		if ( is_network_admin() || is_user_admin() || ! ShopDesk_Settings::get()['start_page'] || ! self::uses_shopdesk() ) {
			return;
		}
		if ( get_user_meta( get_current_user_id(), self::USER_META, true ) ) {
			return;
		}
		wp_safe_redirect( admin_url( 'admin.php?page=' . ShopDesk_Admin::SLUG ) );
		exit;
	}

	/**
	 * Copy of the full admin menu taken before simple mode trims it (for the settings screen).
	 *
	 * @var array
	 */
	private static $full_menu = array();

	/**
	 * The full admin menu as it was before simple mode trimmed it.
	 *
	 * @return array
	 */
	public static function full_menu() {
		return self::$full_menu;
	}

	/**
	 * Leaves ShopDesk plus the menu items chosen in the settings.
	 */
	public static function simplify_menu() {
		global $menu;

		if ( ! is_array( $menu ) ) {
			return;
		}
		self::$full_menu = $menu;

		if ( ! self::is_simple() ) {
			return;
		}

		$keep   = ShopDesk_Settings::get()['menu_keep'];
		$keep[] = ShopDesk_Admin::SLUG;

		foreach ( $menu as $item ) {
			if ( isset( $item[2] ) && ! in_array( $item[2], $keep, true ) ) {
				remove_menu_page( $item[2] );
			}
		}
	}

	/**
	 * Screen that belongs to a ShopDesk section while simple mode hides its own menu.
	 *
	 * @return string ShopDesk submenu slug, or an empty string.
	 */
	private static function shopdesk_section() {
		$screen = get_current_screen();
		if ( ! $screen ) {
			return '';
		}
		if ( 'shop_order' === $screen->post_type || 'woocommerce_page_wc-orders' === $screen->id ) {
			return 'shopdesk-orders';
		}
		if ( 'product' === $screen->post_type ) {
			return 'shopdesk-products';
		}
		return '';
	}

	/**
	 * Keeps ShopDesk highlighted on WooCommerce order and product screens in simple mode.
	 *
	 * @param string $parent_file Parent menu slug.
	 * @return string
	 */
	public static function parent_file( $parent_file ) {
		if ( ! self::is_simple() ) {
			return $parent_file;
		}
		$section = self::shopdesk_section();
		if ( '' === $section ) {
			return $parent_file;
		}

		$keep = ShopDesk_Settings::get()['menu_keep'];
		if ( 'shopdesk-products' === $section && in_array( 'edit.php?post_type=product', $keep, true ) ) {
			return $parent_file;
		}
		return ShopDesk_Admin::SLUG;
	}

	/**
	 * Highlights the matching ShopDesk submenu (Orders or Products).
	 *
	 * @param string|null $submenu_file Submenu slug.
	 * @return string|null
	 */
	public static function submenu_file( $submenu_file ) {
		if ( ! self::is_simple() ) {
			return $submenu_file;
		}
		$section = self::shopdesk_section();
		return '' !== $section && ShopDesk_Admin::SLUG === self::parent_file( '' ) ? $section : $submenu_file;
	}

	/**
	 * Switches the current admin between the short and the full menu.
	 */
	public static function toggle() {
		check_admin_referer( self::ACTION );

		if ( ! self::can_toggle() ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to change the menu mode.', 'shopdesk' ), 403 );
		}

		$user_id = get_current_user_id();
		if ( get_user_meta( $user_id, self::USER_META, true ) ) {
			delete_user_meta( $user_id, self::USER_META );
		} else {
			update_user_meta( $user_id, self::USER_META, '1' );
		}

		wp_safe_redirect( admin_url( 'admin.php?page=' . ShopDesk_Admin::SLUG ) );
		exit;
	}

	/**
	 * Nonced URL that toggles the menu mode.
	 *
	 * @return string
	 */
	public static function toggle_url() {
		// Raw URL (not wp_nonce_url, which HTML-escapes "&"): it is also used from JavaScript.
		return add_query_arg(
			array(
				'action'   => self::ACTION,
				'_wpnonce' => wp_create_nonce( self::ACTION ),
			),
			admin_url( 'admin-post.php' )
		);
	}

	/**
	 * Admin bar switch for admins who use ShopDesk.
	 *
	 * @param WP_Admin_Bar $admin_bar Admin bar.
	 */
	public static function admin_bar( $admin_bar ) {
		if ( ! is_admin() || ! self::can_toggle() ) {
			return;
		}

		$admin_bar->add_node(
			array(
				'id'     => 'shopdesk-menu-mode',
				'parent' => 'top-secondary',
				'title'  => self::is_simple() ? esc_html__( 'Show full menu', 'shopdesk' ) : esc_html__( 'Show simple menu', 'shopdesk' ),
				'href'   => self::toggle_url(),
			)
		);
	}

	/**
	 * Mode details for the app.
	 *
	 * @return array
	 */
	public static function app_data() {
		$can_toggle = self::can_toggle();
		return array(
			'simple'    => self::is_simple(),
			'canToggle' => $can_toggle,
			'toggleUrl' => $can_toggle ? self::toggle_url() : '',
		);
	}
}
