#!/usr/bin/env bash
# orca.yaml `scripts.setup`: makes a fresh workspace checkout bootable.
#
# Orca runs this for EVERY workspace, local worktrees included. Local worktrees
# already get vendor/, node_modules/ and public/build symlink-shared from the
# primary checkout (orca.yaml `worktree.sharedDirectories`), and running
# composer/npm there would rewrite the primary's shared vendor/. So outside a
# Docker Sandbox (sbx) VM this is a deliberate no-op.
#
# Inside a Docker Sandbox VM it mirrors CI's "Browser (vs core)" job:
#   1. toolchain, idempotent: PHP 8.5 (packages.sury.org; Debian 13 only ships
#      8.4) with the extensions CI uses, Composer (checksum-verified), Node+npm
#   2. composer install, .env + APP_KEY, publish the web package's frontend,
#      wayfinder:generate, npm install
# The sandbox recipe (a host-local Orca plugin, not in this repo) must allow
# egress to packages.sury.org, getcomposer.org, repo.packagist.org,
# api.github.com, codeload.github.com, objects.githubusercontent.com and
# registry.npmjs.org.
set -euo pipefail

log() { printf 'workspace-setup: %s\n' "$*" >&2; }

if [ "${ORCA_SETUP_FORCE:-}" != "1" ] && [ ! -f /etc/sandbox-persistent.sh ]; then
  log "not inside a Docker Sandbox VM; nothing to do (local worktrees share deps via orca.yaml)"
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

ensure_php
ensure_composer
ensure_node

cd "$(git rev-parse --show-toplevel)"

log "composer install"
composer install --no-ansi --no-interaction --no-scripts --no-progress --prefer-dist >&2

if [ ! -f .env ]; then
  cp .env.example .env
fi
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

log "done"
