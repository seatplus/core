#!/usr/bin/env bash
# Tests release-notes.sh in a throwaway copy.
set -euo pipefail

cd "$(dirname "${BASH_SOURCE[0]}")/.."
work="$(mktemp -d)"
trap 'rm -rf "${work:?}"' EXIT
mkdir "$work/scripts"
cp scripts/release-notes.sh "$work/scripts/"
cat >"$work/CHANGELOG.md" <<'MD'
# Changelog

## Before you install 5.2

operator notes

## [5.2.10](https://example.com) (2027-03-01)

ten

## [5.2.1](https://example.com) (2027-02-01)

one

## [5.2.0](https://example.com) (2027-01-03)

stable

## [5.2.0-rc.2](https://example.com) (2027-01-02)

second

### Bug Fixes

fix

## 5.2.0-rc.1 (2027-01-01)

first

## 5.1 and earlier

old
MD
failures=0

check() {
  local version="$1" expected="$2" actual
  actual="$("$work/scripts/release-notes.sh" "$version" 2>/dev/null | grep -xE 'operator notes|ten|one|stable|second|fix|first|old' | paste -sd ' ')" || actual=fails
  if [ "$actual" = "$expected" ]; then echo "ok   $version: $actual"; return; fi
  echo "FAIL $version: expected '$expected', got '$actual'"
  failures=$((failures + 1))
}

check 5.2.0-rc.1 'operator notes first'
check 5.2.0-rc.2 'operator notes second fix'
check 5.2.0 'operator notes stable second fix first'
check 5.2.1 'operator notes one'
check 5.2.2 fails

exit "$((failures > 0))"
