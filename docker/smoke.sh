#!/usr/bin/env bash
# Usage: docker/smoke.sh          builds the image and tests it
#        docker/smoke.sh <image>  tests an existing image
set -euo pipefail

cd "$(dirname "${BASH_SOURCE[0]}")/.."

name="seatplus-smoke-$$"
version="${SEATPLUS_VERSION:-5.2.0-rc.1}"
image="${1:-seatplus:smoke}"
size_limit_mb=250
stop_grace_seconds=30
work="$(mktemp -d)"

cleanup() {
  docker ps --all --quiet --filter "label=$name" | xargs --no-run-if-empty docker rm --force --volumes >/dev/null
  docker volume rm --force "$name" >/dev/null
  docker network rm "$name" >/dev/null 2>&1 || true
  rm -rf "${work:?}"
}
trap cleanup EXIT

pass() { printf '  ok    %s\n' "$*"; }
fail() {
  printf '  FAIL  %s\n' "$*" >&2
  for role in web horizon scheduler; do
    printf -- '--- %s\n' "$role" >&2
    docker logs --tail 30 "$name-$role" >&2 2>&1 || true
  done
  exit 1
}

wait_until() {
  local description="$1" seconds="$2"
  shift 2
  for ((i = 0; i < seconds; i++)); do
    if "$@" >/dev/null 2>&1; then
      pass "$description"
      return
    fi
    sleep 1
  done
  fail "$description (waited ${seconds}s)"
}

section() { printf '\n%s\n' "$*"; }

if [ $# -eq 0 ]; then
  section 'Build'
  docker build --file docker/Dockerfile --tag "$image" \
    --build-arg "SEATPLUS_VERSION=$version" \
    --build-arg "SEATPLUS_REVISION=$(git rev-parse HEAD)" .
fi

section 'Image'

# Measured in the background, because compressing takes as long as most other checks together.
docker save "$image" | gzip -1 | wc -c >"$work/size" &
size_job=$!

docker run --rm --interactive --label "$name" "$image" sh -eu <<'CHECKS' || fail 'image contents'
ok() { printf '  ok    %s\n' "$*"; }
bad() { printf '  FAIL  %s\n' "$*"; exit 1; }

[ "$(id -u)" != 0 ] || bad 'runs as root'
ok "runs as uid $(id -u)"

for tool in node npm composer; do
  ! command -v "$tool" >/dev/null || bad "$tool is installed"
done
ok 'no node, npm or composer'

found="$(find . -not -path './vendor/*' \( -name '.env*' -o -name '.git*' -o -name node_modules -o -name tests -o -name docs -o -name '*.md' -o -name '*phpunit*' \))"
[ -z "$found" ] || bad "unwanted files: $found"
[ -z "$(ls -A /composer)" ] || bad 'Composer cache'
ok 'no .env, .git, tests, docs or Composer cache'

for package in pestphp/pest phpunit/phpunit laravel/boost rector/rector fakerphp/faker; do
  [ ! -e "vendor/$package" ] || bad "dev dependency $package"
done
ok 'no dev dependencies'

[ ! -w .. ] || bad 'the code directory can be replaced'
found="$(find . -path ./storage -prune -o -writable -not -type l -print)"
[ -z "$found" ] || bad "writable code: $found"
ok 'code is read-only for the runtime user'

for extension in pcntl pdo_pgsql redis 'Zend OPcache'; do
  php -m | grep -qx "$extension" || bad "PHP extension $extension is missing"
done
ok 'PHP extensions'

[ -s public/build/manifest.json ] || bad 'frontend build is missing'
grep -q '^## ' public/build/licenses.txt || bad 'licenses of the libraries are missing'
[ -n "$(ls bootstrap/views)" ] || bad 'compiled views are missing'
[ ! -e bootstrap/cache/config.php ] || bad 'config was cached at build time'
ok 'frontend and views are built, config is not cached'

php -r '
  require "vendor/autoload.php";
  exit(Composer\InstalledVersions::getRootPackage()["pretty_version"] === trim(file_get_contents("VERSION")) ? 0 : 1);
' || bad 'Composer reports another version than VERSION'
ok "version $(cat VERSION)"
CHECKS

label() { docker image inspect --format "{{index .Config.Labels \"org.opencontainers.image.$1\"}}" "$image"; }
[ "$(label version)" = "$(docker run --rm --label "$name" "$image" cat VERSION)" ] || fail 'version label'
[ "$(label source)" = https://github.com/seatplus/core ] || fail 'source label'
[ -n "$(label revision)" ] || fail 'revision label'
[ "$(label licenses)" = MIT ] || fail 'licence label'
pass 'OCI labels'

docker history --no-trunc --format '{{.CreatedBy}}' "$image" >"$work/history"
docker image inspect --format '{{json .Config.Env}}' "$image" >>"$work/history"
if grep -Eq 'base64:[A-Za-z0-9+/]{20}|APP_KEY=[^"]' "$work/history"; then fail 'a key is in the image history'; fi
pass 'no key in the history or environment'

docker run --rm --label "$name" "$image" tar -c -C deploy . | tar -x -C "$work"
for file in compose.yaml seatplus.sh known.sha256; do cmp "deploy/$file" "$work/$file" || fail "$file in the image"; done
pass 'the image brings compose.yaml and seatplus.sh'

section 'Refuses to start'

refuses() {
  local description="$1" message="$2" output
  shift 2
  if output="$(timeout 60 docker run --rm --label "$name" "$@" 2>&1)"; then fail "$description: started"; fi
  grep -q "$message" <<<"$output" || fail "$description: $output"
  pass "$description"
}

app_key="$(docker run --rm --label "$name" "$image" php artisan key:generate --show)"
refuses 'without APP_KEY' 'APP_KEY is missing' "$image"
refuses 'with a malformed APP_KEY' 'APP_KEY is missing or malformed' --env APP_KEY=changeme "$image"
refuses 'with a wrong TRUSTED_PROXIES' 'TRUSTED_PROXIES contains' --env "APP_KEY=$app_key" --env TRUSTED_PROXIES=caddy "$image"
refuses 'with an unwritable storage' 'must be writable' --env "APP_KEY=$app_key" --read-only --tmpfs /tmp "$image"

section 'Stack on a read-only root, without capabilities'

docker network create "$name" >/dev/null
docker volume create "$name" >/dev/null

docker run --detach --name "$name-postgres" --label "$name" --network "$name" \
  --env POSTGRES_USER=seatplus --env POSTGRES_PASSWORD=smoke postgres:17 >/dev/null
docker run --detach --name "$name-redis" --label "$name" --network "$name" \
  redis:7 redis-server --requirepass smoke >/dev/null

run_role() {
  local role="$1"
  shift
  docker run --name "$name-$role" --label "$name" --network "$name" \
    --read-only --cap-drop ALL --security-opt no-new-privileges \
    --tmpfs /run:exec,uid=33,gid=33,mode=755 --tmpfs /tmp \
    --volume "$name:/var/www/html/storage" \
    --env "APP_KEY=$app_key" --env APP_URL=http://localhost \
    --env "DB_HOST=$name-postgres" --env DB_DATABASE=seatplus --env DB_USERNAME=seatplus --env DB_PASSWORD=smoke \
    --env "REDIS_HOST=$name-redis" --env REDIS_PASSWORD=smoke \
    "$@" "$image" "$role"
}

# Over TCP, because the init phase of the image already answers on the socket.
wait_until 'PostgreSQL is ready' 60 docker exec "$name-postgres" pg_isready --host 127.0.0.1 --username seatplus
wait_until 'Redis is ready' 30 docker exec "$name-redis" redis-cli -a smoke ping

installed="$(docker run --rm --label "$name" "$image" cat VERSION)"
migrate() { run_role migrate --rm >"$work/migrate" 2>&1; }
migrate_says() { grep -qF "$1" "$work/migrate" || { cat "$work/migrate" >&2; fail "migrate does not say: $1"; }; }

migrate || { cat "$work/migrate" >&2; fail 'migrate'; }
migrate_says "Seatplus is now on $installed."
pass "migrate installs $installed"

migrate || { cat "$work/migrate" >&2; fail 'second migrate'; }
migrate_says "Seatplus is already on $installed."
pass 'a second migrate does nothing'

# The queued import of the static data would make this test depend on CCP.
docker exec "$name-redis" redis-cli -a smoke flushall >/dev/null 2>&1

run_role web --detach --publish 127.0.0.1::8080 >/dev/null
run_role horizon --detach >/dev/null
run_role scheduler --detach >/dev/null

healthy() { [ "$(docker inspect --format '{{.State.Health.Status}}' "$name-$1")" = healthy ]; }
for role in web horizon scheduler; do
  wait_until "$role is healthy" 90 healthy "$role"
done

section 'Web'

url="http://$(docker port "$name-web" 8080/tcp | head -n 1)"
curl --fail --silent --show-error --output "$work/login" "$url/login" || fail 'login page'
pass 'login page returns 200'

status() { curl --silent --output "$work/status" --write-out '%{http_code}' "$url$1"; }
record_version() {
  docker exec "$name-postgres" psql --quiet --username seatplus --set ON_ERROR_STOP=1 \
    --command "update seatplus_installation set current_version = '$1'" seatplus
}
[ "$(status /up)" = 200 ] || fail '/up is not ready after the upgrade'
[ "$(status /up/live)" = 204 ] || fail '/up/live'
pass '/up is ready and /up/live is alive'

record_version 999.0.0
if migrate; then fail 'a downgrade is not refused'; fi
case "$installed" in
  dev*) migrate_says 'cannot be compared' ;;
  *) migrate_says 'cannot be downgraded' ;;
esac
[ "$(status /up)" = 500 ] || fail '/up is ready although the database has another version'
if grep -qF -e 999.0.0 -e "$installed" "$work/status"; then fail '/up shows a version'; fi
[ "$(status /up/live)" = 204 ] || fail '/up/live fails with /up'
record_version "$installed"
[ "$(status /up)" = 200 ] || fail '/up does not recover'
pass 'refuses a downgrade, and only /up reports the wrong version'

mapfile -t assets < <(grep -oE '/build/assets/[A-Za-z0-9_.-]+\.(js|css)' "$work/login" | sort -u)
[ "${#assets[@]}" -ge 2 ] || fail 'login page references no assets'
for asset in "${assets[@]}"; do
  type="$(curl --fail --silent --show-error --output /dev/null --write-out '%{content_type}' "$url$asset")" || fail "$asset"
  [[ "$type" =~ (javascript|css) ]] || fail "$asset has type $type"
done
pass "${#assets[@]} assets return 200"

curl --silent --header 'X-Forwarded-Proto: https' --header 'X-Forwarded-Host: evil.example' "$url/login" >"$work/spoofed"
if grep -q 'evil\.example' "$work/spoofed"; then fail 'forwarded headers of an unknown proxy are trusted'; fi
pass 'ignores forwarded headers of an unknown proxy'

# curl exits with 7 only if the connection is refused; an open port ends in a timeout.
code=0
docker run --rm --label "$name" --network "$name" --entrypoint curl "$image" \
  --silent --max-time 3 "telnet://$name-web:9000" </dev/null || code=$?
[ "$code" = 7 ] || fail "PHP-FPM is reachable from the network (curl exit code $code)"
pass 'PHP-FPM is not reachable from the network'

section 'Queue, scheduler and stop'

docker exec --interactive "$name-web" sh -c 'cat >/tmp/smoke.php' <<'PHP'
<?php
require '/var/www/html/vendor/autoload.php';
$app = require '/var/www/html/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

if ($argv[1] === 'dispatch') {
    dispatch(function () {
        Illuminate\Support\Facades\Cache::put('smoke', 'started');
        // A signal would cut sleep() short, and then a killed job could look finished.
        for ($end = microtime(true) + 5; microtime(true) < $end;) {
            usleep(100000);
        }
        Illuminate\Support\Facades\Cache::put('smoke', 'finished');
    });
    exit(0);
}

exit(in_array(Illuminate\Support\Facades\Cache::get('smoke'), array_slice($argv, 1), true) ? 0 : 1);
PHP

docker exec "$name-web" php /tmp/smoke.php dispatch
wait_until 'Horizon starts a queued job' 30 docker exec "$name-web" php /tmp/smoke.php started finished

stops_cleanly() {
  local role="$1" started="$SECONDS" code
  docker stop --timeout "$stop_grace_seconds" "$name-$role" >/dev/null
  code="$(docker inspect --format '{{.State.ExitCode}}' "$name-$role")"
  [ "$code" = 0 ] || fail "$role stops with exit code $code"
  [ "$((SECONDS - started))" -lt "$stop_grace_seconds" ] || fail "$role needs the whole grace period"
  pass "$role stops cleanly in $((SECONDS - started))s"
}

stops_cleanly horizon
docker exec "$name-web" php /tmp/smoke.php finished || fail 'Horizon killed the running job'
pass 'Horizon finished the running job before it stopped'

ticked() { docker logs "$name-scheduler" 2>&1 | grep -Eq 'No scheduled commands are ready|Running \['; }
wait_until 'scheduler ticks' 70 ticked
stops_cleanly scheduler
stops_cleanly web

for role in web horizon scheduler; do
  docker logs "$name-$role" >"$work/$role.log" 2>&1
  if grep -Ei 'read-only file system|permission denied|\[(emerg|alert|crit)\]|production\.(ERROR|CRITICAL)' "$work/$role.log"; then
    fail "errors in the log of $role"
  fi
done
pass 'no errors in the logs'

section 'Size'

wait "$size_job"
compressed_mb="$(($(cat "$work/size") / 1000000))"
[ "$compressed_mb" -le "$size_limit_mb" ] || fail "$compressed_mb MB compressed, the limit is $size_limit_mb MB"
pass "$compressed_mb MB compressed, the limit is $size_limit_mb MB"

printf '\nAll checks passed.\n'
