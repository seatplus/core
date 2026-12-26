#!/usr/bin/env bash
# Orca runs this in every new worktree; it mirrors CI's "Browser (vs core)" job.
set -euo pipefail

log() { printf 'workspace-setup: %s\n' "$*" >&2; }

if [ "${ORCA_SETUP_FORCE:-}" != "1" ] && [ ! -f /etc/sandbox-persistent.sh ]; then
  log "not inside a Docker Sandbox VM, nothing installed: run composer install and npm install, and give .env its own DB_DATABASE, REDIS_PREFIX and HORIZON_PREFIX"
  exit 0
fi

# All egress goes through the sbx proxy. A terminal spawned by an Orca relay
# daemon that started without the proxy env has none, so load the wiring the
# sandbox recipe persisted to /etc/orca-sbx/proxy.env.
if [ -z "${HTTPS_PROXY:-}" ] && [ -r /etc/orca-sbx/proxy.env ]; then
  # shellcheck disable=SC1091 # written by the sandbox recipe
  . /etc/orca-sbx/proxy.env
fi

PHP_VERSION=8.5
PHP_PACKAGES="php${PHP_VERSION}-cli php${PHP_VERSION}-mbstring php${PHP_VERSION}-xml php${PHP_VERSION}-curl php${PHP_VERSION}-zip php${PHP_VERSION}-pgsql php${PHP_VERSION}-redis php${PHP_VERSION}-intl php${PHP_VERSION}-bcmath php${PHP_VERSION}-sqlite3"

apt_install() {
  sudo DEBIAN_FRONTEND=noninteractive apt-get -o DPkg::Lock::Timeout=300 install -y -qq "$@" >&2
}

ensure_php() {
  if command -v "php${PHP_VERSION}" >/dev/null 2>&1 && php -r 'exit(extension_loaded("redis") && extension_loaded("pdo_pgsql") ? 0 : 1);' 2>/dev/null; then
    return 0
  fi
  log "installing PHP ${PHP_VERSION} from packages.sury.org"
  if [ ! -f /etc/apt/sources.list.d/sury-php.list ]; then
    sudo apt-get -o DPkg::Lock::Timeout=300 update -qq >&2
    apt_install ca-certificates curl gnupg lsb-release unzip
    curl -fsSL https://packages.sury.org/php/apt.gpg | sudo gpg --dearmor --yes -o /usr/share/keyrings/sury-php.gpg
    printf 'deb [signed-by=/usr/share/keyrings/sury-php.gpg] https://packages.sury.org/php/ %s main\n' "$(lsb_release -sc)" \
      | sudo tee /etc/apt/sources.list.d/sury-php.list >/dev/null
  fi
  sudo apt-get -o DPkg::Lock::Timeout=300 update -qq >&2
  # shellcheck disable=SC2086 # word-splitting the package list is intended
  apt_install $PHP_PACKAGES
  sudo update-alternatives --set php "/usr/bin/php${PHP_VERSION}" >&2
}

ensure_composer() {
  if command -v composer >/dev/null 2>&1; then
    return 0
  fi
  log "installing Composer"
  tmp="$(mktemp -d)"
  curl -fsSL -o "$tmp/composer.phar" https://getcomposer.org/download/latest-stable/composer.phar
  expected="$(curl -fsSL https://getcomposer.org/download/latest-stable/composer.phar.sha256 | cut -d' ' -f1)"
  actual="$(sha256sum "$tmp/composer.phar" | cut -d' ' -f1)"
  if [ -z "$expected" ] || [ "$expected" != "$actual" ]; then
    rm -rf "$tmp"
    log "composer.phar checksum mismatch (expected '$expected', got '$actual')"
    exit 1
  fi
  sudo install -m 0755 "$tmp/composer.phar" /usr/local/bin/composer
  rm -rf "$tmp"
}

ensure_node() {
  if command -v node >/dev/null 2>&1 && command -v npm >/dev/null 2>&1; then
    return 0
  fi
  log "installing Node.js + npm (Debian packages)"
  apt_install nodejs npm
}

# "unless-stopped" brings the services back when the sandbox restarts.
ensure_container() {
  local name="$1"
  shift
  if docker container inspect "$name" >/dev/null 2>&1; then
    docker start "$name" >/dev/null
    return
  fi
  log "starting $name"
  docker run --detach --name "$name" --restart unless-stopped "$@" >/dev/null
}

wait_for() {
  local name="$1" attempt
  shift
  for attempt in {1..60}; do
    if docker exec "$name" "$@" >/dev/null 2>&1; then
      return
    fi
    sleep 1
  done
  log "$name is not ready after $attempt attempts"
  docker logs --tail 20 "$name" >&2
  return 1
}

# Needs sandbox egress to registry-1.docker.io, auth.docker.io and production.cloudfront.docker.com.
ensure_services() {
  ensure_container seatplus-postgres --publish 127.0.0.1:5432:5432 \
    --env POSTGRES_USER=seatplus --env POSTGRES_PASSWORD=secret postgres:17
  ensure_container seatplus-redis --publish 127.0.0.1:6379:6379 redis:7
  # Over TCP, because the image's init phase already answers on the socket.
  wait_for seatplus-postgres pg_isready --host 127.0.0.1 --username seatplus
  wait_for seatplus-redis redis-cli ping
}

ensure_databases() {
  local name
  for name in "$@"; do
    printf "SELECT 'CREATE DATABASE %s' WHERE NOT EXISTS (SELECT FROM pg_database WHERE datname = '%s')\\gexec\n" "$name" "$name"
  done | docker exec --interactive seatplus-postgres psql --quiet --set ON_ERROR_STOP=1 --username seatplus --dbname postgres >&2
}

cd "$(git rev-parse --show-toplevel)"
# shellcheck source=scripts/orca-vm/worktree-env.sh
. scripts/orca-vm/worktree-env.sh
slug="$(worktree_slug "$PWD")"
mapfile -t databases < <(worktree_databases "$slug")

# Everything sandbox-wide runs under one lock, so parallel setups cannot race.
exec 9>/tmp/seatplus-workspace-setup.lock
flock 9
ensure_php
ensure_composer
ensure_node
ensure_services
# The unprefixed databases are pinned by the phpunit.xml of core and the polyrepo packages.
ensure_databases "${databases[@]}" laravel laravel_auth laravel_eveapi laravel_web
exec 9>&-

# Installing through a symlink from an older worktree would rewrite the primary checkout.
for dir in vendor node_modules public/build; do
  if [ -L "$dir" ]; then
    rm "$dir"
  fi
done

log "composer install"
composer install --no-ansi --no-interaction --no-scripts --no-progress --prefer-dist >&2

if [ ! -f .env ]; then
  cp .env.example .env
fi
write_worktree_env .env "$slug"
if ! grep -q '^APP_KEY=.\+' .env; then
  php artisan key:generate --ansi >&2
fi

# The web package's frontend (package.json, vite/tailwind configs, resources/)
# is published into core, not committed.
log "publishing web package assets"
php artisan vendor:publish --tag=web-static --force >&2
php artisan vendor:publish --tag=web --force >&2
php artisan wayfinder:generate >&2

log "npm install"
npm install --no-audit --no-fund >&2

log "npm run build"
npm run build >&2

log "done"
