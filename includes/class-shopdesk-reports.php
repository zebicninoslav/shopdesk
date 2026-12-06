<?php
/**
 * Reports screen: sales over time, by category, by payment method, top products, CSV export.
 *
 * @package ShopDesk
 */

defined( 'ABSPATH' ) || exit;

/**
 * Reports.
 */
final class ShopDesk_Reports {

	const RANGES        = array( '30d', '90d', '12m', 'ytd' );
	const EXPORT_ACTION = 'shopdesk_export_orders';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
		add_action( 'admin_post_' . self::EXPORT_ACTION, array( __CLASS__, 'export' ) );
	}

	/**
	 * Registers the route.
	 */
	public static function register_routes() {
		register_rest_route(
			ShopDesk_Rest::NAMESPACE,
			'/reports',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'rest_report' ),
				'permission_callback' => array( 'ShopDesk_Rest', 'can_view' ),
				'args'                => array(
					'range' => array(
						'type'    => 'string',
						'enum'    => self::RANGES,
						'default' => '30d',
					),
				),
			)
		);
	}

	/**
	 * Start, end (exclusive), previous start and bucket size for a range.
	 *
	 * @param string $range Range key.
	 * @return array{0: DateTimeImmutable, 1: DateTimeImmutable, 2: DateTimeImmutable, 3: string}
	 */
	public static function period( $range ) {
		$today = new DateTimeImmutable( 'today', wp_timezone() );
		$end   = $today->modify( '+1 day' );

		switch ( $range ) {
			case '90d':
				$start = $today->modify( '-89 days' );
				$prev  = $start->modify( '-90 days' );
				$unit  = 'day';
				break;
			case '12m':
				$start = $today->modify( 'first day of this month' )->modify( '-11 months' );
				$prev  = $start->modify( '-12 months' );
				$unit  = 'month';
				break;
			case 'ytd':
				$start = $today->setDate( (int) $today->format( 'Y' ), 1, 1 );
				$prev  = $start->modify( '-1 year' );
				$unit  = 'month';
				break;
			default:
				$start = $today->modify( '-29 days' );
				$prev  = $start->modify( '-30 days' );
				$unit  = 'day';
		}

		return array( $start, $end, $prev, $unit );
	}

	/**
	 * GET /reports.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function rest_report( WP_REST_Request $request ) {
		$range = in_array( $request['range'], self::RANGES, true ) ? $request['range'] : '30d';
		$data  = ShopDesk_Stats::cached(
			'shopdesk_report_' . $range,
			static function () use ( $range ) {
				return self::compute( $range );
			}
		);

		$data['topProducts'] = ShopDesk_Stats::visible_top_products( $data['topProducts'] );

		// Raw URL (not wp_nonce_url, which HTML-escapes "&"): the dashboard uses it from JavaScript.
		$data['exportUrl'] = add_query_arg(
			array(
				'action'   => self::EXPORT_ACTION,
				'range'    => $range,
				'_wpnonce' => wp_create_nonce( self::EXPORT_ACTION ),
			),
			admin_url( 'admin-post.php' )
		);

		return rest_ensure_response( $data );
	}

	/**
	 * Builds a report.
	 *
	 * @param string $range Range key.
	 * @return array
	 */
	public static function compute( $range ) {
		list( $start, $end, $prev, $unit ) = self::period( $range );

		$format = 'month' === $unit ? 'Y-m' : 'Y-m-d';
		$step   = 'month' === $unit ? '+1 month' : '+1 day';
		$series = array();
		for ( $point = $start; $point < $end; $point = $point->modify( $step ) ) {
			$series[ $point->format( $format ) ] = array(
				'date'    => $point->format( $format ),
				'revenue' => 0.0,
				'orders'  => 0,
			);
		}

		// For "this year" the comparison is the same stretch of last year, not the whole year.
		$prev_end = 'ytd' === $range ? $end->modify( '-1 year' ) : $start;

		$current    = ShopDesk_Stats::empty_totals();
		$previous   = ShopDesk_Stats::empty_totals();
		$products   = array();
		$payments   = array();
		$categories = array();
		$cat_cache  = array();
		$start_ts   = $start->getTimestamp();
		$prev_end_t = $prev_end->getTimestamp();

		ShopDesk_Stats::each_paid_order(
			$prev->getTimestamp(),
			$end->getTimestamp() - 1,
			static function ( WC_Order $order ) use ( &$current, &$previous, &$series, &$products, &$payments, &$categories, &$cat_cache, $start_ts, $prev_end_t, $format ) {
				$created = $order->get_date_created()->getTimestamp();
				$net     = ShopDesk_Stats::net_total( $order );
				$items   = (int) $order->get_item_count() - absint( $order->get_item_count_refunded() );

				if ( $created < $start_ts ) {
					if ( $created < $prev_end_t ) {
						ShopDesk_Stats::add_to_totals( $previous, $net, $items );
					}
					return;
				}

				ShopDesk_Stats::add_to_totals( $current, $net, $items );

				$bucket = $order->get_date_created()->date( $format );
				if ( isset( $series[ $bucket ] ) ) {
					$series[ $bucket ]['revenue'] += $net;
					++$series[ $bucket ]['orders'];
				}

				$method = wp_strip_all_tags( (string) $order->get_payment_method_title() );
				$method = '' !== $method ? $method : __( 'Other', 'shopdesk' );
				if ( ! isset( $payments[ $method ] ) ) {
					$payments[ $method ] = array(
						'name'    => $method,
						'revenue' => 0.0,
						'orders'  => 0,
					);
				}
				$payments[ $method ]['revenue'] += $net;
				++$payments[ $method ]['orders'];

				ShopDesk_Stats::tally_products( $products, $order );

				foreach ( ShopDesk_Stats::item_lines( $order ) as $line ) {
					$name = self::category_name( $line['id'], $cat_cache );
					if ( ! isset( $categories[ $name ] ) ) {
						$categories[ $name ] = array(
							'name'    => $name,
							'revenue' => 0.0,
							'orders'  => 0,
						);
					}
					$categories[ $name ]['revenue'] += $line['revenue'];
					$categories[ $name ]['orders']  += $line['quantity'];
				}
			}
		);

		return array(
			'range'       => $range,
			'unit'        => $unit,
			'totals'      => ShopDesk_Stats::finish_totals( $current ),
			'previous'    => ShopDesk_Stats::finish_totals( $previous ),
			'series'      => ShopDesk_Stats::round_series( $series ),
			'byCategory'  => self::ranked( $categories ),
			'byPayment'   => self::ranked( $payments ),
			'topProducts' => ShopDesk_Stats::top_products( $products, 10 ),
		);
	}

	/**
	 * Main category of a product, cached per request.
	 *
	 * @param int   $product_id Product ID (0 for deleted products).
	 * @param array $cache      Cache, by reference.
	 * @return string
	 */
	private static function category_name( $product_id, array &$cache ) {
		if ( isset( $cache[ $product_id ] ) ) {
			return $cache[ $product_id ];
		}

		$name = __( 'Uncategorized', 'shopdesk' );
		if ( $product_id ) {
			$terms = get_the_terms( $product_id, 'product_cat' );
			if ( is_array( $terms ) && $terms ) {
				$name = html_entity_decode( $terms[0]->name, ENT_QUOTES, 'UTF-8' );
			}
		}

		$cache[ $product_id ] = $name;
		return $name;
	}

	/**
	 * Sorted by revenue with each row's share of the total.
	 *
	 * @param array $rows Rows keyed by name.
	 * @return array
	 */
	private static function ranked( array $rows ) {
		$total    = array_sum( wp_list_pluck( $rows, 'revenue' ) );
		$decimals = wc_get_price_decimals();
		usort(
			$rows,
			static function ( $a, $b ) {
				return $b['revenue'] <=> $a['revenue'];
			}
		);
		return array_map(
			static function ( $row ) use ( $total, $decimals ) {
				$row['revenue'] = round( $row['revenue'], $decimals );
				$row['share']   = $total > 0 ? round( $row['revenue'] / $total * 100, 1 ) : 0;
				return $row;
			},
			array_slice( $rows, 0, 8 )
		);
	}

	/**
	 * Keeps spreadsheet apps from running cell contents as formulas.
	 *
	 * @param mixed $value Cell value.
	 * @return string
	 */
	public static function csv_cell( $value ) {
		$value = (string) $value;
		if ( '' !== $value && in_array( $value[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) && ! is_numeric( $value ) ) {
			$value = "'" . $value;
		}
		return $value;
	}

	/**
	 * Downloads paid orders in a range as CSV.
	 */
	public static function export() {
		check_admin_referer( self::EXPORT_ACTION );

		if ( ! current_user_can( 'view_woocommerce_reports' ) || ! current_user_can( 'edit_shop_orders' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to export orders.', 'shopdesk' ), 403 );
		}

		$range = isset( $_GET['range'] ) ? sanitize_key( wp_unslash( $_GET['range'] ) ) : '30d';
		$range = in_array( $range, self::RANGES, true ) ? $range : '30d';

		list( $start, $end ) = self::period( $range );

		$filename = sprintf( 'orders-%s-to-%s.csv', $start->format( 'Y-m-d' ), $end->modify( '-1 day' )->format( 'Y-m-d' ) );

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );

		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Streaming the download.
		fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- UTF-8 BOM so Excel reads accents correctly.

		fputcsv(
			$out,
			array(
				__( 'Order', 'shopdesk' ),
				__( 'Date', 'shopdesk' ),
				__( 'Status', 'shopdesk' ),
				__( 'Customer', 'shopdesk' ),
				__( 'Email', 'shopdesk' ),
				__( 'Country', 'shopdesk' ),
				__( 'Items', 'shopdesk' ),
				__( 'Payment method', 'shopdesk' ),
				__( 'Shipping', 'shopdesk' ),
				__( 'Tax', 'shopdesk' ),
				__( 'Discount', 'shopdesk' ),
				__( 'Total', 'shopdesk' ),
				__( 'Refunded', 'shopdesk' ),
				__( 'Currency', 'shopdesk' ),
			),
			',',
			'"',
			'\\'
		);

		ShopDesk_Stats::each_paid_order(
			$start->getTimestamp(),
			$end->getTimestamp() - 1,
			static function ( WC_Order $order ) use ( $out ) {
				$created = $order->get_date_created();
				fputcsv(
					$out,
					array_map(
						array( __CLASS__, 'csv_cell' ),
						array(
							$order->get_order_number(),
							$created ? $created->date( 'Y-m-d H:i' ) : '',
							wc_get_order_status_name( $order->get_status() ),
							trim( $order->get_formatted_billing_full_name() ),
							$order->get_billing_email(),
							$order->get_billing_country(),
							$order->get_item_count(),
							wp_strip_all_tags( (string) $order->get_payment_method_title() ),
							wc_format_decimal( $order->get_shipping_total(), wc_get_price_decimals() ),
							wc_format_decimal( $order->get_total_tax(), wc_get_price_decimals() ),
							wc_format_decimal( $order->get_total_discount(), wc_get_price_decimals() ),
							wc_format_decimal( $order->get_total(), wc_get_price_decimals() ),
							wc_format_decimal( $order->get_total_refunded(), wc_get_price_decimals() ),
							$order->get_currency(),
						)
					),
					',',
					'"',
					'\\'
				);
			}
		);

		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Streaming the download.
		exit;
	}
}
