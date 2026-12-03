<?php
/**
 * Agency branding: logo and colour in ShopDesk, an optional logo on the login screen,
 * a "website care by" footer credit and the help card for store owners.
 *
 * @package ShopDesk
 */

defined( 'ABSPATH' ) || exit;

/**
 * Branding.
 */
final class ShopDesk_Branding {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'login_enqueue_scripts', array( __CLASS__, 'login_logo' ) );
		add_filter( 'login_headerurl', array( __CLASS__, 'login_url' ) );
		add_filter( 'login_headertext', array( __CLASS__, 'login_text' ) );
		add_filter( 'admin_footer_text', array( __CLASS__, 'footer_credit' ), 20 );
	}

	/**
	 * Branding values for the app, emails and packing slips.
	 *
	 * @return array
	 */
	public static function data() {
		$settings = ShopDesk_Settings::get();
		$logo     = $settings['brand_logo'] ? wp_get_attachment_image_url( $settings['brand_logo'], 'medium' ) : false;

		return array(
			'logo'    => $logo ? $logo : '',
			'color'   => $settings['brand_color'],
			'name'    => $settings['brand_name'],
			'welcome' => $settings['welcome'],
			'help'    => $settings['help_enabled'] ? array(
				'title' => '' !== $settings['help_title'] ? $settings['help_title'] : __( 'Need a hand?', 'shopdesk' ),
				'text'  => $settings['help_text'],
				'email' => $settings['help_email'],
				'phone' => $settings['help_phone'],
				'url'   => $settings['help_url'],
			) : null,
		);
	}

	/**
	 * Whether the login screen should show the agency logo.
	 *
	 * @return bool
	 */
	private static function brands_login() {
		$settings = ShopDesk_Settings::get();
		return $settings['login_logo'] && $settings['brand_logo'];
	}

	/**
	 * Replaces the WordPress logo on the login screen.
	 */
	public static function login_logo() {
		if ( ! self::brands_login() ) {
			return;
		}
		$url = wp_get_attachment_image_url( ShopDesk_Settings::get()['brand_logo'], 'medium' );
		if ( ! $url ) {
			return;
		}
		$css = sprintf(
			'#login h1 a{background-image:url("%s");background-size:contain;background-position:center;width:260px;height:90px;}',
			esc_url( $url )
		);
		wp_add_inline_style( 'login', $css );
	}

	/**
	 * Logo link on the login screen goes to the site, not to WordPress.org.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	public static function login_url( $url ) {
		return self::brands_login() ? home_url( '/' ) : $url;
	}

	/**
	 * Logo text on the login screen.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function login_text( $text ) {
		return self::brands_login() ? get_bloginfo( 'name' ) : $text;
	}

	/**
	 * "Website care by …" in the admin footer.
	 *
	 * @param string $text Footer text.
	 * @return string
	 */
	public static function footer_credit( $text ) {
		$settings = ShopDesk_Settings::get();
		if ( ! $settings['footer_credit'] || '' === $settings['brand_name'] ) {
			return $text;
		}

		$name = esc_html( $settings['brand_name'] );
		if ( '' !== $settings['help_url'] ) {
			$name = sprintf( '<a href="%1$s" target="_blank" rel="noopener">%2$s</a>', esc_url( $settings['help_url'] ), $name );
		}

		/* translators: %s: agency name, possibly linked. */
		return sprintf( esc_html__( 'Website care by %s', 'shopdesk' ), $name );
	}
}
