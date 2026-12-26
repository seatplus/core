#!/usr/bin/env bash
# Usage: scripts/split.sh <web|auth|eveapi> <mirror url>            pushes modules/<module> of HEAD to the branch main
#        scripts/split.sh <web|auth|eveapi> <mirror url> <version>  pushes it as a tag
#        scripts/split.sh <web|auth|eveapi> tip                     prints the last commit before the import
set -euo pipefail

cd "$(dirname "${BASH_SOURCE[0]}")/.."

die() { printf 'split: %s\n' "$*" >&2; exit 1; }
usage() { sed -n 's/^# \{1,8\}//p' scripts/split.sh | head -n 3 >&2; exit 64; }

[ $# -ge 2 ] || usage
module="$1" mirror="$2" version="${3:-}"

# The merges that brought the modules here.
web_import=3b6bdee80cb55a7e1d74c4167d99d97644ba1236
auth_import=39cbaa22530296739aedd18b4dbbcd6ea062a1f2
eveapi_import=5ee23b7896008f7d5b1f9a248b69b366c371fe8b

# tip: the commit of the original repository that was imported.
case "$module" in
  web) import="$web_import" tip=43288138daf60f35144dfe47ac65c6282f298b0d ;;
  auth) import="$auth_import" tip=3eb24264dacfb92d2cd5f197901ba07962d7df9a ;;
  eveapi) import="$eveapi_import" tip=652785f6e734e287fddd1814f4ef8c33444ec704 ;;
  *) usage ;;
esac
# Set this to the new tip of 5.x after its later commits were ported to modules/<module>.
ported_until="$tip"

if [ "$mirror" = tip ]; then
  echo "$tip"
  exit
fi

[ "$(git rev-parse --is-shallow-repository)" = false ] || die 'the clone is shallow: run git fetch --unshallow'
work="$(mktemp -d)"
trap 'rm -rf "${work:?}"' EXIT

# A clone of its own, because the graft would change how every command here shows the history.
git clone --quiet --shared --no-checkout --no-tags . "$work/core"
head="$(git rev-parse HEAD)"
cd "$work/core"
git checkout --quiet --detach "$head"
git remote add mirror "$mirror"

refs="$(git ls-remote mirror)"
remote_ref() { awk -v ref="$1" '$2 == ref { print $1 }' <<<"$refs"; }
contains() { git --no-replace-objects merge-base --is-ancestor "$2" "$1"; }

# By commit id, so that it works without 5.x: from the first push on, main contains this commit.
git fetch --quiet --no-tags mirror "$tip" || die "$mirror no longer has commit $tip"

main="$(remote_ref refs/heads/main)"
if [ -n "$main" ]; then
  git fetch --quiet --no-tags mirror "$main"
  contains "$main" "$tip" || die "the branch main of $mirror does not continue 5.x. Rename it, it is not a split."
fi

legacy="$(remote_ref refs/heads/5.x)"
if [ -n "$legacy" ]; then
  git fetch --quiet --no-tags mirror "$legacy" "$ported_until"
  contains "$ported_until" "$legacy" || {
    git --no-replace-objects log --oneline "$ported_until..$legacy" >&2
    die "5.x of $mirror has the commits above, which main would lack. Port them, then set ported_until in scripts/split.sh."
  }
fi

# The import rewrote every commit. This puts the original ones back, so that main continues them instead of repeating them.
git replace --graft "$import" "$import^1" "$tip"
# The history of the other modules only costs time.
for other in "$web_import" "$auth_import" "$eveapi_import"; do
  [ "$other" = "$import" ] || git replace --graft "$other" "$other^1"
done
split="$(git subtree split --quiet --prefix="modules/$module" --onto="$tip")"

[ "$(git rev-parse "$split^{tree}")" = "$(git rev-parse "$head:modules/$module")" ] || die "the split differs from modules/$module"
contains "$split" "$tip" || die 'the split does not continue the original history'

if [ -n "$version" ]; then
  tag="$(remote_ref "refs/tags/$version")"
  case "$tag" in
    '') git push --quiet mirror "$split:refs/tags/$version" ;;
    "$split") ;;
    *) die "$mirror already has a tag $version for another commit" ;;
  esac
  echo "$module: tag $version is $split"
elif [ -n "$main" ] && contains "$main" "$split"; then
  echo "$module: main already contains $split"
else
  git push --quiet mirror "$split:refs/heads/main"
  echo "$module: main is $split"
fi
