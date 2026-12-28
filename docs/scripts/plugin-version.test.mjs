import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { readVersion } from '../src/read-version.mjs';

const fixture = (version) => `<?php\n/**\n * Plugin Name: Example\n * Version: ${version}\n */\n`;

test('reads a release and a prerelease with build metadata', () => {
	assert.equal(readVersion(fixture('1.3.0')), '1.3.0');
	assert.equal(readVersion(fixture('1.3.0-rc.2+build.5').replaceAll('\n', '\r\n')), '1.3.0-rc.2+build.5');
});

test('rejects missing, malformed and duplicate headers', () => {
	for (const value of ['', '1.3.O', '1.3.0-rc..2', '1.3.0+', '1.3.0\n * Version: 9.8.7', '1.3.O\n// version: 9.8.7']) {
		assert.throws(() => readVersion(fixture(value)), /Version header/);
	}
	assert.throws(() => readVersion('<?php\n/** No header */\n/**\n * Version: 1.3.0\n */'), /Version header/);
});

test('rejects short PHP openers that older WordPress skips', () => {
	const declaration = fixture('1.3.0');
	for (const line of ['<? Version: 1.3.0', '<? // Version: 1.3.0', '<? Version: bad\n * Version: 1.3.0']) {
		assert.throws(() => readVersion(declaration.replace(' * Version: 1.3.0', line)), /Version header/);
	}
});

test('requires the first comment to end within the WordPress 8 KiB header window', () => {
	const source = fixture('1.3.10').trimEnd();
	const padding = 'é'.repeat(4000) + ' '.repeat(8192 - 8000 - Buffer.byteLength(source));
	const boundary = source.replace('Example', padding + 'Example');
	assert.equal(Buffer.byteLength(boundary), 8192);
	assert.equal(readVersion(boundary), '1.3.10');
	assert.throws(() => readVersion(boundary.replace('Example', ' Example')), /Version header/);
});

test('the built home page and SoftwareApplication both use the plugin version', () => {
	const version = readVersion(readFileSync(new URL('../../post-formats-for-block-themes.php', import.meta.url), 'utf8'));
	const html = readFileSync(new URL('../dist/index.html', import.meta.url), 'utf8');
	const paragraphs = [...html.matchAll(/<p\b[^>]*>Plugin version ([^<]*)<\/p>/g)];
	assert.deepEqual(paragraphs.map((match) => match[1]), [version]);
	const scripts = [...html.matchAll(/<script type="application\/ld\+json">([\s\S]*?)<\/script>/g)];
	const apps = scripts.map((match) => JSON.parse(match[1])).filter((item) => item['@type'] === 'SoftwareApplication');
	assert.deepEqual(apps.map((item) => item.softwareVersion), [version]);
});
