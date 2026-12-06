<?php
/**
 * Products screen: list with filters, quick edit of price/stock/visibility, and quick create.
 *
 * @package ShopDesk
 */

defined( 'ABSPATH' ) || exit;

/**
 * Products.
 */
final class ShopDesk_Products {

	const PER_PAGE = 24;
	const STOCK    = array( 'all', 'low', 'out', 'draft' );

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	/**
	 * Schema for writable product fields, shared by update and create.
	 *
	 * @return array
	 */
	private static function field_args() {
		return array(
			'regular_price' => array( 'type' => 'string' ),
			'sale_price'    => array( 'type' => 'string' ),
			'stock'         => array(
				'type'    => array( 'integer', 'null' ),
				'minimum' => 0,
				'maximum' => 1000000,
			),
			'status'        => array(
				'type' => 'string',
				'enum' => array( 'publish', 'draft' ),
			),
		);
	}

	/**
	 * Registers the routes.
	 */
	public static function register_routes() {
		register_rest_route(
			ShopDesk_Rest::NAMESPACE,
			'/products',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( __CLASS__, 'rest_list' ),
					'permission_callback' => array( __CLASS__, 'can_view' ),
					'args'                => array(
						'search'   => array(
							'type'              => 'string',
							'default'           => '',
							'sanitize_callback' => 'sanitize_text_field',
						),
						'category' => array(
							'type'    => 'integer',
							'minimum' => 0,
							'default' => 0,
						),
						'filter'   => array(
							'type'    => 'string',
							'enum'    => self::STOCK,
							'default' => 'all',
						),
						'page'     => array(
							'type'    => 'integer',
							'minimum' => 1,
							'default' => 1,
						),
					),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( __CLASS__, 'rest_create' ),
					'permission_callback' => array( __CLASS__, 'can_create' ),
					'args'                => array_merge(
						self::field_args(),
						array(
							'name'        => array(
								'type'              => 'string',
								'required'          => true,
								'minLength'         => 1,
								'maxLength'         => 200,
								'sanitize_callback' => 'sanitize_text_field',
							),
							'description' => array(
								'type'              => 'string',
								'default'           => '',
								'maxLength'         => 5000,
								'sanitize_callback' => 'sanitize_textarea_field',
							),
							'category'    => array(
								'type'    => 'integer',
								'minimum' => 0,
								'default' => 0,
							),
							'image'       => array(
								'type'    => 'integer',
								'minimum' => 0,
								'default' => 0,
							),
						)
					),
				),
			)
		);

		register_rest_route(
			ShopDesk_Rest::NAMESPACE,
			'/products/(?P<id>\d+)',
			array(
				'methods'             => WP_REST_Server::EDITABLE,
				'callback'            => array( __CLASS__, 'rest_update' ),
				'permission_callback' => array( __CLASS__, 'can_edit' ),
				'args'                => self::field_args(),
			)
		);
	}

	/**
	 * Listing products.
	 *
	 * @return bool
	 */
	public static function can_view() {
		return current_user_can( 'edit_products' );
	}

	/**
	 * Creating products; publishing needs publish_products.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return bool
	 */
	public static function can_create( WP_REST_Request $request ) {
		if ( ! current_user_can( 'edit_products' ) ) {
			return false;
		}
		return 'publish' !== $request['status'] || current_user_can( 'publish_products' );
	}

	/**
	 * Editing one product.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return bool
	 */
	public static function can_edit( WP_REST_Request $request ) {
		$id = absint( $request['id'] );
		if ( ! current_user_can( 'edit_product', $id ) ) {
			return false;
		}
		return 'publish' !== $request['status'] || current_user_can( 'publish_products' );
	}

	/**
	 * Product categories for the filters and the create form.
	 *
	 * @return array[]
	 */
	public static function categories() {
		$terms = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => false,
				'number'     => 300,
				'orderby'    => 'name',
			)
		);
		if ( is_wp_error( $terms ) ) {
			return array();
		}
		return array_map(
			static function ( $term ) {
				return array(
					'id'   => (int) $term->term_id,
					'name' => html_entity_decode( $term->name, ENT_QUOTES, 'UTF-8' ),
				);
			},
			$terms
		);
	}

	/**
	 * GET /products.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function rest_list( WP_REST_Request $request ) {
		$filter = in_array( $request['filter'], self::STOCK, true ) ? $request['filter'] : 'all';
		$page   = max( 1, absint( $request['page'] ) );

		$statuses = 'draft' === $filter ? array( 'draft', 'pending' ) : array( 'publish', 'draft', 'pending' );
		if ( 'draft' !== $filter && current_user_can( 'read_private_products' ) ) {
			$statuses[] = 'private';
		}

		$args = array(
			'post_type'      => 'product',
			'post_status'    => $statuses,
			'posts_per_page' => self::PER_PAGE,
			'paged'          => $page,
			'fields'         => 'ids',
			'orderby'        => array(
				'date' => 'DESC',
				'ID'   => 'DESC',
			),
		);

		// Without edit_others_products a user only works on their own products
		// (including their own drafts), like on the WooCommerce Products screen.
		if ( ! current_user_can( 'edit_others_products' ) ) {
			$args['author'] = get_current_user_id();
		}

		$search = trim( (string) $request['search'] );
		if ( '' !== $search ) {
			$args['s'] = $search;
		}

		$category = absint( $request['category'] );
		if ( $category ) {
			$args['tax_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
				array(
					'taxonomy' => 'product_cat',
					'field'    => 'term_id',
					'terms'    => $category,
				),
			);
		}

		if ( 'out' === $filter ) {
			$args['meta_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				array(
					'key'   => '_stock_status',
					'value' => 'outofstock',
				),
			);
		} elseif ( 'low' === $filter ) {
			$args['meta_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				'relation' => 'AND',
				array(
					'key'   => '_manage_stock',
					'value' => 'yes',
				),
				array(
					'key'     => '_stock',
					'value'   => absint( get_option( 'woocommerce_notify_low_stock_amount', 2 ) ),
					'compare' => '<=',
					'type'    => 'NUMERIC',
				),
			);
		}

		$query = new WP_Query( $args );
		$items = array();
		foreach ( $query->posts as $id ) {
			$product = wc_get_product( $id );
			if ( $product ) {
				$items[] = self::row( $product );
			}
		}

		return rest_ensure_response(
			array(
				'items' => $items,
				'total' => (int) $query->found_posts,
				'pages' => (int) $query->max_num_pages,
				'page'  => $page,
			)
		);
	}

	/**
	 * One product card.
	 *
	 * @param WC_Product $product Product.
	 * @return array
	 */
	public static function row( WC_Product $product ) {
		$categories = array();
		foreach ( $product->get_category_ids() as $term_id ) {
			$term = get_term( $term_id, 'product_cat' );
			if ( $term && ! is_wp_error( $term ) ) {
				$categories[] = html_entity_decode( $term->name, ENT_QUOTES, 'UTF-8' );
			}
		}

		$simple = $product->is_type( 'simple' );

		return array(
			'id'           => $product->get_id(),
			'name'         => wp_strip_all_tags( $product->get_name() ),
			'sku'          => (string) $product->get_sku(),
			'type'         => $product->get_type(),
			'status'       => $product->get_status(),
			'image'        => ShopDesk_Stats::image_url( $product ),
			'regularPrice' => (string) $product->get_regular_price(),
			'salePrice'    => (string) $product->get_sale_price(),
			'priceText'    => trim( html_entity_decode( wp_strip_all_tags( $product->get_price_html() ), ENT_QUOTES, 'UTF-8' ) ),
			'onSale'       => $product->is_on_sale(),
			'manageStock'  => $product->managing_stock(),
			'stock'        => $product->managing_stock() ? (int) $product->get_stock_quantity() : null,
			'stockStatus'  => $product->get_stock_status(),
			'categories'   => $categories,
			'editable'     => $simple,
			'editUrl'      => ShopDesk_Stats::edit_url( $product ),
			'viewUrl'      => (string) get_permalink( $product->get_id() ),
		);
	}

	/**
	 * Validates and applies price, stock and status changes to a product.
	 *
	 * @param WC_Product      $product Product (not yet saved).
	 * @param WP_REST_Request $request Request.
	 * @return true|WP_Error
	 */
	private static function apply_fields( WC_Product $product, WP_REST_Request $request ) {
		$params = $request->get_params();
		$simple = $product->is_type( 'simple' );

		if ( array_key_exists( 'regular_price', $params ) || array_key_exists( 'sale_price', $params ) ) {
			if ( ! $simple ) {
				return new WP_Error( 'shopdesk_price_variable', __( 'Prices of this product type are edited in the full product editor.', 'shopdesk' ), array( 'status' => 400 ) );
			}

			$regular = array_key_exists( 'regular_price', $params ) ? self::price( $params['regular_price'] ) : $product->get_regular_price();
			$sale    = array_key_exists( 'sale_price', $params ) ? self::price( $params['sale_price'] ) : $product->get_sale_price();

			if ( is_wp_error( $regular ) ) {
				return $regular;
			}
			if ( is_wp_error( $sale ) ) {
				return $sale;
			}
			if ( '' === $regular ) {
				return new WP_Error( 'shopdesk_price_required', __( 'Please enter a price.', 'shopdesk' ), array( 'status' => 400 ) );
			}
			if ( '' !== $sale && (float) $sale >= (float) $regular ) {
				return new WP_Error( 'shopdesk_sale_too_high', __( 'The sale price must be lower than the regular price.', 'shopdesk' ), array( 'status' => 400 ) );
			}

			$product->set_regular_price( $regular );
			$product->set_sale_price( $sale );
		}

		if ( array_key_exists( 'stock', $params ) && null !== $params['stock'] ) {
			if ( ! $simple && ! $product->managing_stock() ) {
				return new WP_Error( 'shopdesk_stock_variable', __( 'Stock of this product type is edited in the full product editor.', 'shopdesk' ), array( 'status' => 400 ) );
			}
			$product->set_manage_stock( true );
			$product->set_stock_quantity( absint( $params['stock'] ) );
		}

		if ( isset( $params['status'] ) && in_array( $params['status'], array( 'publish', 'draft' ), true ) ) {
			$product->set_status( $params['status'] );
		}

		return true;
	}

	/**
	 * Normalises a price string ("12,50" or "12.50") or returns an error.
	 *
	 * @param mixed $value Raw price.
	 * @return string|WP_Error Empty string for "no price".
	 */
	private static function price( $value ) {
		$value = trim( (string) $value );
		if ( '' === $value ) {
			return '';
		}
		$value = wc_format_decimal( str_replace( ',', '.', $value ) );
		if ( '' === $value || ! is_numeric( $value ) || (float) $value < 0 ) {
			return new WP_Error( 'shopdesk_bad_price', __( 'Please enter a valid price, for example 24.90.', 'shopdesk' ), array( 'status' => 400 ) );
		}
		return $value;
	}

	/**
	 * PUT/POST /products/<id>.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function rest_update( WP_REST_Request $request ) {
		$product = wc_get_product( absint( $request['id'] ) );
		if ( ! $product || $product->is_type( 'variation' ) ) {
			return new WP_Error( 'shopdesk_product_not_found', __( 'That product could not be found.', 'shopdesk' ), array( 'status' => 404 ) );
		}

		$result = self::apply_fields( $product, $request );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$product->save();

		return rest_ensure_response( self::row( wc_get_product( $product->get_id() ) ) );
	}

	/**
	 * POST /products: a simple product with the essentials.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function rest_create( WP_REST_Request $request ) {
		$name = trim( (string) $request['name'] );
		if ( '' === $name ) {
			return new WP_Error( 'shopdesk_name_required', __( 'Please give the product a name.', 'shopdesk' ), array( 'status' => 400 ) );
		}

		$product = new WC_Product_Simple();
		$product->set_name( $name );
		$product->set_status( 'publish' === $request['status'] ? 'publish' : 'draft' );
		$product->set_description( (string) $request['description'] );

		$result = self::apply_fields( $product, $request );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$category = absint( $request['category'] );
		if ( $category && term_exists( $category, 'product_cat' ) ) {
			$product->set_category_ids( array( $category ) );
		}

		$image = absint( $request['image'] );
		if ( $image ) {
			if ( ! wp_attachment_is_image( $image ) || ! current_user_can( 'read_post', $image ) ) {
				return new WP_Error( 'shopdesk_bad_image', __( 'That image could not be used. Please choose another one.', 'shopdesk' ), array( 'status' => 400 ) );
			}
			$product->set_image_id( $image );
		}

		$product->save();

		$response = rest_ensure_response( self::row( wc_get_product( $product->get_id() ) ) );
		$response->set_status( 201 );
		return $response;
	}
}
