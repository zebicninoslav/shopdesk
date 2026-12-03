<?php
/**
 * Plugin settings: simple mode, menu, branding, help card and the daily email.
 *
 * @package ShopDesk
 */

defined( 'ABSPATH' ) || exit;

/**
 * Settings storage and the Settings screen.
 */
final class ShopDesk_Settings {

	const OPTION = 'shopdesk_settings';
	const PAGE   = 'shopdesk-settings';

	/**
	 * Per-request cache of the merged settings.
	 *
	 * @var array|null
	 */
	private static $cache = null;

	/**
	 * Hooks for the settings screen.
	 */
	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'update_option_' . self::OPTION, array( __CLASS__, 'clear_cache' ) );
		add_action( 'add_option_' . self::OPTION, array( __CLASS__, 'clear_cache' ) );
	}

	/**
	 * Default values.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'roles'         => array( 'shop_manager' ),
			'start_page'    => true,
			'simple_menu'   => true,
			'menu_keep'     => array( 'profile.php' ),
			'brand_logo'    => 0,
			'brand_color'   => '',
			'brand_name'    => '',
			'welcome'       => '',
			'login_logo'    => false,
			'footer_credit' => false,
			'help_enabled'  => false,
			'help_title'    => '',
			'help_text'     => '',
			'help_email'    => '',
			'help_phone'    => '',
			'help_url'      => '',
			'email_enabled' => false,
			'email_to'      => '',
			'email_hour'    => 8,
		);
	}

	/**
	 * Forgets the cached settings after they are saved.
	 */
	public static function clear_cache() {
		self::$cache = null;
	}

	/**
	 * Current settings merged with defaults and type-checked.
	 *
	 * @return array
	 */
	public static function get() {
		if ( null !== self::$cache ) {
			return self::$cache;
		}

		$saved = get_option( self::OPTION, array() );
		$saved = is_array( $saved ) ? $saved : array();
		$s     = wp_parse_args( $saved, self::defaults() );

		self::$cache = array(
			'roles'         => array_values( array_filter( (array) $s['roles'], 'is_string' ) ),
			'start_page'    => (bool) $s['start_page'],
			'simple_menu'   => (bool) $s['simple_menu'],
			'menu_keep'     => array_values( array_filter( (array) $s['menu_keep'], 'is_string' ) ),
			'brand_logo'    => absint( $s['brand_logo'] ),
			'brand_color'   => (string) sanitize_hex_color( (string) $s['brand_color'] ),
			'brand_name'    => (string) $s['brand_name'],
			'welcome'       => (string) $s['welcome'],
			'login_logo'    => (bool) $s['login_logo'],
			'footer_credit' => (bool) $s['footer_credit'],
			'help_enabled'  => (bool) $s['help_enabled'],
			'help_title'    => (string) $s['help_title'],
			'help_text'     => (string) $s['help_text'],
			'help_email'    => (string) $s['help_email'],
			'help_phone'    => (string) $s['help_phone'],
			'help_url'      => (string) $s['help_url'],
			'email_enabled' => (bool) $s['email_enabled'],
			'email_to'      => (string) $s['email_to'],
			'email_hour'    => min( 23, absint( $s['email_hour'] ) ),
		);

		return self::$cache;
	}

	/**
	 * Roles that can open ShopDesk, keyed by slug.
	 *
	 * @return array<string,string> Role slug => translated name.
	 */
	public static function eligible_roles() {
		$roles = array();
		foreach ( wp_roles()->role_objects as $slug => $role ) {
			if ( $role->has_cap( 'view_woocommerce_reports' ) ) {
				$roles[ $slug ] = translate_user_role( wp_roles()->role_names[ $slug ] );
			}
		}
		return $roles;
	}

	/**
	 * Top-level admin menu items that simple mode can keep, slug => label.
	 *
	 * @return array<string,string>
	 */
	public static function menu_choices() {
		global $menu;

		$source  = ShopDesk_Simple_Mode::full_menu();
		$source  = $source ? $source : ( is_array( $menu ) ? $menu : array() );
		$choices = array();

		foreach ( $source as $item ) {
			if ( empty( $item[0] ) || empty( $item[2] ) || ShopDesk_Admin::SLUG === $item[2] ) {
				continue;
			}
			if ( isset( $item[4] ) && false !== strpos( (string) $item[4], 'wp-menu-separator' ) ) {
				continue;
			}
			// Drop counters such as "Plugins 3" before showing the label.
			$label = preg_replace( '#<span[^>]*>.*?</span>#s', '', (string) $item[0] );
			$label = trim( wp_strip_all_tags( $label ) );
			if ( '' !== $label ) {
				$choices[ $item[2] ] = $label;
			}
		}

		return $choices;
	}

	/**
	 * Registers the option, sections and fields.
	 */
	public static function register() {
		register_setting(
			'shopdesk',
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
				'default'           => self::defaults(),
				'show_in_rest'      => false,
			)
		);

		$sections = array(
			'shopdesk_people'   => array(
				__( 'Who uses ShopDesk', 'shopdesk' ),
				__( 'Pick the people who run the store day to day. They get a calm, focused admin; everyone else keeps the full WordPress admin.', 'shopdesk' ),
			),
			'shopdesk_branding' => array(
				__( 'Branding', 'shopdesk' ),
				__( 'Building stores for clients? Put your agency\'s logo and colour on ShopDesk, the daily email and packing slips.', 'shopdesk' ),
			),
			'shopdesk_help'     => array(
				__( 'Help card', 'shopdesk' ),
				__( 'A card on the dashboard that tells the store owner how to reach you.', 'shopdesk' ),
			),
			'shopdesk_email'    => array(
				__( 'Daily email', 'shopdesk' ),
				__( 'A short morning email with yesterday\'s sales, orders waiting to be shipped and products running low.', 'shopdesk' ),
			),
		);

		foreach ( $sections as $id => $section ) {
			$text = $section[1];
			add_settings_section(
				$id,
				$section[0],
				static function () use ( $text ) {
					echo '<p>' . esc_html( $text ) . '</p>';
				},
				self::PAGE
			);
		}

		$fields = array(
			array( 'roles', __( 'Roles', 'shopdesk' ), 'shopdesk_people' ),
			array( 'start_page', __( 'Start page', 'shopdesk' ), 'shopdesk_people' ),
			array( 'simple_menu', __( 'Simple menu', 'shopdesk' ), 'shopdesk_people' ),
			array( 'brand_logo', __( 'Logo', 'shopdesk' ), 'shopdesk_branding' ),
			array( 'brand_color', __( 'Brand colour', 'shopdesk' ), 'shopdesk_branding' ),
			array( 'brand_name', __( 'Agency name', 'shopdesk' ), 'shopdesk_branding' ),
			array( 'welcome', __( 'Welcome message', 'shopdesk' ), 'shopdesk_branding' ),
			array( 'login_logo', __( 'Login screen', 'shopdesk' ), 'shopdesk_branding' ),
			array( 'footer_credit', __( 'Footer credit', 'shopdesk' ), 'shopdesk_branding' ),
			array( 'help_enabled', __( 'Show help card', 'shopdesk' ), 'shopdesk_help' ),
			array( 'help_title', __( 'Title', 'shopdesk' ), 'shopdesk_help' ),
			array( 'help_text', __( 'Message', 'shopdesk' ), 'shopdesk_help' ),
			array( 'help_email', __( 'Email', 'shopdesk' ), 'shopdesk_help' ),
			array( 'help_phone', __( 'Phone', 'shopdesk' ), 'shopdesk_help' ),
			array( 'help_url', __( 'Website', 'shopdesk' ), 'shopdesk_help' ),
			array( 'email_enabled', __( 'Send daily email', 'shopdesk' ), 'shopdesk_email' ),
			array( 'email_to', __( 'Send to', 'shopdesk' ), 'shopdesk_email' ),
			array( 'email_hour', __( 'Time', 'shopdesk' ), 'shopdesk_email' ),
		);

		foreach ( $fields as $field ) {
			add_settings_field(
				'shopdesk_' . $field[0],
				$field[1],
				array( __CLASS__, 'field' ),
				self::PAGE,
				$field[2],
				array(
					'key'       => $field[0],
					'label_for' => self::field_id( $field[0] ),
				)
			);
		}
	}

	/**
	 * HTML id of a field.
	 *
	 * @param string $key Setting key.
	 * @return string
	 */
	private static function field_id( $key ) {
		return 'shopdesk-' . str_replace( '_', '-', $key );
	}

	/**
	 * Sanitizes the submitted settings.
	 *
	 * @param mixed $input Raw input.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$input    = is_array( $input ) ? $input : array();
		$eligible = array_keys( self::eligible_roles() );

		$roles = isset( $input['roles'] ) && is_array( $input['roles'] ) ? array_map( 'sanitize_key', $input['roles'] ) : array();
		$menus = isset( $input['menu_keep'] ) && is_array( $input['menu_keep'] ) ? $input['menu_keep'] : array();
		$menus = array_values(
			array_filter(
				array_map(
					static function ( $slug ) {
						$slug = is_string( $slug ) ? trim( $slug ) : '';
						return preg_match( '#^[A-Za-z0-9_\-./?=&%]{1,200}$#', $slug ) ? $slug : '';
					},
					$menus
				)
			)
		);

		$text = static function ( $key ) use ( $input ) {
			return isset( $input[ $key ] ) && is_string( $input[ $key ] ) ? sanitize_text_field( $input[ $key ] ) : '';
		};

		$logo = isset( $input['brand_logo'] ) ? absint( $input['brand_logo'] ) : 0;
		if ( $logo && ! wp_attachment_is_image( $logo ) ) {
			$logo = 0;
		}

		$help_email = $text( 'help_email' );
		$email_to   = isset( $input['email_to'] ) && is_string( $input['email_to'] ) ? $input['email_to'] : '';
		$email_to   = implode( ', ', array_filter( array_map( 'sanitize_email', preg_split( '/[\s,;]+/', $email_to ) ), 'is_email' ) );

		return array(
			'roles'         => array_values( array_intersect( $roles, $eligible ) ),
			'start_page'    => ! empty( $input['start_page'] ),
			'simple_menu'   => ! empty( $input['simple_menu'] ),
			'menu_keep'     => $menus,
			'brand_logo'    => $logo,
			'brand_color'   => (string) sanitize_hex_color( $text( 'brand_color' ) ),
			'brand_name'    => $text( 'brand_name' ),
			'welcome'       => $text( 'welcome' ),
			'login_logo'    => ! empty( $input['login_logo'] ),
			'footer_credit' => ! empty( $input['footer_credit'] ),
			'help_enabled'  => ! empty( $input['help_enabled'] ),
			'help_title'    => $text( 'help_title' ),
			'help_text'     => isset( $input['help_text'] ) && is_string( $input['help_text'] ) ? sanitize_textarea_field( $input['help_text'] ) : '',
			'help_email'    => is_email( $help_email ) ? sanitize_email( $help_email ) : '',
			'help_phone'    => $text( 'help_phone' ),
			'help_url'      => isset( $input['help_url'] ) && is_string( $input['help_url'] ) ? esc_url_raw( trim( $input['help_url'] ), array( 'http', 'https' ) ) : '',
			'email_enabled' => ! empty( $input['email_enabled'] ),
			'email_to'      => $email_to,
			'email_hour'    => isset( $input['email_hour'] ) ? min( 23, absint( $input['email_hour'] ) ) : 8,
		);
	}

	/**
	 * Renders one field.
	 *
	 * @param array $args Field args (key).
	 */
	public static function field( $args ) {
		$key   = $args['key'];
		$value = self::get()[ $key ];
		$name  = self::OPTION . '[' . $key . ']';
		$id    = self::field_id( $key );

		switch ( $key ) {
			case 'roles':
				echo '<fieldset id="' . esc_attr( $id ) . '"><legend class="screen-reader-text">' . esc_html__( 'Roles', 'shopdesk' ) . '</legend>';
				foreach ( self::eligible_roles() as $slug => $label ) {
					printf(
						'<label><input type="checkbox" name="%1$s[]" value="%2$s" %3$s> %4$s</label><br>',
						esc_attr( $name ),
						esc_attr( $slug ),
						checked( in_array( $slug, $value, true ), true, false ),
						esc_html( $label )
					);
				}
				echo '<p class="description">' . esc_html__( 'Only roles that can view WooCommerce reports are listed. Shop Manager is a good default for store owners.', 'shopdesk' ) . '</p></fieldset>';
				break;

			case 'simple_menu':
				self::checkbox( $name, $id, $value, __( 'Show a short admin menu: ShopDesk plus the items ticked below', 'shopdesk' ) );
				echo '<fieldset class="shopdesk-menu-keep"><legend class="screen-reader-text">' . esc_html__( 'Menu items to keep', 'shopdesk' ) . '</legend>';
				foreach ( self::menu_choices() as $slug => $label ) {
					printf(
						'<label><input type="checkbox" name="%1$s[]" value="%2$s" %3$s> %4$s</label>',
						esc_attr( self::OPTION . '[menu_keep]' ),
						esc_attr( $slug ),
						checked( in_array( $slug, self::get()['menu_keep'], true ), true, false ),
						esc_html( $label )
					);
				}
				echo '</fieldset>';
				echo '<p class="description">' . esc_html__( 'This tidies the menu only. It does not change what people are allowed to do: permissions stay exactly as they are.', 'shopdesk' ) . '</p>';
				break;

			case 'start_page':
				self::checkbox( $name, $id, $value, __( 'Open ShopDesk after login and instead of the WordPress Dashboard', 'shopdesk' ) );
				break;

			case 'brand_logo':
				$url = $value ? wp_get_attachment_image_url( $value, 'medium' ) : '';
				printf(
					'<div class="shopdesk-logo-field"><img class="shopdesk-logo-preview" src="%1$s" alt="" %2$s><input type="hidden" id="%3$s" name="%4$s" value="%5$s"><button type="button" class="button shopdesk-logo-choose">%6$s</button> <button type="button" class="button-link shopdesk-logo-remove" %2$s>%7$s</button></div>',
					esc_url( $url ? $url : '' ),
					esc_attr( $url ? '' : 'hidden' ),
					esc_attr( $id ),
					esc_attr( $name ),
					esc_attr( (string) $value ),
					esc_html__( 'Choose logo', 'shopdesk' ),
					esc_html__( 'Remove', 'shopdesk' )
				);
				break;

			case 'brand_color':
				printf(
					'<input type="color" id="%1$s" name="%2$s" value="%3$s"> <label><input type="checkbox" class="shopdesk-color-default" %4$s> %5$s</label>',
					esc_attr( $id ),
					esc_attr( $name ),
					esc_attr( $value ? $value : '#3858e9' ),
					checked( '' === $value, true, false ),
					esc_html__( 'Use the admin colour scheme', 'shopdesk' )
				);
				break;

			case 'login_logo':
				self::checkbox( $name, $id, $value, __( 'Show the logo on the login screen instead of the WordPress logo', 'shopdesk' ) );
				break;

			case 'footer_credit':
				self::checkbox( $name, $id, $value, __( 'Show "Website care by [agency name]" in the admin footer', 'shopdesk' ) );
				break;

			case 'help_enabled':
				self::checkbox( $name, $id, $value, __( 'Show the help card on the ShopDesk dashboard', 'shopdesk' ) );
				break;

			case 'email_enabled':
				self::checkbox( $name, $id, $value, __( 'Send a summary every morning', 'shopdesk' ) );
				break;

			case 'help_text':
				printf(
					'<textarea id="%1$s" name="%2$s" rows="3" class="large-text" placeholder="%4$s">%3$s</textarea>',
					esc_attr( $id ),
					esc_attr( $name ),
					esc_textarea( $value ),
					esc_attr__( 'Questions about your store? We are happy to help.', 'shopdesk' )
				);
				break;

			case 'email_hour':
				echo '<select id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '">';
				for ( $hour = 0; $hour < 24; $hour++ ) {
					printf(
						'<option value="%1$d" %2$s>%3$s</option>',
						(int) $hour,
						selected( $value, $hour, false ),
						esc_html( sprintf( '%02d:00', $hour ) )
					);
				}
				echo '</select>';
				echo '<p class="description">' . esc_html( sprintf( /* translators: %s: timezone name. */ __( 'Site time (%s).', 'shopdesk' ), wp_timezone_string() ) ) . '</p>';
				break;

			default:
				$types = array(
					'help_email' => 'email',
					'help_url'   => 'url',
					'help_phone' => 'tel',
				);
				$placeholders = array(
					'brand_name' => __( 'Your agency', 'shopdesk' ),
					'welcome'    => __( 'Have a great day of selling!', 'shopdesk' ),
					'help_title' => __( 'Need a hand?', 'shopdesk' ),
					'email_to'   => get_option( 'admin_email' ),
				);
				printf(
					'<input type="%1$s" id="%2$s" name="%3$s" value="%4$s" class="regular-text" placeholder="%5$s">',
					esc_attr( isset( $types[ $key ] ) ? $types[ $key ] : 'text' ),
					esc_attr( $id ),
					esc_attr( $name ),
					esc_attr( (string) $value ),
					esc_attr( isset( $placeholders[ $key ] ) ? (string) $placeholders[ $key ] : '' )
				);
				if ( 'email_to' === $key ) {
					echo '<p class="description">' . esc_html__( 'One or more addresses, separated by commas.', 'shopdesk' ) . '</p>';
				}
		}
	}

	/**
	 * A labelled checkbox.
	 *
	 * @param string $name    Input name.
	 * @param string $id      Input id.
	 * @param bool   $checked Current value.
	 * @param string $label   Label.
	 */
	private static function checkbox( $name, $id, $checked, $label ) {
		printf(
			'<label><input type="checkbox" id="%1$s" name="%2$s" value="1" %3$s> %4$s</label>',
			esc_attr( $id ),
			esc_attr( $name ),
			checked( $checked, true, false ),
			esc_html( $label )
		);
	}

	/**
	 * Media picker and colour toggle on the settings screen.
	 *
	 * @param string $hook_suffix Current admin page.
	 */
	public static function enqueue( $hook_suffix ) {
		if ( false === strpos( $hook_suffix, self::PAGE ) ) {
			return;
		}

		wp_enqueue_media();
		wp_register_style( 'shopdesk-settings', false, array(), SHOPDESK_VERSION );
		wp_enqueue_style( 'shopdesk-settings' );
		wp_add_inline_style(
			'shopdesk-settings',
			'.shopdesk-logo-preview{display:block;max-width:220px;max-height:80px;margin-bottom:8px;padding:8px;border:1px solid #dcdcde;border-radius:6px;background:#fff}.shopdesk-logo-preview[hidden],.shopdesk-logo-remove[hidden]{display:none}.shopdesk-menu-keep{display:grid;grid-template-columns:repeat(auto-fill,minmax(180px,1fr));gap:6px 16px;margin:10px 0 4px;max-width:720px}'
		);

		wp_register_script( 'shopdesk-settings', false, array( 'media-editor' ), SHOPDESK_VERSION, true );
		wp_enqueue_script( 'shopdesk-settings' );
		wp_add_inline_script(
			'shopdesk-settings',
			sprintf(
				'(function(){var f=document.querySelector(".shopdesk-logo-field");if(f){var input=f.querySelector("input"),img=f.querySelector("img"),rm=f.querySelector(".shopdesk-logo-remove"),frame;f.querySelector(".shopdesk-logo-choose").addEventListener("click",function(){if(!frame){frame=wp.media({title:%1$s,library:{type:"image"},multiple:false,button:{text:%2$s}});frame.on("select",function(){var a=frame.state().get("selection").first().toJSON();input.value=a.id;img.src=(a.sizes&&a.sizes.medium?a.sizes.medium.url:a.url);img.hidden=false;rm.hidden=false;});}frame.open();});rm.addEventListener("click",function(){input.value="";img.hidden=true;rm.hidden=true;});}var c=document.getElementById("shopdesk-brand-color"),d=document.querySelector(".shopdesk-color-default");if(c&&d){var sync=function(){c.disabled=d.checked;};d.addEventListener("change",sync);sync();}})();',
				wp_json_encode( __( 'Choose a logo', 'shopdesk' ) ),
				wp_json_encode( __( 'Use this logo', 'shopdesk' ) )
			)
		);
	}

	/**
	 * Renders the Settings screen.
	 */
	public static function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to manage these settings.', 'shopdesk' ) );
		}

		$test = isset( $_GET['shopdesk_test'] ) ? sanitize_key( wp_unslash( $_GET['shopdesk_test'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only flag after a redirect.
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'ShopDesk settings', 'shopdesk' ); ?></h1>

			<?php if ( 'sent' === $test ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Test email sent. Check your inbox (and the spam folder).', 'shopdesk' ); ?></p></div>
			<?php elseif ( 'failed' === $test ) : ?>
				<div class="notice notice-error is-dismissible"><p><?php esc_html_e( 'The test email could not be sent. Your site may need an SMTP plugin to send email reliably.', 'shopdesk' ); ?></p></div>
			<?php endif; ?>

			<form action="options.php" method="post">
				<?php
				settings_fields( 'shopdesk' );
				do_settings_sections( self::PAGE );
				submit_button();
				?>
			</form>

			<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
				<input type="hidden" name="action" value="<?php echo esc_attr( ShopDesk_Email::TEST_ACTION ); ?>">
				<?php wp_nonce_field( ShopDesk_Email::TEST_ACTION ); ?>
				<p>
					<?php submit_button( __( 'Send a test email now', 'shopdesk' ), 'secondary', 'submit', false ); ?>
					<span class="description"><?php esc_html_e( 'Uses the saved addresses (or yours if none are saved).', 'shopdesk' ); ?></span>
				</p>
			</form>
		</div>
		<?php
	}
}
