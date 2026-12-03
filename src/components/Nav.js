import { __ } from '@wordpress/i18n';
import Icon from './Icon';

const settings = window.shopdeskSettings || {};

const ICONS = {
	overview: 'home',
	orders: 'cart',
	products: 'box',
	customers: 'users',
	reports: 'chart',
};

/**
 * ShopDesk navigation: brand, the screens the user can open, and settings.
 *
 * @return {Element} Navigation bar.
 */
export default function Nav() {
	const { nav = [], view, branding = {}, store = {}, links = {}, mode = {} } = settings;

	return (
		<div className="sd-nav">
			<div className="sd-nav__brand">
				{ branding.logo ? (
					<img src={ branding.logo } alt={ branding.name || '' } />
				) : (
					<span className="sd-nav__mark" aria-hidden="true">
						<Icon name="store" size={ 18 } />
					</span>
				) }
				<span className="sd-nav__store">{ store.name }</span>
			</div>

			<nav className="sd-nav__tabs" aria-label={ __( 'ShopDesk', 'shopdesk' ) }>
				{ nav.map( ( item ) => (
					<a
						key={ item.view }
						href={ item.url }
						className={ `sd-nav__tab${ item.view === view ? ' is-active' : '' }` }
						aria-current={ item.view === view ? 'page' : undefined }
					>
						<Icon name={ ICONS[ item.view ] || 'home' } size={ 16 } />
						{ item.label }
					</a>
				) ) }
			</nav>

			<div className="sd-nav__end">
				{ mode.canToggle && mode.toggleUrl && (
					<a className="sd-button sd-button--small sd-button--ghost" href={ mode.toggleUrl }>
						<Icon name="menu" size={ 16 } />
						{ mode.simple ? __( 'Full menu', 'shopdesk' ) : __( 'Simple menu', 'shopdesk' ) }
					</a>
				) }
				{ links.settings && (
					<a className="sd-button sd-button--small sd-button--icon sd-button--ghost" href={ links.settings }>
						<Icon name="settings" size={ 16 } />
						<span className="screen-reader-text">{ __( 'ShopDesk settings', 'shopdesk' ) }</span>
					</a>
				) }
			</div>
		</div>
	);
}
