#!/usr/bin/env bash
# Usage: scripts/release-assets.sh <version> <directory>   copies the files that operators download
set -euo pipefail

cd "$(dirname "${BASH_SOURCE[0]}")/.."
version="$1" directory="$2"

mkdir -p "$directory"
cp deploy/compose.yaml deploy/Caddyfile deploy/seatplus.sh "$directory/"

# GitHub renames an asset that starts with a dot.
example="$directory/env.example"
cp deploy/.env.example "$example"

# The floating tag 5 never points at a pre-release. A stable release keeps it, so that updates arrive.
if [[ "$version" == *-* ]]; then
  sed -i "s|^SEATPLUS_IMAGE=.*|SEATPLUS_IMAGE=ghcr.io/seatplus/seatplus:$version|" "$example"
fi
image="$(sed -n 's/^SEATPLUS_IMAGE=//p' "$example")"
case "$version $image" in
  *-*" ghcr.io/seatplus/seatplus:$version" | *[0-9]" ghcr.io/seatplus/seatplus:${version%%.*}") echo "SEATPLUS_IMAGE is $image" ;;
  *) echo "SEATPLUS_IMAGE is $image, which does not fit $version" >&2; exit 1 ;;
esac
