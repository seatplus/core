#!/usr/bin/env bash
# Usage: scripts/plugin-fixture.sh [pest arguments]   (not next to another core suite, they share a database)
set -euo pipefail

cd "$(dirname "${BASH_SOURCE[0]}")/.."
work="$(mktemp -d)"
trap 'rm -rf "${work:?}"' EXIT
trap 'exit 130' INT
trap 'exit 143' TERM
app="$work/app"
mkdir "$app"

for directory in vendor node_modules; do
  [ -d "$directory" ] || { echo "$directory is missing: run composer install and npm ci first" >&2; exit 1; }
done

git ls-files --cached --others --exclude-standard -z \
  | while IFS= read -r -d '' file; do [ ! -e "$file" ] || printf '%s\0' "$file"; done \
  | xargs -0 cp --parents --no-dereference --target-directory="$app"
[ ! -f .env ] || cp .env "$app/"

# Copies, because Composer, Vite and Pest write into both directories and a link would lead back here.
cp --recursive -H --reflink=auto vendor node_modules "$app/"

cd "$app"

# Outside the app, because Tailwind scans the whole project and would find the classes there anyway.
mv tests/Fixtures/example-plugin "$work/"
rm -r docs

mkdir -p "$work/library/resources/js/Pages"
echo '{"name": "acme/library", "type": "library"}' >"$work/library/composer.json"
echo '<template><p>Not a plugin</p></template>' >"$work/library/resources/js/Pages/Index.vue"

# Composer derives the root version from the branch name, which no plugin constraint would match.
export COMPOSER_ROOT_VERSION=5.2.x-dev
composer config repositories.fixture \
  '{"type": "path", "url": "../*", "options": {"symlink": false, "versions": {"acme/example-plugin": "1.0.0", "acme/library": "1.0.0"}}}'
composer require acme/example-plugin:1.0.0 acme/library:1.0.0 --no-interaction --no-progress --no-audit
npm run build
scripts/test.sh suite core tests/Plugin "$@"
