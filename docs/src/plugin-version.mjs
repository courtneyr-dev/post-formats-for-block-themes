import plugin from '../../post-formats-for-block-themes.php?raw';

const header = plugin.split('*/', 1)[0];
const version = header.match(/^[ \t]*\*[ \t]+Version:[ \t]+(\d+(?:\.\d+)+(?:[-+][\w.-]+)?)[ \t]*\r?$/m)?.[1];
if (!version) throw new Error('Missing or invalid Version header in post-formats-for-block-themes.php');

export default version;
