#!/usr/bin/env bash
# Usage: base-images.sh <Dockerfile>
# Prints <pinned image>=<current image of the same tag> for every base image.
set -euo pipefail

grep -oE '^FROM [^ ]+@sha256:[0-9a-f]{64}' "$1" | cut -d' ' -f2 | sort -u | while read -r pinned; do
  tag="${pinned%@*}"
  digest="$(docker buildx imagetools inspect "$tag" --format '{{.Manifest.Digest}}')"
  [[ "$digest" =~ ^sha256:[0-9a-f]{64}$ ]] || { echo "base-images: no digest for $tag" >&2; exit 1; }
  echo "$pinned=$tag@$digest"
done
