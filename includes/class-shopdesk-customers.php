<?php
/**
 * Customers screen: everyone who paid for an order (guests included), grouped by email.
 *
 * Built from paid orders so guest checkouts count too. The result is cached until an
 * order changes. Very large stores are capped at MAX_ORDERS of the newest paid orders.
 *
 * @package ShopDesk
 */

defined( 'ABSPATH' ) || exit;

/**
 * Customers.
 */
final class ShopDesk_Customers {

	const PER_PAGE   = 25;
	const MAX_ORDERS = 20000;
	const SORTS      = array( 'recent', 'spent', 'orders', 'name' );

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	/**
	 * Registers the route.
	 */
	public static function register_routes() {
		register_rest_route(
			ShopDesk_Rest::NAMESPACE,
			'/customers',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'rest_list' ),
				'permission_callback' => array( __CLASS__, 'can_view' ),
				'args'                => array(
					'search' => array(
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'sort'   => array(
						'type'    => 'string',
						'enum'    => self::SORTS,
						'default' => 'recent',
					),
					'page'   => array(
						'type'    => 'integer',
						'minimum' => 1,
						'default' => 1,
					),
				),
			)
		);
	}

	/**
	 * Customer details are personal data: report access plus order access.
	 *
	 * @return bool
	 */
	public static function can_view() {
		return current_user_can( 'view_woocommerce_reports' ) && current_user_can( 'edit_shop_orders' );
	}

	/**
	 * All customers, newest activity first (cached).
	 *
	 * @return array{customers: array[], capped: bool}
	 */
	public static function all() {
		return ShopDesk_Stats::cached( 'shopdesk_customers', array( __CLASS__, 'compute' ) );
	}

	/**
	 * Groups paid orders by billing email.
	 *
	 * @return array{customers: array[], capped: bool}
	 */
	public static function compute() {
		$customers = array();
		$visited   = 0;
		$page      = 1;
		$capped    = false;

		// Newest first, so a cap keeps the most relevant customers.
		do {
			$orders = wc_get_orders(
				array(
					'type'    => 'shop_order',
					'status'  => wc_get_is_paid_statuses(),
					'limit'   => ShopDesk_Stats::BATCH_SIZE,
					'page'    => $page,
					'orderby' => 'date',
					'order'   => 'DESC',
				)
			);

			foreach ( $orders as $order ) {
				if ( ! $order instanceof WC_Order ) {
					continue;
				}
				if ( ++$visited > self::MAX_ORDERS ) {
					$capped = true;
					break 2;
				}

				$email = strtolower( trim( (string) $order->get_billing_email() ) );
				$key   = '' !== $email ? $email : 'order-' . $order->get_id();
				$date  = $order->get_date_created() ? $order->get_date_created()->format( DATE_ATOM ) : '';

				if ( ! isset( $customers[ $key ] ) ) {
					$name = trim( $order->get_formatted_billing_full_name() );
					$customers[ $key ] = array(
						'key'       => md5( $key ),
						'name'      => '' !== $name ? $name : __( 'Guest', 'shopdesk' ),
						'email'     => $email,
						'phone'     => (string) $order->get_billing_phone(),
						'city'      => (string) $order->get_billing_city(),
						'country'   => (string) $order->get_billing_country(),
						'userId'    => (int) $order->get_customer_id(),
						'orders'    => 0,
						'spent'     => 0.0,
						'lastOrder' => $date,
						'first'     => $date,
					);
				}

				++$customers[ $key ]['orders'];
				$customers[ $key ]['spent'] += ShopDesk_Stats::net_total( $order );
				$customers[ $key ]['first']  = $date;
				if ( ! $customers[ $key ]['userId'] && $order->get_customer_id() ) {
					$customers[ $key ]['userId'] = (int) $order->get_customer_id();
				}
			}

			++$page;
		} while ( count( $orders ) === ShopDesk_Stats::BATCH_SIZE );

		$decimals = wc_get_price_decimals();
		foreach ( $customers as &$customer ) {
			$customer['spent'] = round( $customer['spent'], $decimals );
		}
		unset( $customer );

		return array(
			'customers' => array_values( $customers ),
			'capped'    => $capped,
		);
	}

	/**
	 * GET /customers.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function rest_list( WP_REST_Request $request ) {
		$data      = self::all();
		$customers = $data['customers'];

		$total_spent = array_sum( wp_list_pluck( $customers, 'spent' ) );
		$returning   = count(
			array_filter(
				$customers,
				static function ( $c ) {
					return $c['orders'] > 1;
				}
			)
		);
		$count       = count( $customers );

		$search = function_exists( 'mb_strtolower' ) ? mb_strtolower( trim( (string) $request['search'] ) ) : strtolower( trim( (string) $request['search'] ) );
		if ( '' !== $search ) {
			$customers = array_values(
				array_filter(
					$customers,
					static function ( $c ) use ( $search ) {
						$haystack = $c['name'] . ' ' . $c['email'] . ' ' . $c['city'] . ' ' . $c['phone'];
						$haystack = function_exists( 'mb_strtolower' ) ? mb_strtolower( $haystack ) : strtolower( $haystack );
						return false !== strpos( $haystack, $search );
					}
				)
			);
		}

		$sort = in_array( $request['sort'], self::SORTS, true ) ? $request['sort'] : 'recent';
		usort(
			$customers,
			static function ( $a, $b ) use ( $sort ) {
				switch ( $sort ) {
					case 'spent':
						return $b['spent'] <=> $a['spent'];
					case 'orders':
						return array( $b['orders'], $b['spent'] ) <=> array( $a['orders'], $a['spent'] );
					case 'name':
						return strcasecmp( $a['name'], $b['name'] );
					default:
						return strcmp( $b['lastOrder'], $a['lastOrder'] );
				}
			}
		);

		$page  = max( 1, absint( $request['page'] ) );
		$pages = (int) ceil( count( $customers ) / self::PER_PAGE );
		$items = array_slice( $customers, ( $page - 1 ) * self::PER_PAGE, self::PER_PAGE );

		$countries = WC()->countries ? WC()->countries->get_countries() : array();
		$orders    = admin_url( 'admin.php?page=shopdesk-orders' );

		$items = array_map(
			static function ( $c ) use ( $countries, $orders ) {
				$c['countryName'] = isset( $countries[ $c['country'] ] ) ? html_entity_decode( $countries[ $c['country'] ], ENT_QUOTES, 'UTF-8' ) : $c['country'];
				$c['ordersUrl']   = '' !== $c['email'] ? add_query_arg( 'search', rawurlencode( $c['email'] ), $orders ) : '';
				$c['profileUrl']  = $c['userId'] && current_user_can( 'edit_user', $c['userId'] ) ? get_edit_user_link( $c['userId'] ) : '';
				unset( $c['first'] );
				return $c;
			},
			$items
		);

		return rest_ensure_response(
			array(
				'items'   => $items,
				'total'   => count( $customers ),
				'pages'   => $pages,
				'page'    => $page,
				'capped'  => $data['capped'],
				'summary' => array(
					'customers' => $count,
					'returning' => $returning,
					'average'   => $count ? round( $total_spent / $count, wc_get_price_decimals() ) : 0,
				),
			)
		);
	}
}
