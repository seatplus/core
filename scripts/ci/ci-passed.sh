#!/usr/bin/env bash
# Usage: scripts/ci/ci-passed.sh <commit>   fails unless the check "ci" passed on the commit
set -euo pipefail

conclusion="$(gh api "repos/$GITHUB_REPOSITORY/commits/$1/check-runs?check_name=ci&filter=latest" \
  --jq '[.check_runs[] | select(.app.slug == "github-actions")] | max_by(.started_at) | .conclusion // "missing"')"
if [ "$conclusion" != success ]; then
  echo "::error title=CI has not passed::The check ci of the release commit $1 is $conclusion. Run CI again on it, then repeat this job."
  exit 1
fi
echo "CI passed on $1."
