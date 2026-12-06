<?php
/**
 * REST API used by the dashboard app.
 *
 * GET  shopdesk/v1/overview                 Sales, orders to handle, low stock.
 * POST shopdesk/v1/products/<id>/stock      Add units to a product's stock.
 * POST shopdesk/v1/preferences              Save the dashboard layout for the current user.
 *
 * Orders, products, customers and reports routes live in their own classes.
 *
 * Every route checks capabilities; write routes also rely on the REST cookie nonce.
 *
 * @package ShopDesk
 */

defined( 'ABSPATH' ) || exit;

/**
 * REST routes.
 */
final class ShopDesk_Rest {

	const NAMESPACE  = 'shopdesk/v1';
	const PREFS_META = 'shopdesk_dashboard';
	const CARDS      = array( 'help', 'kpis', 'chart', 'orders', 'stock', 'top' );

	/**
	 * Hooks the route registration.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	/**
	 * Registers the routes.
	 */
	public static function register_routes() {
		register_rest_route(
			self::NAMESPACE,
			'/overview',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'get_overview' ),
				'permission_callback' => array( __CLASS__, 'can_view' ),
				'args'                => array(
					'range' => array(
						'type'    => 'integer',
						'enum'    => ShopDesk_Stats::RANGES,
						'default' => 7,
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/preferences',
			array(
				'methods'             => WP_REST_Server::EDITABLE,
				'callback'            => array( __CLASS__, 'save_preferences' ),
				'permission_callback' => array( __CLASS__, 'can_view' ),
				'args'                => array(
					'order'  => array(
						'type'     => 'array',
						'items'    => array(
							'type' => 'string',
							'enum' => self::CARDS,
						),
						'required' => true,
					),
					'hidden' => array(
						'type'     => 'array',
						'items'    => array(
							'type' => 'string',
							'enum' => self::CARDS,
						),
						'required' => true,
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/products/(?P<id>\d+)/stock',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'add_stock' ),
				'permission_callback' => array( __CLASS__, 'can_edit_product' ),
				'args'                => array(
					'id'  => array(
						'type'     => 'integer',
						'minimum'  => 1,
						'required' => true,
					),
					'add' => array(
						'type'     => 'integer',
						'minimum'  => 1,
						'maximum'  => 100000,
						'required' => true,
					),
				),
			)
		);
	}

	/**
	 * Store numbers are business data: only people who can see WooCommerce reports.
	 *
	 * @return bool
	 */
	public static function can_view() {
		return current_user_can( 'view_woocommerce_reports' );
	}

	/**
	 * Permission for changing stock, checked against the product (or a variation's parent).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return bool
	 */
	public static function can_edit_product( WP_REST_Request $request ) {
		$product = wc_get_product( absint( $request['id'] ) );
		if ( ! $product ) {
			// Let the callback answer with a clear 404 for people who could edit products.
			return current_user_can( 'edit_products' );
		}
		$id = $product->get_parent_id() ? $product->get_parent_id() : $product->get_id();
		return current_user_can( 'edit_product', $id );
	}

	/**
	 * GET overview.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function get_overview( WP_REST_Request $request ) {
		$data = ShopDesk_Stats::overview( $request['range'] );
		// Sales are cached for the whole shop; private products are only listed
		// for people who may read them.
		$data['sales']['topProducts'] = ShopDesk_Stats::visible_top_products( $data['sales']['topProducts'] );
		// Report access shows totals and counts; customer names and order
		// details need order access, as on the Orders screen.
		if ( ! current_user_can( 'edit_shop_orders' ) ) {
			$data['orders']['items']  = array();
			$data['orders']['hidden'] = true;
		}
		$response = rest_ensure_response( $data );
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}

	/**
	 * Dashboard layout for the current user: card order and hidden cards.
	 *
	 * @return array{order: string[], hidden: string[]}
	 */
	public static function preferences() {
		$saved  = get_user_meta( get_current_user_id(), self::PREFS_META, true );
		$saved  = is_array( $saved ) ? $saved : array();
		$order  = isset( $saved['order'] ) && is_array( $saved['order'] ) ? array_values( array_intersect( $saved['order'], self::CARDS ) ) : array();
		$hidden = isset( $saved['hidden'] ) && is_array( $saved['hidden'] ) ? array_values( array_intersect( $saved['hidden'], self::CARDS ) ) : array();

		// Cards added in later versions go to the end.
		foreach ( self::CARDS as $card ) {
			if ( ! in_array( $card, $order, true ) ) {
				$order[] = $card;
			}
		}

		return array(
			'order'  => $order,
			'hidden' => $hidden,
		);
	}

	/**
	 * POST /preferences.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function save_preferences( WP_REST_Request $request ) {
		update_user_meta(
			get_current_user_id(),
			self::PREFS_META,
			array(
				'order'  => array_values( array_unique( array_intersect( (array) $request['order'], self::CARDS ) ) ),
				'hidden' => array_values( array_unique( array_intersect( (array) $request['hidden'], self::CARDS ) ) ),
			)
		);
		return rest_ensure_response( self::preferences() );
	}

	/**
	 * POST add stock.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function add_stock( WP_REST_Request $request ) {
		$product = wc_get_product( absint( $request['id'] ) );

		if ( ! $product ) {
			return new WP_Error( 'shopdesk_product_not_found', __( 'That product could not be found.', 'shopdesk' ), array( 'status' => 404 ) );
		}

		if ( ! $product->managing_stock() ) {
			return new WP_Error(
				'shopdesk_stock_not_managed',
				__( 'Stock is not tracked for this product. Turn on "Track stock quantity" in the product settings first.', 'shopdesk' ),
				array( 'status' => 409 )
			);
		}

		$new_stock = wc_update_product_stock( $product, absint( $request['add'] ), 'increase' );

		if ( false === $new_stock || null === $new_stock ) {
			return new WP_Error( 'shopdesk_stock_failed', __( 'The stock could not be updated. Please try again.', 'shopdesk' ), array( 'status' => 500 ) );
		}

		$product = wc_get_product( $product->get_id() );

		return rest_ensure_response(
			array(
				'product' => ShopDesk_Stats::stock_summary( $product ),
				'stock'   => ShopDesk_Stats::low_stock(),
			)
		);
	}
}
