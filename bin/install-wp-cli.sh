#!/usr/bin/env bash
# Install WP-CLI if it's missing. setup-php's wp-cli step can fail without
# failing the job, which leaves `wp` missing (2026-10-10).
#
# Usage: bin/install-wp-cli.sh [directory]
set -euo pipefail

version=3.0.1
sha512=1483f4d6e463633adf961044b8dee3d231e74a5b44351cc37705ae42d48314262bd8f026218347211fab8b515d270f678d9665b97359de90c050403c70b6b66d
directory=${1:-/usr/local/bin}

if command -v wp >/dev/null 2>&1; then
	exit 0
fi

phar=$(mktemp)
curl -fsSL -o "$phar" "https://github.com/wp-cli/wp-cli/releases/download/v$version/wp-cli-$version.phar"
echo "$sha512  $phar" | shasum -a 512 -c -

sudo=
[ -w "$directory" ] || sudo=sudo
$sudo install -m 0755 "$phar" "$directory/wp"
