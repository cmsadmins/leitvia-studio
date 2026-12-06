// Runs from the plugin folder after `wp-scripts build` and makes build/ fit to ship:
// - adds the direct access guard of WordPress to build/blocks-manifest.php, which `wp-scripts build --blocks-manifest`
//   writes without one (Plugin Check: missing_direct_file_access_protection);
// - removes the inline source maps that @wordpress/components ships inside its emotion styles (a base64 data URL in a
//   CSS comment, about 1 MB per chunk) and stops when build/ still holds a `.map` file or any source map URL, so a
//   release never carries a development build.
// Other plugins of the monorepo build on their own with a copy of this file; tests/unit/guard-sourcemap.test.mjs
// keeps the copies equal. The marker is joined at runtime, so `grep sourceMapping...` over a zip finds only builds.
import { readFileSync, readdirSync, writeFileSync } from 'node:fs';
import { join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const MARKER = [ 'sourceMapping', 'URL' ].join( '' );
const INLINE_MAP = new RegExp( String.raw`/\*# ${ MARKER }=data:application/json;[^*]*\*/`, 'g' );

/**
 * Text without the inline source maps of emotion styles.
 *
 * @param {string} text File content.
 */
export const stripInlineMaps = ( text ) => text.replace( INLINE_MAP, '' );

/**
 * Why build/ may not ship: `.map` files and files that still hold a source map URL.
 *
 * @param {Map<string, string>} files build-relative path => content.
 */
export const sourceMapErrors = ( files ) =>
	[ ...files ].flatMap( ( [ path, text ] ) => [
		...( path.endsWith( '.map' ) ? [ `build/${ path }: source map file` ] : [] ),
		...( text.includes( MARKER ) ? [ `build/${ path }: contains ${ MARKER }` ] : [] ),
	] );

const walk = ( dir, base = dir ) =>
	readdirSync( dir, { withFileTypes: true } ).flatMap( ( e ) => ( e.isDirectory() ? walk( join( dir, e.name ), base ) : [ join( dir, e.name ).slice( base.length + 1 ).replaceAll( '\\', '/' ) ] ) );

if ( resolve( process.argv[ 1 ] ?? '' ) === fileURLToPath( import.meta.url ) ) {
	const file = 'build/blocks-manifest.php';
	const guard = "defined( 'ABSPATH' ) || exit;\n";
	const php = readFileSync( file, 'utf8' );
	if ( ! php.includes( guard ) ) {
		writeFileSync( file, php.replace( /^<\?php\n/, `<?php\n${ guard }` ) );
	}
	if ( ! readFileSync( file, 'utf8' ).startsWith( `<?php\n${ guard }` ) ) {
		throw new Error( `${ file }: could not add the ABSPATH guard` );
	}
	const files = new Map();
	for ( const path of walk( 'build' ) ) {
		const text = readFileSync( join( 'build', path ), 'latin1' );
		const stripped = /\.(js|css)$/.test( path ) ? stripInlineMaps( text ) : text;
		if ( stripped !== text ) {
			writeFileSync( join( 'build', path ), stripped, 'latin1' );
		}
		files.set( path, stripped );
	}
	const errors = sourceMapErrors( files );
	if ( errors.length ) {
		throw new Error( `Development build, not releasable:\n${ errors.join( '\n' ) }` );
	}
}
