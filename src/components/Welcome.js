import { __ } from '@wordpress/i18n';
import Icon from './Icon';

const settings = window.shopdeskSettings || {};

/**
 * Shown to brand-new stores: the three steps to a first sale.
 *
 * @return {Element} Card.
 */
export default function Welcome() {
	const { links = {}, store = {} } = settings;
	const steps = [
		{
			key: 'product',
			icon: 'box',
			title: __( 'Add your products', 'shopdesk' ),
			text: __( 'Photos, a price and a short description are enough to start.', 'shopdesk' ),
			url: links.newProduct,
			action: __( 'Add a product', 'shopdesk' ),
		},
		{
			key: 'payments',
			icon: 'card',
			title: __( 'Choose how you get paid', 'shopdesk' ),
			text: __( 'Cards, bank transfer or cash on delivery.', 'shopdesk' ),
			url: links.payments,
			action: __( 'Set up payments', 'shopdesk' ),
		},
		{
			key: 'shipping',
			icon: 'truck',
			title: __( 'Set your delivery prices', 'shopdesk' ),
			text: __( 'Where you ship and what it costs.', 'shopdesk' ),
			url: links.shipping,
			action: __( 'Set up shipping', 'shopdesk' ),
		},
	].filter( ( step ) => step.url );

	if ( ! steps.length ) {
		return null;
	}

	return (
		<section className="sd-card sd-welcome" aria-labelledby="sd-welcome-title">
			<div className="sd-welcome__intro">
				<h3 id="sd-welcome-title">{ __( 'Let’s get your first sale', 'shopdesk' ) }</h3>
				<p>{ __( 'No orders yet. These steps get your store ready to sell; this card disappears after your first order.', 'shopdesk' ) }</p>
				{ store.url && (
					<a className="sd-link" href={ store.url } target="_blank" rel="noreferrer">
						{ __( 'Preview your store', 'shopdesk' ) }
						<span className="screen-reader-text">{ __( '(opens in a new tab)', 'shopdesk' ) }</span>
					</a>
				) }
			</div>
			<ol className="sd-welcome__steps">
				{ steps.map( ( step ) => (
					<li key={ step.key } className="sd-welcome__step">
						<span className="sd-kpi__icon">
							<Icon name={ step.icon } />
						</span>
						<strong>{ step.title }</strong>
						<span>{ step.text }</span>
						<a className="sd-link" href={ step.url }>
							{ step.action }
						</a>
					</li>
				) ) }
			</ol>
		</section>
	);
}
