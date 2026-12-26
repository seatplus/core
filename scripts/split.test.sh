#!/usr/bin/env bash
# Usage: scripts/split.test.sh   splits into local copies of the mirrors, then installs and tests each package alone
# Needs the databases <DB_DATABASE>_<module>_test and Redis, like scripts/test.sh.
# shellcheck disable=SC2317,SC2329 # in_parallel calls the functions by name.
set -euo pipefail

cd "$(dirname "${BASH_SOURCE[0]}")/.."
root="$PWD"
work="$(mktemp -d)"
trap 'rm -rf "${work:?}"' EXIT

modules=(web auth eveapi)
# The packages require each other in the version of the branch alias.
alias="$(jq --raw-output '.extra."branch-alias"."dev-main"' composer.json)"
version="${alias%.x-dev}.0-rc.1"

database="${DB_DATABASE:-$(sed -n 's/^DB_DATABASE=//p' .env 2>/dev/null | tr -d "\"'")}"
database="${database:-seatplus}"
[[ "$database" != *_test ]] || { echo 'The packages run at the same time: set DB_DATABASE without _test.' >&2; exit 1; }

pass() { printf '  ok    %s\n' "$*"; }
fail() { printf '  FAIL  %s\n' "$*"; exit 1; }

in_parallel() {
  local module failed=0 pids=()
  for module in "${modules[@]}"; do
    ("$1" "$module") >"$work/$module.log" 2>&1 &
    pids+=("$!")
  done
  for index in "${!modules[@]}"; do
    wait "${pids[$index]}" || failed=1
    printf '\n%s: %s\n' "$1" "${modules[$index]}"
    cat "$work/${modules[$index]}.log"
  done
  [ "$failed" = 0 ] || exit 1
}

split() {
  local module="$1" mirror="$work/$1.git" tip foreign before first
  tip="$(scripts/split.sh "$module" tip)"
  on_mirror() { git -C "$mirror" "$@"; }
  commit() { on_mirror -c user.name=test -c user.email=test@localhost commit-tree "$tip^{tree}" -m "$1" "${@:2}"; }
  push() { scripts/split.sh "$module" "$mirror" "$@" >"$work/$module.out" 2>&1; }
  refuses() {
    if push "${@:3}"; then fail "$1: was pushed"; fi
    grep -qF "$2" "$work/$module.out" || { cat "$work/$module.out"; fail "$1"; }
    pass "$1"
  }

  git init --quiet --bare --initial-branch=5.x "$mirror"
  on_mirror fetch --quiet --no-tags "https://github.com/seatplus/$module.git" "$tip:refs/heads/5.x" refs/tags/5.1.1:refs/tags/5.1.1
  before="$(on_mirror show-ref)"

  foreign="$(commit foreign)"
  on_mirror update-ref refs/heads/main "$foreign"
  refuses 'a main that does not continue 5.x is refused' 'does not continue 5.x'
  on_mirror update-ref -d refs/heads/main

  on_mirror update-ref refs/heads/5.x "$(commit 'late fix' -p "$tip")"
  refuses 'a later commit on 5.x is reported' 'late fix'
  on_mirror update-ref refs/heads/5.x "$tip"
  [ "$(on_mirror show-ref)" = "$before" ] || fail 'a refused split changed the mirror'

  push || { cat "$work/$module.out"; fail 'first push'; }
  [ "$(on_mirror rev-parse 'main^{tree}')" = "$(git rev-parse "HEAD:modules/$module")" ] || fail 'main differs from the module'
  pass "main has the tree of modules/$module"
  on_mirror merge-base --is-ancestor "$tip" main || fail 'main does not continue 5.x'
  pass "main adds $(on_mirror rev-list --count "$tip..main") commits to the $(on_mirror rev-list --count "$tip") of 5.x"
  [ "$(on_mirror show-ref | grep -v ' refs/heads/main$')" = "$before" ] || fail 'another branch or tag changed'
  pass '5.x and the old tag are unchanged'

  # Without 5.x, because the owner may delete it later.
  on_mirror update-ref -d refs/heads/5.x
  on_mirror update-ref "refs/tags/$version-same" main
  on_mirror update-ref "refs/tags/$version-other" "$foreign"
  first="$(on_mirror rev-parse main)"
  on_mirror update-ref refs/heads/main "$(commit 'later release' -p main)"
  repeat_branch() { scripts/split.sh "$module" "$mirror" | grep -qF 'main already contains'; }
  repeat_tag() { scripts/split.sh "$module" "$mirror" "$version-same" >/dev/null; }
  conflict() {
    if scripts/split.sh "$module" "$mirror" "$version-other" >"$work/$module.conflict" 2>&1; then return 1; fi
    grep -qF 'already has a tag' "$work/$module.conflict"
  }
  repeat_branch & local branch_job=$!
  repeat_tag & local tag_job=$!
  conflict & local conflict_job=$!
  push "$version" || { cat "$work/$module.out"; fail 'tag'; }
  [ "$(on_mirror rev-parse "$version")" = "$first" ] || fail 'the tag is another commit than main was'
  pass "tag $version is the same commit, also without 5.x"
  wait "$branch_job" || fail 'an older split changes or fails on a newer main'
  wait "$tag_job" || fail 'a repeated tag fails'
  wait "$conflict_job" || fail 'a tag of another commit is not refused'
  pass 'a repeated push changes nothing, and a tag of another commit is refused'
}

install_and_test() {
  local module="$1" other
  git clone --quiet --branch "$version" "$work/$module.git" "$work/$module" 2>/dev/null
  cd "$work/$module"
  for other in "${modules[@]}"; do
    [ "$other" = "$module" ] || composer config "repositories.$other" vcs "$work/$other.git"
  done
  composer update --quiet --no-interaction --no-progress --no-audit || { composer update --no-interaction --no-progress --no-audit; fail 'install'; }
  pass "installed with $(composer show --format=json | jq --raw-output '[.installed[] | select(.name | startswith("seatplus/")) | "\(.name) \(.version)"] | join(", ")')"
  DB_DATABASE="${database}_${module}_test" vendor/bin/pest --no-coverage --compact >output 2>&1 || { cat output; fail 'tests'; }
  pass "$(grep -a 'Tests:' output | sed 's/\x1b\[[0-9;]*m//g; s/^ *//')"
}

cd "$root"
in_parallel split
in_parallel install_and_test
printf '\nAll checks passed.\n'
