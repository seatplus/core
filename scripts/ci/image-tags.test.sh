#!/usr/bin/env bash
# Run: ./scripts/ci/image-tags.test.sh
set -euo pipefail

cd "$(dirname "${BASH_SOURCE[0]}")"
export REVISION=0123456789abcdef0123456789abcdef01234567 DATE=20261228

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

supported() { tr ' ' '\n' <<<"$1" | ./image-tags.sh supported; }

check 'no release at all' '[]' "$(supported '')"
check 'releases before 5.2.0 do not count' '[]' "$(supported '0.4.0 4.0.0 5.0.3 5.1.1')"
check 'pre-releases and foreign tags do not count' '[]' "$(supported '5.2.0-rc.1 v5.2.0 web-5.2.0 5.2 5.2.0.1')"
check 'latest patch of every minor' '["5.2.10","5.3.0","6.0.1"]' "$(supported '5.0.3 5.2.0 5.2.9 5.2.10 5.3.0 5.4.0-rc.1 6.0.0 6.0.1')"

rules() { tr ' ' '\n' <<<"$1" | VERSION="$2" REBUILD="$3" ./image-tags.sh rules | sed 's/^type=//' | paste -sd' '; }
value() { printf 'semver,pattern=%s,value=%s' "$1" "$2"; }

own="$(value '{{version}}' 5.2.1)"
minor="$(value '{{major}}.{{minor}}' 5.2.1)"
major="$(value '{{major}}' 5.2.1)"

check 'main' 'raw,value=nightly raw,value=sha-0123456' "$(rules '5.2.0' '' false)"
check 'newest release' "$own $minor $major raw,value=latest" "$(rules '5.0.3 5.2.0 5.2.1' 5.2.1 false)"
check 'release whose tag is not visible yet' "$own $minor $major raw,value=latest" "$(rules '5.0.3 5.2.0' 5.2.1 false)"
check 'pre-releases do not hold back a release' "$own $minor $major raw,value=latest" "$(rules '5.2.1 5.3.0-rc.1' 5.2.1 false)"
check 'an older major keeps its major tag' "$own $minor $major" "$(rules '5.2.1 6.0.0' 5.2.1 false)"
check 'an older minor keeps its minor tag' "$own $minor" "$(rules '5.2.1 5.3.0' 5.2.1 false)"
check 'an older patch moves nothing' "$own" "$(rules '5.2.1 5.2.10' 5.2.1 false)"
check 'pre-release' "$(value '{{version}}' 5.3.0-rc.1)" "$(rules '5.2.1' 5.3.0-rc.1 false)"
check 'rebuild' "$own $minor raw,value=5.2.1-r20261228" "$(rules '5.2.1 5.3.0' 5.2.1 true)"

refuses() {
  local label="$1" version="$2" rebuild="$3"
  if VERSION="$version" REBUILD="$rebuild" ./image-tags.sh rules </dev/null >/dev/null 2>&1; then check "$label" refused accepted; else check "$label" refused refused; fi
}

refuses 'a version before 5.2.0' 5.1.1 false
refuses 'a version with a prefix' v5.2.0 false
refuses 'a version with a second line' $'5.2.0\ntype=raw,value=latest' false
refuses 'a rebuild of a pre-release' 5.2.0-rc.1 true
refuses 'a rebuild of main' '' true

exit "$((failures > 0))"
