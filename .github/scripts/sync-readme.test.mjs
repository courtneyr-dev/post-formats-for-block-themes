// Run with: node --test .github/scripts/sync-readme.test.mjs
// The last tests need Subversion and use a repository on this machine, never WordPress.org.
import assert from 'node:assert/strict';
import { execFile, execFileSync, spawnSync } from 'node:child_process';
import { cpSync, mkdirSync, mkdtempSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { describe, test } from 'node:test';
import { applyFields, assertOnlyFieldsDiffer } from './readme-fields.mjs';

const readme = ( { tested = '7.1', description = 'Old words.', features = 'Feature one.', changelog = '', stable = '1.0.0' } = {} ) =>
	`=== Sample Plugin ===
Contributors: someone
Tested up to: ${ tested }
Stable tag: ${ stable }

${ description }

== Description ==

${ features }

The short description says "Tested up to: 1.0" is a header.

== Changelog ==
${ changelog }
= 1.0.0 =
* First release.
`;

const published = readme();
const unreleased = readme( {
	tested: '7.2',
	description: 'New words: with a colon.',
	features: 'Feature one.\n\nUnreleased feature two.',
	changelog: '\n= Unreleased =\n* Feature two.\n',
} );
const wanted = readme( { tested: '7.2', description: 'New words: with a colon.' } );

describe( 'the two readme values', () => {
	test( 'move into the published readme without unreleased text', () => {
		assert.equal( applyFields( unreleased, published ), wanted );
	} );

	test( 'keep the published spacing, with a blank line under the name', () => {
		const spaced = published
			.replace( '===\nContributors: ', '===\n\nContributors:   ' )
			.replace( 'Tested up to: 7.1', 'Tested up to:   7.1' );
		assert.equal(
			applyFields( unreleased, spaced ),
			spaced.replace( '7.1', '7.2' ).replace( 'Old words.', 'New words: with a colon.' )
		);
	} );

	test( 'may be the only difference', () => {
		assert.doesNotThrow( () => assertOnlyFieldsDiffer( published, wanted ) );
	} );

	for ( const [ what, proposed ] of [
		[ 'a whole copied readme', unreleased ],
		[ 'a changed section', wanted.replace( 'Feature one.', 'Feature two.' ) ],
		[ 'a changed Stable tag', wanted.replace( 'Stable tag: 1.0.0', 'Stable tag: 1.1.0' ) ],
		[ 'a line added at the end', `${ wanted }More.\n` ],
		[ 'a line removed from the end', wanted.replace( '* First release.\n', '' ) ],
		[ 'a changed line that names Tested up to', wanted.replace( 'to: 1.0"', 'to: 9.0"' ) ],
	] ) {
		test( `${ what } is refused`, () => {
			assert.throws( () => assertOnlyFieldsDiffer( published, proposed ), /Refused: line \d+ would change/ );
		} );
	}

	test( 'keep Windows line endings', () => {
		const windows = ( text ) => text.replaceAll( '\n', '\r\n' );
		assert.equal( applyFields( unreleased, windows( published ) ), windows( wanted ) );
	} );

	test( 'never lower Tested up to', () => {
		for ( const [ from, to ] of [ [ '7.2', '7.1' ], [ '7.10', '7.9' ], [ '7.2.1', '7.2' ] ] ) {
			assert.throws( () => applyFields( readme( { tested: to } ), readme( { tested: from } ) ), /would go down/ );
			assert.doesNotThrow( () => applyFields( readme( { tested: from } ), readme( { tested: to } ) ) );
		}
	} );

	for ( const [ what, broken, message ] of [
		[ 'a hidden line break in the short description', readme( { description: '\u0085Stable tag : 9.9.9' } ), /a line break hidden/ ],
		[ 'a short description that reads as Requires PHP', readme( { description: 'Requires PHP: 5.6' } ), /as a header line/ ],
		[ 'a short description that reads as Stable tag', readme( { description: '* Stable tag : 9.9.9' } ), /as a header line/ ],
		[ 'no Tested up to', published.replace( 'Tested up to: 7.1\n', '' ), /one "Tested up to"/ ],
		[ 'a Tested up to that is not a version', readme( { tested: 'trunk' } ), /one "Tested up to"/ ],
		[ 'no short description', readme( { description: '' } ), /Found 0 lines/ ],
		[ 'a short description on two lines', readme( { description: 'One.\nTwo.' } ), /Found 2 lines/ ],
	] ) {
		test( `${ what } is refused on either side`, () => {
			assert.throws( () => applyFields( broken, published ), message );
			assert.throws( () => applyFields( unreleased, broken ), message );
		} );
	}
} );

const hasSvn = spawnSync( 'svnadmin', [ '--version' ] ).status === 0;

/**
 * Publishes the sample readme in a new local repository, so the tests can run side by side.
 *
 * @param {Object}        t       Test context.
 * @param {string|Buffer} content Readme to publish.
 * @return {Object} Functions to run the sync and read the repository.
 */
function publish( t, content = published ) {
	const work = mkdtempSync( join( tmpdir(), 'sync-readme-' ) );
	t.after( () => rmSync( work, { recursive: true, force: true } ) );
	const url = `file://${ work }/svn`;
	const svn = ( ...args ) => execFileSync( 'svn', args, { encoding: 'utf8' } );
	mkdirSync( join( work, 'start/trunk' ), { recursive: true } );
	writeFileSync( join( work, 'start/trunk/readme.txt' ), content );
	cpSync( join( work, 'start/trunk' ), join( work, 'start/tags/1.0.0' ), { recursive: true } );
	execFileSync( 'svnadmin', [ 'create', join( work, 'svn' ) ] );
	svn( 'import', '-q', '-m', 'Start', join( work, 'start' ), url );

	return {
		work,
		live: ( path ) => svn( 'cat', `${ url }/${ path }/readme.txt` ),
		revision: () => svn( 'info', '--show-item', 'revision', url ).trim(),
		sync: ( text, env = {} ) => {
			writeFileSync( join( work, 'readme.txt' ), text );
			return new Promise( ( resolve ) => {
				execFile(
					'bash',
					[ join( import.meta.dirname, 'sync-readme.sh' ) ],
					{
						cwd: work,
						env: { ...process.env, SLUG: 'sample', SVN_URL: url, SVN_USERNAME: 'tester', SVN_PASSWORD: 'none', DRY_RUN: 'false', ...env },
					},
					( error, stdout, stderr ) => resolve( { status: error ? error.code : 0, stdout, stderr } )
				);
			} );
		},
	};
}

describe( 'the whole sync, against a local repository', { concurrency: true, skip: ! hasSvn && 'Subversion is not installed' }, () => {
	test( 'refuses a Stable tag that is not released', async ( t ) => {
		const { sync, revision } = publish( t );
		const result = await sync( readme( { stable: '1.1.0' } ) );
		assert.notEqual( result.status, 0 );
		assert.match( result.stderr, /Release the new version instead/ );
		assert.equal( revision(), '1' );
	} );

	test( 'commits nothing on a dry run', async ( t ) => {
		const { sync, revision } = publish( t );
		const result = await sync( unreleased, { DRY_RUN: 'true' } );
		assert.equal( result.status, 0, result.stderr );
		assert.match( result.stdout, /\+Tested up to: 7\.2/ );
		assert.match( result.stdout, /wait for the next release/ );
		assert.equal( revision(), '1' );
	} );

	test( 'refuses a published readme that is not UTF-8', async ( t ) => {
		const { sync, revision } = publish( t, Buffer.from( readme( { features: 'Caf\u00e9.' } ), 'latin1' ) );
		const result = await sync( unreleased );
		assert.notEqual( result.status, 0 );
		assert.match( result.stderr, /isn't valid UTF-8/ );
		assert.equal( revision(), '1' );
	} );

	test( 'stops when Subversion cannot say what changed', async ( t ) => {
		const { sync, revision, work } = publish( t );
		const real = execFileSync( 'which', [ 'svn' ], { encoding: 'utf8' } ).trim();
		mkdirSync( join( work, 'bin' ) );
		writeFileSync( join( work, 'bin/svn' ), `#!/bin/sh\n[ "$1" = status ] && exit 1\nexec "${ real }" "$@"\n`, { mode: 0o755 } );
		const result = await sync( unreleased, { PATH: `${ join( work, 'bin' ) }:${ process.env.PATH }` } );
		assert.notEqual( result.status, 0 );
		assert.doesNotMatch( result.stdout, /already up to date/ );
		assert.equal( revision(), '1' );
	} );

	test( 'publishes only the two values, once', async ( t ) => {
		const { sync, live, revision } = publish( t );
		const result = await sync( unreleased );
		assert.equal( result.status, 0, result.stderr );
		assert.equal( live( 'trunk' ), wanted );
		assert.equal( live( 'tags/1.0.0' ), wanted );
		assert.equal( revision(), '2' );

		assert.match( ( await sync( unreleased ) ).stdout, /already up to date/ );
		assert.equal( revision(), '2' );
	} );
} );
