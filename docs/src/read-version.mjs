import { Buffer } from 'node:buffer';

const versionPattern = /^\d+(?:\.\d+)+(?:-[0-9A-Za-z-]+(?:\.[0-9A-Za-z-]+)*)?(?:\+[0-9A-Za-z-]+(?:\.[0-9A-Za-z-]+)*)?$/;

export function readVersion(source) {
	const end = source.indexOf('*/');
	const header = source.slice(0, end + 2);
	const invalid = new Error('Missing or invalid Version header in post-formats-for-block-themes.php');
	if (end < 0 || !/^[ \t\r\n]*<\?php[ \t\r\n]*\/\*/.test(header) || Buffer.byteLength(header) > 8192) {
		throw invalid;
	}

	const declarations = header.split(/\r\n?|\n/).filter((line) => /^(?:[ \t]*<\?(?:php)?)?[ \t/*#@]*version:/i.test(line));
	if (declarations.length !== 1 || /^[ \t]*<\?(?!php)/i.test(declarations[0])) throw invalid;
	const version = declarations[0].slice(declarations[0].indexOf(':') + 1).replace(/^[ \t]+|[ \t]+$/g, '');
	if (!versionPattern.test(version)) throw invalid;
	return version;
}
