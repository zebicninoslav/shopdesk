<?php
/**
 * Daily summary email: yesterday's sales, orders waiting to ship and low stock.
 *
 * @package ShopDesk
 */

defined( 'ABSPATH' ) || exit;

/**
 * Daily email.
 */
final class ShopDesk_Email {

	const HOOK        = 'shopdesk_daily_summary';
	const TEST_ACTION = 'shopdesk_test_email';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( self::HOOK, array( __CLASS__, 'send_summary' ) );
		add_action( 'update_option_' . ShopDesk_Settings::OPTION, array( __CLASS__, 'reschedule' ) );
		add_action( 'add_option_' . ShopDesk_Settings::OPTION, array( __CLASS__, 'reschedule' ) );
		add_action( 'admin_post_' . self::TEST_ACTION, array( __CLASS__, 'send_test' ) );
		add_action( 'admin_init', array( __CLASS__, 'ensure_scheduled' ) );
	}

	/**
	 * Next run at the chosen hour, in the site's timezone.
	 *
	 * @param int $hour 0–23.
	 * @return int UTC timestamp.
	 */
	public static function next_run( $hour ) {
		$now  = new DateTimeImmutable( 'now', wp_timezone() );
		$next = $now->setTime( max( 0, min( 23, (int) $hour ) ), 0 );
		if ( $next <= $now ) {
			$next = $next->modify( '+1 day' );
		}
		return $next->getTimestamp();
	}

	/**
	 * Clears and, if enabled, schedules the daily event.
	 */
	public static function reschedule() {
		wp_clear_scheduled_hook( self::HOOK );
		$settings = ShopDesk_Settings::get();
		if ( $settings['email_enabled'] && self::recipients() ) {
			wp_schedule_event( self::next_run( $settings['email_hour'] ), 'daily', self::HOOK );
		}
	}

	/**
	 * Restores the schedule if it went missing (for example after a migration).
	 */
	public static function ensure_scheduled() {
		$settings = ShopDesk_Settings::get();
		if ( $settings['email_enabled'] && ! wp_next_scheduled( self::HOOK ) && self::recipients() ) {
			wp_schedule_event( self::next_run( $settings['email_hour'] ), 'daily', self::HOOK );
		}
	}

	/**
	 * Valid recipient addresses from the settings.
	 *
	 * @return string[]
	 */
	public static function recipients() {
		$list = preg_split( '/[\s,;]+/', ShopDesk_Settings::get()['email_to'] );
		return array_values( array_unique( array_filter( (array) $list, 'is_email' ) ) );
	}

	/**
	 * Numbers for yesterday.
	 *
	 * @return array
	 */
	public static function yesterday() {
		$today     = new DateTimeImmutable( 'today', wp_timezone() );
		$yesterday = $today->modify( '-1 day' );
		$totals    = ShopDesk_Stats::empty_totals();
		$products  = array();

		ShopDesk_Stats::each_paid_order(
			$yesterday->getTimestamp(),
			$today->getTimestamp() - 1,
			static function ( WC_Order $order ) use ( &$totals, &$products ) {
				$items = (int) $order->get_item_count() - absint( $order->get_item_count_refunded() );
				ShopDesk_Stats::add_to_totals( $totals, ShopDesk_Stats::net_total( $order ), $items );
				ShopDesk_Stats::tally_products( $products, $order );
			}
		);

		return array(
			'date'   => $yesterday,
			'totals' => ShopDesk_Stats::finish_totals( $totals ),
			'top'    => ShopDesk_Stats::top_products( $products, 3 ),
			'orders' => ShopDesk_Stats::orders_to_handle(),
			'stock'  => ShopDesk_Stats::low_stock( false ), // Sent to the store owner by cron, with no logged-in user.
		);
	}

	/**
	 * Price as plain text (for subjects).
	 *
	 * @param float $amount Amount.
	 * @return string
	 */
	private static function plain_price( $amount ) {
		return html_entity_decode( wp_strip_all_tags( wc_price( $amount ) ), ENT_QUOTES, 'UTF-8' );
	}

	/**
	 * Sends the summary to the configured recipients.
	 *
	 * @param string[] $to Override recipients (used by the test button).
	 * @return bool
	 */
	public static function send_summary( $to = array() ) {
		$to = is_array( $to ) && $to ? $to : self::recipients();
		if ( ! $to ) {
			return false;
		}

		$data  = self::yesterday();
		$store = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );

		$subject = sprintf(
			/* translators: 1: store name, 2: number of orders, 3: amount of money. */
			_n( '[%1$s] Yesterday: %2$s order, %3$s', '[%1$s] Yesterday: %2$s orders, %3$s', $data['totals']['orders'], 'shopdesk' ),
			$store,
			number_format_i18n( $data['totals']['orders'] ),
			self::plain_price( $data['totals']['revenue'] )
		);

		return wp_mail( $to, $subject, self::render( $data, $store ), array( 'Content-Type: text/html; charset=UTF-8' ) );
	}

	/**
	 * Email HTML (inline styles for email clients).
	 *
	 * @param array  $data  Numbers from yesterday().
	 * @param string $store Store name.
	 * @return string
	 */
	private static function render( array $data, $store ) {
		$brand  = ShopDesk_Branding::data();
		$accent = $brand['color'] ? $brand['color'] : '#3858e9';
		$link   = admin_url( 'admin.php?page=shopdesk' );

		ob_start();
		?>
<div style="margin:0;padding:24px;background:#f5f6f8;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif;color:#1e1e1e;">
	<div style="max-width:560px;margin:0 auto;background:#ffffff;border-radius:14px;overflow:hidden;border:1px solid #e6e8eb;">
		<div style="padding:24px 28px;background:<?php echo esc_attr( $accent ); ?>;color:#ffffff;">
			<?php if ( $brand['logo'] ) : ?>
				<img src="<?php echo esc_url( $brand['logo'] ); ?>" alt="" style="max-height:40px;max-width:180px;margin-bottom:12px;display:block;">
			<?php endif; ?>
			<div style="font-size:13px;opacity:.85;"><?php echo esc_html( wp_date( get_option( 'date_format' ), $data['date']->getTimestamp() ) ); ?></div>
			<div style="font-size:22px;font-weight:600;margin-top:4px;">
				<?php
				/* translators: %s: store name. */
				echo esc_html( sprintf( __( 'Yesterday at %s', 'shopdesk' ), $store ) );
				?>
			</div>
		</div>
		<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;">
			<tr>
				<td style="padding:20px 28px;width:50%;">
					<div style="font-size:13px;color:#5b5f66;"><?php esc_html_e( 'Sales', 'shopdesk' ); ?></div>
					<div style="font-size:24px;font-weight:700;"><?php echo wp_kses_post( wc_price( $data['totals']['revenue'] ) ); ?></div>
				</td>
				<td style="padding:20px 28px;width:50%;">
					<div style="font-size:13px;color:#5b5f66;"><?php esc_html_e( 'Orders', 'shopdesk' ); ?></div>
					<div style="font-size:24px;font-weight:700;"><?php echo esc_html( number_format_i18n( $data['totals']['orders'] ) ); ?></div>
				</td>
			</tr>
		</table>
		<div style="padding:0 28px 8px;">
			<p style="margin:0 0 12px;padding:12px 16px;border-radius:10px;background:#f5f6f8;">
				<?php
				echo esc_html(
					sprintf(
						/* translators: %s: number of orders. */
						_n( '%s paid order is waiting to be shipped.', '%s paid orders are waiting to be shipped.', $data['orders']['toShip'], 'shopdesk' ),
						number_format_i18n( $data['orders']['toShip'] )
					)
				);
				?>
			</p>
			<?php if ( $data['top'] ) : ?>
				<h3 style="font-size:14px;margin:20px 0 8px;"><?php esc_html_e( 'Best sellers', 'shopdesk' ); ?></h3>
				<?php foreach ( $data['top'] as $product ) : ?>
					<div style="padding:6px 0;border-bottom:1px solid #e6e8eb;">
						<?php echo esc_html( $product['name'] ); ?>
						<span style="color:#5b5f66;">&times; <?php echo esc_html( number_format_i18n( $product['quantity'] ) ); ?></span>
					</div>
				<?php endforeach; ?>
			<?php endif; ?>
			<?php if ( $data['stock']['items'] ) : ?>
				<h3 style="font-size:14px;margin:20px 0 8px;"><?php esc_html_e( 'Running low', 'shopdesk' ); ?></h3>
				<?php foreach ( $data['stock']['items'] as $product ) : ?>
					<div style="padding:6px 0;border-bottom:1px solid #e6e8eb;">
						<?php echo esc_html( $product['name'] ); ?>
						<span style="color:<?php echo esc_attr( $product['stock'] <= 0 ? '#c4321f' : '#9a5b00' ); ?>;font-weight:600;">
							<?php
							echo esc_html(
								$product['stock'] <= 0
									? __( 'Out of stock', 'shopdesk' )
									/* translators: %s: units left. */
									: sprintf( __( '%s left', 'shopdesk' ), number_format_i18n( $product['stock'] ) )
							);
							?>
						</span>
					</div>
				<?php endforeach; ?>
			<?php endif; ?>
		</div>
		<div style="padding:20px 28px 28px;">
			<a href="<?php echo esc_url( $link ); ?>" style="display:inline-block;padding:12px 20px;border-radius:10px;background:<?php echo esc_attr( $accent ); ?>;color:#ffffff;text-decoration:none;font-weight:600;"><?php esc_html_e( 'Open ShopDesk', 'shopdesk' ); ?></a>
		</div>
	</div>
	<p style="max-width:560px;margin:12px auto 0;font-size:12px;color:#8a8f98;text-align:center;">
		<?php esc_html_e( 'You get this email because the daily summary is turned on in ShopDesk → Settings.', 'shopdesk' ); ?>
	</p>
</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * "Send a test email" button on the settings screen.
	 */
	public static function send_test() {
		check_admin_referer( self::TEST_ACTION );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to send test emails.', 'shopdesk' ), 403 );
		}

		$to = self::recipients();
		if ( ! $to ) {
			$to = array( wp_get_current_user()->user_email );
		}

		$sent = self::send_summary( $to );

		wp_safe_redirect(
			add_query_arg(
				'shopdesk_test',
				$sent ? 'sent' : 'failed',
				admin_url( 'admin.php?page=' . ShopDesk_Settings::PAGE )
			)
		);
		exit;
	}
}
