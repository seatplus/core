#!/usr/bin/env bash
# Usage: TAGS=<one per line> publish-manifest.sh <image@digest>...
# Merges the images of all architectures under every tag and prints the digest as a step output.
set -euo pipefail

fail() {
  echo "publish-manifest: $*" >&2
  exit 1
}

manifests() { jq --sort-keys '.manifests' "$1"; }

work="$(mktemp -d)"
trap 'rm -rf "${work:?}"' EXIT

arguments=()
while read -r tag; do
  arguments+=(--tag "$tag")
  [[ "$tag" =~ ^(.+)-r[0-9]{8}(-builder)?$ ]] || continue

  # A release that failed its own checks was never published, and a rebuild must not make up for that.
  released="${BASH_REMATCH[1]}${BASH_REMATCH[2]:-}"
  docker buildx imagetools inspect "$released" >/dev/null || fail "$released is not published, so it cannot be rebuilt"

  # A retry may find its own tag, but another rebuild on the same day must not replace it.
  if docker buildx imagetools inspect --raw "$tag" >"$work/existing" 2>"$work/error"; then
    docker buildx imagetools create --dry-run "$@" >"$work/new"
    [ "$(manifests "$work/existing")" = "$(manifests "$work/new")" ] || fail "$tag exists already"
  else
    grep -qi 'not found' "$work/error" || fail "$(cat "$work/error")"
  fi
done <<<"$TAGS"

docker buildx imagetools create "${arguments[@]}" "$@" >&2
# On its own line, because "echo" would hide a failed lookup.
digest="$(docker buildx imagetools inspect "${TAGS%%$'\n'*}" --format '{{.Manifest.Digest}}')"
[ -n "$digest" ] || fail 'the registry returned no digest'
echo "digest=$digest"
