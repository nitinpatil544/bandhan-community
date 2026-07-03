#!/usr/bin/env node
/**
 * strip-php.mjs
 *
 * Strips PHP comments and redundant whitespace from a PHP file using a
 * state-machine parser that correctly tracks PHP-mode vs HTML-mode.
 *
 * Key insight: `'` and `"` are PHP string delimiters ONLY while inside a
 * <?php … ?> block. In HTML mode (between ?> and the next <?php) they are
 * plain characters and must NOT alter the parser state.
 *
 * Safe for WordPress — plugin headers and PHP attributes (#[...]) are
 * preserved. No variable renaming or encoding.
 *
 * Usage:
 *   node scripts/strip-php.mjs <input.php> [output.php]
 *   If output is omitted the result is written to stdout.
 */

import { readFileSync, writeFileSync } from 'fs';

// ---------------------------------------------------------------------------
// State constants
// ---------------------------------------------------------------------------
const S_HTML       = 0;  // Outside any <?php … ?> block (HTML/template mode)
const S_CODE       = 1;  // Inside <?php … ?> — normal PHP code
const S_DQUOTE     = 2;  // Inside PHP double-quoted string
const S_SQUOTE     = 3;  // Inside PHP single-quoted string
const S_HEREDOC    = 4;  // Inside heredoc
const S_NOWDOC     = 5;  // Inside nowdoc
const S_LINE_CMT   = 6;  // Inside // or # comment
const S_BLOCK_CMT  = 7;  // Inside /* */ comment

/**
 * Detect if a block comment is a file-level header that WordPress requires.
 */
function isWordPressHeader( comment ) {
	return /Plugin Name\s*:/i.test( comment ) || /Plugin URI\s*:/i.test( comment );
}

/**
 * Strip PHP comments and collapse whitespace.
 *
 * @param {string} src Raw PHP source.
 * @returns {string}   Processed PHP.
 */
function stripPhp( src ) {
	const len = src.length;
	let out   = '';
	let i     = 0;

	// A PHP file that starts with <?php begins in S_CODE immediately.
	// Files that start with HTML (rare for plugins but valid) begin in S_HTML.
	let state = src.startsWith( '<?php' ) || src.startsWith( '<?=' )
		? S_CODE
		: S_HTML;

	// Skip the opening <?php / <?= tag if we started in S_CODE.
	if ( state === S_CODE ) {
		if ( src.startsWith( '<?php' ) ) {
			out += '<?php';
			i    = 5;
		} else {
			out += '<?=';
			i    = 3;
		}
	}

	// For heredoc/nowdoc we need the terminator string.
	let heredocEnd = '';

	// Buffer the current block comment so we can decide whether to keep it.
	let blockCmtBuf = '';

	// Track whether we've already emitted the header comment (only one per file).
	let headerEmitted = false;

	while ( i < len ) {
		const ch  = src[ i ];
		const ch2 = i + 1 < len ? src[ i + 1 ] : '';

		// -----------------------------------------------------------------------
		switch ( state ) {

		// -----------------------------------------------------------------------
		// HTML / template mode — pass everything through verbatim.
		// Only watch for <?php, <?= to re-enter PHP mode.
		// -----------------------------------------------------------------------
		case S_HTML:
			if ( ch === '<' && ch2 === '?' ) {
				// <?php or <?=
				if ( src.slice( i, i + 5 ).toLowerCase() === '<?php' ) {
					out  += '<?php';
					i    += 5;
					state = S_CODE;
				} else if ( src.slice( i, i + 3 ) === '<?=' ) {
					out  += '<?=';
					i    += 3;
					state = S_CODE;
				} else {
					// Plain <? (short tag) — treat as code entry
					out  += '<?';
					i    += 2;
					state = S_CODE;
				}
			} else {
				out += ch;
				i++;
			}
			break;

		// -----------------------------------------------------------------------
		case S_DQUOTE:
			if ( ch === '\\' ) {
				// Escape sequence — copy two characters.
				out += ch + ( src[ i + 1 ] ?? '' );
				i  += 2;
			} else if ( ch === '"' ) {
				out += ch;
				state = S_CODE;
				i++;
			} else {
				out += ch;
				i++;
			}
			break;

		// -----------------------------------------------------------------------
		case S_SQUOTE:
			if ( ch === '\\' ) {
				out += ch + ( src[ i + 1 ] ?? '' );
				i  += 2;
			} else if ( ch === "'" ) {
				out += ch;
				state = S_CODE;
				i++;
			} else {
				out += ch;
				i++;
			}
			break;

		// -----------------------------------------------------------------------
		case S_HEREDOC: {
			// Heredoc ends with "\nIDENTIFIER;" or "\nIDENTIFIER\n" on its own line.
			const lineEnd = src.indexOf( '\n', i );
			const line    = lineEnd === -1 ? src.slice( i ) : src.slice( i, lineEnd );
			const trimmed = line.trimEnd();
			if ( trimmed === heredocEnd || trimmed === heredocEnd + ';' ) {
				out += line + '\n';
				i    = lineEnd === -1 ? len : lineEnd + 1;
				state = S_CODE;
			} else {
				out += ch;
				i++;
			}
			break;
		}

		// -----------------------------------------------------------------------
		case S_NOWDOC: {
			const lineEnd = src.indexOf( '\n', i );
			const line    = lineEnd === -1 ? src.slice( i ) : src.slice( i, lineEnd );
			const trimmed = line.trimEnd();
			if ( trimmed === heredocEnd || trimmed === heredocEnd + ';' ) {
				out += line + '\n';
				i    = lineEnd === -1 ? len : lineEnd + 1;
				state = S_CODE;
			} else {
				out += ch;
				i++;
			}
			break;
		}

		// -----------------------------------------------------------------------
		case S_LINE_CMT:
			// Line comment ends at newline — OR at ?> which terminates the PHP
			// block even when it appears inside a // or # comment (PHP spec).
			if ( ch === '\n' ) {
				out  += '\n';
				state = S_CODE;
				i++;
			} else if ( ch === '?' && ch2 === '>' ) {
				// ?> inside a // comment still terminates the PHP block in PHP.
				out  += '?>';
				state = S_HTML;
				i    += 2;
			} else {
				i++;
			}
			break;

		// -----------------------------------------------------------------------
		case S_BLOCK_CMT:
			blockCmtBuf += ch;
			if ( ch === '*' && ch2 === '/' ) {
				blockCmtBuf += '/';
				i += 2;
				state = S_CODE;

				if ( ! headerEmitted && isWordPressHeader( blockCmtBuf ) ) {
					out          += blockCmtBuf;
					headerEmitted = true;
				} else {
					// Replace with a single space to avoid accidentally
					// concatenating adjacent tokens.
					out += ' ';
				}
				blockCmtBuf = '';
			} else {
				i++;
			}
			break;

		// -----------------------------------------------------------------------
		// PHP code mode
		// -----------------------------------------------------------------------
		case S_CODE:
		default:
			// Close PHP block: ?>
			if ( ch === '?' && ch2 === '>' ) {
				out  += '?>';
				state = S_HTML;
				i    += 2;
				break;
			}

			// Double-quoted string
			if ( ch === '"' ) {
				out  += ch;
				state = S_DQUOTE;
				i++;
				break;
			}

			// Single-quoted string
			if ( ch === "'" ) {
				out  += ch;
				state = S_SQUOTE;
				i++;
				break;
			}

			// Heredoc / nowdoc  <<<LABEL  or  <<<'LABEL'
			if ( ch === '<' && ch2 === '<' && src[ i + 2 ] === '<' ) {
				const lineEnd   = src.indexOf( '\n', i );
				const labelLine = lineEnd === -1 ? src.slice( i + 3 ) : src.slice( i + 3, lineEnd );
				const trimLabel = labelLine.trim();
				const isNowdoc  = trimLabel.startsWith( "'" );
				const label     = trimLabel.replace( /^'|'$/g, '' ).replace( /^"|"$/g, '' ).trim();

				heredocEnd = label;
				out       += src.slice( i, lineEnd + 1 ); // preserve the <<<LABEL line
				i          = lineEnd === -1 ? len : lineEnd + 1;
				state      = isNowdoc ? S_NOWDOC : S_HEREDOC;
				break;
			}

			// PHP attribute  #[...]  — must NOT be stripped
			if ( ch === '#' && ch2 === '[' ) {
				out += ch;
				i++;
				break;
			}

			// Hash comment  # ...
			if ( ch === '#' ) {
				state = S_LINE_CMT;
				i++;
				break;
			}

			// Line comment  // ...
			if ( ch === '/' && ch2 === '/' ) {
				state = S_LINE_CMT;
				i    += 2;
				break;
			}

			// Block comment  /* ... */
			if ( ch === '/' && ch2 === '*' ) {
				blockCmtBuf = '/*';
				state = S_BLOCK_CMT;
				i    += 2;
				break;
			}

			// Anything else — pass through
			out += ch;
			i++;
			break;
		}
	}

	// Collapse runs of 3+ blank lines to a single blank line.
	out = out.replace( /(\r?\n){3,}/g, '\n\n' );

	// Strip trailing spaces/tabs on each line.
	out = out.replace( /[ \t]+$/gm, '' );

	return out;
}

// ---------------------------------------------------------------------------
// CLI entry point
// ---------------------------------------------------------------------------
const [ , , inputFile, outputFile ] = process.argv;

if ( ! inputFile ) {
	console.error( 'Usage: node scripts/strip-php.mjs <input.php> [output.php]' );
	process.exit( 1 );
}

const src    = readFileSync( inputFile, 'utf8' );
const result = stripPhp( src );

if ( outputFile ) {
	writeFileSync( outputFile, result, 'utf8' );
} else {
	process.stdout.write( result );
}
