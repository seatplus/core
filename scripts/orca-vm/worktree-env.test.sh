#!/usr/bin/env bash
# Run: ./scripts/orca-vm/worktree-env.test.sh
set -euo pipefail

# shellcheck source=scripts/orca-vm/worktree-env.sh
. "$(dirname "${BASH_SOURCE[0]}")/worktree-env.sh"

failures=0

check() {
  local label="$1" expected="$2" actual="$3"
  if [ "$expected" = "$actual" ]; then
    printf 'ok   %s\n' "$label"
    return
  fi
  printf 'FAIL %s\n  expected: %s\n  actual:   %s\n' "$label" "$expected" "$actual"
  failures=$((failures + 1))
}

check_distinct() {
  local first second
  first="$(worktree_slug "$2")"
  second="$(worktree_slug "$3")"
  check "$1" different "$([ "$first" != "$second" ] && echo different || echo "$first")"
}

long="$(printf 'x%.0s' {1..100})"

check 'slug is stable' "$(worktree_slug /w/feat-a)" "$(worktree_slug /w/feat-a)"
check 'slug keeps a readable name' feat_a_b "$(worktree_slug '/w/--Feat/../Feat-A..b-' | sed 's/_[0-9a-f]\{8\}$//')"
check_distinct 'punctuation does not collide' /w/a-b /w/a_b
check_distinct 'equal basenames do not collide' /one/feat /two/feat
check_distinct 'long names with one prefix do not collide' "/w/${long}1" "/w/${long}2"

for path in /w/a "/w/${long}" '/w/Ünï côde' /w/---; do
  invalid="$(worktree_databases "$(worktree_slug "$path")" | LC_ALL=C grep -vE '^[a-z][a-z0-9_]{0,62}$' || true)"
  check "database names are valid for ${path:0:20}" '' "$invalid"
done

check 'only the app database lacks the _test suffix' "seatplus_s" "$(worktree_databases s | grep -v '_test$')"

env_file="$(mktemp)"
trap 'rm -f "$env_file"' EXIT
printf 'APP_KEY=base64:keep/me=\nDB_CONNECTION=mysql\nDB_DATABASE=seatplus\nEVE_CLIENT_ID=null' >"$env_file"

write_worktree_env "$env_file" first
check 'APP_KEY is kept' 'APP_KEY=base64:keep/me=' "$(grep '^APP_KEY=' "$env_file")"
check 'last line without newline survives' 'EVE_CLIENT_ID=null' "$(grep '^EVE_CLIENT_ID=' "$env_file")"
check 'connection is replaced' 'DB_CONNECTION=pgsql' "$(grep '^DB_CONNECTION=' "$env_file")"
check 'database is replaced' 'DB_DATABASE=seatplus_first' "$(grep '^DB_DATABASE=' "$env_file")"
check 'missing key is appended' 'REDIS_PREFIX=seatplus_first:' "$(grep '^REDIS_PREFIX=' "$env_file")"

before="$(stat -c '%i %y' "$env_file"; cat "$env_file")"
write_worktree_env "$env_file" first
check 'second write does not touch the file' "$before" "$(stat -c '%i %y' "$env_file"; cat "$env_file")"

write_worktree_env "$env_file" second
check 'no key is duplicated' '' "$(cut -d= -f1 "$env_file" | sort | uniq -d)"
check 'copied values are repointed' '' "$(grep first "$env_file" || true)"

# cache:clear deletes "<prefix>*", so no prefix may be the start of another one.
prefixes="$(
  for path in /w/feat /w/feat-a /w/feat_a /other/feat; do
    : >"$env_file"
    write_worktree_env "$env_file" "$(worktree_slug "$path")"
    sed -n 's/^\(REDIS\|HORIZON\)_PREFIX=//p' "$env_file"
    worktree_databases "$(worktree_slug "$path")" | sed -n 's/_test$/_test:/p'
  done
)"
nested="$(while read -r a; do while read -r b; do
  if [ "$a" != "$b" ] && [[ "$b" == "$a"* ]]; then echo "$a $b"; fi
done <<<"$prefixes"; done <<<"$prefixes")"
check 'no Redis prefix contains another one' '' "$nested"
check 'Redis prefixes are unique' '' "$(sort <<<"$prefixes" | uniq -d)"
check 'every worktree has six Redis prefixes' 24 "$(wc -l <<<"$prefixes")"

exit "$((failures > 0))"
