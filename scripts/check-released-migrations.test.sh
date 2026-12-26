#!/usr/bin/env bash
# Run: ./scripts/check-released-migrations.test.sh
set -euo pipefail

script="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)/check-released-migrations.sh"
work="$(mktemp -d)"
trap 'rm -rf "${work:?}"' EXIT
export GIT_CONFIG_GLOBAL=/dev/null GIT_CONFIG_SYSTEM=/dev/null
core=database/migrations/0001_create_core.php
module=modules/web/database/migrations/0002_create_web.php
failures=0

repo() { git -C "$work/repo" -c user.name=test -c user.email=test@localhost "$@"; }
commit() { repo add --all && repo commit --quiet --allow-empty --message="$1"; }

start() {
  rm -rf "${work:?}/repo"
  git init --quiet --initial-branch=main "$work/repo"
  mkdir -p "$work/repo/scripts" "$work/repo/database/migrations" "$work/repo/modules/web/database/migrations"
  cp "$script" "$work/repo/scripts/"
  printf 'core\n' >"$work/repo/$core"
  printf 'web\n' >"$work/repo/$module"
  commit base
}

check() {
  local label="$1" expected="$2" output actual=passes
  output="$("$work/repo/scripts/check-released-migrations.sh" 2>&1)" || actual=fails
  if [ "$actual" = "$expected" ] && [[ "$output" == *"${3:-}"* ]]; then
    printf 'ok   %s\n' "$label"
    return
  fi
  printf 'FAIL %s: expected %s, got %s\n%s\n' "$label" "$expected" "$actual" "$output"
  failures=$((failures + 1))
}

start
for tag in 5.0.3 v5.1.9 web-5.2.0 5.2.x nightly-5.2.0; do repo tag "$tag"; done
printf 'edited\n' >"$work/repo/$core"
repo rm --quiet "$module"
commit edit
check 'edits are free before the first 5.2 release' passes 'No release since 5.2.0'

for tag in 5.2.0-alpha.1 5.2.0-rc.1 v5.2.0 5.10.0 6.0.0; do
  start
  repo tag "$tag"
  check "unchanged since $tag" passes "$tag"
  printf 'new\n' >"$work/repo/database/migrations/0003_new.php"
  commit add
  check "a new migration after $tag" passes
  printf 'edited\n' >"$work/repo/$core"
  check "an uncommitted edit after $tag" fails "$core"
  commit edit
  check "an edit after $tag" fails "$core"
done

start
repo tag 5.2.0-rc.1
repo rm --quiet "$module"
commit delete
check 'a deletion' fails "$module"
repo tag 5.2.0
check 'a deletion that an even newer release already contains' fails "$module"

start
repo tag 5.2.0
repo mv "$core" database/migrations/0009_renamed.php
commit rename
check 'a rename' fails "$core"

start
repo tag 5.2.0
repo switch --quiet --create 5.2.x
printf 'hotfix\n' >"$work/repo/database/migrations/0004_hotfix.php"
commit hotfix
repo tag 5.2.1
repo switch --quiet main
check 'a hotfix release on another branch does not count yet' passes
repo merge --quiet --no-edit --no-ff 5.2.x
repo rm --quiet database/migrations/0004_hotfix.php
commit delete
check 'a hotfix release counts once it is merged' fails 0004_hotfix.php

start
commit second
git clone --quiet --depth=1 "file://$work/repo" "$work/shallow"
mv "$work/repo" "$work/full"
mv "$work/shallow" "$work/repo"
check 'a shallow clone cannot be checked' fails shallow

rm -rf "${work:?}/repo/.git"
check 'a failing git command is no pass' fails 'not a git repository'

exit "$((failures > 0))"
