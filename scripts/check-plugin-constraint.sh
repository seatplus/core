#!/usr/bin/env bash
# Proves that a plugin requiring seatplus/web ^5.2 resolves against this repo.
set -euo pipefail

cd "$(dirname "${BASH_SOURCE[0]}")/.."
work="$(mktemp -d)"
trap 'rm -rf "$work"' EXIT

mkdir "$work/plugin" "$work/app"
printf '{"name": "seatplus/fixture-plugin", "version": "1.0.0", "require": {"seatplus/web": "^5.2"}}' >"$work/plugin/composer.json"
cp composer.json composer.lock "$work/app"
composer --working-dir="$work/app" config repositories.fixture path "$work/plugin"

# Without COMPOSER_ROOT_VERSION Composer derives the version from the branch name.
git -C "$work/app" init --quiet --initial-branch=main
git -C "$work/app" add .
git -C "$work/app" -c user.name=fixture -c user.email=fixture@localhost commit --quiet --message=fixture

failures=0

check() {
  local expected="$1" version="$2" actual=resolves
  if [ -n "$version" ]; then export COMPOSER_ROOT_VERSION="$version"; else unset COMPOSER_ROOT_VERSION; fi
  composer --working-dir="$work/app" require seatplus/fixture-plugin:1.0.0 --dry-run --no-scripts --no-interaction --no-progress >"$work/log" 2>&1 || actual=fails
  if [ "$actual" = "$expected" ]; then
    printf 'ok   %s: %s\n' "${version:-untagged main}" "$actual"
    return
  fi
  printf 'FAIL %s: expected %s, got %s\n' "${version:-untagged main}" "$expected" "$actual"
  cat "$work/log"
  failures=$((failures + 1))
}

check resolves "${1:-5.2.0}"
check resolves ''
check fails 5.1.9

exit "$((failures > 0))"
