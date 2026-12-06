<?php
/**
 * Orders screen: list, details, status changes with tracking numbers, notes and packing slips.
 *
 * @package ShopDesk
 */

defined( 'ABSPATH' ) || exit;

/**
 * Orders.
 */
final class ShopDesk_Orders {

	const PER_PAGE        = 20;
	const META_TRACKING   = '_shopdesk_tracking_number';
	const META_CARRIER    = '_shopdesk_tracking_carrier';
	const SLIP_ACTION     = 'shopdesk_packing_slip';
	const FILTERS         = array( 'all', 'to-ship', 'awaiting', 'completed', 'cancelled' );
	const TARGET_STATUSES = array( 'processing', 'completed' );

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
		add_action( 'admin_post_' . self::SLIP_ACTION, array( __CLASS__, 'packing_slip' ) );
		add_action( 'woocommerce_email_order_meta', array( __CLASS__, 'email_tracking' ), 20, 3 );
	}

	/**
	 * Statuses behind each filter tab.
	 *
	 * @param string $filter Filter key.
	 * @return string[]
	 */
	public static function statuses_for( $filter ) {
		switch ( $filter ) {
			case 'to-ship':
				return array( 'processing' );
			case 'awaiting':
				return array( 'on-hold', 'pending' );
			case 'completed':
				return array( 'completed' );
			case 'cancelled':
				return array( 'cancelled', 'refunded', 'failed' );
			default:
				$all = array_map(
					static function ( $status ) {
						return 'wc-' === substr( $status, 0, 3 ) ? substr( $status, 3 ) : $status;
					},
					array_keys( wc_get_order_statuses() )
				);
				return array_values( array_diff( $all, array( 'checkout-draft' ) ) );
		}
	}

	/**
	 * Registers the routes.
	 */
	public static function register_routes() {
		register_rest_route(
			ShopDesk_Rest::NAMESPACE,
			'/orders',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'rest_list' ),
				'permission_callback' => array( __CLASS__, 'can_manage' ),
				'args'                => array(
					'filter' => array(
						'type'    => 'string',
						'enum'    => self::FILTERS,
						'default' => 'all',
					),
					'search' => array(
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'page'   => array(
						'type'    => 'integer',
						'minimum' => 1,
						'default' => 1,
					),
				),
			)
		);

		register_rest_route(
			ShopDesk_Rest::NAMESPACE,
			'/orders/(?P<id>\d+)',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'rest_detail' ),
				'permission_callback' => array( __CLASS__, 'can_read_order' ),
			)
		);

		register_rest_route(
			ShopDesk_Rest::NAMESPACE,
			'/orders/(?P<id>\d+)/status',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'rest_status' ),
				'permission_callback' => array( __CLASS__, 'can_edit_order' ),
				'args'                => array(
					'status'   => array(
						'type'     => 'string',
						'enum'     => self::TARGET_STATUSES,
						'required' => true,
					),
					'tracking' => array(
						'type'              => 'string',
						'default'           => '',
						'maxLength'         => 100,
						'sanitize_callback' => 'sanitize_text_field',
					),
					'carrier'  => array(
						'type'              => 'string',
						'default'           => '',
						'maxLength'         => 60,
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);

		register_rest_route(
			ShopDesk_Rest::NAMESPACE,
			'/orders/(?P<id>\d+)/notes',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'rest_add_note' ),
				'permission_callback' => array( __CLASS__, 'can_edit_order' ),
				'args'                => array(
					'note'     => array(
						'type'              => 'string',
						'required'          => true,
						'minLength'         => 1,
						'maxLength'         => 2000,
						'sanitize_callback' => 'sanitize_textarea_field',
					),
					'customer' => array(
						'type'    => 'boolean',
						'default' => false,
					),
				),
			)
		);
	}

	/**
	 * Viewing and handling orders needs the WooCommerce order capability.
	 *
	 * @return bool
	 */
	public static function can_manage() {
		return current_user_can( 'edit_shop_orders' );
	}

	/**
	 * Permission to view one order, checked against that order.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return bool
	 */
	public static function can_read_order( WP_REST_Request $request ) {
		return self::user_can_order( absint( $request['id'] ), 'read' );
	}

	/**
	 * Permission to change one order (status, notes, emails to the customer),
	 * checked against that order.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return bool
	 */
	public static function can_edit_order( WP_REST_Request $request ) {
		return self::user_can_order( absint( $request['id'] ), 'edit' );
	}

	/**
	 * Checks a capability for a specific order the same way the WooCommerce
	 * REST API does, so it works with and without HPOS.
	 *
	 * @param int    $order_id Order ID.
	 * @param string $context  'read' or 'edit'.
	 * @return bool
	 */
	private static function user_can_order( $order_id, $context ) {
		if ( ! current_user_can( 'edit_shop_orders' ) ) {
			return false;
		}
		$order = wc_get_order( $order_id );
		if ( ! $order instanceof WC_Order ) {
			// The callback answers with a clear 404.
			return true;
		}
		if ( function_exists( 'wc_rest_check_post_permissions' ) ) {
			return (bool) wc_rest_check_post_permissions( 'shop_order', $context, $order->get_id() );
		}
		return current_user_can( 'read' === $context ? 'read_shop_order' : 'edit_shop_order', $order->get_id() );
	}

	/**
	 * Loads a real order (not a refund) or returns an error.
	 *
	 * @param int $id Order ID.
	 * @return WC_Order|WP_Error
	 */
	private static function find( $id ) {
		$order = wc_get_order( absint( $id ) );
		if ( ! $order instanceof WC_Order || 'shop_order' !== $order->get_type() ) {
			return new WP_Error( 'shopdesk_order_not_found', __( 'That order could not be found.', 'shopdesk' ), array( 'status' => 404 ) );
		}
		return $order;
	}

	/**
	 * Whether WooCommerce stores orders in its own tables.
	 *
	 * @return bool
	 */
	private static function hpos() {
		return class_exists( \Automattic\WooCommerce\Utilities\OrderUtil::class )
			&& \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
	}

	/**
	 * GET /orders.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function rest_list( WP_REST_Request $request ) {
		$filter = in_array( $request['filter'], self::FILTERS, true ) ? $request['filter'] : 'all';
		$search = trim( (string) $request['search'] );
		$page   = max( 1, absint( $request['page'] ) );

		$args = array(
			'type'     => 'shop_order',
			'status'   => self::statuses_for( $filter ),
			'limit'    => self::PER_PAGE,
			'page'     => $page,
			'paginate' => true,
			'orderby'  => 'date',
			'order'    => 'DESC',
		);

		$empty = false;
		if ( '' !== $search ) {
			if ( self::hpos() ) {
				$args['s'] = $search;
			} else {
				$ids = WC_Data_Store::load( 'order' )->search_orders( $search );
				$ids = array_values( array_filter( array_map( 'absint', (array) $ids ) ) );
				if ( $ids ) {
					$args['post__in'] = $ids;
				} else {
					$empty = true;
				}
			}
		}

		$items = array();
		$total = 0;
		$pages = 0;

		if ( ! $empty ) {
			$result = wc_get_orders( $args );
			foreach ( $result->orders as $order ) {
				if ( $order instanceof WC_Order ) {
					$items[] = self::row( $order );
				}
			}
			$total = (int) $result->total;
			$pages = (int) $result->max_num_pages;
		}

		return rest_ensure_response(
			array(
				'items'  => $items,
				'total'  => $total,
				'pages'  => $pages,
				'page'   => $page,
				'counts' => self::counts(),
			)
		);
	}

	/**
	 * Number of orders behind each filter tab.
	 *
	 * @return array<string,int>
	 */
	public static function counts() {
		$counts = array();
		foreach ( self::FILTERS as $filter ) {
			$sum = 0;
			foreach ( self::statuses_for( $filter ) as $status ) {
				$sum += (int) wc_orders_count( $status );
			}
			$counts[ $filter ] = $sum;
		}
		return $counts;
	}

	/**
	 * One row in the orders list.
	 *
	 * @param WC_Order $order Order.
	 * @return array
	 */
	public static function row( WC_Order $order ) {
		return array_merge(
			ShopDesk_Stats::order_summary( $order ),
			array(
				'email'       => (string) $order->get_billing_email(),
				'payment'     => wp_strip_all_tags( (string) $order->get_payment_method_title() ),
				'statusLabel' => wc_get_order_status_name( $order->get_status() ),
			)
		);
	}

	/**
	 * Address lines without HTML.
	 *
	 * @param string $formatted Formatted address with <br/> separators.
	 * @return string[]
	 */
	private static function address_lines( $formatted ) {
		$lines = preg_split( '/<br\s*\/?>/i', (string) $formatted );
		$lines = array_map(
			static function ( $line ) {
				return trim( html_entity_decode( wp_strip_all_tags( $line ), ENT_QUOTES, 'UTF-8' ) );
			},
			$lines ? $lines : array()
		);
		return array_values( array_filter( $lines, 'strlen' ) );
	}

	/**
	 * Everything the details panel shows.
	 *
	 * @param WC_Order $order Order.
	 * @return array
	 */
	public static function detail( WC_Order $order ) {
		$items = array();
		foreach ( $order->get_items() as $item ) {
			if ( ! $item instanceof WC_Order_Item_Product ) {
				continue;
			}
			$product = $item->get_product();
			$meta    = array();
			foreach ( $item->get_formatted_meta_data( '_', true ) as $entry ) {
				$meta[] = array(
					'key'   => wp_strip_all_tags( $entry->display_key ),
					'value' => trim( wp_strip_all_tags( $entry->display_value ) ),
				);
			}
			$items[] = array(
				'id'       => $item->get_id(),
				'name'     => $item->get_name(),
				'quantity' => (int) $item->get_quantity(),
				'total'    => (float) $item->get_total(),
				'sku'      => $product ? (string) $product->get_sku() : '',
				'image'    => $product ? ShopDesk_Stats::image_url( $product ) : '',
				'meta'     => $meta,
			);
		}

		$notes = array();
		foreach ( wc_get_order_notes( array( 'order_id' => $order->get_id() ) ) as $note ) {
			$notes[] = array(
				'id'       => (int) $note->id,
				'content'  => trim( html_entity_decode( wp_strip_all_tags( $note->content ), ENT_QUOTES, 'UTF-8' ) ),
				'date'     => $note->date_created ? $note->date_created->format( DATE_ATOM ) : '',
				'customer' => (bool) $note->customer_note,
				'author'   => (string) $note->added_by,
			);
		}

		$shipping = self::address_lines( $order->get_formatted_shipping_address() );

		return array_merge(
			self::row( $order ),
			array(
				'phone'        => (string) $order->get_billing_phone(),
				'billing'      => self::address_lines( $order->get_formatted_billing_address() ),
				'shipping'     => $shipping,
				'shippingName' => wp_strip_all_tags( (string) $order->get_shipping_method() ),
				'customerNote' => (string) $order->get_customer_note(),
				'lines'        => $items,
				'totals'       => array(
					'subtotal' => (float) $order->get_subtotal(),
					'discount' => (float) $order->get_total_discount(),
					'shipping' => (float) $order->get_shipping_total(),
					'tax'      => (float) $order->get_total_tax(),
					'refunded' => (float) $order->get_total_refunded(),
					'total'    => (float) $order->get_total(),
				),
				'tracking'     => (string) $order->get_meta( self::META_TRACKING ),
				'carrier'      => (string) $order->get_meta( self::META_CARRIER ),
				'notes'        => $notes,
				'slipUrl'      => self::slip_url( $order->get_id() ),
				'canShip'      => $order->has_status( array( 'processing', 'on-hold' ) ),
				'canMarkPaid'  => $order->has_status( array( 'on-hold', 'pending', 'failed' ) ),
			)
		);
	}

	/**
	 * GET /orders/<id>.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function rest_detail( WP_REST_Request $request ) {
		$order = self::find( $request['id'] );
		if ( is_wp_error( $order ) ) {
			return $order;
		}
		return rest_ensure_response( self::detail( $order ) );
	}

	/**
	 * POST /orders/<id>/status: mark as paid (processing) or as shipped (completed).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function rest_status( WP_REST_Request $request ) {
		$order = self::find( $request['id'] );
		if ( is_wp_error( $order ) ) {
			return $order;
		}

		$target  = (string) $request['status'];
		$allowed = array(
			'processing' => array( 'on-hold', 'pending', 'failed' ),
			'completed'  => array( 'processing', 'on-hold' ),
		);

		if ( ! isset( $allowed[ $target ] ) || ! $order->has_status( $allowed[ $target ] ) ) {
			return new WP_Error(
				'shopdesk_order_wrong_status',
				__( 'This order cannot be moved to that status from here. Open it in WooCommerce to change it.', 'shopdesk' ),
				array( 'status' => 409 )
			);
		}

		$tracking = trim( (string) $request['tracking'] );
		$carrier  = trim( (string) $request['carrier'] );
		if ( 'completed' === $target && '' !== $tracking ) {
			$order->update_meta_data( self::META_TRACKING, $tracking );
			$order->update_meta_data( self::META_CARRIER, $carrier );
			$order->save();
		}

		$name = wp_get_current_user()->display_name;
		$note = 'completed' === $target
			? sprintf(
				/* translators: %s: name of the person who shipped the order. */
				__( 'Marked as shipped in ShopDesk by %s.', 'shopdesk' ),
				$name
			)
			: sprintf(
				/* translators: %s: name of the person who confirmed the payment. */
				__( 'Payment confirmed in ShopDesk by %s.', 'shopdesk' ),
				$name
			);

		if ( 'processing' === $target && ! $order->get_date_paid() ) {
			$order->set_date_paid( time() );
		}

		$order->update_status( $target, $note, true );

		return rest_ensure_response(
			array(
				'order'  => self::detail( wc_get_order( $order->get_id() ) ),
				'counts' => self::counts(),
			)
		);
	}

	/**
	 * POST /orders/<id>/notes. Customer notes are emailed by WooCommerce.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function rest_add_note( WP_REST_Request $request ) {
		$order = self::find( $request['id'] );
		if ( is_wp_error( $order ) ) {
			return $order;
		}

		$text = trim( (string) $request['note'] );
		if ( '' === $text ) {
			return new WP_Error( 'shopdesk_empty_note', __( 'Please write a note first.', 'shopdesk' ), array( 'status' => 400 ) );
		}

		$order->add_order_note( $text, $request['customer'] ? 1 : 0, true );

		return rest_ensure_response( array( 'order' => self::detail( wc_get_order( $order->get_id() ) ) ) );
	}

	/**
	 * Nonced URL of the printable packing slip.
	 *
	 * @param int $order_id Order ID.
	 * @return string
	 */
	public static function slip_url( $order_id ) {
		// Not wp_nonce_url(): it HTML-escapes "&" to "&amp;", which breaks the
		// link when it is used from JavaScript.
		return add_query_arg(
			array(
				'action'   => self::SLIP_ACTION,
				'order'    => absint( $order_id ),
				'_wpnonce' => wp_create_nonce( self::SLIP_ACTION . '_' . absint( $order_id ) ),
			),
			admin_url( 'admin-post.php' )
		);
	}

	/**
	 * Prints a packing slip (no prices) for one order.
	 */
	public static function packing_slip() {
		$order_id = isset( $_GET['order'] ) ? absint( $_GET['order'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Verified below.
		check_admin_referer( self::SLIP_ACTION . '_' . $order_id );

		if ( ! self::user_can_order( $order_id, 'read' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to print this packing slip.', 'shopdesk' ), 403 );
		}

		$order = self::find( $order_id );
		if ( is_wp_error( $order ) ) {
			wp_die( esc_html( $order->get_error_message() ), 404 );
		}

		$address = self::address_lines( $order->get_formatted_shipping_address() );
		if ( ! $address ) {
			$address = self::address_lines( $order->get_formatted_billing_address() );
		}
		$brand   = ShopDesk_Branding::data();
		$created = $order->get_date_created();

		nocache_headers();
		header( 'Content-Type: text/html; charset=utf-8' );
		?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="utf-8">
<meta name="robots" content="noindex">
<title>
		<?php
		/* translators: %s: order number. */
		echo esc_html( sprintf( __( 'Packing slip – order #%s', 'shopdesk' ), $order->get_order_number() ) );
		?>
</title>
<style>
	body { margin: 0; padding: 40px; color: #1e1e1e; font: 14px/1.5 -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; }
	.slip { max-width: 720px; margin: 0 auto; }
	header { display: flex; justify-content: space-between; align-items: flex-start; gap: 24px; padding-bottom: 20px; border-bottom: 2px solid #1e1e1e; }
	header img { max-height: 56px; max-width: 220px; }
	h1 { margin: 0; font-size: 22px; }
	.meta { text-align: right; }
	.cols { display: flex; gap: 40px; margin: 24px 0; }
	h2 { margin: 0 0 6px; font-size: 12px; letter-spacing: .06em; text-transform: uppercase; color: #5b5f66; }
	table { width: 100%; border-collapse: collapse; }
	th, td { padding: 10px 8px; border-bottom: 1px solid #e6e8eb; text-align: left; vertical-align: top; }
	th:last-child, td:last-child { text-align: right; width: 80px; }
	.small { color: #5b5f66; font-size: 12px; }
	.note { margin-top: 24px; padding: 12px 16px; background: #f5f6f8; border-radius: 8px; }
	.print { position: fixed; top: 16px; right: 16px; padding: 10px 16px; border: 0; border-radius: 8px; background: #1e1e1e; color: #fff; font: inherit; cursor: pointer; }
	@media print { body { padding: 0; } .print { display: none; } }
</style>
</head>
<body>
<button type="button" class="print" onclick="window.print()"><?php esc_html_e( 'Print', 'shopdesk' ); ?></button>
<div class="slip">
	<header>
		<div>
			<?php if ( $brand['logo'] ) : ?>
				<img src="<?php echo esc_url( $brand['logo'] ); ?>" alt="">
			<?php endif; ?>
			<h1><?php echo esc_html( get_bloginfo( 'name' ) ); ?></h1>
		</div>
		<div class="meta">
			<h1>
				<?php
				/* translators: %s: order number. */
				echo esc_html( sprintf( __( 'Order #%s', 'shopdesk' ), $order->get_order_number() ) );
				?>
			</h1>
			<?php if ( $created ) : ?>
				<div class="small"><?php echo esc_html( wc_format_datetime( $created ) ); ?></div>
			<?php endif; ?>
		</div>
	</header>

	<div class="cols">
		<div>
			<h2><?php esc_html_e( 'Ship to', 'shopdesk' ); ?></h2>
			<?php foreach ( $address as $line ) : ?>
				<div><?php echo esc_html( $line ); ?></div>
			<?php endforeach; ?>
			<?php if ( $order->get_billing_phone() ) : ?>
				<div class="small"><?php echo esc_html( $order->get_billing_phone() ); ?></div>
			<?php endif; ?>
		</div>
		<div>
			<h2><?php esc_html_e( 'Delivery', 'shopdesk' ); ?></h2>
			<div><?php echo esc_html( wp_strip_all_tags( (string) $order->get_shipping_method() ) ); ?></div>
			<?php if ( $order->get_meta( self::META_TRACKING ) ) : ?>
				<div class="small">
					<?php
					echo esc_html(
						trim( $order->get_meta( self::META_CARRIER ) . ' ' . $order->get_meta( self::META_TRACKING ) )
					);
					?>
				</div>
			<?php endif; ?>
		</div>
	</div>

	<table>
		<thead>
			<tr>
				<th><?php esc_html_e( 'Product', 'shopdesk' ); ?></th>
				<th><?php esc_html_e( 'Quantity', 'shopdesk' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php
			foreach ( $order->get_items() as $item ) :
				if ( ! $item instanceof WC_Order_Item_Product ) {
					continue;
				}
				$product = $item->get_product();
				?>
				<tr>
					<td>
						<?php echo esc_html( $item->get_name() ); ?>
						<?php if ( $product && $product->get_sku() ) : ?>
							<div class="small"><?php echo esc_html( $product->get_sku() ); ?></div>
						<?php endif; ?>
						<?php foreach ( $item->get_formatted_meta_data( '_', true ) as $entry ) : ?>
							<div class="small"><?php echo esc_html( wp_strip_all_tags( $entry->display_key ) . ': ' . trim( wp_strip_all_tags( $entry->display_value ) ) ); ?></div>
						<?php endforeach; ?>
					</td>
					<td><?php echo esc_html( (string) $item->get_quantity() ); ?></td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>

	<?php if ( $order->get_customer_note() ) : ?>
		<div class="note">
			<h2><?php esc_html_e( 'Note from the customer', 'shopdesk' ); ?></h2>
			<?php echo esc_html( $order->get_customer_note() ); ?>
		</div>
	<?php endif; ?>
</div>
</body>
</html>
		<?php
		exit;
	}

	/**
	 * Adds the tracking number to WooCommerce emails for the order.
	 *
	 * @param WC_Order $order         Order.
	 * @param bool     $sent_to_admin Whether the email goes to the store.
	 * @param bool     $plain_text    Plain text email.
	 */
	public static function email_tracking( $order, $sent_to_admin = false, $plain_text = false ) {
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		$tracking = (string) $order->get_meta( self::META_TRACKING );
		if ( '' === $tracking ) {
			return;
		}
		$carrier = (string) $order->get_meta( self::META_CARRIER );
		$label   = '' !== $carrier
			/* translators: 1: delivery company, 2: tracking number. */
			? sprintf( __( 'Tracking number (%1$s): %2$s', 'shopdesk' ), $carrier, $tracking )
			/* translators: %s: tracking number. */
			: sprintf( __( 'Tracking number: %s', 'shopdesk' ), $tracking );

		if ( $plain_text ) {
			echo "\n" . esc_html( $label ) . "\n";
			return;
		}
		echo '<p style="margin:0 0 16px;"><strong>' . esc_html( $label ) . '</strong></p>';
	}
}
