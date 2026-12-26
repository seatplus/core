#!/usr/bin/env bash
# Tests check-release-version.sh in a throwaway copy.
set -euo pipefail

cd "$(dirname "${BASH_SOURCE[0]}")/.."
work="$(mktemp -d)"
trap 'rm -rf "${work:?}"' EXIT
mkdir "$work/scripts"
cp scripts/check-release-version.sh "$work/scripts/"
failures=0

check() {
  local expected="$1" version="$2" alias="$3" actual=passes
  shift 3
  echo "{\".\": \"$version\"}" >"$work/.release-please-manifest.json"
  echo "{\"extra\": {\"branch-alias\": {\"dev-main\": \"$alias\"}}}" >"$work/composer.json"
  "$work/scripts/check-release-version.sh" "$@" >/dev/null 2>&1 || actual=fails
  if [ "$actual" = "$expected" ]; then echo "ok   $version on $alias ${*:+as tag $* }$actual"; return; fi
  echo "FAIL $version on $alias ${*:+as tag $* }$actual"
  failures=$((failures + 1))
}

check passes 5.2.0-rc.1 5.2.x-dev
check passes 5.3.0 5.2.x-dev
check fails 6.0.0-rc.1 5.2.x-dev
check passes 6.0.0-rc.1 6.0.x-dev
check fails 5.2.0-beta 5.2.x-dev
check passes 5.2.0-rc.1 5.2.x-dev 5.2.0-rc.1
check fails 5.2.0-rc.1 5.2.x-dev 5.2.0-rc.2
check fails 5.2.0 5.2.x-dev v5.2.0

exit "$((failures > 0))"
