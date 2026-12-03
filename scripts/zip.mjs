/**
 * Builds shopdesk.zip for WordPress.org: the plugin files only, without the
 * development files listed in .distignore.
 *
 * npm run build && npm run zip
 */
import { execFileSync } from 'node:child_process';
import { readFileSync, rmSync, existsSync } from 'node:fs';
import { join, dirname, basename } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = join( dirname( fileURLToPath( import.meta.url ) ), '..' );
const slug = 'shopdesk';
const out = join( root, `${ slug }.zip` );

const ignore = readFileSync( join( root, '.distignore' ), 'utf8' )
	.split( '\n' )
	.map( ( line ) => line.trim().replace( /^\//, '' ) )
	.filter( Boolean );

if ( existsSync( out ) ) {
	rmSync( out );
}

const exclude = ignore.flatMap( ( entry ) => [ '-x', `${ slug }/${ entry }`, '-x', `${ slug }/${ entry }/*` ] );

// Zip from the parent folder so every path starts with "shopdesk/".
execFileSync( 'zip', [ '-r', '-q', out, slug, ...exclude, '-x', '*.DS_Store' ], {
	cwd: dirname( root ),
	stdio: 'inherit',
} );

console.log( `Created ${ basename( out ) }` );
