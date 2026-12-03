import { __, sprintf, _n } from '@wordpress/i18n';
import Icon from './Icon';
import { money, count, storeHour, todayLabel } from '../format';

const settings = window.shopdeskSettings || {};

/**
 * Greeting that fits the time of day in the store's timezone.
 *
 * @param {string} name First name.
 * @return {string} Greeting.
 */
function greeting( name ) {
	const hour = storeHour();
	if ( hour < 5 ) {
		/* translators: %s: first name. */
		return sprintf( __( 'Working late, %s?', 'shopdesk' ), name );
	}
	if ( hour < 12 ) {
		/* translators: %s: first name. */
		return sprintf( __( 'Good morning, %s', 'shopdesk' ), name );
	}
	if ( hour < 18 ) {
		/* translators: %s: first name. */
		return sprintf( __( 'Good afternoon, %s', 'shopdesk' ), name );
	}
	/* translators: %s: first name. */
	return sprintf( __( 'Good evening, %s', 'shopdesk' ), name );
}

/**
 * Top of the page: greeting, today's numbers and the main actions.
 *
 * @param {Object} props       Props.
 * @param {Object} props.today Today's revenue and orders, or null while loading.
 * @return {Element} Header.
 */
export default function Header( { today } ) {
	const { user = {}, store = {}, links = {}, branding = {} } = settings;

	return (
		<header className="sd-header">
			<div className="sd-header__intro">
				<p className="sd-header__date">
					{ todayLabel() }
					{ store.name ? <span className="sd-header__store"> · { store.name }</span> : null }
				</p>
				<h2 className="sd-header__title">{ greeting( user.name || __( 'there', 'shopdesk' ) ) }</h2>
				{ branding.welcome && <p className="sd-header__welcome">{ branding.welcome }</p> }
				<p className="sd-header__today" aria-live="polite">
					{ today
						? sprintf(
								/* translators: 1: number of orders, 2: amount of money. */
								_n(
									'Today so far: %1$s order worth %2$s',
									'Today so far: %1$s orders worth %2$s',
									today.orders,
									'shopdesk'
								),
								count( today.orders ),
								money( today.revenue )
						  )
						: ' ' }
				</p>
			</div>

			<nav className="sd-header__actions" aria-label={ __( 'Quick actions', 'shopdesk' ) }>
				{ links.newProduct && (
					<a className="sd-button sd-button--primary" href={ links.newProduct }>
						<Icon name="plus" />
						{ __( 'Add product', 'shopdesk' ) }
					</a>
				) }
				{ links.orders && (
					<a className="sd-button" href={ links.orders }>
						<Icon name="cart" />
						{ __( 'Orders', 'shopdesk' ) }
					</a>
				) }
				{ store.url && (
					<a className="sd-button" href={ store.url } target="_blank" rel="noreferrer">
						<Icon name="external" />
						{ __( 'View store', 'shopdesk' ) }
						<span className="screen-reader-text">{ __( '(opens in a new tab)', 'shopdesk' ) }</span>
					</a>
				) }
			</nav>
		</header>
	);
}
