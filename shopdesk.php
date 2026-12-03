<?php
/**
 * Plugin Name:       ShopDesk – Simple Store Dashboard for WooCommerce
 * Plugin URI:        https://github.com/zebicninoslav/shopdesk
 * Description:       A calm, simple admin for store owners: dashboard, orders, products, customers and reports in one place, with a simplified menu, agency branding and a daily summary email.
 * Version:           1.0.0
 * Requires at least: 6.6
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * Author:            Ninoslav Zebic
 * Author URI:        https://zebicninoslav.github.io/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       shopdesk
 * WC requires at least: 8.5
 * WC tested up to:   11.3
 *
 * @package ShopDesk
 */

defined( 'ABSPATH' ) || exit;

define( 'SHOPDESK_VERSION', '1.0.0' );
define( 'SHOPDESK_FILE', __FILE__ );
define( 'SHOPDESK_PATH', plugin_dir_path( __FILE__ ) );
define( 'SHOPDESK_URL', plugin_dir_url( __FILE__ ) );

add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
		}
	}
);

add_action(
	'plugins_loaded',
	static function () {
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action( 'admin_notices', 'shopdesk_missing_woocommerce_notice' );
			return;
		}

		$classes = array( 'settings', 'stats', 'rest', 'orders', 'products', 'customers', 'reports', 'branding', 'email', 'admin', 'simple-mode' );
		foreach ( $classes as $class ) {
			require_once SHOPDESK_PATH . 'includes/class-shopdesk-' . $class . '.php';
		}

		ShopDesk_Stats::init();
		ShopDesk_Rest::init();
		ShopDesk_Orders::init();
		ShopDesk_Products::init();
		ShopDesk_Customers::init();
		ShopDesk_Reports::init();
		ShopDesk_Branding::init();
		ShopDesk_Email::init();

		if ( is_admin() ) {
			ShopDesk_Settings::init();
			ShopDesk_Admin::init();
		}

		// Login redirects and the admin bar run outside is_admin(), so simple mode always hooks in.
		ShopDesk_Simple_Mode::init();
	}
);

register_deactivation_hook(
	__FILE__,
	static function () {
		wp_clear_scheduled_hook( 'shopdesk_daily_summary' );
	}
);

/**
 * Shown when WooCommerce is not active (for example after it was deactivated).
 */
function shopdesk_missing_woocommerce_notice() {
	if ( ! current_user_can( 'activate_plugins' ) ) {
		return;
	}
	printf(
		'<div class="notice notice-warning"><p>%s</p></div>',
		esc_html__( 'ShopDesk needs WooCommerce. Please install and activate WooCommerce to use the store dashboard.', 'shopdesk' )
	);
}

/**
 * Adds a "Open ShopDesk" link next to Deactivate on the Plugins screen.
 *
 * @param string[] $links Action links.
 * @return string[]
 */
function shopdesk_plugin_action_links( $links ) {
	if ( class_exists( 'WooCommerce' ) && current_user_can( 'view_woocommerce_reports' ) ) {
		array_unshift(
			$links,
			sprintf(
				'<a href="%s">%s</a>',
				esc_url( admin_url( 'admin.php?page=shopdesk' ) ),
				esc_html__( 'Open ShopDesk', 'shopdesk' )
			)
		);
	}
	return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'shopdesk_plugin_action_links' );
