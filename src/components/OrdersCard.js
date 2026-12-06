import { useState, useEffect } from '@wordpress/element';
import { __, sprintf, _n } from '@wordpress/i18n';
import Icon from './Icon';
import { money, count, timeAgo } from '../format';

const settings = window.shopdeskSettings || {};

/**
 * Paid orders waiting to be shipped, with a one-click "Mark as shipped".
 *
 * @param {Object}   props            Props.
 * @param {Object}   props.orders     Orders data from the API.
 * @param {Function} props.onComplete Called with an order ID; returns a promise.
 * @return {Element} Card.
 */
export default function OrdersCard( { orders, onComplete } ) {
	const [ busy, setBusy ] = useState( null );
	const [ confirming, setConfirming ] = useState( null );
	const canEdit = settings.can && settings.can.editOrders;

	// The confirmation step expires on its own, so a stray click never lingers.
	useEffect( () => {
		if ( confirming === null ) {
			return undefined;
		}
		const timer = setTimeout( () => setConfirming( null ), 5000 );
		return () => clearTimeout( timer );
	}, [ confirming ] );

	// First click asks for confirmation (the customer gets an email), second click saves.
	const complete = async ( order ) => {
		if ( confirming !== order.id ) {
			setConfirming( order.id );
			return;
		}
		setConfirming( null );
		setBusy( order.id );
		try {
			await onComplete( order );
		} finally {
			setBusy( null );
		}
	};

	const buttonLabel = ( order ) => {
		if ( busy === order.id ) {
			return __( 'Saving…', 'shopdesk' );
		}
		return confirming === order.id ? __( 'Confirm shipped', 'shopdesk' ) : __( 'Mark shipped', 'shopdesk' );
	};

	return (
		<section className="sd-card sd-orders" aria-labelledby="sd-orders-title">
			<header className="sd-card__header">
				<h3 id="sd-orders-title" className="sd-card__title">
					<Icon name="truck" />
					{ __( 'Ready to ship', 'shopdesk' ) }
				</h3>
				<span className={ `sd-pill${ orders.toShip ? ' sd-pill--accent' : '' }` }>
					{ sprintf(
						/* translators: %s: number of orders. */
						_n( '%s order', '%s orders', orders.toShip, 'shopdesk' ),
						count( orders.toShip )
					) }
				</span>
			</header>

			{ orders.hidden ? (
				<p className="sd-muted">{ __( 'Order details are shown to people who can manage orders.', 'shopdesk' ) }</p>
			) : orders.items.length === 0 ? (
				<div className="sd-empty">
					<span className="sd-empty__icon">
						<Icon name="check" size={ 22 } />
					</span>
					<p>{ __( 'All caught up! No paid orders are waiting to be shipped.', 'shopdesk' ) }</p>
				</div>
			) : (
				<ul className="sd-list" role="list">
					{ orders.items.map( ( order ) => (
						<li key={ order.id } className="sd-order">
							<a className="sd-order__main" href={ order.viewUrl || order.editUrl }>
								<span className="sd-order__number">
									{ /* translators: %s: order number. */ sprintf( __( 'Order #%s', 'shopdesk' ), order.number ) }
								</span>
								<span className="sd-order__customer">{ order.customer }</span>
								<span className="sd-order__meta">
									{ timeAgo( order.date ) }
									{ ' · ' }
									{ sprintf(
										/* translators: %s: number of items. */
										_n( '%s item', '%s items', order.items, 'shopdesk' ),
										count( order.items )
									) }
								</span>
							</a>
							<strong className="sd-order__total">{ money( order.total ) }</strong>
							{ canEdit && (
								<button
									type="button"
									className={ `sd-button sd-button--small${ confirming === order.id ? ' sd-button--confirm' : '' }` }
									onClick={ () => complete( order ) }
									disabled={ busy !== null }
									aria-busy={ busy === order.id }
									title={ __( 'Marks the order as completed and emails the customer', 'shopdesk' ) }
								>
									<Icon name="check" size={ 16 } />
									{ buttonLabel( order ) }
									<span className="screen-reader-text">
										{ /* translators: %s: order number. */ sprintf( __( 'order #%s', 'shopdesk' ), order.number ) }
									</span>
								</button>
							) }
						</li>
					) ) }
				</ul>
			) }

			{ ! orders.hidden && (
			<footer className="sd-card__footer">
				{ orders.onHold > 0 && (
					<a className="sd-link sd-link--warning" href={ orders.onHoldUrl }>
						<Icon name="clock" size={ 16 } />
						{ sprintf(
							/* translators: %s: number of orders. */
							_n( '%s order is waiting for payment', '%s orders are waiting for payment', orders.onHold, 'shopdesk' ),
							count( orders.onHold )
						) }
					</a>
				) }
				<a className="sd-link" href={ orders.listUrl }>
					{ __( 'See all orders to ship', 'shopdesk' ) }
				</a>
			</footer>
			) }
		</section>
	);
}
