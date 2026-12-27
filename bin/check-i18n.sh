#!/usr/bin/env bash
# Fail when text can't be translated well: a placeholder with no "translators:"
# note, two different notes for one string, or unnumbered placeholders.
# `wp i18n audit` exits 0 even when it finds a problem, so read its output.
# Built scripts are left out: an old note there would hide one missing in src.
# Without --domain, the audit takes the text domain from the plugin header, so a
# wrong header would hide every string.
# The audit skips strings in another text domain. So this also fails when the
# header, a PHP or JavaScript string, or a block.json file has the wrong one.
#
# Usage: bin/check-i18n.sh   (needs WP-CLI 3; see bin/install-wp-cli.sh)
set -euo pipefail

cd "$(dirname "$0")/.."

domain=post-formats-for-block-themes
exclude=node_modules,vendor,build,blocks/chatlog/build,tests,docs,stories,storybook-static
temp=$(mktemp -d)
trap 'rm -r "$temp"' EXIT

problems=$(wp i18n audit . --slug="$domain" --domain="$domain" --exclude="$exclude" --format=github-actions)

if ! grep -qE "^ \* Text Domain:[[:space:]]*${domain}[[:space:]]*$" "$domain.php"; then
	problems+="${problems:+$'\n'}::error file=$domain.php::The 'Text Domain' header isn't '$domain'."
fi

# Compare the places that use our text domain with every place. 'default' names a
# string of WordPress's own on purpose.
places() {
	wp i18n make-pot . "$temp/$1.pot" --slug="$domain" --exclude="$exclude" "$2" >"$temp/log" || { cat "$temp/log" >&2; exit 1; }
	sed -n 's/^#: //p' "$temp/$1.pot" | tr ' ' '\n' | sort >"$temp/$1"
}
places ours --domain="$domain"
places core --domain=default
places all --ignore-domain

if ! [ -s "$temp/ours" ]; then
	echo "::error::Found no strings in '$domain', so nothing was checked."
	exit 1
fi

while IFS=: read -r file line; do
	problems+="${problems:+$'\n'}::error file=$file,line=${line:-1}::The text domain here is missing or isn't '$domain'."
done < <(sort "$temp/ours" "$temp/core" | comm -13 - "$temp/all")

if [ -n "$problems" ]; then
	echo "$problems"
	exit 1
fi

echo "Every translatable string is ready to translate."
