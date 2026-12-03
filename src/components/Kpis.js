import { __, sprintf } from '@wordpress/i18n';
import Icon from './Icon';
import { money, count, change } from '../format';

/**
 * Change badge, e.g. "▲ 12%".
 *
 * @param {Object} props          Props.
 * @param {number} props.current  This period.
 * @param {number} props.previous Previous period.
 * @param {string} props.period   "vs previous 7 days" style label.
 * @return {Element} Badge.
 */
function Trend( { current, previous, period } ) {
	const pct = change( current, previous );

	if ( pct === null ) {
		return (
			<span className="sd-trend sd-trend--flat">
				{ current > 0 ? __( 'New this period', 'shopdesk' ) : __( 'No data yet', 'shopdesk' ) }
			</span>
		);
	}

	const rounded = Math.round( pct );
	const direction = rounded > 0 ? 'up' : rounded < 0 ? 'down' : 'flat';
	const label =
		direction === 'up'
			? /* translators: 1: percentage, 2: comparison period. */
			  sprintf( __( 'Up %1$s%% %2$s', 'shopdesk' ), Math.abs( rounded ), period )
			: direction === 'down'
			? /* translators: 1: percentage, 2: comparison period. */
			  sprintf( __( 'Down %1$s%% %2$s', 'shopdesk' ), Math.abs( rounded ), period )
			: /* translators: %s: comparison period. */
			  sprintf( __( 'No change %s', 'shopdesk' ), period );

	return (
		<span className={ `sd-trend sd-trend--${ direction }` } title={ label }>
			{ direction !== 'flat' && <Icon name={ direction === 'up' ? 'arrowUp' : 'arrowDown' } size={ 14 } /> }
			<span aria-hidden="true">{ direction === 'flat' ? '0%' : `${ Math.abs( rounded ) }%` }</span>
			<span className="screen-reader-text">{ label }</span>
		</span>
	);
}

/**
 * The four headline numbers for the selected period.
 *
 * @param {Object} props        Props.
 * @param {Object} props.sales  Sales data: { totals, previous, range }.
 * @param {string} props.period Comparison label; defaults to "vs previous N days".
 * @return {Element} Cards.
 */
export default function Kpis( { sales, period } ) {
	const { totals, previous, range } = sales;
	/* translators: %d: number of days. */
	const label = period || sprintf( __( 'vs previous %d days', 'shopdesk' ), range );
	const cards = [
		{ key: 'revenue', label: __( 'Sales', 'shopdesk' ), value: money( totals.revenue ), icon: 'card' },
		{ key: 'orders', label: __( 'Orders', 'shopdesk' ), value: count( totals.orders ), icon: 'cart' },
		{ key: 'average', label: __( 'Average order', 'shopdesk' ), value: money( totals.average ), icon: 'trophy' },
		{ key: 'items', label: __( 'Items sold', 'shopdesk' ), value: count( totals.items ), icon: 'box' },
	];

	return (
		<ul className="sd-kpis" role="list">
			{ cards.map( ( card ) => (
				<li key={ card.key } className="sd-card sd-kpi">
					<span className="sd-kpi__icon">
						<Icon name={ card.icon } />
					</span>
					<span className="sd-kpi__label">{ card.label }</span>
					<strong className="sd-kpi__value">{ card.value }</strong>
					<Trend current={ totals[ card.key ] } previous={ previous[ card.key ] } period={ label } />
				</li>
			) ) }
		</ul>
	);
}
