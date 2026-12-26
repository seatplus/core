#!/usr/bin/env bash
# Usage: image-tags.sh supported                           the latest patch of every minor from 5.2.0 on, as JSON
#        VERSION= REBUILD= REVISION= DATE= image-tags.sh rules   the tag rules for docker/metadata-action
# Both read the git tags of the repository from stdin.
set -euo pipefail

first_version=5.2.0
number='(0|[1-9][0-9]*)'
stable="^$number\.$number\.$number$"
prerelease="^$number\.$number\.$number-(alpha|beta|rc)\.$number$"

fail() {
  echo "image-tags: $*" >&2
  exit 1
}

at_least() { [ "$(printf '%s\n' "$@" | sort -V | tail -n 1)" = "$1" ]; }

releases() {
  { grep -E "$stable" || true; } | sort -Vu | while read -r tag; do
    if at_least "$tag" "$first_version"; then echo "$tag"; fi
  done
}

supported() {
  releases | awk -F. '{ latest[$1 "." $2] = $0 } END { for (minor in latest) print latest[minor] }' | sort -V \
    | jq --raw-input --null-input --compact-output '[inputs]'
}

semver() { printf 'type=semver,pattern=%s,value=%s\n' "$1" "$VERSION"; }

rules() {
  if [ -z "$VERSION" ]; then
    [ "$REBUILD" = false ] || fail 'only a release can be rebuilt'
    printf 'type=raw,value=%s\n' nightly "sha-${REVISION:0:7}"
    return
  fi

  if [[ "$VERSION" =~ $prerelease ]]; then
    [ "$REBUILD" = false ] || fail 'a pre-release cannot be rebuilt'
    at_least "${VERSION%%-*}" "$first_version" || fail "$VERSION is older than $first_version"
    semver '{{version}}'
    return
  fi

  [[ "$VERSION" =~ $stable ]] || fail 'the version is neither X.Y.Z nor X.Y.Z-rc.N'
  at_least "$VERSION" "$first_version" || fail "$VERSION is older than $first_version"

  local known
  known="$({ cat; echo "$VERSION"; } | releases)"
  newest() { awk -v prefix="$1" 'index($0, prefix) == 1' <<<"$known" | tail -n 1; }

  # An older line gets patches too, and those must not move the tags of a newer one.
  semver '{{version}}'
  if [ "$(newest "${VERSION%.*}.")" = "$VERSION" ]; then semver '{{major}}.{{minor}}'; fi
  if [ "$(newest "${VERSION%%.*}.")" = "$VERSION" ]; then semver '{{major}}'; fi
  if [ "$(newest '')" = "$VERSION" ]; then echo 'type=raw,value=latest'; fi
  if [ "$REBUILD" = true ]; then echo "type=raw,value=$VERSION-r$DATE"; fi
}

case "${1:-}" in
  supported | rules) "$1" ;;
  *) fail 'expected "supported" or "rules"' ;;
esac
