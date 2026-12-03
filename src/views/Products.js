import { useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { __, sprintf, _n } from '@wordpress/i18n';
import Icon from '../components/Icon';
import { Notices, ErrorBox, Pills, SearchBox, Pagination, Badge, Drawer, PageTitle, Empty } from '../components/ui';
import { useApi, useDebounced, useNotice, urlParam, errorMessage } from '../hooks';
import { count, money } from '../format';

const settings = window.shopdeskSettings || {};
const can = settings.can || {};
const FILTERS = [ 'all', 'low', 'out', 'draft' ];

/**
 * Price input value as a string the API accepts ("" for none).
 *
 * @param {string} value Raw value.
 * @return {string} Value.
 */
const priceValue = ( value ) => String( value ).trim().replace( ',', '.' );

/**
 * Picks an image with the WordPress media library.
 *
 * @param {Function} onSelect Called with { id, url }.
 */
function chooseImage( onSelect ) {
	const media = window.wp && window.wp.media;
	if ( ! media ) {
		return;
	}
	const frame = media( {
		title: __( 'Product image', 'shopdesk' ),
		library: { type: 'image' },
		multiple: false,
		button: { text: __( 'Use this image', 'shopdesk' ) },
	} );
	frame.on( 'select', () => {
		const attachment = frame.state().get( 'selection' ).first().toJSON();
		const sizes = attachment.sizes || {};
		onSelect( { id: attachment.id, url: ( sizes.thumbnail || sizes.medium || attachment ).url } );
	} );
	frame.open();
}

/**
 * Stock label for a product card.
 *
 * @param {Object} props         Props.
 * @param {Object} props.product Product.
 * @return {Element} Label.
 */
function StockLabel( { product } ) {
	if ( product.stockStatus === 'outofstock' || ( product.manageStock && product.stock <= 0 ) ) {
		return <span className="sd-stock-level is-out">{ __( 'Out of stock', 'shopdesk' ) }</span>;
	}
	if ( product.manageStock ) {
		const low = product.stock <= ( settings.lowStock || 2 );
		return (
			<span className={ low ? 'sd-stock-level' : 'sd-muted sd-small' }>
				{ /* translators: %s: units in stock. */ sprintf( __( '%s in stock', 'shopdesk' ), count( product.stock ) ) }
			</span>
		);
	}
	return <span className="sd-muted sd-small">{ __( 'In stock', 'shopdesk' ) }</span>;
}

/**
 * One product card with inline quick edit.
 *
 * @param {Object}   props         Props.
 * @param {Object}   props.product Product.
 * @param {Function} props.onSaved Called with the updated product.
 * @param {Function} props.notify  Shows a notice.
 * @return {Element} Card.
 */
function ProductCard( { product, onSaved, notify } ) {
	const [ editing, setEditing ] = useState( false );
	const [ saving, setSaving ] = useState( false );
	const [ form, setForm ] = useState( {} );

	const start = () => {
		setForm( {
			regular: product.regularPrice,
			sale: product.salePrice,
			stock: product.manageStock ? String( product.stock ) : '',
			visible: product.status === 'publish',
		} );
		setEditing( true );
	};

	const save = async ( event ) => {
		event.preventDefault();
		const data = {};
		if ( product.editable ) {
			data.regular_price = priceValue( form.regular );
			data.sale_price = priceValue( form.sale );
		}
		if ( form.stock !== '' && ( product.editable || product.manageStock ) ) {
			data.stock = Math.max( 0, parseInt( form.stock, 10 ) || 0 );
		}
		const status = form.visible ? 'publish' : 'draft';
		if ( ( product.status === 'publish' || product.status === 'draft' ) && status !== product.status ) {
			data.status = status;
		}
		setSaving( true );
		try {
			const updated = await apiFetch( { path: `/shopdesk/v1/products/${ product.id }`, method: 'POST', data } );
			onSaved( updated );
			setEditing( false );
			/* translators: %s: product name. */
			notify( { type: 'success', text: sprintf( __( '%s is saved.', 'shopdesk' ), updated.name ) } );
		} catch ( e ) {
			notify( { type: 'error', text: errorMessage( e ) } );
		} finally {
			setSaving( false );
		}
	};

	const field = ( key ) => ( event ) => setForm( { ...form, [ key ]: event.target.type === 'checkbox' ? event.target.checked : event.target.value } );
	const id = ( key ) => `sd-${ key }-${ product.id }`;

	return (
		<li className="sd-card sd-pcard">
			<div className="sd-pcard__image">
				{ product.image ? <img src={ product.image } alt="" loading="lazy" /> : <Icon name="image" size={ 28 } /> }
				{ product.status !== 'publish' && <Badge status={ product.status } label={ product.status === 'draft' ? __( 'Draft', 'shopdesk' ) : product.status } /> }
				{ product.onSale && product.status === 'publish' && <span className="sd-badge sd-badge--bad">{ __( 'Sale', 'shopdesk' ) }</span> }
			</div>

			{ ! editing ? (
				<div className="sd-pcard__body">
					<a className="sd-product__name" href={ product.editUrl }>
						{ product.name }
					</a>
					<span className="sd-pcard__price">
						{ product.editable && product.regularPrice !== '' ? (
							product.onSale && product.salePrice !== '' ? (
								<>
									<del className="sd-muted">{ money( product.regularPrice ) }</del> { money( product.salePrice ) }
								</>
							) : (
								money( product.regularPrice )
							)
						) : (
							product.priceText || '—'
						) }
					</span>
					<StockLabel product={ product } />
					<div className="sd-pcard__actions">
						<button type="button" className="sd-button sd-button--small" onClick={ start }>
							<Icon name="edit" size={ 16 } />
							{ __( 'Quick edit', 'shopdesk' ) }
							<span className="screen-reader-text">{ product.name }</span>
						</button>
						{ product.viewUrl && product.status === 'publish' && (
							<a className="sd-button sd-button--small sd-button--ghost sd-button--icon" href={ product.viewUrl } target="_blank" rel="noreferrer">
								<Icon name="eye" size={ 16 } />
								<span className="screen-reader-text">
									{ /* translators: %s: product name. */ sprintf( __( 'View %s in the store (opens in a new tab)', 'shopdesk' ), product.name ) }
								</span>
							</a>
						) }
					</div>
				</div>
			) : (
				<form className="sd-pcard__body sd-form" onSubmit={ save } onKeyDown={ ( e ) => e.key === 'Escape' && setEditing( false ) }>
					<strong className="sd-product__name">{ product.name }</strong>
					{ product.editable ? (
						<div className="sd-form__row">
							<label htmlFor={ id( 'regular' ) }>
								<span>{ __( 'Price', 'shopdesk' ) }</span>
								<input id={ id( 'regular' ) } inputMode="decimal" value={ form.regular } onChange={ field( 'regular' ) } required />
							</label>
							<label htmlFor={ id( 'sale' ) }>
								<span>{ __( 'Sale price', 'shopdesk' ) }</span>
								<input id={ id( 'sale' ) } inputMode="decimal" value={ form.sale } onChange={ field( 'sale' ) } placeholder={ __( 'None', 'shopdesk' ) } />
							</label>
						</div>
					) : (
						<p className="sd-muted sd-small">{ __( 'This product has variations. Change its prices in the full editor.', 'shopdesk' ) }</p>
					) }
					{ ( product.editable || product.manageStock ) && (
						<label htmlFor={ id( 'stock' ) }>
							<span>{ __( 'Stock', 'shopdesk' ) }</span>
							<input id={ id( 'stock' ) } type="number" min="0" step="1" value={ form.stock } onChange={ field( 'stock' ) } placeholder={ __( 'Not tracked', 'shopdesk' ) } />
						</label>
					) }
					{ ( product.status === 'publish' || product.status === 'draft' ) && ( can.publishProducts || product.status === 'publish' ) && (
						<label className="sd-check">
							<input type="checkbox" checked={ form.visible } onChange={ field( 'visible' ) } />
							{ __( 'Visible in the store', 'shopdesk' ) }
						</label>
					) }
					<div className="sd-pcard__actions">
						<button type="submit" className="sd-button sd-button--small sd-button--primary" disabled={ saving }>
							{ saving ? __( 'Saving…', 'shopdesk' ) : __( 'Save', 'shopdesk' ) }
						</button>
						<button type="button" className="sd-button sd-button--small sd-button--ghost" onClick={ () => setEditing( false ) } disabled={ saving }>
							{ __( 'Cancel', 'shopdesk' ) }
						</button>
					</div>
				</form>
			) }
		</li>
	);
}

/**
 * Quick "add product" form in a side panel.
 *
 * @param {Object}   props           Props.
 * @param {Function} props.onClose   Close.
 * @param {Function} props.onCreated Called with the new product.
 * @param {Function} props.notify    Shows a notice.
 * @return {Element} Drawer.
 */
function AddProduct( { onClose, onCreated, notify } ) {
	const [ form, setForm ] = useState( { name: '', regular: '', sale: '', stock: '', category: 0, description: '', publish: !! can.publishProducts } );
	const [ image, setImage ] = useState( null );
	const [ saving, setSaving ] = useState( false );
	const [ error, setError ] = useState( '' );
	const categories = settings.categories || [];

	const field = ( key ) => ( event ) => setForm( { ...form, [ key ]: event.target.type === 'checkbox' ? event.target.checked : event.target.value } );

	const submit = async ( event ) => {
		event.preventDefault();
		setSaving( true );
		setError( '' );
		const data = {
			name: form.name.trim(),
			regular_price: priceValue( form.regular ),
			sale_price: priceValue( form.sale ),
			description: form.description,
			category: parseInt( form.category, 10 ) || 0,
			image: image ? image.id : 0,
			status: form.publish ? 'publish' : 'draft',
		};
		if ( form.stock !== '' ) {
			data.stock = Math.max( 0, parseInt( form.stock, 10 ) || 0 );
		}
		try {
			const product = await apiFetch( { path: '/shopdesk/v1/products', method: 'POST', data } );
			onCreated( product );
			notify( {
				type: 'success',
				text: form.publish
					? /* translators: %s: product name. */ sprintf( __( '%s is live in your store.', 'shopdesk' ), product.name )
					: /* translators: %s: product name. */ sprintf( __( '%s is saved as a draft.', 'shopdesk' ), product.name ),
			} );
			onClose();
		} catch ( e ) {
			setError( errorMessage( e ) );
		} finally {
			setSaving( false );
		}
	};

	return (
		<Drawer
			title={ __( 'Add a product', 'shopdesk' ) }
			onClose={ onClose }
			footer={
				<>
					<button type="submit" form="sd-add-product" className="sd-button sd-button--primary" disabled={ saving }>
						{ saving ? __( 'Saving…', 'shopdesk' ) : form.publish ? __( 'Publish product', 'shopdesk' ) : __( 'Save draft', 'shopdesk' ) }
					</button>
					<a className="sd-button sd-button--ghost" href={ ( settings.links || {} ).newProduct }>
						{ __( 'Use the full editor', 'shopdesk' ) }
					</a>
				</>
			}
		>
			<form id="sd-add-product" className="sd-form" onSubmit={ submit }>
				<ErrorBox message={ error } />
				<label htmlFor="sd-new-name">
					<span>{ __( 'Name', 'shopdesk' ) }</span>
					<input id="sd-new-name" value={ form.name } onChange={ field( 'name' ) } required maxLength={ 200 } />
				</label>

				{ can.uploadFiles && (
					<div className="sd-form__image">
						<span className="sd-form__label">{ __( 'Photo', 'shopdesk' ) }</span>
						<div className="sd-form__image-row">
							{ image ? <img src={ image.url } alt="" /> : <span className="sd-thumb sd-thumb--empty sd-thumb--big"><Icon name="image" size={ 24 } /></span> }
							<button type="button" className="sd-button sd-button--small" onClick={ () => chooseImage( setImage ) }>
								{ image ? __( 'Change photo', 'shopdesk' ) : __( 'Choose photo', 'shopdesk' ) }
							</button>
							{ image && (
								<button type="button" className="sd-button sd-button--small sd-button--ghost" onClick={ () => setImage( null ) }>
									{ __( 'Remove', 'shopdesk' ) }
								</button>
							) }
						</div>
					</div>
				) }

				<div className="sd-form__row">
					<label htmlFor="sd-new-price">
						<span>{ __( 'Price', 'shopdesk' ) }</span>
						<input id="sd-new-price" inputMode="decimal" value={ form.regular } onChange={ field( 'regular' ) } required placeholder="24.90" />
					</label>
					<label htmlFor="sd-new-sale">
						<span>{ __( 'Sale price (optional)', 'shopdesk' ) }</span>
						<input id="sd-new-sale" inputMode="decimal" value={ form.sale } onChange={ field( 'sale' ) } />
					</label>
				</div>

				<div className="sd-form__row">
					<label htmlFor="sd-new-stock">
						<span>{ __( 'Stock (optional)', 'shopdesk' ) }</span>
						<input id="sd-new-stock" type="number" min="0" step="1" value={ form.stock } onChange={ field( 'stock' ) } />
					</label>
					<label htmlFor="sd-new-category">
						<span>{ __( 'Category', 'shopdesk' ) }</span>
						<select id="sd-new-category" value={ form.category } onChange={ field( 'category' ) }>
							<option value={ 0 }>{ __( 'None', 'shopdesk' ) }</option>
							{ categories.map( ( cat ) => (
								<option key={ cat.id } value={ cat.id }>
									{ cat.name }
								</option>
							) ) }
						</select>
					</label>
				</div>

				<label htmlFor="sd-new-description">
					<span>{ __( 'Description (optional)', 'shopdesk' ) }</span>
					<textarea id="sd-new-description" rows={ 4 } value={ form.description } onChange={ field( 'description' ) } maxLength={ 5000 } />
				</label>

				{ can.publishProducts && (
					<label className="sd-check">
						<input type="checkbox" checked={ form.publish } onChange={ field( 'publish' ) } />
						{ __( 'Publish now (visible in the store)', 'shopdesk' ) }
					</label>
				) }
			</form>
		</Drawer>
	);
}

/**
 * Products screen.
 *
 * @return {Element} Products.
 */
export default function Products() {
	const startFilter = urlParam( 'filter', 'all' );
	const [ filter, setFilter ] = useState( FILTERS.includes( startFilter ) ? startFilter : 'all' );
	const [ category, setCategory ] = useState( 0 );
	const [ search, setSearch ] = useState( '' );
	const [ page, setPage ] = useState( 1 );
	const [ adding, setAdding ] = useState( false );
	const [ notice, setNotice ] = useNotice();
	const query = useDebounced( search.trim() );
	const { data, loading, error, reload, setData } = useApi( '/shopdesk/v1/products', { filter, category, search: query, page } );
	const categories = settings.categories || [];

	const labels = {
		all: __( 'All', 'shopdesk' ),
		low: __( 'Running low', 'shopdesk' ),
		out: __( 'Out of stock', 'shopdesk' ),
		draft: __( 'Drafts', 'shopdesk' ),
	};

	const replace = ( product ) => setData( ( current ) => ( current ? { ...current, items: current.items.map( ( p ) => ( p.id === product.id ? product : p ) ) } : current ) );

	return (
		<>
			<PageTitle
				title={ __( 'Products', 'shopdesk' ) }
				subtitle={
					data
						? sprintf(
								/* translators: %s: number of products. */
								_n( '%s product', '%s products', data.total, 'shopdesk' ),
								count( data.total )
						  )
						: ''
				}
				actions={
					<button type="button" className="sd-button sd-button--primary" onClick={ () => setAdding( true ) }>
						<Icon name="plus" />
						{ __( 'Add product', 'shopdesk' ) }
					</button>
				}
			/>

			<Notices notice={ notice } onClose={ () => setNotice( null ) } />

			<div className="sd-toolbar sd-toolbar--wrap">
				<Pills
					label={ __( 'Show products', 'shopdesk' ) }
					value={ filter }
					onChange={ ( value ) => {
						setFilter( value );
						setPage( 1 );
					} }
					options={ FILTERS.map( ( key ) => ( { value: key, label: labels[ key ] } ) ) }
				/>
				<div className="sd-toolbar__end">
					{ categories.length > 0 && (
						<label className="sd-select">
							<span className="screen-reader-text">{ __( 'Category', 'shopdesk' ) }</span>
							<select
								value={ category }
								onChange={ ( e ) => {
									setCategory( parseInt( e.target.value, 10 ) || 0 );
									setPage( 1 );
								} }
							>
								<option value={ 0 }>{ __( 'All categories', 'shopdesk' ) }</option>
								{ categories.map( ( cat ) => (
									<option key={ cat.id } value={ cat.id }>
										{ cat.name }
									</option>
								) ) }
							</select>
						</label>
					) }
					<SearchBox
						value={ search }
						onChange={ ( value ) => {
							setSearch( value );
							setPage( 1 );
						} }
						placeholder={ __( 'Search products', 'shopdesk' ) }
					/>
				</div>
			</div>

			<ErrorBox message={ error } onRetry={ reload } />

			{ ! data && loading && <p className="sd-muted">{ __( 'Loading products…', 'shopdesk' ) }</p> }

			{ data && data.items.length === 0 && (
				<section className="sd-card">
					<Empty icon="box">{ query || filter !== 'all' || category ? __( 'No products match these filters.', 'shopdesk' ) : __( 'No products yet. Add your first one!', 'shopdesk' ) }</Empty>
				</section>
			) }

			{ data && data.items.length > 0 && (
				<ul className={ `sd-pgrid${ loading ? ' is-updating' : '' }` } role="list" aria-busy={ loading }>
					{ data.items.map( ( product ) => (
						<ProductCard key={ product.id } product={ product } onSaved={ replace } notify={ setNotice } />
					) ) }
				</ul>
			) }

			{ data && <Pagination page={ data.page } pages={ data.pages } onChange={ setPage } /> }

			{ adding && (
				<AddProduct
					onClose={ () => setAdding( false ) }
					onCreated={ () => {
						setFilter( 'all' );
						setPage( 1 );
						reload( { quiet: true } );
					} }
					notify={ setNotice }
				/>
			) }
		</>
	);
}

