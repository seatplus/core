#!/usr/bin/env bash
# Usage: scripts/test.sh <types|coverage|rector|suite|lines> <web|auth|eveapi|core|all> [tool arguments]
set -euo pipefail

cd "$(dirname "${BASH_SOURCE[0]}")/.."
root="$PWD"

usage() { sed -n 's/^# Usage: /Usage: /p' "$root/scripts/test.sh" >&2; exit 64; }

[ $# -ge 2 ] || usage
check="$1" target="$2"
shift 2

base_database="${DB_DATABASE:-}"
if [ -z "$base_database" ] && [ -f .env ]; then
  base_database="$(sed -n 's/^DB_DATABASE=//p' .env | tr -d "\"'")"
fi
base_database="${base_database:-seatplus}"

test_database() {
  case "$base_database:$1" in
    *_test:*) echo "$base_database" ;;
    *:core) echo "${base_database}_test" ;;
    *) echo "${base_database}_$1_test" ;;
  esac
}

run() {
  local module="$1" directory="modules/$1" tests="modules/$1/tests"
  shift
  if [ "$module" = core ]; then
    directory=. tests=tests
  fi
  printf '\n== %s: %s\n' "$check" "$module"
  # Pest resolves --test-directory against the root, but some tests read paths relative to their module.
  cd "$root/$directory"
  case "$check" in
    types) "$root/vendor/bin/phpstan" --memory-limit=2G "$@" ;;
    coverage) "$root/vendor/bin/pest" --test-directory="$tests" --type-coverage --min=100 "$@" ;;
    rector)
      # Rector looks for vendor/composer/installed.json in the working directory.
      cd "$root"
      vendor/bin/rector process --config="$directory/rector.php" --dry-run "$@"
      ;;
    suite) DB_DATABASE="$(test_database "$module")" "$root/vendor/bin/pest" --test-directory="$tests" --no-coverage "$@" ;;
    # Needs pcov or Xdebug; web and core have no line coverage gate.
    lines) DB_DATABASE="$(test_database "$module")" "$root/vendor/bin/pest" --test-directory="$tests" --coverage --min=100 "$@" ;;
    *) usage ;;
  esac
}

case "$target" in
  web | auth | eveapi) run "$target" "$@" ;;
  core)
    [ "$check" = suite ] || usage
    run core "$@"
    ;;
  all)
    modules=(eveapi auth web)
    [ "$check" != suite ] || modules+=(core)
    [ "$check" != lines ] || modules=(eveapi auth)
    for module in "${modules[@]}"; do (run "$module" "$@"); done
    ;;
  *) usage ;;
esac
