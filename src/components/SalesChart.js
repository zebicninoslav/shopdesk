import { useState, useMemo, useRef, useEffect } from '@wordpress/element';
import { __, sprintf, _n } from '@wordpress/i18n';
import { money, count, dayLabel } from '../format';

const MIN_WIDTH = 320;
const HEIGHT = 240;
const PAD = { top: 16, right: 8, bottom: 28, left: 64 };

/**
 * A round step for four grid lines, so axis labels read 0, 60, 120… rather than 0, 62.5, 125…
 *
 * @param {number} max Highest value.
 * @return {number} Step between grid lines.
 */
function niceStep( max ) {
	if ( max <= 0 ) {
		return 0.25;
	}
	const raw = max / 4;
	const exp = Math.pow( 10, Math.floor( Math.log10( raw ) ) );
	const steps = [ 1, 1.5, 2, 2.5, 3, 4, 5, 6, 8, 10 ];
	for ( const step of steps ) {
		if ( raw <= step * exp ) {
			return step * exp;
		}
	}
	return 10 * exp;
}

/**
 * Daily sales as bars, with a keyboard-accessible tooltip and a data table for screen readers.
 *
 * @param {Object}   props        Props.
 * @param {Object[]} props.series Points: { date, revenue, orders }.
 * @param {string}   props.unit   "day" or "month".
 * @return {Element} Chart.
 */
export default function SalesChart( { series, unit = 'day' } ) {
	const monthly = unit === 'month';
	const tickLabel = ( date ) => ( monthly ? dayLabel( date, { month: 'short' } ) : dayLabel( date ) );
	const longLabel = ( date ) =>
		monthly ? dayLabel( date, { month: 'long', year: 'numeric' } ) : dayLabel( date, { weekday: 'short', day: 'numeric', month: 'short' } );
	const [ active, setActive ] = useState( null );
	const [ WIDTH, setWidth ] = useState( 720 );
	const box = useRef( null );

	// Draw at the real width so labels stay a readable size on wide and narrow screens.
	useEffect( () => {
		const node = box.current;
		if ( ! node || typeof window.ResizeObserver !== 'function' ) {
			return undefined;
		}
		const observer = new window.ResizeObserver( ( entries ) => {
			const width = Math.round( entries[ 0 ].contentRect.width );
			if ( width > 0 ) {
				setWidth( Math.max( MIN_WIDTH, width ) );
			}
		} );
		observer.observe( node );
		return () => observer.disconnect();
	}, [] );

	const max = useMemo( () => niceStep( Math.max( 0, ...series.map( ( p ) => p.revenue ) ) ) * 4, [ series ] );
	const innerW = WIDTH - PAD.left - PAD.right;
	const innerH = HEIGHT - PAD.top - PAD.bottom;
	const slot = innerW / Math.max( 1, series.length );
	const barW = Math.max( 2, Math.min( 28, slot * 0.64 ) );
	const labelEvery = Math.ceil( series.length / ( monthly ? 12 : 8 ) );
	const ticks = [ 0, 0.25, 0.5, 0.75, 1 ];
	const isEmpty = series.every( ( p ) => p.revenue === 0 );
	const point = active !== null ? series[ active ] : null;

	const describe = ( p ) =>
		sprintf(
			/* translators: 1: date, 2: amount of money, 3: number of orders. */
			_n( '%1$s: %2$s from %3$s order', '%1$s: %2$s from %3$s orders', p.orders, 'shopdesk' ),
			longLabel( p.date ),
			money( p.revenue ),
			count( p.orders )
		);

	const onKeyDown = ( event ) => {
		const last = series.length - 1;
		const moves = { ArrowLeft: -1, ArrowRight: 1, Home: -Infinity, End: Infinity };
		if ( ! ( event.key in moves ) ) {
			return;
		}
		event.preventDefault();
		setActive( ( current ) => {
			const from = current === null ? last : current;
			return Math.min( last, Math.max( 0, from + moves[ event.key ] ) );
		} );
	};

	return (
		<div className="sd-chart" ref={ box }>
			<div className="sd-chart__tooltip" aria-live="polite">
				{ point ? describe( point ) : ' ' }
			</div>

			<svg
				className="sd-chart__svg"
				viewBox={ `0 0 ${ WIDTH } ${ HEIGHT }` }
				tabIndex={ 0 }
				role="group"
				aria-label={ __( 'Daily sales chart. Use the left and right arrow keys to move between days.', 'shopdesk' ) }
				onMouseLeave={ () => setActive( null ) }
				onFocus={ () => setActive( ( current ) => ( current === null ? series.length - 1 : current ) ) }
				onBlur={ () => setActive( null ) }
				onKeyDown={ onKeyDown }
			>
				{ ticks.map( ( t ) => {
					const y = PAD.top + innerH - t * innerH;
					return (
						<g key={ t } className="sd-chart__grid" aria-hidden="true">
							<line x1={ PAD.left } x2={ WIDTH - PAD.right } y1={ y } y2={ y } />
							{ ( ! isEmpty || t === 0 ) && (
								<text x={ PAD.left - 10 } y={ y } dy="0.32em" textAnchor="end">
									{ money( max * t, { round: true } ) }
								</text>
							) }
						</g>
					);
				} ) }

				{ series.map( ( p, i ) => {
					const h = max ? ( p.revenue / max ) * innerH : 0;
					const x = PAD.left + i * slot + ( slot - barW ) / 2;
					const y = PAD.top + innerH - h;
					const isActive = active === i;
					return (
						<g
							key={ p.date }
							className={ `sd-chart__bar${ isActive ? ' is-active' : '' }` }
							aria-hidden="true"
							onMouseEnter={ () => setActive( i ) }
						>
							<rect className="sd-chart__hit" x={ PAD.left + i * slot } y={ PAD.top } width={ slot } height={ innerH } />
							<rect className="sd-chart__fill" x={ x } y={ h > 0 ? y : PAD.top + innerH - 2 } width={ barW } height={ Math.max( 2, h ) } rx={ Math.min( 6, barW / 2 ) } />
							{ i % labelEvery === 0 && (
								<text className="sd-chart__label" x={ x + barW / 2 } y={ HEIGHT - 8 } textAnchor="middle" aria-hidden="true">
									{ tickLabel( p.date ) }
								</text>
							) }
						</g>
					);
				} ) }
			</svg>

			{ isEmpty && <p className="sd-chart__empty">{ __( 'No sales in this period yet. Your chart fills up as orders come in.', 'shopdesk' ) }</p> }

			<table className="screen-reader-text">
				<caption>{ __( 'Daily sales', 'shopdesk' ) }</caption>
				<thead>
					<tr>
						<th scope="col">{ __( 'Date', 'shopdesk' ) }</th>
						<th scope="col">{ __( 'Sales', 'shopdesk' ) }</th>
						<th scope="col">{ __( 'Orders', 'shopdesk' ) }</th>
					</tr>
				</thead>
				<tbody>
					{ series.map( ( p ) => (
						<tr key={ p.date }>
							<th scope="row">{ longLabel( p.date ) }</th>
							<td>{ money( p.revenue ) }</td>
							<td>{ count( p.orders ) }</td>
						</tr>
					) ) }
				</tbody>
			</table>
		</div>
	);
}
