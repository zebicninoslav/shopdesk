import { useState, useRef, useEffect } from '@wordpress/element';
import { __, sprintf, _n } from '@wordpress/i18n';
import Icon from './Icon';
import { count } from '../format';

const settings = window.shopdeskSettings || {};

/**
 * Product thumbnail with a neutral placeholder.
 *
 * @param {Object} props     Props.
 * @param {string} props.src Image URL.
 * @return {Element} Image.
 */
export function Thumb( { src } ) {
	return src ? (
		<img className="sd-thumb" src={ src } alt="" loading="lazy" width="40" height="40" />
	) : (
		<span className="sd-thumb sd-thumb--empty" aria-hidden="true">
			<Icon name="image" size={ 18 } />
		</span>
	);
}

/**
 * Inline "add units" form for one product.
 *
 * @param {Object}   props          Props.
 * @param {Object}   props.product  Product.
 * @param {Function} props.onSave   Called with (product, quantity); returns a promise.
 * @param {Function} props.onCancel Closes the form.
 * @return {Element} Form.
 */
function Restock( { product, onSave, onCancel } ) {
	const [ quantity, setQuantity ] = useState( 10 );
	const [ saving, setSaving ] = useState( false );
	const input = useRef( null );

	useEffect( () => {
		if ( input.current ) {
			input.current.focus();
			input.current.select();
		}
	}, [] );

	const submit = async ( event ) => {
		event.preventDefault();
		const value = parseInt( quantity, 10 );
		if ( ! value || value < 1 ) {
			return;
		}
		setSaving( true );
		try {
			await onSave( product, value );
		} catch ( e ) {
			// The error is already shown as a notice; keep the form open so the user can retry.
			setSaving( false );
			return;
		}
		setSaving( false );
	};

	const id = `sd-restock-${ product.id }`;

	return (
		<form
			className="sd-restock"
			onSubmit={ submit }
			onKeyDown={ ( event ) => event.key === 'Escape' && onCancel() }
		>
			<label className="screen-reader-text" htmlFor={ id }>
				{ /* translators: %s: product name. */ sprintf( __( 'Units to add to %s', 'shopdesk' ), product.name ) }
			</label>
			<span className="sd-restock__plus" aria-hidden="true">+</span>
			<input
				ref={ input }
				id={ id }
				className="sd-restock__input"
				type="number"
				min="1"
				max="100000"
				step="1"
				inputMode="numeric"
				value={ quantity }
				onChange={ ( event ) => setQuantity( event.target.value ) }
				disabled={ saving }
			/>
			<button type="submit" className="sd-button sd-button--small sd-button--primary" disabled={ saving }>
				{ saving ? __( 'Saving…', 'shopdesk' ) : __( 'Add', 'shopdesk' ) }
			</button>
			<button type="button" className="sd-button sd-button--small sd-button--ghost" onClick={ onCancel } disabled={ saving }>
				{ __( 'Cancel', 'shopdesk' ) }
			</button>
		</form>
	);
}

/**
 * Products that are running out, with quick restocking.
 *
 * @param {Object}   props           Props.
 * @param {Object}   props.stock     Stock data from the API.
 * @param {Function} props.onRestock Called with (product, quantity); returns a promise.
 * @return {Element} Card.
 */
export default function StockCard( { stock, onRestock } ) {
	const [ open, setOpen ] = useState( null );
	const canEdit = settings.can && settings.can.editProducts;

	const save = async ( product, quantity ) => {
		await onRestock( product, quantity );
		setOpen( null );
	};

	return (
		<section className="sd-card sd-stock" aria-labelledby="sd-stock-title">
			<header className="sd-card__header">
				<h3 id="sd-stock-title" className="sd-card__title">
					<Icon name="alert" />
					{ __( 'Running low', 'shopdesk' ) }
				</h3>
				{ stock.count > 0 && (
					<span className="sd-pill sd-pill--warning">
						{ sprintf(
							/* translators: %s: number of products. */
							_n( '%s product', '%s products', stock.count, 'shopdesk' ),
							count( stock.count )
						) }
					</span>
				) }
			</header>

			{ stock.items.length === 0 ? (
				<div className="sd-empty">
					<span className="sd-empty__icon">
						<Icon name="box" size={ 22 } />
					</span>
					<p>
						{ sprintf(
							/* translators: %s: low stock threshold. */
							__( 'Everything is well stocked. Products show up here when they drop to %s or fewer.', 'shopdesk' ),
							count( stock.threshold )
						) }
					</p>
				</div>
			) : (
				<ul className="sd-list" role="list">
					{ stock.items.map( ( product ) => (
						<li key={ product.id } className="sd-product">
							<Thumb src={ product.image } />
							<span className="sd-product__main">
								{ product.editUrl ? (
									<a className="sd-product__name" href={ product.editUrl }>
										{ product.name }
									</a>
								) : (
									<span className="sd-product__name">{ product.name }</span>
								) }
								<span className={ `sd-stock-level${ product.stock <= 0 ? ' is-out' : '' }` }>
									{ product.stock <= 0
										? __( 'Out of stock', 'shopdesk' )
										: sprintf(
												/* translators: %s: units left. */
												_n( '%s left', '%s left', product.stock, 'shopdesk' ),
												count( product.stock )
										  ) }
								</span>
							</span>
							{ canEdit &&
								( open === product.id ? (
									<Restock product={ product } onSave={ save } onCancel={ () => setOpen( null ) } />
								) : (
									<button type="button" className="sd-button sd-button--small" onClick={ () => setOpen( product.id ) }>
										<Icon name="plus" size={ 16 } />
										{ __( 'Restock', 'shopdesk' ) }
										<span className="screen-reader-text">{ product.name }</span>
									</button>
								) ) }
						</li>
					) ) }
				</ul>
			) }

			{ stock.count > stock.items.length && (
				<footer className="sd-card__footer">
					<a className="sd-link" href={ stock.listUrl }>
						{ __( 'See all low stock products', 'shopdesk' ) }
					</a>
				</footer>
			) }
		</section>
	);
}
