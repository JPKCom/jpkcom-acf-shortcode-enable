#!/usr/bin/env bash
# The version is written in six or seven places. The updater compares the
# manifest, which is built from README.md, with the plugin header: if they
# differ, sites are offered the same update over and over, or none at all.
#
#   .github/check-versions.sh                      all places agree (CI)
#   .github/check-versions.sh <expected-version>   ... with the tag, and the
#                                                  changelog is final (release)
#
# Identical in every JPKCom plugin: the main file is the one with the plugin
# header, the constant is the one *_VERSION it defines, and phpdoc.xml is
# checked where it exists. During development the changelog may start with
# "### x.y.z (unreleased)" sections; a release may not. The word counts in every
# spelling and at every heading level: "[Unreleased]", "- UNRELEASED", "not yet
# released".
set -euo pipefail
cd "$(dirname "$0")/.."

fail() { echo "::error::$1"; exit 1; }

shopt -s nullglob
mains=()
for file in *.php; do
  if grep -qE '^[[:space:]*]*Plugin Name:' "$file"; then mains+=("$file"); fi
done
[ "${#mains[@]}" = 1 ] || fail "Expected one PHP file with a plugin header, found ${#mains[@]}: ${mains[*]:-none}"
main=${mains[0]}

# Prints the first group of every matching line; one line is the normal case.
all() { sed -nE "s/$1/\\1/p" "$2"; }

constant_line="^.*define\\( *'[A-Z0-9_]+_VERSION' *, *'([^']*)'.*\$"
header=$(all '^[[:space:]*]*Version:[[:space:]]*([^[:space:]]*).*$' "$main")

release=0
version=$header
if [ $# -gt 0 ]; then
  release=1
  version=$1
fi
[[ $version =~ ^[0-9]+(\.[0-9]+)+$ ]] || fail "Not a version number: '$version'"

bad=0
expect() {
  if [ "$2" != "$version" ]; then
    echo "::error::$1 says '${2//$'\n'/, }', expected '$version'"
    bad=1
  fi
}
expect "$main, Version"        "$header"
expect "$main, Stable tag"     "$(all '^[[:space:]*]*Stable tag:[[:space:]]*([^[:space:]]*).*$' "$main")"
expect "$main, constant"       "$(all "$constant_line" "$main")"
# Only the lines above the first "## " heading are metadata, as in release-manifest.py.
expect "README.md, Version"    "$(all '^\*\*Version:\*\*[[:space:]]*([^[:space:]]*).*$' <(sed '/^## /,$d' README.md))"
expect "README.md, Stable tag" "$(all '^\*\*Stable tag:\*\*[[:space:]]*([^[:space:]]*).*$' <(sed '/^## /,$d' README.md))"
if [ -f phpdoc.xml ]; then
  expect "phpdoc.xml, version" "$(all '^.*<version number="([^"]*)".*$' phpdoc.xml)"
fi

open='un-?[[:space:]]*released|not([[:space:]]+yet)?[[:space:]]+released'
changelog=$(sed -n '/^## Changelog/,$p' README.md)
# "1.2.3" or "1.2.3 (unreleased)", newest first.
headings=$(sed -nE 's/^### +([0-9][0-9.]*.*[^[:space:]])[[:space:]]*$/\1/p' <<<"$changelog")
if [ "$release" = 0 ]; then
  headings=$(grep -viE "$open" <<<"$headings" || true)
elif left=$(grep -iE "^#{1,6}[[:space:]].*($open)" <<<"$changelog"); then
  echo "::error::README.md, changelog still has an unreleased section: ${left//$'\n'/, }"
  bad=1
fi
newest=${headings%%$'\n'*}
expect "README.md, changelog" "${newest%% *}"

[ "$bad" = 0 ] && echo "OK - version $version everywhere."
exit "$bad"
