import { __, sprintf } from '@wordpress/i18n';
import Icon from './Icon';

/**
 * Card names shown in the customize panel.
 *
 * @return {Object} id => label.
 */
function labels() {
	return {
		help: __( 'Help card', 'shopdesk' ),
		kpis: __( 'Headline numbers', 'shopdesk' ),
		chart: __( 'Sales chart', 'shopdesk' ),
		orders: __( 'Ready to ship', 'shopdesk' ),
		stock: __( 'Running low', 'shopdesk' ),
		top: __( 'Best sellers', 'shopdesk' ),
	};
}

/**
 * Show, hide and reorder the dashboard cards. Saved per user.
 *
 * @param {Object}   props          Props.
 * @param {Object}   props.layout   { order, hidden }.
 * @param {boolean}  props.hasHelp  Whether the help card is turned on in settings.
 * @param {Function} props.onChange Called with the new layout.
 * @param {Function} props.onClose  Close the panel.
 * @return {Element} Panel.
 */
export default function Customize( { layout, hasHelp, onChange, onClose } ) {
	const names = labels();
	const ids = layout.order.filter( ( id ) => names[ id ] && ( id !== 'help' || hasHelp ) );

	const toggle = ( id ) => {
		const hidden = layout.hidden.includes( id ) ? layout.hidden.filter( ( h ) => h !== id ) : [ ...layout.hidden, id ];
		onChange( { ...layout, hidden } );
	};

	const move = ( id, step ) => {
		const order = [ ...layout.order ];
		const from = order.indexOf( id );
		const visibleIds = ids;
		const target = visibleIds[ visibleIds.indexOf( id ) + step ];
		if ( from < 0 || ! target ) {
			return;
		}
		const to = order.indexOf( target );
		order[ from ] = target;
		order[ to ] = id;
		onChange( { ...layout, order } );
	};

	return (
		<section className="sd-card sd-customize" aria-labelledby="sd-customize-title">
			<header className="sd-card__header">
				<h3 id="sd-customize-title" className="sd-card__title">
					<Icon name="sliders" />
					{ __( 'Customize your dashboard', 'shopdesk' ) }
				</h3>
				<button type="button" className="sd-button sd-button--small" onClick={ onClose }>
					{ __( 'Done', 'shopdesk' ) }
				</button>
			</header>
			<p className="sd-muted">{ __( 'Choose which cards you see and in what order. Changes are saved for your account.', 'shopdesk' ) }</p>
			<ul className="sd-customize__list" role="list">
				{ ids.map( ( id, index ) => (
					<li key={ id }>
						<label>
							<input type="checkbox" checked={ ! layout.hidden.includes( id ) } onChange={ () => toggle( id ) } />
							{ names[ id ] }
						</label>
						<span className="sd-customize__move">
							<button type="button" className="sd-button sd-button--small sd-button--ghost" disabled={ index === 0 } onClick={ () => move( id, -1 ) }>
								<Icon name="arrowUp" size={ 14 } />
								<span className="screen-reader-text">{ /* translators: %s: card name. */ sprintf( __( 'Move %s up', 'shopdesk' ), names[ id ] ) }</span>
							</button>
							<button type="button" className="sd-button sd-button--small sd-button--ghost" disabled={ index === ids.length - 1 } onClick={ () => move( id, 1 ) }>
								<Icon name="arrowDown" size={ 14 } />
								<span className="screen-reader-text">{ /* translators: %s: card name. */ sprintf( __( 'Move %s down', 'shopdesk' ), names[ id ] ) }</span>
							</button>
						</span>
					</li>
				) ) }
			</ul>
		</section>
	);
}
