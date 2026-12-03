import { createRoot } from '@wordpress/element';
import Nav from './components/Nav';
import Overview from './views/Overview';
import Orders from './views/Orders';
import Products from './views/Products';
import Customers from './views/Customers';
import Reports from './views/Reports';
import './style.css';

const settings = window.shopdeskSettings || {};
const VIEWS = { overview: Overview, orders: Orders, products: Products, customers: Customers, reports: Reports };

/**
 * One ShopDesk screen with the shared navigation and the agency colour.
 *
 * @return {Element} App.
 */
function App() {
	const View = VIEWS[ settings.view ] || Overview;
	const color = settings.branding && settings.branding.color;
	return (
		<div className="sd-app" style={ color ? { '--sd-accent': color } : undefined }>
			<Nav />
			<View />
		</div>
	);
}

const mount = () => {
	const node = document.getElementById( 'shopdesk-root' );
	if ( node ) {
		createRoot( node ).render( <App /> );
	}
};

if ( document.readyState === 'loading' ) {
	document.addEventListener( 'DOMContentLoaded', mount );
} else {
	mount();
}
