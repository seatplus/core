#!/usr/bin/env bash
# Usage: scripts/release-notes.sh <version>   prints the notes of a release from CHANGELOG.md
set -euo pipefail

cd "$(dirname "${BASH_SOURCE[0]}")/.."

awk -v version="$1" '
  # release-please links the version, except in the first entry of a changelog.
  /^###? \[?[0-9]/ {
    entry = $2
    gsub(/^\[|\].*$/, "", entry)
    # A stable release repeats its pre-releases, because release-please lists only the changes since the last one.
    print_it = entry == version || (version !~ /-/ && index(entry, version "-") == 1)
    if (entry == version) { found = 1; next }
  }
  /^## Before you install / { print_it = version == $5 || index(version, $5 "-") == 1 }
  print_it
  END { if (!found) { print "CHANGELOG.md has no entry for " version > "/dev/stderr"; exit 1 } }
' CHANGELOG.md
