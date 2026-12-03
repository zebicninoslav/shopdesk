/**
 * Formatting helpers that follow the store's WooCommerce currency settings
 * and the user's WordPress locale.
 */

const settings = window.shopdeskSettings || {};
const currency = settings.currency || {
	symbol: '$',
	position: 'left',
	decimals: 2,
	decimalSeparator: '.',
	thousandSeparator: ',',
};

/**
 * The user's locale if the browser understands it, otherwise the browser default.
 */
export const locale = ( () => {
	try {
		return Intl.getCanonicalLocales( settings.locale || [] )[ 0 ];
	} catch ( e ) {
		return undefined;
	}
} )();

/**
 * Formats a price the way WooCommerce does (symbol position and separators).
 *
 * @param {number}  value         Amount.
 * @param {Object}  options       Options.
 * @param {boolean} options.round Drop the decimals (for axis labels and big numbers).
 * @return {string} Formatted price.
 */
export function money( value, { round = false } = {} ) {
	const amount = Number( value ) || 0;
	const decimals = round ? 0 : Math.max( 0, Number( currency.decimals ) || 0 );
	const [ whole, fraction ] = Math.abs( amount ).toFixed( decimals ).split( '.' );
	const grouped = whole.replace( /\B(?=(\d{3})+(?!\d))/g, currency.thousandSeparator );
	const number = fraction ? grouped + currency.decimalSeparator + fraction : grouped;
	const sign = amount < 0 ? '-' : '';
	const nbsp = ' ';

	switch ( currency.position ) {
		case 'right':
			return sign + number + currency.symbol;
		case 'left_space':
			return sign + currency.symbol + nbsp + number;
		case 'right_space':
			return sign + number + nbsp + currency.symbol;
		default:
			return sign + currency.symbol + number;
	}
}

/**
 * Formats a whole number with the locale's grouping.
 *
 * @param {number} value Number.
 * @return {string} Formatted number.
 */
export function count( value ) {
	try {
		return new Intl.NumberFormat( locale ).format( Number( value ) || 0 );
	} catch ( e ) {
		return String( value );
	}
}

/**
 * Percentage change between two periods.
 *
 * @param {number} current  This period.
 * @param {number} previous Previous period.
 * @return {number|null} Change in percent, or null when there is nothing to compare with.
 */
export function change( current, previous ) {
	if ( ! previous ) {
		return null;
	}
	return ( ( current - previous ) / Math.abs( previous ) ) * 100;
}

/**
 * "3 Dec" style label for a YYYY-MM-DD date (no timezone shift).
 *
 * @param {string} ymd     Date.
 * @param {Object} options Intl.DateTimeFormat options.
 * @return {string} Label.
 */
export function dayLabel( ymd, options = { day: 'numeric', month: 'short' } ) {
	const [ y, m, d ] = String( ymd ).split( '-' ).map( Number );
	const date = new Date( y, ( m || 1 ) - 1, d || 1 );
	try {
		return new Intl.DateTimeFormat( locale, options ).format( date );
	} catch ( e ) {
		return ymd;
	}
}

/**
 * "2 hours ago" style label.
 *
 * @param {string} iso ISO 8601 date with offset.
 * @return {string} Label, or an empty string for an invalid date.
 */
export function timeAgo( iso ) {
	const then = new Date( iso ).getTime();
	if ( Number.isNaN( then ) ) {
		return '';
	}
	const seconds = Math.round( ( then - Date.now() ) / 1000 );
	const steps = [
		[ 60, 'second' ],
		[ 60, 'minute' ],
		[ 24, 'hour' ],
		[ 7, 'day' ],
		[ 4.34524, 'week' ],
		[ 12, 'month' ],
		[ Infinity, 'year' ],
	];
	let value = seconds;
	try {
		const rtf = new Intl.RelativeTimeFormat( locale, { numeric: 'auto' } );
		for ( const [ size, unit ] of steps ) {
			if ( Math.abs( value ) < size ) {
				return rtf.format( Math.round( value ), unit );
			}
			value /= size;
		}
	} catch ( e ) {
		return '';
	}
	return '';
}

/**
 * Hour of the day in the store's timezone (falls back to the browser's).
 *
 * @return {number} 0–23.
 */
export function storeHour() {
	try {
		const hour = new Intl.DateTimeFormat( 'en-US', {
			hour: 'numeric',
			hourCycle: 'h23',
			timeZone: settings.timezone || undefined,
		} ).format( new Date() );
		return parseInt( hour, 10 ) % 24;
	} catch ( e ) {
		return new Date().getHours();
	}
}

/**
 * Today's date as a long label in the store's timezone.
 *
 * @return {string} Label.
 */
export function todayLabel() {
	const options = { weekday: 'long', day: 'numeric', month: 'long' };
	try {
		return new Intl.DateTimeFormat( locale, { ...options, timeZone: settings.timezone || undefined } ).format( new Date() );
	} catch ( e ) {
		return new Intl.DateTimeFormat( locale, options ).format( new Date() );
	}
}
