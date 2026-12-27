// Moves two values from this repository's readme.txt into the readme WordPress.org already
// serves: "Tested up to" and the short description. Everything else in the published readme
// stays as it is, so text about unreleased features can't go out early.
//
//   node readme-fields.mjs apply <repository readme> <published readme>   edits the published copy
//   node readme-fields.mjs check <published readme> <proposed readme>     fails on any other change
//
// Used by sync-readme.sh. The same file works in every plugin: nothing here names one.
import { readFileSync, realpathSync, writeFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';

const TESTED = /^(Tested up to:[ \t]*)(\S.*?)\s*$/i;

// WordPress.org keeps reading header lines after the blank line, so a short description that
// opens like one of these would change that header instead.
const HEADER =
	/^[\s*-]*(tested( up to)?|requires( at least| php| plugins)?|tags|contributors|donate link|stable tag|license( uri)?)[\s*-]*:/i;

/**
 * Finds the two lines in the part of a readme above its first section.
 *
 * @param {string} text Readme text.
 * @param {string} name What to call this readme in an error.
 * @return {{lines: string[], tested: number, description: number}} Lines, and where the two are.
 */
function locate( text, name ) {
	const lines = text.split( '\n' );
	const filled = ( line ) => line.trim() !== '';
	const section = lines.findIndex( ( line ) => /^==[^=]/.test( line ) );
	const start = lines.findIndex( ( line, i ) => i > 0 && filled( line ) );
	if ( ! /^===.+===\s*$/.test( lines[ 0 ] ) || start < 0 || section <= start ) {
		throw new Error( `${ name } must start with "=== Name ===", its header lines, and a section.` );
	}

	let end = start;
	while ( end < section && filled( lines[ end ] ) ) {
		if ( ! /^[a-z][a-z ]*:/i.test( lines[ end ] ) ) {
			throw new Error( `${ name } line ${ end + 1 } isn't a "Name: value" header line.` );
		}
		end++;
	}

	const tested = [];
	const description = [];
	for ( let i = start; i < section; i++ ) {
		if ( i < end && /^Tested up to:/i.test( lines[ i ] ) ) {
			tested.push( i );
		} else if ( i > end && filled( lines[ i ] ) ) {
			description.push( i );
		}
	}
	if ( tested.length !== 1 || ! /^\d+\.\d+(\.\d+)?$/.test( lines[ tested[ 0 ] ].match( TESTED )?.[ 2 ] ) ) {
		throw new Error( `${ name } needs one "Tested up to" line with a version such as 7.2.` );
	}
	if ( description.length !== 1 ) {
		throw new Error( `${ name } needs a short description on one line. Found ${ description.length } lines.` );
	}
	// The directory also breaks lines on these, so a header could hide behind one.
	if ( /[\v\f\r\u0085\u2028\u2029]/.test( lines[ description[ 0 ] ].trim() ) ) {
		throw new Error( `${ name } has a line break hidden in its short description.` );
	}
	if ( HEADER.test( lines[ description[ 0 ] ] ) ) {
		throw new Error( `${ name } has a short description that WordPress.org would read as a header line.` );
	}
	return { lines, tested: tested[ 0 ], description: description[ 0 ] };
}

/**
 * Whether one version is lower than another.
 *
 * @param {string} a Version such as 7.2.
 * @param {string} b Version such as 7.2.1.
 * @return {boolean} True when a is lower.
 */
function isLower( a, b ) {
	const [ x, y ] = [ a, b ].map( ( version ) => version.split( '.' ).map( Number ) );
	for ( let i = 0; i < 3; i++ ) {
		if ( ( x[ i ] ?? 0 ) !== ( y[ i ] ?? 0 ) ) {
			return ( x[ i ] ?? 0 ) < ( y[ i ] ?? 0 );
		}
	}
	return false;
}

/**
 * Puts the repository's two values into the published readme.
 *
 * @param {string} source    Repository readme.
 * @param {string} published Published readme.
 * @return {string} The published readme with only those values changed.
 */
export function applyFields( source, published ) {
	const from = locate( source, 'The repository readme' );
	const to = locate( published, 'The published readme' );
	const version = from.lines[ from.tested ].match( TESTED )[ 2 ];
	const [ , label, current ] = to.lines[ to.tested ].match( TESTED );
	if ( isLower( version, current ) ) {
		throw new Error( `Refused: "Tested up to" would go down from ${ current } to ${ version }.` );
	}
	const ending = ( line ) => ( line.endsWith( '\r' ) ? '\r' : '' );
	to.lines[ to.tested ] = label + version + ending( to.lines[ to.tested ] );
	to.lines[ to.description ] = from.lines[ from.description ].trim() + ending( to.lines[ to.description ] );
	return to.lines.join( '\n' );
}

/**
 * Throws when two readmes differ anywhere except the two values.
 *
 * @param {string} published Published readme.
 * @param {string} proposed  Readme about to replace it.
 */
export function assertOnlyFieldsDiffer( published, proposed ) {
	const before = locate( published, 'The published readme' );
	const after = locate( proposed, 'The proposed readme' );
	const length = Math.max( before.lines.length, after.lines.length );
	for ( let i = 0; i < length; i++ ) {
		const isField =
			( i === before.tested && i === after.tested ) ||
			( i === before.description && i === after.description );
		if ( ! isField && before.lines[ i ] !== after.lines[ i ] ) {
			throw new Error(
				`Refused: line ${ i + 1 } would change, and only "Tested up to" and the short description may.\n` +
					`  published: ${ before.lines[ i ] ?? '(no line)' }\n` +
					`  proposed:  ${ after.lines[ i ] ?? '(no line)' }\n` +
					'Other readme changes go out with the next release.'
			);
		}
	}
}

/**
 * Reads a readme, and stops on bytes that aren't UTF-8. They would all turn into the same
 * replacement character, which hides a change from the check.
 *
 * @param {string} file Path.
 * @return {string} Text.
 */
function read( file ) {
	try {
		return new TextDecoder( 'utf-8', { fatal: true, ignoreBOM: true } ).decode( readFileSync( file ) );
	} catch ( error ) {
		throw error instanceof TypeError ? new Error( `Refused: ${ file } isn't valid UTF-8.` ) : error;
	}
}

/**
 * Runs one command.
 *
 * @param {string[]} args Command and its two files.
 */
function main( [ command, first, second ] ) {
	if ( ! [ 'apply', 'check' ].includes( command ) || ! first || ! second ) {
		throw new Error( 'Usage: readme-fields.mjs apply|check <file> <file>' );
	}
	const a = read( first );
	const b = read( second );
	if ( command === 'check' ) {
		assertOnlyFieldsDiffer( a, b );
		return;
	}
	const result = applyFields( a, b );
	assertOnlyFieldsDiffer( b, result );
	writeFileSync( second, result );
	if ( result.trimEnd() !== a.trimEnd() ) {
		console.log( `${ first } has other changes too. They were left out and wait for the next release.` );
	}
}

if ( process.argv[ 1 ] && realpathSync( process.argv[ 1 ] ) === fileURLToPath( import.meta.url ) ) {
	try {
		main( process.argv.slice( 2 ) );
	} catch ( error ) {
		console.error( error.message );
		process.exitCode = 1;
	}
}
