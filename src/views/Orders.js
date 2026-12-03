import { useState, useEffect } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { __, sprintf, _n } from '@wordpress/i18n';
import Icon from '../components/Icon';
import { Thumb } from '../components/StockCard';
import { Notices, ErrorBox, Pills, SearchBox, Pagination, Badge, Drawer, PageTitle, Empty } from '../components/ui';
import { useApi, useDebounced, useNotice, urlParam, syncUrl, errorMessage } from '../hooks';
import { money, count, timeAgo } from '../format';

const settings = window.shopdeskSettings || {};
const FILTERS = [ 'all', 'to-ship', 'awaiting', 'completed', 'cancelled' ];
const CARRIERS = [ 'Post Express', 'D Express', 'AKS', 'BEX', 'City Express', 'DHL', 'DPD', 'GLS', 'UPS', 'FedEx' ];

/**
 * Filter tab names.
 *
 * @return {Object} key => label.
 */
function filterLabels() {
	return {
		all: __( 'All', 'shopdesk' ),
		'to-ship': __( 'To ship', 'shopdesk' ),
		awaiting: __( 'Awaiting payment', 'shopdesk' ),
		completed: __( 'Completed', 'shopdesk' ),
		cancelled: __( 'Cancelled', 'shopdesk' ),
	};
}

/**
 * Order details panel with the actions a store owner needs.
 *
 * @param {Object}   props           Props.
 * @param {number}   props.id        Order ID.
 * @param {Function} props.onClose   Close.
 * @param {Function} props.onChanged Called after the order changed.
 * @param {Function} props.notify    Shows a notice.
 * @return {Element} Drawer.
 */
function OrderDrawer( { id, onClose, onChanged, notify } ) {
	const { data: order, loading, error, reload, setData } = useApi( `/shopdesk/v1/orders/${ id }` );
	const [ busy, setBusy ] = useState( '' );
	const [ carrier, setCarrier ] = useState( '' );
	const [ tracking, setTracking ] = useState( '' );
	const [ note, setNote ] = useState( '' );
	const [ toCustomer, setToCustomer ] = useState( false );

	const run = async ( key, request, success ) => {
		setBusy( key );
		try {
			const response = await apiFetch( request );
			setData( response.order );
			onChanged();
			notify( { type: 'success', text: success } );
			return true;
		} catch ( e ) {
			notify( { type: 'error', text: errorMessage( e ) } );
			return false;
		} finally {
			setBusy( '' );
		}
	};

	const ship = ( event ) => {
		event.preventDefault();
		run(
			'ship',
			{ path: `/shopdesk/v1/orders/${ id }/status`, method: 'POST', data: { status: 'completed', tracking, carrier } },
			/* translators: %s: order number. */
			sprintf( __( 'Order #%s is marked as shipped. The customer has been emailed.', 'shopdesk' ), order.number )
		);
	};

	const markPaid = () =>
		run(
			'paid',
			{ path: `/shopdesk/v1/orders/${ id }/status`, method: 'POST', data: { status: 'processing' } },
			/* translators: %s: order number. */
			sprintf( __( 'Payment for order #%s is confirmed. It is now ready to ship.', 'shopdesk' ), order.number )
		);

	const addNote = async ( event ) => {
		event.preventDefault();
		if ( ! note.trim() ) {
			return;
		}
		const ok = await run(
			'note',
			{ path: `/shopdesk/v1/orders/${ id }/notes`, method: 'POST', data: { note, customer: toCustomer } },
			toCustomer ? __( 'Note sent to the customer.', 'shopdesk' ) : __( 'Note added.', 'shopdesk' )
		);
		if ( ok ) {
			setNote( '' );
			setToCustomer( false );
		}
	};

	/* translators: %s: order number. */
	const title = order ? sprintf( __( 'Order #%s', 'shopdesk' ), order.number ) : __( 'Order', 'shopdesk' );

	const footer = order && (
		<>
			<a className="sd-button sd-button--small" href={ order.slipUrl } target="_blank" rel="noreferrer">
				<Icon name="print" size={ 16 } />
				{ __( 'Packing slip', 'shopdesk' ) }
				<span className="screen-reader-text">{ __( '(opens in a new tab)', 'shopdesk' ) }</span>
			</a>
			<a className="sd-button sd-button--small sd-button--ghost" href={ order.editUrl }>
				{ __( 'Open in WooCommerce', 'shopdesk' ) }
			</a>
		</>
	);

	return (
		<Drawer title={ title } onClose={ onClose } footer={ footer }>
			<ErrorBox message={ error } onRetry={ reload } />
			{ ! order && loading && <p className="sd-muted">{ __( 'Loading order…', 'shopdesk' ) }</p> }
			{ order && (
				<div className="sd-detail">
					<div className="sd-detail__status">
						<Badge status={ order.status } label={ order.statusLabel } />
						<span className="sd-muted">{ timeAgo( order.date ) }</span>
						{ order.payment && <span className="sd-muted">· { order.payment }</span> }
					</div>

					{ order.canMarkPaid && (
						<div className="sd-callout">
							<p>{ __( 'This order is waiting for payment. Confirm it once the money has arrived, so it moves to “To ship”.', 'shopdesk' ) }</p>
							<button type="button" className="sd-button sd-button--primary sd-button--small" onClick={ markPaid } disabled={ !! busy }>
								<Icon name="check" size={ 16 } />
								{ busy === 'paid' ? __( 'Saving…', 'shopdesk' ) : __( 'Payment received', 'shopdesk' ) }
							</button>
						</div>
					) }

					{ order.canShip && (
						<form className="sd-callout sd-ship" onSubmit={ ship }>
							<p>
								<strong>{ __( 'Ship this order', 'shopdesk' ) }</strong>
								<br />
								{ __( 'Add a tracking number if you have one. It is included in the email the customer gets.', 'shopdesk' ) }
							</p>
							<div className="sd-ship__fields">
								<label>
									<span>{ __( 'Delivery company', 'shopdesk' ) }</span>
									<input list="sd-carriers" value={ carrier } onChange={ ( e ) => setCarrier( e.target.value ) } maxLength={ 60 } />
									<datalist id="sd-carriers">
										{ CARRIERS.map( ( name ) => (
											<option key={ name } value={ name } />
										) ) }
									</datalist>
								</label>
								<label>
									<span>{ __( 'Tracking number', 'shopdesk' ) }</span>
									<input value={ tracking } onChange={ ( e ) => setTracking( e.target.value ) } maxLength={ 100 } />
								</label>
							</div>
							<button type="submit" className="sd-button sd-button--primary sd-button--small" disabled={ !! busy }>
								<Icon name="truck" size={ 16 } />
								{ busy === 'ship' ? __( 'Saving…', 'shopdesk' ) : __( 'Mark as shipped', 'shopdesk' ) }
							</button>
						</form>
					) }

					{ order.tracking && (
						<p className="sd-detail__tracking">
							<Icon name="truck" size={ 16 } />
							{ [ order.carrier, order.tracking ].filter( Boolean ).join( ' · ' ) }
						</p>
					) }

					<div className="sd-detail__cols">
						<div>
							<h4>{ __( 'Customer', 'shopdesk' ) }</h4>
							<p>
								{ order.customer }
								{ order.email && (
									<>
										<br />
										<a href={ `mailto:${ order.email }` }>{ order.email }</a>
									</>
								) }
								{ order.phone && (
									<>
										<br />
										<a href={ `tel:${ order.phone.replace( /[^\d+]/g, '' ) }` }>{ order.phone }</a>
									</>
								) }
							</p>
						</div>
						<div>
							<h4>{ __( 'Ship to', 'shopdesk' ) }</h4>
							<p>
								{ ( order.shipping.length ? order.shipping : order.billing ).map( ( line, i ) => (
									<span key={ i } className="sd-line">
										{ line }
									</span>
								) ) }
								{ order.shippingName && <span className="sd-line sd-muted">{ order.shippingName }</span> }
							</p>
						</div>
					</div>

					{ order.customerNote && (
						<div className="sd-callout sd-callout--note">
							<h4>{ __( 'Note from the customer', 'shopdesk' ) }</h4>
							<p>{ order.customerNote }</p>
						</div>
					) }

					<h4>{ __( 'Items', 'shopdesk' ) }</h4>
					<ul className="sd-list" role="list">
						{ order.lines.map( ( line ) => (
							<li key={ line.id } className="sd-product">
								<Thumb src={ line.image } />
								<span className="sd-product__main">
									<span className="sd-product__name">{ line.name }</span>
									<span className="sd-muted sd-small">
										{ [ line.sku, ...line.meta.map( ( m ) => `${ m.key }: ${ m.value }` ) ].filter( Boolean ).join( ' · ' ) }
									</span>
								</span>
								<span className="sd-muted">× { count( line.quantity ) }</span>
								<strong>{ money( line.total ) }</strong>
							</li>
						) ) }
					</ul>

					<dl className="sd-totals">
						<dt>{ __( 'Subtotal', 'shopdesk' ) }</dt>
						<dd>{ money( order.totals.subtotal ) }</dd>
						{ order.totals.discount > 0 && (
							<>
								<dt>{ __( 'Discount', 'shopdesk' ) }</dt>
								<dd>−{ money( order.totals.discount ) }</dd>
							</>
						) }
						<dt>{ __( 'Shipping', 'shopdesk' ) }</dt>
						<dd>{ money( order.totals.shipping ) }</dd>
						{ order.totals.tax > 0 && (
							<>
								<dt>{ __( 'Tax', 'shopdesk' ) }</dt>
								<dd>{ money( order.totals.tax ) }</dd>
							</>
						) }
						{ order.totals.refunded > 0 && (
							<>
								<dt>{ __( 'Refunded', 'shopdesk' ) }</dt>
								<dd>−{ money( order.totals.refunded ) }</dd>
							</>
						) }
						<dt className="sd-totals__total">{ __( 'Total', 'shopdesk' ) }</dt>
						<dd className="sd-totals__total">{ money( order.totals.total ) }</dd>
					</dl>

					<h4>{ __( 'Notes', 'shopdesk' ) }</h4>
					<form className="sd-note-form" onSubmit={ addNote }>
						<label className="screen-reader-text" htmlFor="sd-note">
							{ __( 'Add a note', 'shopdesk' ) }
						</label>
						<textarea id="sd-note" rows={ 2 } value={ note } maxLength={ 2000 } placeholder={ __( 'Add a note…', 'shopdesk' ) } onChange={ ( e ) => setNote( e.target.value ) } />
						<div className="sd-note-form__row">
							<label>
								<input type="checkbox" checked={ toCustomer } onChange={ ( e ) => setToCustomer( e.target.checked ) } />
								{ __( 'Email this note to the customer', 'shopdesk' ) }
							</label>
							<button type="submit" className="sd-button sd-button--small" disabled={ !! busy || ! note.trim() }>
								{ busy === 'note' ? __( 'Saving…', 'shopdesk' ) : __( 'Add note', 'shopdesk' ) }
							</button>
						</div>
					</form>
					<ul className="sd-notes" role="list">
						{ order.notes.map( ( item ) => (
							<li key={ item.id } className={ item.customer ? 'is-customer' : '' }>
								<p>{ item.content }</p>
								<span className="sd-muted sd-small">
									{ timeAgo( item.date ) }
									{ item.author ? ` · ${ item.author }` : '' }
									{ item.customer ? ` · ${ __( 'sent to customer', 'shopdesk' ) }` : '' }
								</span>
							</li>
						) ) }
					</ul>
				</div>
			) }
		</Drawer>
	);
}

/**
 * Orders screen.
 *
 * @return {Element} Orders.
 */
export default function Orders() {
	const startFilter = urlParam( 'filter', 'all' );
	const [ filter, setFilter ] = useState( FILTERS.includes( startFilter ) ? startFilter : 'all' );
	const [ search, setSearch ] = useState( urlParam( 'search' ) );
	const [ page, setPage ] = useState( 1 );
	const [ open, setOpen ] = useState( parseInt( urlParam( 'order', '0' ), 10 ) || null );
	const [ notice, setNotice ] = useNotice();
	const query = useDebounced( search.trim() );
	const { data, loading, error, reload } = useApi( '/shopdesk/v1/orders', { filter, search: query, page } );
	const labels = filterLabels();

	useEffect( () => {
		syncUrl( { filter: filter === 'all' ? '' : filter, search: query, order: open || '' } );
	}, [ filter, query, open ] );

	const counts = ( data && data.counts ) || {};

	return (
		<>
			<PageTitle
				title={ __( 'Orders', 'shopdesk' ) }
				subtitle={
					counts[ 'to-ship' ]
						? sprintf(
								/* translators: %s: number of orders. */
								_n( '%s order is ready to ship.', '%s orders are ready to ship.', counts[ 'to-ship' ], 'shopdesk' ),
								count( counts[ 'to-ship' ] )
						  )
						: __( 'Everything is shipped. Nice work!', 'shopdesk' )
				}
				actions={
					<a className="sd-button sd-button--ghost sd-button--small" href={ ( settings.links || {} ).wcOrders }>
						{ __( 'WooCommerce orders', 'shopdesk' ) }
					</a>
				}
			/>

			<Notices notice={ notice } onClose={ () => setNotice( null ) } />

			<div className="sd-toolbar sd-toolbar--wrap">
				<Pills
					label={ __( 'Show orders', 'shopdesk' ) }
					value={ filter }
					onChange={ ( value ) => {
						setFilter( value );
						setPage( 1 );
					} }
					options={ FILTERS.map( ( key ) => ( { value: key, label: labels[ key ], count: counts[ key ] } ) ) }
				/>
				<SearchBox
					value={ search }
					onChange={ ( value ) => {
						setSearch( value );
						setPage( 1 );
					} }
					placeholder={ __( 'Search name, email or order number', 'shopdesk' ) }
				/>
			</div>

			<ErrorBox message={ error } onRetry={ reload } />

			<section className={ `sd-card sd-table${ loading ? ' is-updating' : '' }` } aria-busy={ loading }>
				{ data && data.items.length === 0 && (
					<Empty icon={ query ? 'eye' : 'check' }>
						{ query ? __( 'No orders match your search.', 'shopdesk' ) : __( 'No orders here.', 'shopdesk' ) }
					</Empty>
				) }
				{ ! data && loading && <p className="sd-muted">{ __( 'Loading orders…', 'shopdesk' ) }</p> }
				{ data && data.items.length > 0 && (
					<ul className="sd-rows" role="list">
						{ data.items.map( ( order ) => (
							<li key={ order.id }>
								<button type="button" className="sd-row" onClick={ () => setOpen( order.id ) }>
									<span className="sd-row__main">
										<strong>{ /* translators: %s: order number. */ sprintf( __( 'Order #%s', 'shopdesk' ), order.number ) }</strong>
										<span className="sd-muted sd-small">{ timeAgo( order.date ) }</span>
									</span>
									<span className="sd-row__main sd-row__grow">
										<span>{ order.customer }</span>
										<span className="sd-muted sd-small">{ order.email }</span>
									</span>
									<span className="sd-row__cell">
										<Badge status={ order.status } label={ order.statusLabel } />
									</span>
									<span className="sd-row__cell sd-muted sd-small sd-hide-small">
										{ sprintf(
											/* translators: %s: number of items. */
											_n( '%s item', '%s items', order.items, 'shopdesk' ),
											count( order.items )
										) }
									</span>
									<strong className="sd-row__cell sd-row__money">{ money( order.total ) }</strong>
								</button>
							</li>
						) ) }
					</ul>
				) }
				{ data && <Pagination page={ data.page } pages={ data.pages } onChange={ setPage } /> }
			</section>

			{ open && <OrderDrawer id={ open } onClose={ () => setOpen( null ) } onChanged={ () => reload( { quiet: true } ) } notify={ setNotice } /> }
		</>
	);
}
