import { useState } from '@wordpress/element';
import { __, sprintf, _n } from '@wordpress/i18n';
import Icon from '../components/Icon';
import { ErrorBox, SearchBox, Pagination, PageTitle, Empty } from '../components/ui';
import { useApi, useDebounced } from '../hooks';
import { money, count, timeAgo } from '../format';

/**
 * Two-letter initials for the avatar.
 *
 * @param {string} name Name.
 * @return {string} Initials.
 */
function initials( name ) {
	return String( name )
		.split( /\s+/ )
		.filter( Boolean )
		.slice( 0, 2 )
		.map( ( part ) => part[ 0 ].toUpperCase() )
		.join( '' );
}

/**
 * Customers screen: everyone who bought, guests included.
 *
 * @return {Element} Customers.
 */
export default function Customers() {
	const [ search, setSearch ] = useState( '' );
	const [ sort, setSort ] = useState( 'recent' );
	const [ page, setPage ] = useState( 1 );
	const query = useDebounced( search.trim() );
	const { data, loading, error, reload } = useApi( '/shopdesk/v1/customers', { search: query, sort, page } );

	const summary = data ? data.summary : null;
	const returningShare = summary && summary.customers ? Math.round( ( summary.returning / summary.customers ) * 100 ) : 0;

	return (
		<>
			<PageTitle title={ __( 'Customers', 'shopdesk' ) } subtitle={ __( 'Everyone who has paid for an order, including guest checkouts.', 'shopdesk' ) } />

			{ summary && (
				<ul className="sd-kpis sd-kpis--three" role="list">
					<li className="sd-card sd-kpi">
						<span className="sd-kpi__icon">
							<Icon name="users" />
						</span>
						<span className="sd-kpi__label">{ __( 'Customers', 'shopdesk' ) }</span>
						<strong className="sd-kpi__value">{ count( summary.customers ) }</strong>
					</li>
					<li className="sd-card sd-kpi">
						<span className="sd-kpi__icon">
							<Icon name="refresh" />
						</span>
						<span className="sd-kpi__label">{ __( 'Came back for more', 'shopdesk' ) }</span>
						<strong className="sd-kpi__value">
							{ count( summary.returning ) }
							<span className="sd-kpi__sub"> · { returningShare }%</span>
						</strong>
					</li>
					<li className="sd-card sd-kpi">
						<span className="sd-kpi__icon">
							<Icon name="card" />
						</span>
						<span className="sd-kpi__label">{ __( 'Average spend per customer', 'shopdesk' ) }</span>
						<strong className="sd-kpi__value">{ money( summary.average ) }</strong>
					</li>
				</ul>
			) }

			<div className="sd-toolbar sd-toolbar--wrap">
				<SearchBox
					value={ search }
					onChange={ ( value ) => {
						setSearch( value );
						setPage( 1 );
					} }
					placeholder={ __( 'Search name, email, city or phone', 'shopdesk' ) }
				/>
				<label className="sd-select">
					<span>{ __( 'Sort by', 'shopdesk' ) }</span>
					<select
						value={ sort }
						onChange={ ( e ) => {
							setSort( e.target.value );
							setPage( 1 );
						} }
					>
						<option value="recent">{ __( 'Most recent order', 'shopdesk' ) }</option>
						<option value="spent">{ __( 'Total spent', 'shopdesk' ) }</option>
						<option value="orders">{ __( 'Number of orders', 'shopdesk' ) }</option>
						<option value="name">{ __( 'Name', 'shopdesk' ) }</option>
					</select>
				</label>
			</div>

			<ErrorBox message={ error } onRetry={ reload } />

			<section className={ `sd-card sd-table${ loading ? ' is-updating' : '' }` } aria-busy={ loading }>
				{ ! data && loading && <p className="sd-muted">{ __( 'Loading customers…', 'shopdesk' ) }</p> }
				{ data && data.items.length === 0 && (
					<Empty icon="users">{ query ? __( 'No customers match your search.', 'shopdesk' ) : __( 'Your customers will appear here after the first paid order.', 'shopdesk' ) }</Empty>
				) }
				{ data && data.items.length > 0 && (
					<ul className="sd-rows" role="list">
						{ data.items.map( ( customer ) => (
							<li key={ customer.key } className="sd-row sd-row--static">
								<span className="sd-avatar" aria-hidden="true">
									{ initials( customer.name ) || '?' }
								</span>
								<span className="sd-row__main sd-row__grow">
									<strong>{ customer.name }</strong>
									<span className="sd-muted sd-small">{ [ customer.email, customer.city, customer.countryName ].filter( Boolean ).join( ' · ' ) }</span>
								</span>
								<span className="sd-row__main sd-row__cell">
									<strong>{ money( customer.spent ) }</strong>
									<span className="sd-muted sd-small">
										{ sprintf(
											/* translators: %s: number of orders. */
											_n( '%s order', '%s orders', customer.orders, 'shopdesk' ),
											count( customer.orders )
										) }
									</span>
								</span>
								<span className="sd-row__cell sd-muted sd-small sd-hide-small">
									{ /* translators: %s: time since the last order, e.g. "3 days ago". */ sprintf( __( 'Last order %s', 'shopdesk' ), timeAgo( customer.lastOrder ) ) }
								</span>
								<span className="sd-row__actions">
									{ customer.ordersUrl && (
										<a className="sd-button sd-button--small" href={ customer.ordersUrl }>
											{ __( 'Orders', 'shopdesk' ) }
											<span className="screen-reader-text">{ customer.name }</span>
										</a>
									) }
									{ customer.email && (
										<a className="sd-button sd-button--small sd-button--ghost sd-button--icon" href={ `mailto:${ customer.email }` }>
											<Icon name="mail" size={ 16 } />
											<span className="screen-reader-text">
												{ /* translators: %s: customer name. */ sprintf( __( 'Email %s', 'shopdesk' ), customer.name ) }
											</span>
										</a>
									) }
								</span>
							</li>
						) ) }
					</ul>
				) }
				{ data && <Pagination page={ data.page } pages={ data.pages } onChange={ setPage } /> }
				{ data && data.capped && <p className="sd-muted sd-small">{ __( 'Showing customers from your most recent 20,000 paid orders.', 'shopdesk' ) }</p> }
			</section>
		</>
	);
}
