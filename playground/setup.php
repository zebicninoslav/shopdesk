<?php
/**
 * Demo store for the WordPress Playground live demo. Not loaded by the plugin.
 *
 * Creates a small fishing lure shop with products, low stock, about two months
 * of orders, and a Shop Manager account, so every ShopDesk card has real data.
 *
 * @package ShopDesk
 */

require_once '/wordpress/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/image.php';
require_once ABSPATH . 'wp-admin/includes/file.php';
require_once ABSPATH . 'wp-admin/includes/media.php';

// No emails while generating demo orders.
add_filter( 'pre_wp_mail', '__return_false' );

mt_srand( 42 );

update_option( 'blogname', 'Nino Studio' );
update_option( 'blogdescription', 'Handmade wooden fishing lures' );
update_option( 'woocommerce_currency', 'EUR' );
update_option( 'woocommerce_currency_pos', 'left' );
update_option( 'woocommerce_price_num_decimals', 2 );
update_option( 'woocommerce_coming_soon', 'no' );
update_option( 'woocommerce_store_pages_only', 'no' );
update_option( 'woocommerce_notify_low_stock_amount', 3 );
update_option( 'woocommerce_enable_ajax_add_to_cart', 'yes' );
update_option( 'woocommerce_onboarding_profile', array( 'skipped' => true ) );
update_option( 'woocommerce_task_list_hidden', 'yes' );
delete_transient( '_wc_activation_redirect' );

// Show ShopDesk with the simple menu to the admin and to shop managers.
update_option(
	'shopdesk_settings',
	array(
		'roles'         => array( 'shop_manager', 'administrator' ),
		'start_page'    => true,
		'simple_menu'   => true,
		'menu_keep'     => array( 'profile.php', 'plugins.php' ),
		'brand_name'    => 'Ninoslav Zebic',
		'welcome'       => 'Have a great day of selling!',
		'footer_credit' => true,
		'help_enabled'  => true,
		'help_title'    => 'Need a hand?',
		'help_text'     => 'Questions about your store, or want something changed? Get in touch, I usually reply within a few hours.',
		'help_url'      => 'https://zebicninoslav.github.io/',
		'email_enabled' => false,
		'email_hour'    => 8,
	)
);

wp_update_user(
	array(
		'ID'         => 1,
		'first_name' => 'Nino',
	)
);

if ( ! username_exists( 'manager' ) ) {
	wp_insert_user(
		array(
			'user_login' => 'manager',
			'user_pass'  => 'password',
			'user_email' => 'manager@example.com',
			'first_name' => 'Ana',
			'role'       => 'shop_manager',
		)
	);
}

/**
 * Copies a bundled image into uploads and returns the attachment ID.
 *
 * @param string $file Image file name in playground/images.
 * @param string $title Attachment title.
 * @return int
 */
function shopdesk_demo_image( $file, $title ) {
	$source = __DIR__ . '/images/' . $file;
	if ( ! file_exists( $source ) ) {
		return 0;
	}
	$upload = wp_upload_bits( $file, null, file_get_contents( $source ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
	if ( ! empty( $upload['error'] ) ) {
		return 0;
	}
	$id = wp_insert_attachment(
		array(
			'post_mime_type' => 'image/jpeg',
			'post_title'     => $title,
			'post_status'    => 'inherit',
		),
		$upload['file']
	);
	if ( is_wp_error( $id ) ) {
		return 0;
	}
	wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $upload['file'] ) );
	return (int) $id;
}

$shopdesk_categories = array();
foreach ( array( 'Wobblers', 'Poppers', 'Jerkbaits', 'Gifts' ) as $shopdesk_name ) {
	$term = term_exists( $shopdesk_name, 'product_cat' );
	if ( ! $term ) {
		$term = wp_insert_term( $shopdesk_name, 'product_cat' );
	}
	$shopdesk_categories[ $shopdesk_name ] = is_array( $term ) ? (int) $term['term_id'] : 0;
}

// name, price, sale price, stock, category, image, popularity weight.
$shopdesk_catalog = array(
	array( 'Drina Wobbler 9 cm', 24, '', 2, 'Wobblers', 'drina-wobbler.jpg', 9 ),
	array( 'Glider Pike Bait', 32, 27, 0, 'Jerkbaits', 'glider-pike.jpg', 7 ),
	array( 'Topwater Popper 7 cm', 19, '', 3, 'Poppers', 'topwater-popper.jpg', 6 ),
	array( 'Jerkbait Natural Roach', 26, '', 14, 'Jerkbaits', 'jerkbait-roach.jpg', 4 ),
	array( 'Crankbait Perch 6 cm', 21, '', 22, 'Wobblers', 'crankbait-perch.jpg', 4 ),
	array( 'Swimbait Rainbow Trout', 38, '', 1, 'Wobblers', 'swimbait-trout.jpg', 3 ),
	array( 'Silver Minnow 5 cm', 15, '', 40, 'Wobblers', 'minnow-silver.jpg', 5 ),
	array( 'Gift Card', 50, '', 100, 'Gifts', 'gift-card.jpg', 2 ),
);

$shopdesk_products = array();
foreach ( $shopdesk_catalog as $shopdesk_row ) {
	list( $name, $price, $sale, $stock, $category, $image, $weight ) = $shopdesk_row;

	$product = new WC_Product_Simple();
	$product->set_name( $name );
	$product->set_status( 'publish' );
	$product->set_regular_price( (string) $price );
	if ( '' !== $sale ) {
		$product->set_sale_price( (string) $sale );
	}
	$product->set_sku( strtoupper( substr( sanitize_title( $name ), 0, 12 ) ) );
	$product->set_short_description( 'Hand-carved from linden wood, sealed in epoxy and painted by hand on the Drina.' );
	$product->set_manage_stock( true );
	$product->set_stock_quantity( $stock );
	$product->set_category_ids( array_filter( array( $shopdesk_categories[ $category ] ) ) );
	$product->set_image_id( shopdesk_demo_image( $image, $name ) );
	$product->save();

	$shopdesk_products[] = array(
		'product' => $product,
		'weight'  => $weight,
	);
}

/**
 * Picks a product, favouring the popular ones.
 *
 * @param array $products Products with weights.
 * @return WC_Product
 */
function shopdesk_demo_pick( array $products ) {
	$total = array_sum( wp_list_pluck( $products, 'weight' ) );
	$roll  = mt_rand( 1, $total );
	foreach ( $products as $row ) {
		$roll -= $row['weight'];
		if ( $roll <= 0 ) {
			return $row['product'];
		}
	}
	return $products[0]['product'];
}

$shopdesk_people = array(
	array( 'Marko', 'Petrović', 'Beograd', 'RS' ),
	array( 'Ana', 'Jovanović', 'Novi Sad', 'RS' ),
	array( 'Stefan', 'Ilić', 'Loznica', 'RS' ),
	array( 'Jelena', 'Marković', 'Niš', 'RS' ),
	array( 'Luka', 'Novak', 'Ljubljana', 'SI' ),
	array( 'Ivan', 'Horvat', 'Zagreb', 'HR' ),
	array( 'Emma', 'Weber', 'Wien', 'AT' ),
	array( 'Lukas', 'Schmidt', 'Berlin', 'DE' ),
	array( 'Sofia', 'Rossi', 'Milano', 'IT' ),
	array( 'Nikola', 'Kovač', 'Sarajevo', 'BA' ),
	array( 'Milica', 'Stojanović', 'Šabac', 'RS' ),
	array( 'Tom', 'Fischer', 'München', 'DE' ),
);

$shopdesk_tz    = wp_timezone();
$shopdesk_today = new DateTimeImmutable( 'today', $shopdesk_tz );

// About two months of orders: a gentle upward trend, busier weekends.
for ( $shopdesk_day = 59; $shopdesk_day >= 0; $shopdesk_day-- ) {
	$date     = $shopdesk_today->modify( "-{$shopdesk_day} days" );
	$weekend  = (int) $date->format( 'N' ) >= 6;
	$expected = 0.6 + ( 59 - $shopdesk_day ) / 50 + ( $weekend ? 0.9 : 0 );
	$count    = max( 0, (int) round( $expected + mt_rand( -10, 10 ) / 10 ) );

	if ( 0 === $shopdesk_day ) {
		$count = 2;
	}

	for ( $i = 0; $i < $count; $i++ ) {
		$person = $shopdesk_people[ mt_rand( 0, count( $shopdesk_people ) - 1 ) ];
		$hour   = 0 === $shopdesk_day ? mt_rand( 7, 10 ) : mt_rand( 8, 22 );
		$time   = $date->setTime( $hour, mt_rand( 0, 59 ) );

		$order = wc_create_order();
		$lines = mt_rand( 1, 10 ) > 7 ? 2 : 1;
		for ( $l = 0; $l < $lines; $l++ ) {
			$order->add_product( shopdesk_demo_pick( $shopdesk_products ), mt_rand( 1, 10 ) > 8 ? 2 : 1 );
		}

		$address = array(
			'first_name' => $person[0],
			'last_name'  => $person[1],
			'address_1'  => 'Glavna ' . mt_rand( 1, 120 ),
			'postcode'   => (string) mt_rand( 10000, 39999 ),
			'city'       => $person[2],
			'country'    => $person[3],
		);
		$order->set_address( $address, 'shipping' );
		$address['email'] = strtolower( remove_accents( $person[0] . '.' . $person[1] ) ) . '@example.com';
		$address['phone'] = '+381 6' . mt_rand( 0, 9 ) . ' ' . mt_rand( 100, 999 ) . ' ' . mt_rand( 1000, 9999 );
		$order->set_address( $address, 'billing' );
		if ( 1 === mt_rand( 1, 6 ) ) {
			$order->set_customer_note( 'Please call before delivery.' );
		}
		$card = mt_rand( 1, 10 ) > 6;
		$order->set_payment_method( $card ? 'stripe' : 'cod' );
		$order->set_payment_method_title( $card ? 'Credit card' : 'Cash on delivery' );

		$shipping = new WC_Order_Item_Shipping();
		$shipping->set_method_title( 'Post Express' );
		$shipping->set_method_id( 'flat_rate' );
		$shipping->set_total( '4.50' );
		$order->add_item( $shipping );
		$order->set_created_via( 'checkout' );
		$order->calculate_totals( false );
		$order->set_date_created( $time->getTimestamp() );

		// Recent orders wait to be shipped; a couple wait for payment; the rest are done.
		if ( $shopdesk_day <= 1 ) {
			$order->set_status( 'processing' );
			$order->set_date_paid( $time->getTimestamp() );
		} elseif ( 2 === $shopdesk_day && 0 === $i ) {
			$order->set_status( 'on-hold' );
		} else {
			$order->set_status( 'completed' );
			$order->set_date_paid( $time->getTimestamp() );
			$order->set_date_completed( $time->modify( '+1 day' )->getTimestamp() );
			$order->update_meta_data( '_shopdesk_tracking_carrier', 'Post Express' );
			$order->update_meta_data( '_shopdesk_tracking_number', 'PE' . mt_rand( 100000000, 999999999 ) . 'RS' );
		}

		$order->save();
	}
}

// One cancelled order, so the numbers show it is ignored.
$shopdesk_cancelled = wc_create_order();
$shopdesk_cancelled->add_product( $shopdesk_products[0]['product'], 3 );
$shopdesk_cancelled->calculate_totals( false );
$shopdesk_cancelled->set_status( 'cancelled' );
$shopdesk_cancelled->save();

if ( class_exists( 'ShopDesk_Stats' ) ) {
	ShopDesk_Stats::flush();
}

echo 'ShopDesk demo store ready.';
