#!/usr/bin/env bash
# Usage: scripts/ci/latest-release.sh   prints the highest published release from 5.2.0-rc.1 on, or nothing
set -euo pipefail

# Drafts are left out, because their image may not exist yet.
gh release list --repo "$GITHUB_REPOSITORY" --exclude-drafts --limit 200 --json tagName --jq '
  [.[].tagName | select(test("^[0-9]+\\.[0-9]+\\.[0-9]+(-rc\\.[0-9]+)?$"))
    | {tag: ., key: ([scan("[0-9]+") | tonumber] | .[0:3] + [.[3] // infinite])}
    | select(.key >= [5, 2, 0, 1])]
  | max_by(.key) | .tag // empty'
