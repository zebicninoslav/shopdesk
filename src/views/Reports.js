import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import Icon from '../components/Icon';
import Kpis from '../components/Kpis';
import SalesChart from '../components/SalesChart';
import TopProducts from '../components/TopProducts';
import { ErrorBox, Pills, PageTitle, BarList } from '../components/ui';
import { useApi } from '../hooks';

const RANGES = [ '30d', '90d', '12m', 'ytd' ];

/**
 * Reports screen: trends and breakdowns, with a CSV export.
 *
 * @return {Element} Reports.
 */
export default function Reports() {
	const [ range, setRange ] = useState( '30d' );
	const { data, loading, error, reload } = useApi( '/shopdesk/v1/reports', { range } );

	const labels = {
		'30d': __( '30 days', 'shopdesk' ),
		'90d': __( '90 days', 'shopdesk' ),
		'12m': __( '12 months', 'shopdesk' ),
		ytd: __( 'This year', 'shopdesk' ),
	};
	const period = {
		'30d': __( 'vs previous 30 days', 'shopdesk' ),
		'90d': __( 'vs previous 90 days', 'shopdesk' ),
		'12m': __( 'vs the 12 months before', 'shopdesk' ),
		ytd: __( 'vs same time last year', 'shopdesk' ),
	};

	return (
		<>
			<PageTitle
				title={ __( 'Reports', 'shopdesk' ) }
				subtitle={ __( 'Paid orders only. Refunds are subtracted.', 'shopdesk' ) }
				actions={
					data &&
					data.exportUrl && (
						<a className="sd-button" href={ data.exportUrl }>
							<Icon name="download" />
							{ __( 'Export orders (CSV)', 'shopdesk' ) }
						</a>
					)
				}
			/>

			<div className="sd-toolbar">
				<Pills label={ __( 'Period', 'shopdesk' ) } value={ range } onChange={ setRange } options={ RANGES.map( ( key ) => ( { value: key, label: labels[ key ] } ) ) } />
			</div>

			<ErrorBox message={ error } onRetry={ reload } />

			{ ! data && loading && <p className="sd-muted">{ __( 'Crunching the numbers…', 'shopdesk' ) }</p> }

			{ data && (
				<div className={ `sd-body${ loading ? ' is-updating' : '' }` } aria-busy={ loading }>
					<Kpis sales={ data } period={ period[ data.range ] } />

					<section className="sd-card" aria-labelledby="sd-report-chart">
						<header className="sd-card__header">
							<h3 id="sd-report-chart" className="sd-card__title">
								<Icon name="chart" />
								{ data.unit === 'month' ? __( 'Sales by month', 'shopdesk' ) : __( 'Sales by day', 'shopdesk' ) }
							</h3>
							<span className="sd-card__hint">{ labels[ data.range ] }</span>
						</header>
						<SalesChart series={ data.series } unit={ data.unit } />
					</section>

					<div className="sd-grid sd-grid--halves">
						<section className="sd-card" aria-labelledby="sd-report-cat">
							<header className="sd-card__header">
								<h3 id="sd-report-cat" className="sd-card__title">
									<Icon name="box" />
									{ __( 'By category', 'shopdesk' ) }
								</h3>
							</header>
							<BarList rows={ data.byCategory } empty={ __( 'No sales in this period.', 'shopdesk' ) } />
						</section>
						<section className="sd-card" aria-labelledby="sd-report-pay">
							<header className="sd-card__header">
								<h3 id="sd-report-pay" className="sd-card__title">
									<Icon name="card" />
									{ __( 'By payment method', 'shopdesk' ) }
								</h3>
							</header>
							<BarList rows={ data.byPayment } empty={ __( 'No sales in this period.', 'shopdesk' ) } />
						</section>
					</div>

					<TopProducts products={ data.topProducts } label={ labels[ data.range ] } />
				</div>
			) }
		</>
	);
}
