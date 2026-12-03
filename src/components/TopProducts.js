import { __, sprintf, _n } from '@wordpress/i18n';
import Icon from './Icon';
import { Thumb } from './StockCard';
import { money, count } from '../format';

/**
 * Best sellers in the selected period.
 *
 * @param {Object}   props          Props.
 * @param {Object[]} props.products Top products from the API.
 * @param {number}   props.days     Range in days.
 * @param {string}   props.label    Period label (overrides "Last N days").
 * @return {Element} Card.
 */
export default function TopProducts( { products, days, label } ) {
	const best = products.length ? products[ 0 ].quantity : 0;

	return (
		<section className="sd-card sd-top" aria-labelledby="sd-top-title">
			<header className="sd-card__header">
				<h3 id="sd-top-title" className="sd-card__title">
					<Icon name="trophy" />
					{ __( 'Best sellers', 'shopdesk' ) }
				</h3>
				<span className="sd-card__hint">
					{ label || /* translators: %d: number of days. */ sprintf( __( 'Last %d days', 'shopdesk' ), days ) }
				</span>
			</header>

			{ products.length === 0 ? (
				<div className="sd-empty">
					<span className="sd-empty__icon">
						<Icon name="trophy" size={ 22 } />
					</span>
					<p>{ __( 'Your best sellers will appear here after the first sales.', 'shopdesk' ) }</p>
				</div>
			) : (
				<ol className="sd-list sd-top__list">
					{ products.map( ( product, index ) => (
						<li key={ product.id } className="sd-product">
							<span className="sd-top__rank" aria-hidden="true">
								{ index + 1 }
							</span>
							<Thumb src={ product.image } />
							<span className="sd-product__main">
								{ product.editUrl ? (
									<a className="sd-product__name" href={ product.editUrl }>
										{ product.name }
									</a>
								) : (
									<span className="sd-product__name">{ product.name }</span>
								) }
								<span className="sd-top__bar" aria-hidden="true">
									<span style={ { width: `${ best ? Math.max( 6, ( product.quantity / best ) * 100 ) : 0 }%` } } />
								</span>
							</span>
							<span className="sd-top__numbers">
								<strong>
									{ sprintf(
										/* translators: %s: number of units sold. */
										_n( '%s sold', '%s sold', product.quantity, 'shopdesk' ),
										count( product.quantity )
									) }
								</strong>
								<span>{ money( product.revenue ) }</span>
							</span>
						</li>
					) ) }
				</ol>
			) }
		</section>
	);
}
