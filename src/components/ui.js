/**
 * Small shared building blocks: notices, filter pills, search box, pagination,
 * status badges, bar lists and the side drawer.
 */
import { useEffect, useRef } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import Icon from './Icon';
import { count, money } from '../format';

/**
 * Status message area (announced to screen readers).
 *
 * @param {Object}   props          Props.
 * @param {Object}   props.notice   { type, text } or null.
 * @param {Function} props.onClose  Dismiss.
 * @return {Element} Notices.
 */
export function Notices( { notice, onClose } ) {
	return (
		<div className="sd-notices" aria-live="polite" role="status">
			{ notice && (
				<div className={ `sd-notice sd-notice--${ notice.type }` }>
					<Icon name={ notice.type === 'error' ? 'alert' : 'check' } />
					<span>{ notice.text }</span>
					<button type="button" className="sd-notice__close" onClick={ onClose }>
						<span aria-hidden="true">×</span>
						<span className="screen-reader-text">{ __( 'Dismiss', 'shopdesk' ) }</span>
					</button>
				</div>
			) }
		</div>
	);
}

/**
 * Error box with a retry button.
 *
 * @param {Object}   props         Props.
 * @param {string}   props.message Message.
 * @param {Function} props.onRetry Retry.
 * @return {Element|null} Error.
 */
export function ErrorBox( { message, onRetry } ) {
	if ( ! message ) {
		return null;
	}
	return (
		<div className="sd-notice sd-notice--error" role="alert">
			<Icon name="alert" />
			<span>{ message }</span>
			{ onRetry && (
				<button type="button" className="sd-button sd-button--small" onClick={ () => onRetry() }>
					{ __( 'Try again', 'shopdesk' ) }
				</button>
			) }
		</div>
	);
}

/**
 * Segmented filter buttons.
 *
 * @param {Object}   props          Props.
 * @param {string}   props.label    Group label.
 * @param {Object[]} props.options  { value, label, count? }.
 * @param {string}   props.value    Selected value.
 * @param {Function} props.onChange Change handler.
 * @return {Element} Pills.
 */
export function Pills( { label, options, value, onChange } ) {
	return (
		<div className="sd-range" role="radiogroup" aria-label={ label }>
			{ options.map( ( option ) => (
				<button
					key={ option.value }
					type="button"
					role="radio"
					aria-checked={ value === option.value }
					className={ `sd-range__option${ value === option.value ? ' is-active' : '' }` }
					onClick={ () => onChange( option.value ) }
				>
					{ option.label }
					{ typeof option.count === 'number' && <span className="sd-range__count">{ count( option.count ) }</span> }
				</button>
			) ) }
		</div>
	);
}

/**
 * Search input.
 *
 * @param {Object}   props             Props.
 * @param {string}   props.value       Value.
 * @param {Function} props.onChange    Change handler.
 * @param {string}   props.placeholder Placeholder and label.
 * @return {Element} Search box.
 */
export function SearchBox( { value, onChange, placeholder } ) {
	return (
		<label className="sd-search">
			<span className="screen-reader-text">{ placeholder }</span>
			<svg className="sd-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" aria-hidden="true">
				<circle cx="11" cy="11" r="7" />
				<path d="M20 20l-3.5-3.5" />
			</svg>
			<input type="search" value={ value } placeholder={ placeholder } onChange={ ( event ) => onChange( event.target.value ) } />
		</label>
	);
}

/**
 * Previous / next pagination.
 *
 * @param {Object}   props          Props.
 * @param {number}   props.page     Current page.
 * @param {number}   props.pages    Total pages.
 * @param {Function} props.onChange Called with the new page.
 * @return {Element|null} Pagination.
 */
export function Pagination( { page, pages, onChange } ) {
	if ( ! pages || pages < 2 ) {
		return null;
	}
	return (
		<nav className="sd-pagination" aria-label={ __( 'Pages', 'shopdesk' ) }>
			<button type="button" className="sd-button sd-button--small" disabled={ page <= 1 } onClick={ () => onChange( page - 1 ) }>
				{ __( 'Previous', 'shopdesk' ) }
			</button>
			<span>
				{ /* translators: 1: current page, 2: number of pages. */ sprintf( __( 'Page %1$s of %2$s', 'shopdesk' ), count( page ), count( pages ) ) }
			</span>
			<button type="button" className="sd-button sd-button--small" disabled={ page >= pages } onClick={ () => onChange( page + 1 ) }>
				{ __( 'Next', 'shopdesk' ) }
			</button>
		</nav>
	);
}

const STATUS_TONE = {
	processing: 'accent',
	'on-hold': 'warning',
	pending: 'warning',
	completed: 'good',
	cancelled: 'muted',
	refunded: 'muted',
	failed: 'bad',
	publish: 'good',
	draft: 'muted',
	pending_review: 'warning',
	private: 'muted',
};

/**
 * Coloured status label.
 *
 * @param {Object} props        Props.
 * @param {string} props.status Status key.
 * @param {string} props.label  Text.
 * @return {Element} Badge.
 */
export function Badge( { status, label } ) {
	return <span className={ `sd-badge sd-badge--${ STATUS_TONE[ status ] || 'muted' }` }>{ label }</span>;
}

/**
 * Horizontal bars with labels, for breakdowns.
 *
 * @param {Object}   props       Props.
 * @param {Object[]} props.rows  { name, revenue, share, orders }.
 * @param {string}   props.empty Text when there are no rows.
 * @return {Element} List.
 */
export function BarList( { rows, empty } ) {
	if ( ! rows.length ) {
		return <p className="sd-muted">{ empty }</p>;
	}
	const max = Math.max( ...rows.map( ( row ) => row.revenue ), 0 );
	return (
		<ul className="sd-bars" role="list">
			{ rows.map( ( row ) => (
				<li key={ row.name }>
					<span className="sd-bars__name">{ row.name }</span>
					<span className="sd-bars__value">
						{ money( row.revenue ) }
						<span className="sd-muted"> · { row.share }%</span>
					</span>
					<span className="sd-bars__track" aria-hidden="true">
						<span style={ { width: `${ max ? Math.max( 3, ( row.revenue / max ) * 100 ) : 0 }%` } } />
					</span>
				</li>
			) ) }
		</ul>
	);
}

/**
 * Side panel dialog. Traps focus, closes on Escape or backdrop click, and returns focus.
 *
 * @param {Object}   props          Props.
 * @param {string}   props.title    Dialog title.
 * @param {Function} props.onClose  Close handler.
 * @param {Element}  props.children Content.
 * @param {Element}  props.footer   Sticky footer content.
 * @return {Element} Drawer.
 */
export function Drawer( { title, onClose, children, footer } ) {
	const panel = useRef( null );
	const opener = useRef( null );
	const onCloseRef = useRef( onClose );
	onCloseRef.current = onClose;

	useEffect( () => {
		opener.current = document.activeElement;
		const node = panel.current;
		if ( node ) {
			node.focus();
		}
		document.body.classList.add( 'sd-drawer-open' );
		// Escape works even when focus has left the panel (for example after a button was disabled).
		const onEscape = ( event ) => {
			if ( event.key === 'Escape' ) {
				onCloseRef.current();
			}
		};
		document.addEventListener( 'keydown', onEscape );
		return () => {
			document.removeEventListener( 'keydown', onEscape );
			document.body.classList.remove( 'sd-drawer-open' );
			if ( opener.current && opener.current.focus ) {
				opener.current.focus();
			}
		};
	}, [] );

	const onKeyDown = ( event ) => {
		if ( event.key !== 'Tab' || ! panel.current ) {
			return;
		}
		const focusable = panel.current.querySelectorAll(
			'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])'
		);
		if ( ! focusable.length ) {
			return;
		}
		const first = focusable[ 0 ];
		const last = focusable[ focusable.length - 1 ];
		if ( event.shiftKey && document.activeElement === first ) {
			event.preventDefault();
			last.focus();
		} else if ( ! event.shiftKey && document.activeElement === last ) {
			event.preventDefault();
			first.focus();
		}
	};

	return (
		<div className="sd-drawer" onKeyDown={ onKeyDown }>
			<div className="sd-drawer__backdrop" onClick={ onClose } aria-hidden="true" />
			<div className="sd-drawer__panel" role="dialog" aria-modal="true" aria-labelledby="sd-drawer-title" tabIndex={ -1 } ref={ panel }>
				<header className="sd-drawer__header">
					<h2 id="sd-drawer-title">{ title }</h2>
					<button type="button" className="sd-button sd-button--icon sd-button--ghost" onClick={ onClose }>
						<span aria-hidden="true">×</span>
						<span className="screen-reader-text">{ __( 'Close', 'shopdesk' ) }</span>
					</button>
				</header>
				<div className="sd-drawer__body">{ children }</div>
				{ footer && <footer className="sd-drawer__footer">{ footer }</footer> }
			</div>
		</div>
	);
}

/**
 * Page title row used by every screen except the overview.
 *
 * @param {Object}  props          Props.
 * @param {string}  props.title    Title.
 * @param {string}  props.subtitle Subtitle.
 * @param {Element} props.actions  Buttons on the right.
 * @return {Element} Title row.
 */
export function PageTitle( { title, subtitle, actions } ) {
	return (
		<div className="sd-pagetitle">
			<div>
				<h2>{ title }</h2>
				{ subtitle && <p>{ subtitle }</p> }
			</div>
			{ actions && <div className="sd-pagetitle__actions">{ actions }</div> }
		</div>
	);
}

/**
 * Empty state with an icon.
 *
 * @param {Object}  props          Props.
 * @param {string}  props.icon     Icon name.
 * @param {Element} props.children Text.
 * @return {Element} Empty state.
 */
export function Empty( { icon = 'check', children } ) {
	return (
		<div className="sd-empty">
			<span className="sd-empty__icon">
				<Icon name={ icon } size={ 22 } />
			</span>
			<p>{ children }</p>
		</div>
	);
}
