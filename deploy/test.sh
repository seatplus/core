#!/usr/bin/env bash
# Usage: deploy/test.sh          builds the image and tests the stack with it
#        deploy/test.sh <image>  tests an existing image, whose version must be a release
#        deploy/test.sh <image> <released image>  also upgrades from the released image
# shellcheck disable=SC2317,SC2329 # wait_until calls some functions by name.
set -euo pipefail
# Gives every scenario its own process group, so that an interrupt can stop it completely.
set -m

cd "$(dirname "${BASH_SOURCE[0]}")/.."
repo="$PWD"

scenarios=(install interrupted failed_upgrade upgrade single_container restore proxy)
released="${2:-}"
[ -z "$released" ] || scenarios+=(released_upgrade)
prefix="seatplus-deploy-test-$$"
work="$(mktemp -d)"
images=()
pids=()

cleanup() {
  local pid scenario filter
  trap '' INT TERM
  for pid in ${pids[@]+"${pids[@]}"}; do kill -TERM -- "-$pid" 2>/dev/null || true; done
  wait
  for scenario in "${scenarios[@]}"; do
    filter="label=com.docker.compose.project=$prefix-$scenario"
    docker ps --all --quiet --filter "$filter" | xargs --no-run-if-empty docker rm --force --volumes >/dev/null
    docker volume ls --quiet --filter "$filter" | xargs --no-run-if-empty docker volume rm --force >/dev/null
    docker network ls --quiet --filter "$filter" | xargs --no-run-if-empty docker network rm >/dev/null
  done
  docker rm --force --volumes "$prefix-registry" >/dev/null 2>&1 || true
  if [ "${#images[@]}" -gt 0 ]; then docker rmi --force "${images[@]}" >/dev/null 2>&1 || true; fi
  rm -rf "${work:?}"
}
trap cleanup EXIT

pass() { printf '  ok    %s\n' "$*"; }
note() { printf '  note  %s\n' "$*"; }
fail() {
  printf '  FAIL  %s\n' "$*"
  tail -n 60 output 2>/dev/null || true
  docker compose ps --all || true
  docker compose logs --tail 30 migrate web || true
  exit 1
}

run() { "$@" >output 2>&1 </dev/null; }
must() { run "$@" || fail "$*"; }
says() { grep -qF -- "$1" output || fail "the output does not say: $1"; }

image="${1:-$prefix:build}"
if [ $# -eq 0 ]; then
  images+=("$image")
  docker build --quiet --file docker/Dockerfile --tag "$image" --build-arg "SEATPLUS_VERSION=${SEATPLUS_VERSION:-5.2.0-rc.1}" .
fi

old="$(docker run --rm "$image" cat VERSION)"
[[ "$old" =~ ^([0-9]+)\.([0-9]+)\.[0-9]+(-(alpha|beta|rc)\.[0-9]+)?$ ]] || {
  echo "$image has the version $old, which is not a release." >&2
  exit 1
}
new="${BASH_REMATCH[1]}.$((BASH_REMATCH[2] + 1)).0"

docker run --detach --name "$prefix-registry" --publish 127.0.0.1::5000 registry:3 >/dev/null
repository="$(docker port "$prefix-registry" 5000/tcp)/seatplus"
images+=("$repository:$old" "$repository:$new" "$repository:needs-setting")

docker tag "$image" "$repository:$old"
docker build --quiet --tag "$repository:$new" - >/dev/null <<DOCKERFILE
FROM $image
USER root
RUN echo $new >VERSION
COPY <<'PHP' database/migrations/2099_01_01_000000_deploy_test.php
<?php
use Illuminate\Support\Facades\Schema;

return new class extends Illuminate\Database\Migrations\Migration
{
    public function up(): void
    {
        if (Schema::hasTable('deploy_test_breaks')) {
            throw new RuntimeException('deploy test: this migration fails');
        }
        Schema::create('deploy_test', fn (\$table) => \$table->id());
    }
};
PHP
RUN chmod 644 database/migrations/2099_01_01_000000_deploy_test.php \
  && echo '# deploy test' | tee -a deploy/compose.yaml >>deploy/seatplus.sh
USER www-data
LABEL org.opencontainers.image.version=$new
DOCKERFILE
docker build --quiet --tag "$repository:needs-setting" - >/dev/null <<DOCKERFILE
FROM $repository:$new
USER root
RUN sed -i 's/^  APP_NAME: .*/  APP_NAME: \${DEPLOY_TEST:?is missing in .env}/' deploy/compose.yaml
USER www-data
DOCKERFILE

docker push --quiet "$repository:$old" >/dev/null
docker push --quiet "$repository:$new" >/dev/null
docker push --quiet "$repository:needs-setting" >/dev/null

# "floating" is a tag that moves to a newer image, as 5 does in the real registry.
publish() {
  docker tag "$repository:$1" "$floating"
  must docker push "$floating"
}

configure() {
  must ./seatplus.sh install
  set_env APP_URL http://localhost
  set_env EVE_CLIENT_ID deploy-test
  set_env EVE_CLIENT_SECRET deploy-test-secret
  set_env HTTP_PORT 0
  set_env SEATPLUS_IMAGE "$1"
}

start() {
  configure "$1"
  must ./seatplus.sh install
  app web store-token
}

set_env() {
  grep -v "^$1=" .env >.env.next || true
  printf '%s=%s\n' "$1" "$2" >>.env.next
  chmod 600 .env.next
  mv .env.next .env
}
get_env() { sed -n "s/^$1=//p" .env; }
url() { echo "http://$(docker compose port web 8080)"; }
status() { curl --silent --output /dev/null --write-out '%{http_code}' "$(url)$1" || true; }
container() { docker compose ps --all --quiet "$1"; }
health() { docker inspect --format '{{.State.Health.Status}}' "$(container "$1")"; }
sql() { docker compose exec -T postgres psql --username seatplus --no-align --tuples-only --quiet --set ON_ERROR_STOP=1 --command "$1" seatplus </dev/null; }
installed() { sql 'select current_version from seatplus_installation'; }
serves() {
  [ "$(health web)" = healthy ] || fail "web is $(health web), not healthy"
  [ "$(status /login)" = 200 ] || fail 'the login page does not return 200'
  [ "$(docker compose exec -T web cat VERSION </dev/null)" = "$1" ] || fail "web does not run $1"
  [ "$(installed)" = "$1" ] || fail "the database is not on $1"
}
app() {
  local role="$1"
  shift
  docker compose exec -T "$role" sh -c 'cat >/tmp/deploy-test.php' <<'PHP'
<?php
require '/var/www/html/vendor/autoload.php';
$app = require '/var/www/html/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\Cache;
use Seatplus\Eveapi\Models\RefreshToken;

exit(match ($argv[1]) {
    'dispatch' => dispatch(function () {
        Cache::put('deploy-test', 'done');
    }) ? 0 : 1,
    'dispatch-long' => dispatch(function () {
        for ($end = microtime(true) + 12; microtime(true) < $end;) {
            usleep(100000);
        }
    }) ? 0 : 1,
    'job-done' => Cache::get('deploy-test') === 'done' ? 0 : 1,
    'store-token' => RefreshToken::withoutEvents(fn () => RefreshToken::query()->forceCreate([
        'character_id' => 95725047, 'refresh_token' => 'deploy-test-token', 'scopes' => [],
    ])) ? 0 : 1,
    'store-esi-response' => Cache::store('file')->forever('esi-response', 'newer than the backup') ? 0 : 1,
    'has-esi-response' => Cache::store('file')->has('esi-response') ? 0 : 1,
    'read-token' => RefreshToken::query()->find(95725047)?->refresh_token === 'deploy-test-token' ? 0 : 1,
});
PHP
  docker compose exec -T "$role" php /tmp/deploy-test.php "$@" </dev/null
}
has_old_files() { cmp --silent compose.yaml "$repo/deploy/compose.yaml" && cmp --silent seatplus.sh "$repo/deploy/seatplus.sh"; }
has_new_files() { [ "$(tail -qn 1 compose.yaml seatplus.sh | grep -cx '# deploy test')" = 2 ]; }
restore_from() { ./seatplus.sh restore "$1" <<<restore >output 2>&1; }
wait_until() {
  local description="$1" seconds="$2" i
  shift 2
  for ((i = 0; i < seconds; i++)); do
    if "$@" >/dev/null 2>&1; then return; fi
    sleep 1
  done
  fail "$description (waited ${seconds}s)"
}

scenario_install() {
  local name service port
  configure "$repository:$old"
  [ "$(stat -c %a .env)" = 600 ] || fail '.env is readable for others'
  [[ "$(get_env APP_KEY)" =~ ^base64:[A-Za-z0-9+/]{43}=$ ]] || fail 'install creates no valid APP_KEY'
  [ "$(get_env COMPOSE_PROJECT_NAME)" = "$COMPOSE_PROJECT_NAME" ] || fail 'install does not keep the project name'
  cp .env complete.env

  for name in APP_URL APP_KEY DB_PASSWORD REDIS_PASSWORD EVE_CLIENT_ID EVE_CLIENT_SECRET; do
    set_env "$name" ''
    if run docker compose up --detach; then fail "starts without $name"; fi
    says "required variable $name is missing"
    if run ./seatplus.sh install; then fail "install starts without $name"; fi
    says "$name is missing"
    cp complete.env .env
  done
  [ -z "$(docker ps --all --quiet --filter "label=com.docker.compose.project=$COMPOSE_PROJECT_NAME")" ] || fail 'containers were created'
  pass 'Compose and install refuse to start and name the missing variable'

  port="$(docker port "$prefix-registry" 5000/tcp | sed 's/.*://')"
  set_env HTTP_PORT "$port"
  if run ./seatplus.sh install; then fail 'install succeeds without its port'; fi
  says 'Run ./seatplus.sh doctor'
  if run ./seatplus.sh doctor; then fail 'doctor finds nothing'; fi
  says "Port $port is already in use. Set HTTP_PORT"
  cp complete.env .env
  pass 'doctor names the port that another container uses, and HTTP_PORT'

  must ./seatplus.sh install
  says 'Open http://localhost'
  says "Your own proxy has to forward to it on $(docker compose port web 8080)."
  cmp --silent .env complete.env || fail 'install changes an existing .env'
  for service in web horizon scheduler postgres redis; do
    [ "$(health "$service")" = healthy ] || fail "$service is not healthy"
  done
  serves "$old"
  pass 'all services are healthy and the login page returns 200'

  [ "$(docker compose ps --format '{{.Publishers}}' postgres redis | grep -c '127.0.0.1\|0.0.0.0')" = 0 ] || fail 'a data service is published'
  [[ "$(docker compose port web 8080)" == 127.0.0.1:* ]] || fail 'web does not listen on localhost only'
  run docker compose exec -T -e REDISCLI_AUTH= redis redis-cli ping || true
  says NOAUTH
  [ "$(docker compose exec -T redis redis-cli config get maxmemory-policy </dev/null | tail -n 1)" = noeviction ] || fail 'Redis evicts keys'
  pass 'only web is published, on localhost, and Redis needs its password'

  must docker compose exec -T scheduler php artisan schedule:list
  says horizon:snapshot
  must docker compose exec -T horizon php artisan horizon:status
  says running
  app web dispatch
  wait_until 'the queued job does not run' 30 app web job-done
  pass 'schedule:list and horizon:status work, and a queued job runs'

  restarts() { [ "$(docker inspect --format '{{.RestartCount}}' "$(container horizon)")" -gt 0 ]; }
  must docker compose exec -T horizon php artisan horizon:terminate
  wait_until 'Horizon does not restart after horizon:terminate' 30 restarts
  pass 'Horizon restarts after it has ended with exit code 0'

  wait_until 'Horizon is not healthy again' 60 sh -c "docker compose ps horizon | grep -q '(healthy)'"
  run ./seatplus.sh doctor || true
  says 'There is no backup'
  must ./seatplus.sh backup
  must ./seatplus.sh doctor
  says 'No problems found'
  pass 'doctor finds a missing backup, and nothing once there is one'

  keeps_only_recent_backups
}

keeps_only_recent_backups() {
  local old_backup recent_backup
  old_backup="backups/$(date -u -d '91 days ago' +%Y%m%dT%H%M%SZ)-5.2.0"
  recent_backup="backups/$(date -u -d '89 days ago' +%Y%m%dT%H%M%SZ)-5.2.0"
  mkdir "$old_backup" "$recent_backup" backups/20200101-own-copy
  [ "$(get_env BACKUP_KEEP_DAYS)" = 90 ] || fail 'a new installation has no limit for backups'

  set_env BACKUP_KEEP_DAYS 0
  must ./seatplus.sh backup
  [ -d "$old_backup" ] || fail 'backup removes old backups although BACKUP_KEEP_DAYS is 0'

  set_env BACKUP_KEEP_DAYS 1x
  if run ./seatplus.sh backup; then fail 'backup accepts a wrong BACKUP_KEEP_DAYS'; fi
  says 'BACKUP_KEEP_DAYS in .env must be a number'

  # An installation from before the setting has no line for it, and 90 days apply.
  sed -i '/^BACKUP_KEEP_DAYS=/d' .env
  mkdir failing
  printf '#!/bin/sh\ncase "$*" in *pg_dump*) exit 1 ;; esac\nexec "%s" "$@"\n' "$(command -v docker)" >failing/docker
  chmod +x failing/docker
  if run env "PATH=$PWD/failing:$PATH" ./seatplus.sh backup; then fail 'backup succeeds without a dump'; fi
  says 'The backup failed.'
  [ -d "$old_backup" ] || fail 'a failed backup removes old backups'

  must ./seatplus.sh backup
  says "Removed $old_backup"
  [ ! -e "$old_backup" ] || fail 'the old backup is still there'
  [ -d "$recent_backup" ] || fail 'backup removes a recent backup'
  [ -d backups/20200101-own-copy ] || fail 'backup removes a directory of the operator'
  [ -d "$(sed -n 's/^Backup of .*: //p' output)" ] || fail 'backup removes itself'
  pass 'BACKUP_KEEP_DAYS removes only old backups, and only after a successful one'
}

# Ends the script as a lost SSH session does: every process of the terminal gets the signal.
hang_up_while_stopping() {
  local before
  before="$(docker inspect --format '{{.State.StartedAt}}' "$(container horizon)")"
  app web dispatch-long
  sleep 3
  # The background shell replaces them only once it runs, so the checks below could read those of the previous call.
  rm -f output pid
  # shellcheck disable=SC2016 # The inner shell expands $$.
  setsid bash -c 'echo $$ >pid; exec "$@"' _ ./seatplus.sh "$@" <<<restore >output 2>&1 &
  disown
  wait_until 'Horizon is not being stopped' 30 grep -q 'Stopping .*Running jobs' output
  sleep 2
  kill -HUP -- "-$(cat pid)"
  restarted() { [ "$(docker inspect --format '{{.State.StartedAt}}' "$(container horizon)")" != "$before" ] && [ "$(health horizon)" = healthy ]; }
  wait_until "Horizon stays down after an interrupted $1" 45 restarted
  wait_until "web stays down after an interrupted $1" 30 sh -c "docker compose ps web | grep -q '(healthy)'"
  serves "$old"
}

scenario_interrupted() {
  local backup
  start "$repository:$old"
  must ./seatplus.sh backup
  backup="$(sed -n 's/^Backup of .*: //p' output)"
  set_env SEATPLUS_IMAGE "$repository:$new"
  hang_up_while_stopping update
  has_old_files || fail 'an interrupted update leaves the new files'
  set_env SEATPLUS_IMAGE "$repository:$old"
  pass 'Horizon runs again after an interrupted update'
  hang_up_while_stopping restore "$backup"
  app web read-token || fail 'the token is lost'
  pass 'Seatplus runs again after an interrupted restore, with its data'
}

scenario_failed_upgrade() {
  local web_before rollback_image
  publish "$old"
  start "$floating"
  must ./seatplus.sh update --check
  says 'is up to date'
  publish "$new"
  must ./seatplus.sh update --check
  says "is on $new, this installation on $old"
  pass 'update --check finds the new version'

  sql 'create table deploy_test_breaks ()'
  web_before="$(container web)"
  if run ./seatplus.sh update; then fail 'update succeeds with a failing migration'; fi
  says "The database is still on $old"
  says './seatplus.sh restore backups/'
  rollback_image="$(sed -n 's/.*Set SEATPLUS_IMAGE=\(.*\) in .env\./\1/p' output)"
  [ "$(container web)" = "$web_before" ] || fail 'update replaces web'
  wait_until 'Horizon does not run again' 60 sh -c "docker compose ps horizon | grep -q '(healthy)'"
  wait_until 'the scheduler does not run again' 60 sh -c "docker compose ps scheduler | grep -q '(healthy)'"
  serves "$old"
  has_old_files || fail 'a failed update leaves the new files'
  pass "seatplus.sh update leaves the web container of $old serving"

  if run docker compose up --detach; then fail 'up succeeds with a failing migration'; fi
  if [ "$(container web)" = "$web_before" ]; then
    note 'a plain "up -d" keeps the old web container'
  else
    note "a plain \"up -d\" removes the old web container and leaves a new one in state \"$(docker inspect --format '{{.State.Status}}' "$(container web)")\""
    if run ./seatplus.sh update; then fail 'update succeeds with a failing migration'; fi
    says "SEATPLUS_IMAGE=<the image of version $old>"
    pass 'a repeated update does not name the broken image as the way back'
  fi
  set_env SEATPLUS_IMAGE "$rollback_image"
  must docker compose up --detach --wait
  serves "$old"
  app web read-token || fail 'the token is lost'
  pass 'the old image starts again, with its data'
}

scenario_upgrade() {
  local backup rollback_image horizon_started
  start "$repository:$old"
  horizon_started="$(docker inspect --format '{{.State.StartedAt}}' "$(container horizon)")"
  set_env SEATPLUS_IMAGE "$repository:needs-setting"
  if run ./seatplus.sh update; then fail 'update succeeds without a new setting'; fi
  says 'DEPLOY_TEST is missing in .env'
  has_old_files || fail 'update keeps files that need a new setting'
  [ "$(docker inspect --format '{{.State.StartedAt}}' "$(container horizon)")" = "$horizon_started" ] || fail 'Horizon was stopped'
  pass 'update names a new setting before it stops anything'

  set_env SEATPLUS_IMAGE "$repository:$new"
  rollback_image="$(docker image inspect --format '{{index .RepoDigests 0}}' "$repository:$old")"
  must ./seatplus.sh update
  serves "$new"
  sql 'select count(*) from deploy_test' >/dev/null || fail 'the migration did not run'
  app web read-token || fail 'the token is lost'
  backup="$(sed -n 's/^Backup of .*: //p' output)"
  pass 'the upgrade runs the migration and keeps the data'
  has_new_files || fail 'update does not bring the new files'
  [ "$(stat -c %a compose.yaml seatplus.sh | tr '\n' ' ')" = '644 755 ' ] || fail 'the new files have wrong permissions'
  pass 'the upgrade brings compose.yaml and seatplus.sh'

  set_env SEATPLUS_IMAGE "$repository:$old"
  if run ./seatplus.sh update; then fail 'a downgrade succeeds'; fi
  says 'cannot be downgraded'
  serves "$new"
  pass "a downgrade is refused while $new keeps serving"

  set_env SEATPLUS_IMAGE "$rollback_image"
  cp "$backup/compose.yaml" "$backup/seatplus.sh" .
  has_old_files || fail 'the backup does not contain the old files'
  restore_from "$backup" || fail 'rollback to the old version'
  serves "$old"
  app web read-token || fail 'the token is not readable after the rollback'
  pass "the old image and the backup of update return to $old"
}

scenario_released_upgrade() {
  local version
  must docker pull "$released"
  version="$(docker run --rm "$released" cat VERSION)"
  start "$released"
  serves "$version"
  set_env SEATPLUS_IMAGE "$repository:$new"
  must ./seatplus.sh update
  serves "$new"
  app web read-token || fail 'the token is lost'
  pass "the release $version upgrades to this image and keeps its data"
}

scenario_single_container() {
  start "$repository:$old"
  cat >fast-health.yaml <<'YAML'
services: { web: { healthcheck: { start_period: 5s, interval: 2s, retries: 2 } } }
YAML
  set_env SEATPLUS_IMAGE "$repository:$new"
  must docker compose --file compose.yaml --file fast-health.yaml up --detach --no-deps web
  is_unhealthy() { [ "$(health web)" = unhealthy ]; }
  wait_until 'web does not become unhealthy' 60 is_unhealthy
  [ "$(status /up)" = 500 ] || fail '/up does not return 500'
  run ./seatplus.sh doctor && fail 'doctor finds nothing'
  says 'web is not healthy'
  says 'The database does not match the image'
  pass 'web is unhealthy, /up returns 500 and doctor explains it'
  note "without the Caddy profile, /login still returns $(status /login)"

  echo '# own change' >>compose.yaml
  must ./seatplus.sh update
  serves "$new"
  says 'You changed compose.yaml'
  [ "$(tail -n 1 compose.yaml)" = '# own change' ] || fail 'update overwrites a changed compose.yaml'
  [ "$(tail -n 1 compose.yaml.new)" = '# deploy test' ] || fail 'compose.yaml.new is not the new version'
  pass 'update keeps a changed compose.yaml and saves the new one next to it'
}

scenario_restore() {
  local backup
  start "$repository:$new"
  must ./seatplus.sh backup
  says 'On a new server, you also need the APP_KEY from this .env.'
  backup="$(sed -n 's/^Backup of .*: //p' output)"
  [ "$(cat "$backup/VERSION")" = "$new" ] || fail 'the backup has the wrong version'
  [ -z "$(find backups -perm /077)" ] || fail 'the backup is readable for others'
  if grep -rqF "$(get_env APP_KEY)" backups; then fail 'the backup contains APP_KEY'; fi
  pass 'the backup has its version, restrictive permissions and no APP_KEY'

  if run ./seatplus.sh restore "$backup"; then fail 'restore does not ask'; fi
  says Cancelled
  set_env SEATPLUS_IMAGE "$repository:$old"
  if restore_from "$backup"; then fail 'an old image restores a newer backup'; fi
  says 'cannot be downgraded'
  says 'The database was not changed'
  wait_until 'web does not come back' 60 sh -c "docker compose ps web | grep -q '(healthy)'"
  serves "$new"
  pass 'restore needs a confirmation, and a refused backup changes nothing'

  set_env SEATPLUS_IMAGE "$repository:$new"
  must docker compose down --volumes --timeout 10
  mv .env lost.env
  must docker volume create --label "com.docker.compose.project=$COMPOSE_PROJECT_NAME" --label com.docker.compose.volume=pgdata "${COMPOSE_PROJECT_NAME}_pgdata"
  if run ./seatplus.sh install; then fail 'install creates new secrets for an existing database'; fi
  says 'Restore your copy of .env'
  [ ! -e .env ] || fail 'install creates .env for an existing database'
  must docker volume rm "${COMPOSE_PROJECT_NAME}_pgdata"
  mv lost.env .env
  restore_from "$backup" || fail 'restore into empty volumes'
  docker compose exec -T postgres createdb --username seatplus seatplus_replaced </dev/null
  app web store-esi-response || fail 'cannot store an ESI response'
  restore_from "$backup" || fail 'restore after an interrupted one'
  serves "$new"
  app web read-token || fail 'the token is not readable after the restore'
  if app web has-esi-response; then fail 'the restore keeps ESI responses that are newer than the database'; fi
  [ "$(sql 'select count(*) from refresh_tokens where refresh_token like '"'%deploy-test%'")" = 0 ] || fail 'the token is not encrypted'
  pass 'after all volumes are gone, restore brings back data and encrypted tokens'

  set_env APP_PREVIOUS_KEYS "$(get_env APP_KEY)"
  set_env APP_KEY "base64:$(head -c 32 /dev/urandom | base64)"
  must docker compose up --detach --wait
  app web read-token || fail 'the token is not readable with APP_PREVIOUS_KEYS'
  pass 'tokens stay readable with a new APP_KEY and APP_PREVIOUS_KEYS'
}

scenario_proxy() {
  local port address listener
  configure "$repository:$old"
  set_env APP_URL https://localhost
  set_env COMPOSE_PROFILES proxy
  python3 -u -c 'import socket, time; s = socket.create_server(("127.0.0.1", 0)); print(s.getsockname()[1]); time.sleep(600)' >port &
  listener=$!
  wait_until 'the listener does not start' 10 test -s port
  port="$(cat port)"
  printf 'services: { proxy: { ports: !override ["127.0.0.1:%s:443"] } }\n' "$port" >compose.override.yaml
  if run ./seatplus.sh install; then fail 'install succeeds without the port of Caddy'; fi
  if run ./seatplus.sh doctor; then fail 'doctor finds nothing'; fi
  says "Port $port is already in use, but the included Caddy needs ports 80 and 443"
  kill "$listener"
  pass 'doctor names the port that another program uses, and the needs of Caddy'

  cat >compose.override.yaml <<'YAML'
services: { proxy: { ports: !override ["127.0.0.1::443"] } }
YAML
  must ./seatplus.sh install
  says 'Open https://localhost'
  if grep -q 'Your own proxy' output; then fail 'install names an address for another proxy'; fi
  run ./seatplus.sh doctor && fail 'doctor finds nothing'
  says 'TRUSTED_PROXIES is empty'
  set_env TRUSTED_PROXIES private_ranges
  set_env HTTP_BIND 0.0.0.0
  must docker compose up --detach --wait
  port="$(docker compose port proxy 443)"
  proxy_status() { curl --silent --insecure --output output --write-out '%{http_code}' "https://localhost:${port##*:}$1"; }
  proxied() { [ "$(proxy_status /login)" = "$1" ]; }
  wait_until 'Caddy does not serve the login page' 30 proxied 200
  says 'https://localhost'
  if grep -q 'http://localhost' output; then fail 'the login page has http links'; fi
  pass 'Caddy serves the login page with TLS and https links'

  address="$(docker network inspect --format '{{(index .IPAM.Config 0).Gateway}}' "${COMPOSE_PROJECT_NAME}_default"):$(docker compose port web 8080 | sed 's/.*://')"
  must curl --fail --silent --noproxy '*' --header 'X-Forwarded-Proto: https' "http://$address/login"
  says "https://$address"
  if grep -qF "http://$address" output; then fail 'the login page has http links for another proxy'; fi
  pass 'with HTTP_BIND=0.0.0.0, another proxy reaches web and gets https links'

  sql "update seatplus_installation set current_version = '$new'"
  wait_until 'Caddy serves a version that does not match the database' 30 proxied 503
  pass 'Caddy returns 503 while the database has another version'
}

prepare() {
  export COMPOSE_PROJECT_NAME="$prefix-$1"
  floating="$repository:$1"
  mkdir "$work/$1"
  cp deploy/compose.yaml deploy/.env.example deploy/seatplus.sh "$work/$1/"
  cd "$work/$1"
}

for scenario in "${scenarios[@]}"; do
  images+=("$repository:$scenario")
  (
    prepare "$scenario"
    "scenario_$scenario"
  ) >"$work/$scenario.log" 2>&1 &
  pids+=("$!")
done

failed=0
for index in "${!scenarios[@]}"; do
  code=0
  wait "${pids[$index]}" || code=$?
  printf '\n%s\n' "${scenarios[$index]//_/ }"
  cat "$work/${scenarios[$index]}.log"
  [ "$code" = 0 ] || failed=1
done
pids=()

[ "$failed" = 0 ] || { printf '\nSome checks failed.\n'; exit 1; }
printf '\nAll checks passed.\n'
