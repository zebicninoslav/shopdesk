<?php
/**
 * Store numbers for the dashboard: sales, orders waiting for action, stock and best sellers.
 *
 * All reads go through WooCommerce CRUD (wc_get_orders, wc_get_product), so the plugin
 * works the same with HPOS and with legacy post storage.
 *
 * @package ShopDesk
 */

defined( 'ABSPATH' ) || exit;

/**
 * Data layer.
 */
final class ShopDesk_Stats {

	const RANGES        = array( 7, 30, 90 );
	const CACHE_VERSION = 'shopdesk_cache_version';
	const CACHE_TTL     = 10 * MINUTE_IN_SECONDS;
	const BATCH_SIZE    = 200;

	/**
	 * Clears cached sales whenever orders change.
	 */
	public static function init() {
		$hooks = array(
			'woocommerce_new_order',
			'woocommerce_update_order',
			'woocommerce_order_status_changed',
			'woocommerce_order_refunded',
			'woocommerce_delete_order',
			'woocommerce_trash_order',
		);
		foreach ( $hooks as $hook ) {
			add_action( $hook, array( __CLASS__, 'flush' ) );
		}
	}

	/**
	 * Invalidates every cached range at once by bumping a version number.
	 */
	public static function flush() {
		update_option( self::CACHE_VERSION, (int) get_option( self::CACHE_VERSION, 0 ) + 1, true );
	}

	/**
	 * Normalises a requested range to one of the supported values.
	 *
	 * @param mixed $days Requested number of days.
	 * @return int
	 */
	public static function sanitize_range( $days ) {
		$days = absint( $days );
		return in_array( $days, self::RANGES, true ) ? $days : 7;
	}

	/**
	 * Everything the dashboard needs in one response.
	 *
	 * @param int $days Range in days.
	 * @return array
	 */
	public static function overview( $days ) {
		$days = self::sanitize_range( $days );

		return array(
			'sales'       => self::sales( $days ),
			'orders'      => self::orders_to_handle(),
			'stock'       => self::low_stock(),
			'generatedAt' => gmdate( 'c' ),
		);
	}

	/**
	 * Returns a cached value, recomputing it when an order changed, the day changed,
	 * the currency changed or the cache expired.
	 *
	 * @param string   $key     Transient key.
	 * @param callable $compute Builds the value.
	 * @return mixed
	 */
	public static function cached( $key, callable $compute ) {
		$today = new DateTimeImmutable( 'today', wp_timezone() );
		$stamp = (int) get_option( self::CACHE_VERSION, 0 ) . '|' . $today->format( 'Y-m-d' ) . '|' . get_woocommerce_currency();

		$cached = get_transient( $key );
		if ( is_array( $cached ) && isset( $cached['stamp'] ) && array_key_exists( 'data', $cached ) && $cached['stamp'] === $stamp ) {
			return $cached['data'];
		}

		$data = $compute();
		set_transient(
			$key,
			array(
				'stamp' => $stamp,
				'data'  => $data,
			),
			self::CACHE_TTL
		);

		return $data;
	}

	/**
	 * Calls $callback for every paid order created between two timestamps, in batches.
	 *
	 * @param int      $from_ts  First second (inclusive, UTC timestamp).
	 * @param int      $to_ts    Last second (inclusive, UTC timestamp).
	 * @param callable $callback Receives a WC_Order.
	 * @param int      $max      Stop after this many orders (0 = no limit).
	 * @return int Number of orders visited.
	 */
	public static function each_paid_order( $from_ts, $to_ts, callable $callback, $max = 0 ) {
		$page    = 1;
		$visited = 0;

		do {
			$orders = wc_get_orders(
				array(
					'type'         => 'shop_order',
					'status'       => wc_get_is_paid_statuses(),
					'date_created' => (int) $from_ts . '...' . (int) $to_ts,
					'limit'        => self::BATCH_SIZE,
					'page'         => $page,
					'orderby'      => 'ID',
					'order'        => 'ASC',
				)
			);

			foreach ( $orders as $order ) {
				if ( ! $order instanceof WC_Order || ! $order->get_date_created() ) {
					continue;
				}
				$callback( $order );
				++$visited;
				if ( $max && $visited >= $max ) {
					return $visited;
				}
			}

			++$page;
		} while ( count( $orders ) === self::BATCH_SIZE );

		return $visited;
	}

	/**
	 * Order total after refunds.
	 *
	 * @param WC_Order $order Order.
	 * @return float
	 */
	public static function net_total( WC_Order $order ) {
		return (float) $order->get_total() - (float) $order->get_total_refunded();
	}

	/**
	 * Product lines of an order after refunds: key, product ID, name, quantity, revenue.
	 *
	 * @param WC_Order $order Order.
	 * @return array[]
	 */
	public static function item_lines( WC_Order $order ) {
		$has_refunds = (float) $order->get_total_refunded() > 0;
		$lines       = array();

		foreach ( $order->get_items() as $item ) {
			if ( ! $item instanceof WC_Order_Item_Product ) {
				continue;
			}
			$id       = (int) $item->get_product_id();
			$quantity = (int) $item->get_quantity();
			$revenue  = (float) $item->get_total();
			if ( $has_refunds ) {
				$quantity -= absint( $order->get_qty_refunded_for_item( $item->get_id() ) );
				$revenue  -= (float) $order->get_total_refunded_for_item( $item->get_id() );
			}
			$lines[] = array(
				// Deleted products have no ID any more; keep them apart by name.
				'key'      => $id ? 'p' . $id : 'n' . md5( $item->get_name() ),
				'id'       => $id,
				'name'     => $item->get_name(),
				'quantity' => $quantity,
				'revenue'  => $revenue,
			);
		}

		return $lines;
	}

	/**
	 * Adds an order's lines to a per-product tally.
	 *
	 * @param array    $products Tally, by reference.
	 * @param WC_Order $order    Order.
	 */
	public static function tally_products( array &$products, WC_Order $order ) {
		foreach ( self::item_lines( $order ) as $line ) {
			if ( ! isset( $products[ $line['key'] ] ) ) {
				$products[ $line['key'] ] = array(
					'id'       => $line['id'],
					'name'     => $line['name'],
					'quantity' => 0,
					'revenue'  => 0.0,
				);
			}
			$products[ $line['key'] ]['quantity'] += $line['quantity'];
			$products[ $line['key'] ]['revenue']  += $line['revenue'];
		}
	}

	/**
	 * Sales for the current period, the period before it, a daily series and best sellers.
	 *
	 * @param int $days Range in days.
	 * @return array
	 */
	public static function sales( $days ) {
		$days = self::sanitize_range( $days );
		return self::cached(
			'shopdesk_sales_' . $days,
			static function () use ( $days ) {
				return self::compute_sales( $days, new DateTimeImmutable( 'today', wp_timezone() ) );
			}
		);
	}

	/**
	 * Does the actual work behind sales().
	 *
	 * @param int               $days  Range in days.
	 * @param DateTimeImmutable $today Midnight today in the site's timezone.
	 * @return array
	 */
	private static function compute_sales( $days, DateTimeImmutable $today ) {
		$start      = $today->modify( '-' . ( $days - 1 ) . ' days' );
		$prev_start = $start->modify( '-' . $days . ' days' );
		$end        = $today->modify( '+1 day' );

		$series = array();
		for ( $day = $start; $day < $end; $day = $day->modify( '+1 day' ) ) {
			$series[ $day->format( 'Y-m-d' ) ] = array(
				'date'    => $day->format( 'Y-m-d' ),
				'revenue' => 0.0,
				'orders'  => 0,
			);
		}

		$current  = self::empty_totals();
		$previous = self::empty_totals();
		$products = array();
		$start_ts = $start->getTimestamp();

		self::each_paid_order(
			$prev_start->getTimestamp(),
			$end->getTimestamp() - 1,
			static function ( WC_Order $order ) use ( &$current, &$previous, &$series, &$products, $start_ts ) {
				$net   = self::net_total( $order );
				$items = (int) $order->get_item_count() - absint( $order->get_item_count_refunded() );

				if ( $order->get_date_created()->getTimestamp() < $start_ts ) {
					self::add_to_totals( $previous, $net, $items );
					return;
				}

				self::add_to_totals( $current, $net, $items );

				$date = $order->get_date_created()->date( 'Y-m-d' );
				if ( isset( $series[ $date ] ) ) {
					$series[ $date ]['revenue'] += $net;
					++$series[ $date ]['orders'];
				}

				self::tally_products( $products, $order );
			}
		);

		$series      = self::round_series( $series );
		$today_point = end( $series );

		return array(
			'range'       => $days,
			'totals'      => self::finish_totals( $current ),
			'previous'    => self::finish_totals( $previous ),
			'today'       => array(
				'revenue' => $today_point ? $today_point['revenue'] : 0,
				'orders'  => $today_point ? $today_point['orders'] : 0,
			),
			'series'      => $series,
			'topProducts' => self::top_products( $products, 5 ),
		);
	}

	/**
	 * Rounds revenue in a keyed series and returns it as a list.
	 *
	 * @param array $series Points keyed by date.
	 * @return array
	 */
	public static function round_series( array $series ) {
		$decimals = wc_get_price_decimals();
		return array_values(
			array_map(
				static function ( $point ) use ( $decimals ) {
					$point['revenue'] = round( $point['revenue'], $decimals );
					return $point;
				},
				$series
			)
		);
	}

	/**
	 * A fresh totals bucket.
	 *
	 * @return array{revenue: float, orders: int, items: int}
	 */
	public static function empty_totals() {
		return array(
			'revenue' => 0.0,
			'orders'  => 0,
			'items'   => 0,
		);
	}

	/**
	 * Adds one order to a totals bucket.
	 *
	 * @param array $totals Bucket, by reference.
	 * @param float $net    Order total after refunds.
	 * @param int   $items  Items after refunds.
	 */
	public static function add_to_totals( array &$totals, $net, $items ) {
		$totals['revenue'] += $net;
		++$totals['orders'];
		$totals['items'] += max( 0, $items );
	}

	/**
	 * Rounds a bucket and adds the average order value.
	 *
	 * @param array $totals Bucket.
	 * @return array{revenue: float, orders: int, items: int, average: float}
	 */
	public static function finish_totals( array $totals ) {
		$decimals = wc_get_price_decimals();
		return array(
			'revenue' => round( $totals['revenue'], $decimals ),
			'orders'  => $totals['orders'],
			'items'   => $totals['items'],
			'average' => $totals['orders'] ? round( $totals['revenue'] / $totals['orders'], $decimals ) : 0,
		);
	}

	/**
	 * Best sellers by quantity, with image and edit link.
	 *
	 * @param array $products Per-product sums.
	 * @param int   $limit    How many to return.
	 * @return array
	 */
	public static function top_products( array $products, $limit = 5 ) {
		$products = array_filter(
			$products,
			static function ( $row ) {
				return $row['quantity'] > 0;
			}
		);

		usort(
			$products,
			static function ( $a, $b ) {
				return array( $b['quantity'], $b['revenue'] ) <=> array( $a['quantity'], $a['revenue'] );
			}
		);

		$top = array();
		foreach ( array_slice( $products, 0, $limit ) as $index => $row ) {
			$product = $row['id'] ? wc_get_product( $row['id'] ) : false;
			$top[]   = array(
				'id'       => $row['id'] ? (int) $row['id'] : -1 - $index,
				'name'     => $product ? $product->get_name() : $row['name'],
				'quantity' => (int) $row['quantity'],
				'revenue'  => round( $row['revenue'], wc_get_price_decimals() ),
				'image'    => $product ? self::image_url( $product ) : '',
				'editUrl'  => $product ? self::edit_url( $product ) : '',
			);
		}
		return $top;
	}

	/**
	 * Whether the current user may see a product's name, SKU and stock.
	 * Published products are public; private and draft ones need the
	 * read_product capability, checked on the parent for variations.
	 *
	 * @param WC_Product|int $product Product, variation or ID.
	 * @return bool
	 */
	public static function can_see_product( $product ) {
		$product = $product instanceof WC_Product ? $product : wc_get_product( absint( $product ) );
		if ( ! $product ) {
			return true; // Deleted products only appear by the name stored in old orders.
		}
		$id = $product->get_parent_id() ? $product->get_parent_id() : $product->get_id();
		return 'publish' === get_post_status( $id ) || current_user_can( 'read_product', $id );
	}

	/**
	 * Removes best sellers the current user may not see.
	 *
	 * @param array $rows Rows from top_products().
	 * @return array
	 */
	public static function visible_top_products( array $rows ) {
		return array_values(
			array_filter(
				$rows,
				static function ( $row ) {
					return $row['id'] <= 0 || self::can_see_product( (int) $row['id'] );
				}
			)
		);
	}

	/**
	 * Orders that need the owner's attention: paid and waiting to ship, or waiting for payment.
	 * Not cached, so the list is always current.
	 *
	 * @return array
	 */
	public static function orders_to_handle() {
		$orders = wc_get_orders(
			array(
				'type'    => 'shop_order',
				'status'  => array( 'processing' ),
				'limit'   => 6,
				'orderby' => 'date',
				'order'   => 'ASC',
			)
		);

		$list = array();
		foreach ( $orders as $order ) {
			if ( $order instanceof WC_Order ) {
				$list[] = self::order_summary( $order );
			}
		}

		return array(
			'toShip'    => (int) wc_orders_count( 'processing' ),
			'onHold'    => (int) wc_orders_count( 'on-hold' ),
			'items'     => $list,
			'listUrl'   => admin_url( 'admin.php?page=shopdesk-orders&filter=to-ship' ),
			'onHoldUrl' => admin_url( 'admin.php?page=shopdesk-orders&filter=awaiting' ),
		);
	}

	/**
	 * The fields the dashboard shows for one order.
	 *
	 * @param WC_Order $order Order.
	 * @return array
	 */
	public static function order_summary( WC_Order $order ) {
		$name    = trim( $order->get_formatted_billing_full_name() );
		$created = $order->get_date_created();

		return array(
			'id'       => $order->get_id(),
			'number'   => (string) $order->get_order_number(),
			'customer' => '' !== $name ? $name : __( 'Guest', 'shopdesk' ),
			'total'    => (float) $order->get_total(),
			'items'    => (int) $order->get_item_count(),
			'status'   => $order->get_status(),
			'date'     => $created ? $created->format( DATE_ATOM ) : '',
			'editUrl'  => $order->get_edit_order_url(),
			'viewUrl'  => admin_url( 'admin.php?page=shopdesk-orders&order=' . $order->get_id() ),
		);
	}

	/**
	 * Products at or below the WooCommerce low stock threshold, lowest first.
	 *
	 * @return array
	 */
	public static function low_stock( $for_current_user = true ) {
		$threshold = absint( get_option( 'woocommerce_notify_low_stock_amount', 2 ) );
		$statuses  = array( 'publish' );
		if ( ! $for_current_user || current_user_can( 'read_private_products' ) ) {
			$statuses[] = 'private';
		}

		$query = new WP_Query(
			array(
				'post_type'              => array( 'product', 'product_variation' ),
				'post_status'            => $statuses,
				'posts_per_page'         => 6,
				'fields'                 => 'ids',
				'update_post_term_cache' => false,
				'meta_key'               => '_stock', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'orderby'                => array(
					'meta_value_num' => 'ASC',
					'ID'             => 'ASC',
				),
				'meta_query'             => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					'relation' => 'AND',
					array(
						'key'   => '_manage_stock',
						'value' => 'yes',
					),
					array(
						'key'     => '_stock',
						'value'   => $threshold,
						'compare' => '<=',
						'type'    => 'NUMERIC',
					),
				),
			)
		);

		$items  = array();
		$hidden = 0;
		foreach ( $query->posts as $id ) {
			$product = wc_get_product( $id );
			if ( ! $product || ! $product->managing_stock() ) {
				continue;
			}
			// A variation is published even when its parent product is private.
			if ( $for_current_user && ! self::can_see_product( $product ) ) {
				++$hidden;
				continue;
			}
			$items[] = self::stock_summary( $product );
		}

		return array(
			'threshold' => $threshold,
			'count'     => max( count( $items ), (int) $query->found_posts - $hidden ),
			'items'     => $items,
			'listUrl'   => admin_url( 'admin.php?page=shopdesk-products&filter=low' ),
		);
	}

	/**
	 * The fields the dashboard shows for one product's stock.
	 *
	 * @param WC_Product $product Product or variation.
	 * @return array
	 */
	public static function stock_summary( WC_Product $product ) {
		return array(
			'id'      => $product->get_id(),
			'name'    => wp_strip_all_tags( $product->get_name() ),
			'sku'     => (string) $product->get_sku(),
			'stock'   => (int) $product->get_stock_quantity(),
			'image'   => self::image_url( $product ),
			'editUrl' => self::edit_url( $product ),
		);
	}

	/**
	 * Thumbnail URL, falling back to the parent product for variations.
	 *
	 * @param WC_Product $product Product.
	 * @return string
	 */
	public static function image_url( WC_Product $product ) {
		$image_id = $product->get_image_id();
		if ( ! $image_id && $product->get_parent_id() ) {
			$parent   = wc_get_product( $product->get_parent_id() );
			$image_id = $parent ? $parent->get_image_id() : 0;
		}
		$url = $image_id ? wp_get_attachment_image_url( (int) $image_id, 'thumbnail' ) : false;
		return $url ? $url : '';
	}

	/**
	 * Edit screen URL; variations open their parent product.
	 *
	 * @param WC_Product $product Product.
	 * @return string
	 */
	public static function edit_url( WC_Product $product ) {
		$id  = $product->get_parent_id() ? $product->get_parent_id() : $product->get_id();
		$url = get_edit_post_link( $id, 'raw' );
		return $url ? $url : '';
	}

	/**
	 * Orders screen URL for a status, for both HPOS and legacy storage.
	 *
	 * @param string $status Status without the wc- prefix, or empty for all.
	 * @return string
	 */
	public static function orders_url( $status = '' ) {
		$hpos = class_exists( \Automattic\WooCommerce\Utilities\OrderUtil::class )
			&& \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();

		$url = $hpos ? admin_url( 'admin.php?page=wc-orders' ) : admin_url( 'edit.php?post_type=shop_order' );

		return $status ? add_query_arg( $hpos ? 'status' : 'post_status', 'wc-' . $status, $url ) : $url;
	}
}
