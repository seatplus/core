#!/usr/bin/env bash
# Usage: scripts/check-release-version.sh          checks that the next release has the major version of the branch alias
#        scripts/check-release-version.sh <tag>    also checks that the tag names this release
set -euo pipefail

cd "$(dirname "${BASH_SOURCE[0]}")/.."
die() { printf '%s\n' "$*" >&2; exit 1; }

version="$(jq --raw-output '."."' .release-please-manifest.json)"
alias="$(jq --raw-output '.extra."branch-alias"."dev-main"' composer.json)"

[[ "$version" =~ ^[0-9]+\.[0-9]+\.[0-9]+(-rc\.[0-9]+)?$ ]] || die "$version is not a version that Seatplus can upgrade to or from."
[ "${version%%.*}" = "${alias%%.*}" ] ||
  die "Version $version starts a new major version, but main is $alias. See \"Wrong version\" in docs/releasing.md."

if [ $# -gt 0 ]; then
  [ "$1" = "$version" ] || die "The tag is $1, but .release-please-manifest.json says $version."
fi
echo "ok   $version belongs to $alias"
