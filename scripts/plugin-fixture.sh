#!/usr/bin/env bash
# Usage: scripts/plugin-fixture.sh [pest arguments]
# Installs the example plugin into a throwaway copy of the app, builds it for production and runs tests/Plugin.
set -euo pipefail

cd "$(dirname "${BASH_SOURCE[0]}")/.."
work="$(mktemp -d)"
trap 'rm -rf "${work:?}"' EXIT
trap 'exit 130' INT
trap 'exit 143' TERM

for directory in vendor node_modules; do
  [ -d "$directory" ] || { echo "$directory is missing: run composer install and npm ci first" >&2; exit 1; }
done

git ls-files --cached --others --exclude-standard -z \
  | while IFS= read -r -d '' file; do [ ! -e "$file" ] || printf '%s\0' "$file"; done \
  | xargs -0 cp --parents --no-dereference --target-directory="$work"
[ ! -f .env ] || cp .env "$work/"

# Copies, because Composer, Vite and Pest write into both directories and a link would lead back here.
cp --recursive --reflink=auto vendor node_modules "$work/"

cd "$work"

# Composer derives the root version from the branch name, which no plugin constraint would match.
export COMPOSER_ROOT_VERSION=5.2.x-dev
composer config repositories.fixture \
  '{"type": "path", "url": "tests/Fixtures/example-plugin", "options": {"symlink": false, "versions": {"acme/example-plugin": "1.0.0"}}}'
composer require acme/example-plugin:1.0.0 --no-interaction --no-progress --no-audit
npm run build
scripts/test.sh suite core tests/Plugin "$@"
