#!/usr/bin/env node
/**
 * minify-assets.mjs
 *
 * Minifies standalone CSS files (via PostCSS + cssnano) and
 * standalone JavaScript files (via Terser).
 *
 * Only processes files that are NOT produced by Vite — those are already
 * minified at build time (bandhan-community.js, bandhan-community-legacy.js,
 * polyfills-legacy.js, admin.js, admin-legacy.js produced from src/).
 *
 * Reads from and writes back to the same paths in the STAGING directory
 * passed as the first argument.
 *
 * Usage:
 *   node scripts/minify-assets.mjs <staging-dir>
 */

import { readFileSync, writeFileSync, existsSync } from 'fs';
import { resolve, join } from 'path';

// ---------------------------------------------------------------------------
// Helpers
// ---------------------------------------------------------------------------

/** Read a file, minify it, write it back. Reports sizes. */
function processFile( filePath, label, minifyFn ) {
	if ( ! existsSync( filePath ) ) {
		console.warn( `  [skip] ${label} — file not found` );
		return;
	}

	const src     = readFileSync( filePath, 'utf8' );
	const before  = src.length;
	const minified = minifyFn( src );
	const after   = minified.length;
	const saved   = ( ( ( before - after ) / before ) * 100 ).toFixed( 1 );

	writeFileSync( filePath, minified, 'utf8' );
	console.log( `  [ok] ${label}: ${before} → ${after} bytes (${saved}% smaller)` );
}

// ---------------------------------------------------------------------------
// CSS minification via PostCSS + cssnano
// ---------------------------------------------------------------------------

async function minifyAllCss( stagingDir ) {
	const postcss  = ( await import( 'postcss' ) ).default;
	const cssnano  = ( await import( 'cssnano' ) ).default;
	const processor = postcss( [ cssnano( { preset: 'default' } ) ] );

	const cssFiles = [
		{ rel: 'public/assets/css/bandhan-community.css', label: 'public/bandhan-community.css' },
		{ rel: 'public/assets/css/auth.css',           label: 'public/auth.css'           },
		{ rel: 'public/assets/css/dashboard.css',      label: 'public/dashboard.css'      },
		{ rel: 'admin/assets/css/admin.css',           label: 'admin/admin.css'           },
	];

	for ( const { rel, label } of cssFiles ) {
		const filePath = join( stagingDir, rel );
		if ( ! existsSync( filePath ) ) {
			console.warn( `  [skip] ${label} — not found` );
			continue;
		}

		const src    = readFileSync( filePath, 'utf8' );
		const before = src.length;

		try {
			const result = await processor.process( src, { from: filePath, to: filePath } );
			const after  = result.css.length;
			const saved  = ( ( ( before - after ) / before ) * 100 ).toFixed( 1 );

			writeFileSync( filePath, result.css, 'utf8' );
			console.log( `  [ok] ${label}: ${before} → ${after} bytes (${saved}% smaller)` );
		} catch ( err ) {
			console.error( `  [error] ${label}: ${err.message}` );
		}
	}
}

// ---------------------------------------------------------------------------
// JS minification via Terser
// ---------------------------------------------------------------------------

async function minifyAllJs( stagingDir ) {
	// Import terser from the project's node_modules (script is always run
	// from the bandhan-community plugin root where node_modules lives).
	const { minify } = await import( 'terser' );

	// Standalone JS files not produced by Vite — need manual minification.
	const jsFiles = [
		{ rel: 'public/assets/js/bc-auth.js',     label: 'bc-auth.js'     },
		{ rel: 'public/assets/js/bc-gif.js',      label: 'bc-gif.js'      },
		{ rel: 'public/assets/js/bc-header.js',   label: 'bc-header.js'   },
		{ rel: 'public/assets/js/bc-location.js', label: 'bc-location.js' },
		{ rel: 'public/assets/js/bc-tags.js',     label: 'bc-tags.js'     },
		{ rel: 'public/assets/js/theme-toggle.js',label: 'theme-toggle.js'},
	];

	const terserOpts = {
		compress: {
			drop_console: false, // keep console.error/warn for runtime debugging
			passes: 2,
		},
		mangle: true,
		format: {
			comments: false,
		},
	};

	for ( const { rel, label } of jsFiles ) {
		const filePath = join( stagingDir, rel );
		if ( ! existsSync( filePath ) ) {
			console.warn( `  [skip] ${label} — not found` );
			continue;
		}

		const src    = readFileSync( filePath, 'utf8' );
		const before = src.length;

		try {
			const result = await minify( src, terserOpts );
			const after  = result.code.length;
			const saved  = ( ( ( before - after ) / before ) * 100 ).toFixed( 1 );

			writeFileSync( filePath, result.code, 'utf8' );
			console.log( `  [ok] ${label}: ${before} → ${after} bytes (${saved}% smaller)` );
		} catch ( err ) {
			console.error( `  [error] ${label}: ${err.message}` );
		}
	}
}

// ---------------------------------------------------------------------------
// Entry point
// ---------------------------------------------------------------------------

const [ , , stagingDir ] = process.argv;

if ( ! stagingDir ) {
	console.error( 'Usage: node scripts/minify-assets.mjs <staging-dir>' );
	process.exit( 1 );
}

const absStaging = resolve( stagingDir );

console.log( '\n── CSS minification ──────────────────────────────────' );
await minifyAllCss( absStaging );

console.log( '\n── JS minification (standalone files) ────────────────' );
await minifyAllJs( absStaging );

console.log( '\n✓ Asset minification complete.\n' );
