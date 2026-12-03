<?php
/**
 * Removes everything ShopDesk stored when the plugin is deleted.
 *
 * @package ShopDesk
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'shopdesk_settings' );
delete_option( 'shopdesk_cache_version' );

foreach ( array( 7, 30, 90 ) as $shopdesk_range ) {
	delete_transient( 'shopdesk_sales_' . $shopdesk_range );
}

foreach ( array( 'shopdesk_report_30d', 'shopdesk_report_90d', 'shopdesk_report_12m', 'shopdesk_report_ytd', 'shopdesk_customers' ) as $shopdesk_key ) {
	delete_transient( $shopdesk_key );
}

delete_metadata( 'user', 0, 'shopdesk_full_menu', '', true );
delete_metadata( 'user', 0, 'shopdesk_dashboard', '', true );

wp_clear_scheduled_hook( 'shopdesk_daily_summary' );
