#!/usr/bin/env bash
# Fail when text can't be translated well: a placeholder with no "translators:"
# note, two different notes for one string, or unnumbered placeholders.
# `wp i18n audit` exits 0 even when it finds a problem, so read its output.
# Built scripts are left out: an old note there would hide one missing in src.
# Without --domain, the audit takes the text domain from the plugin header, so a
# wrong header would hide every string.
#
# Usage: bin/check-i18n.sh   (needs WP-CLI 3; see bin/install-wp-cli.sh)
set -euo pipefail

cd "$(dirname "$0")/.."

problems=$(wp i18n audit . --slug=post-formats-for-block-themes --domain=post-formats-for-block-themes --exclude=node_modules,vendor,build,blocks/chatlog/build,tests,docs,stories,storybook-static --format=github-actions)

if [ -n "$problems" ]; then
	echo "$problems"
	exit 1
fi

echo "Every translatable string is ready to translate."
