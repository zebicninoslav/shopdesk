import { useState, useEffect, useCallback } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { __, sprintf } from '@wordpress/i18n';
import Header from '../components/Header';
import Kpis from '../components/Kpis';
import SalesChart from '../components/SalesChart';
import OrdersCard from '../components/OrdersCard';
import StockCard from '../components/StockCard';
import TopProducts from '../components/TopProducts';
import Welcome from '../components/Welcome';
import HelpCard from '../components/HelpCard';
import Customize from '../components/Customize';
import Icon from '../components/Icon';
import { Notices, ErrorBox, Pills } from '../components/ui';
import { useApi, useNotice, errorMessage } from '../hooks';

const settings = window.shopdeskSettings || {};
const RANGES = [ 7, 30, 90 ];
const STORAGE_KEY = 'shopdesk-range';
const REFRESH_MS = 2 * 60 * 1000;
const MAIN = [ 'chart', 'orders' ];

/**
 * Remembered range, if the browser allows storage.
 *
 * @return {number} Range in days.
 */
function savedRange() {
	try {
		const value = parseInt( window.localStorage.getItem( STORAGE_KEY ), 10 );
		return RANGES.includes( value ) ? value : 7;
	} catch ( e ) {
		return 7;
	}
}

/**
 * Placeholder blocks while the first response loads.
 *
 * @return {Element} Skeleton.
 */
function Skeleton() {
	return (
		<div className="sd-skeleton" aria-hidden="true">
			<div className="sd-kpis">
				{ [ 0, 1, 2, 3 ].map( ( i ) => (
					<div key={ i } className="sd-card sd-skeleton__block" />
				) ) }
			</div>
			<div className="sd-grid">
				<div className="sd-card sd-skeleton__block sd-skeleton__block--tall" />
				<div className="sd-card sd-skeleton__block sd-skeleton__block--tall" />
			</div>
		</div>
	);
}

/**
 * The ShopDesk dashboard.
 *
 * @return {Element} Overview.
 */
export default function Overview() {
	const [ range, setRange ] = useState( savedRange );
	const [ notice, setNotice ] = useNotice();
	const [ layout, setLayout ] = useState( settings.preferences || { order: [], hidden: [] } );
	const [ customizing, setCustomizing ] = useState( false );
	const { data, loading, error, reload, setData } = useApi( '/shopdesk/v1/overview', { range } );

	useEffect( () => {
		try {
			window.localStorage.setItem( STORAGE_KEY, String( range ) );
		} catch ( e ) {
			// Storage can be unavailable (private mode); the range simply is not remembered.
		}
	}, [ range ] );

	// Quietly refresh while the tab is visible, so a dashboard left open stays current.
	useEffect( () => {
		const timer = setInterval( () => {
			if ( document.visibilityState === 'visible' ) {
				reload( { quiet: true } );
			}
		}, REFRESH_MS );
		return () => clearInterval( timer );
	}, [ reload ] );

	const completeOrder = useCallback(
		async ( order ) => {
			try {
				await apiFetch( {
					path: `/shopdesk/v1/orders/${ order.id }/status`,
					method: 'POST',
					data: { status: 'completed' },
				} );
				reload( { quiet: true } );
				setNotice( {
					type: 'success',
					/* translators: %s: order number. */
					text: sprintf( __( 'Order #%s is marked as shipped. The customer has been emailed.', 'shopdesk' ), order.number ),
				} );
			} catch ( e ) {
				setNotice( { type: 'error', text: errorMessage( e ) } );
			}
		},
		[ reload, setNotice ]
	);

	const restock = useCallback(
		async ( product, quantity ) => {
			try {
				const response = await apiFetch( {
					path: `/shopdesk/v1/products/${ product.id }/stock`,
					method: 'POST',
					data: { add: quantity },
				} );
				setData( ( current ) => ( current ? { ...current, stock: response.stock } : current ) );
				setNotice( {
					type: 'success',
					/* translators: 1: product name, 2: units in stock. */
					text: sprintf( __( '%1$s now has %2$s in stock.', 'shopdesk' ), response.product.name, response.product.stock ),
				} );
			} catch ( e ) {
				setNotice( { type: 'error', text: errorMessage( e ) } );
				throw e;
			}
		},
		[ setData, setNotice ]
	);

	const saveLayout = useCallback(
		async ( next ) => {
			const previous = layout;
			setLayout( next );
			try {
				const saved = await apiFetch( { path: '/shopdesk/v1/preferences', method: 'POST', data: next } );
				setLayout( saved );
			} catch ( e ) {
				setLayout( previous );
				setNotice( { type: 'error', text: errorMessage( e ) } );
			}
		},
		[ layout, setNotice ]
	);

	const sales = data && data.sales;
	const isNewStore = sales && sales.totals.orders === 0 && sales.previous.orders === 0 && data.orders.toShip === 0;
	const hasHelp = !! ( settings.branding && settings.branding.help );
	const visible = ( id ) => ! layout.hidden.includes( id ) && ( id !== 'help' || hasHelp );
	const ordered = ( ids ) => [ ...ids ].sort( ( a, b ) => layout.order.indexOf( a ) - layout.order.indexOf( b ) ).filter( visible );

	const cards = data
		? {
				chart: (
					<section key="chart" className="sd-card" aria-labelledby="sd-sales-title">
						<header className="sd-card__header">
							<h3 id="sd-sales-title" className="sd-card__title">
								<Icon name="chart" />
								{ __( 'Sales', 'shopdesk' ) }
							</h3>
							<span className="sd-card__hint">
								{ /* translators: %d: number of days. */ sprintf( __( 'Last %d days', 'shopdesk' ), sales.range ) }
							</span>
						</header>
						<SalesChart series={ sales.series } />
					</section>
				),
				orders: <OrdersCard key="orders" orders={ data.orders } onComplete={ completeOrder } />,
				stock: <StockCard key="stock" stock={ data.stock } onRestock={ restock } />,
				top: <TopProducts key="top" products={ sales.topProducts } days={ sales.range } />,
				help: hasHelp ? <HelpCard key="help" help={ settings.branding.help } /> : null,
		  }
		: {};

	const side = layout.order.filter( ( id ) => ! MAIN.includes( id ) && id !== 'kpis' );

	return (
		<>
			<Header today={ sales ? sales.today : null } />

			<Notices notice={ notice } onClose={ () => setNotice( null ) } />

			<div className="sd-toolbar">
				<Pills
					label={ __( 'Period', 'shopdesk' ) }
					value={ range }
					onChange={ setRange }
					options={ RANGES.map( ( days ) => ( {
						value: days,
						/* translators: %d: number of days. */
						label: sprintf( __( '%d days', 'shopdesk' ), days ),
					} ) ) }
				/>
				<div className="sd-toolbar__end">
					<button type="button" className="sd-button sd-button--ghost sd-button--small" aria-expanded={ customizing } onClick={ () => setCustomizing( ! customizing ) }>
						<Icon name="sliders" size={ 16 } />
						{ __( 'Customize', 'shopdesk' ) }
					</button>
					<button type="button" className={ `sd-button sd-button--ghost sd-button--small${ loading ? ' is-loading' : '' }` } onClick={ () => reload() } disabled={ loading }>
						<Icon name="refresh" size={ 16 } />
						{ loading ? __( 'Updating…', 'shopdesk' ) : __( 'Refresh', 'shopdesk' ) }
					</button>
				</div>
			</div>

			{ customizing && <Customize layout={ layout } hasHelp={ hasHelp } onChange={ saveLayout } onClose={ () => setCustomizing( false ) } /> }

			<ErrorBox message={ error } onRetry={ reload } />

			{ ! data && loading && <Skeleton /> }

			{ data && (
				<div className={ `sd-body${ loading ? ' is-updating' : '' }` } aria-busy={ loading }>
					{ isNewStore && <Welcome /> }

					{ visible( 'kpis' ) && <Kpis sales={ sales } /> }

					<div className="sd-grid">
						<div className="sd-grid__main">{ ordered( MAIN ).map( ( id ) => cards[ id ] ) }</div>
						<div className="sd-grid__side">{ ordered( side ).map( ( id ) => cards[ id ] ) }</div>
					</div>
				</div>
			) }
		</>
	);
}
