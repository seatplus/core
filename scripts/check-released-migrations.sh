#!/usr/bin/env bash
# Fails if a migration of a release was edited, renamed or deleted, because existing databases would never see the change.
set -euo pipefail

cd "$(dirname "${BASH_SOURCE[0]}")/.."

# Raise this to N.0.0 when the major release N squashes the migrations.
first_release=5.2.0

shallow="$(git rev-parse --is-shallow-repository)"
if [ "$shallow" = true ]; then
  echo 'This clone is shallow and may lack release tags: run git fetch --unshallow --tags' >&2
  exit 1
fi

tags="$(git tag --merged HEAD)"
releases=''
for tag in $tags; do
  [[ "$tag" =~ ^v?([0-9]+\.[0-9]+\.[0-9]+)(-(alpha|beta|rc)\.[0-9]+)?$ ]] || continue
  if printf '%s\n' "$first_release" "${BASH_REMATCH[1]}" | sort --version-sort --check=quiet; then
    releases+=" $tag"
  fi
done

if [ -z "$releases" ]; then
  echo "No release since $first_release: migrations may still change."
  exit 0
fi

failed=0
for release in $releases; do
  changes="$(git diff --no-renames --name-status --diff-filter=a "$release" -- database/migrations ':(glob)modules/*/database/migrations/**')"
  if [ -n "$changes" ]; then
    printf 'Migrations of %s were changed. Restore them and add a new migration instead:\n%s\n' "$release" "$changes" >&2
    failed=1
  else
    printf 'ok   migrations of %s\n' "$release"
  fi
done

exit "$failed"
