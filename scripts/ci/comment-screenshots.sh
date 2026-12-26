#!/usr/bin/env bash
# Usage: GH_TOKEN=… PR=… HEAD_SHA=… STATUS=… scripts/ci/comment-screenshots.sh <directory>
set -euo pipefail

directory="$1"
marker='<!-- browser-screenshots -->'
branch="screenshots-pr-$PR"
images="https://raw.githubusercontent.com/$GITHUB_REPOSITORY/$branch"

mapfile -t views < <(find "$directory" -type f -name '*.png' -printf '%f\n' 2>/dev/null | sed -E 's/(-desktop|-iphone)?\.png$//' | sort -u)
if [ ${#views[@]} -eq 0 ]; then
  echo 'No screenshots to publish.'
  exit 0
fi

# Comments can only embed hosted images, so a single-commit orphan branch hosts them.
publish() {
  local work
  work="$(mktemp -d)"
  find "$directory" -type f -name '*.png' -exec cp -t "$work" {} +
  git -C "$work" init --quiet --initial-branch="$branch"
  git -C "$work" add .
  git -C "$work" -c user.name=seatplus-ci -c user.email=ci@seatplus.local commit --quiet --message="browser screenshots for PR #$PR ($HEAD_SHA)"
  gh auth setup-git
  git -C "$work" push --quiet --force "https://github.com/$GITHUB_REPOSITORY.git" "$branch"
}

image() {
  if [ -z "$(find "$directory" -type f -name "$1" -print -quit)" ]; then
    printf -- '—'
    return
  fi
  # The commit in the query string defeats GitHub's image cache.
  printf '<img src="%s/%s?%s" width="%s">' "$images" "$1" "$HEAD_SHA" "$2"
}

render() {
  local view
  printf '%s\n## 📸 Browser test screenshots\n\n' "$marker"
  printf '[Run](https://github.com/%s/actions/runs/%s) · commit %s · status **%s**\n\n' "$GITHUB_REPOSITORY" "$GITHUB_RUN_ID" "${HEAD_SHA:0:7}" "$STATUS"
  printf '| View | Desktop | iPhone | Other |\n| --- | --- | --- | --- |\n'
  for view in "${views[@]}"; do
    printf '| %s | %s | %s | %s |\n' "$view" "$(image "$view-desktop.png" 420)" "$(image "$view-iphone.png" 220)" "$(image "$view.png" 420)"
  done
}

upsert() {
  local comments="repos/$GITHUB_REPOSITORY/issues/$PR/comments" id
  id="$(gh api --paginate "$comments" --jq ".[] | select(.user.login == \"github-actions[bot]\" and (.body | startswith(\"$marker\"))) | .id" | head -n1)"
  if [ -n "$id" ]; then
    gh api --method PATCH "repos/$GITHUB_REPOSITORY/issues/comments/$id" --field body=@- --silent
    return
  fi
  gh api --method POST "$comments" --field body=@- --silent
}

publish
render | upsert
