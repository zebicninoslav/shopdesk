import { useState, useEffect, useCallback, useRef } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { addQueryArgs } from '@wordpress/url';
import { __ } from '@wordpress/i18n';

/**
 * Human-readable message from an apiFetch error.
 *
 * @param {Object} error Error.
 * @return {string} Message.
 */
export function errorMessage( error ) {
	return ( error && error.message ) || __( 'Something went wrong. Please try again.', 'shopdesk' );
}

/**
 * Loads a REST route and reloads when the query changes. Late answers from older
 * requests are ignored.
 *
 * @param {string} path  Route, e.g. /shopdesk/v1/orders.
 * @param {Object} query Query arguments.
 * @return {Object} { data, loading, error, reload, setData }.
 */
export function useApi( path, query = {} ) {
	const [ state, setState ] = useState( { data: null, loading: true, error: '' } );
	const request = useRef( 0 );
	const key = JSON.stringify( query );

	const reload = useCallback(
		async ( { quiet = false } = {} ) => {
			const id = ++request.current;
			if ( ! quiet ) {
				setState( ( s ) => ( { ...s, loading: true } ) );
			}
			try {
				const data = await apiFetch( { path: addQueryArgs( path, JSON.parse( key ) ) } );
				if ( id === request.current ) {
					setState( { data, loading: false, error: '' } );
				}
			} catch ( e ) {
				if ( id === request.current ) {
					setState( ( s ) => ( { ...s, loading: false, error: quiet ? s.error : errorMessage( e ) } ) );
				}
			}
		},
		[ path, key ]
	);

	useEffect( () => {
		reload();
	}, [ reload ] );

	const setData = useCallback( ( update ) => {
		setState( ( s ) => ( { ...s, data: typeof update === 'function' ? update( s.data ) : update } ) );
	}, [] );

	return { ...state, reload, setData };
}

/**
 * A value that only updates after it stops changing for a moment (for search boxes).
 *
 * @param {*}      value Value.
 * @param {number} delay Delay in ms.
 * @return {*} Debounced value.
 */
export function useDebounced( value, delay = 350 ) {
	const [ debounced, setDebounced ] = useState( value );
	useEffect( () => {
		const timer = setTimeout( () => setDebounced( value ), delay );
		return () => clearTimeout( timer );
	}, [ value, delay ] );
	return debounced;
}

/**
 * Reads a query argument from the current admin URL.
 *
 * @param {string} name     Name.
 * @param {string} fallback Default.
 * @return {string} Value.
 */
export function urlParam( name, fallback = '' ) {
	try {
		const value = new URLSearchParams( window.location.search ).get( name );
		return value === null ? fallback : value;
	} catch ( e ) {
		return fallback;
	}
}

/**
 * Keeps filters in the address bar, so reloading or sharing the page keeps them.
 *
 * @param {Object} params Values; empty values are removed.
 */
export function syncUrl( params ) {
	try {
		const url = new URL( window.location.href );
		Object.entries( params ).forEach( ( [ name, value ] ) => {
			if ( value === '' || value === null || value === undefined || value === false ) {
				url.searchParams.delete( name );
			} else {
				url.searchParams.set( name, String( value ) );
			}
		} );
		window.history.replaceState( null, '', url.toString() );
	} catch ( e ) {
		// Older browsers: the filters simply are not kept in the URL.
	}
}

/**
 * A short-lived status message.
 *
 * @return {Array} [ notice, show ].
 */
export function useNotice() {
	const [ notice, setNotice ] = useState( null );
	useEffect( () => {
		if ( ! notice ) {
			return undefined;
		}
		const timer = setTimeout( () => setNotice( null ), notice.type === 'error' ? 9000 : 6000 );
		return () => clearTimeout( timer );
	}, [ notice ] );
	return [ notice, setNotice ];
}
