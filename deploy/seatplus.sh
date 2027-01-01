#!/usr/bin/env bash
# Usage: ./seatplus.sh install | update [--check] | backup | restore <backup> | doctor
set -euo pipefail
umask 077

called_from="$PWD"
cd "$(dirname "${BASH_SOURCE[0]}")"

say() { printf '%s\n' "$*"; }
die() {
  printf 'seatplus: %s\n' "$*" >&2
  exit 1
}

compose() { docker compose "$@"; }
# Without /dev/null it would swallow the answers of the operator.
run_once() { compose run --rm -T "$@" </dev/null; }
quietly() { docker compose --progress quiet "$@"; }
sql() { compose exec -T postgres psql --username seatplus --no-align --tuples-only --quiet --set ON_ERROR_STOP=1 "$@"; }

setting() { compose config --environment | sed -n "s/^$1=//p"; }

config_errors() {
  local output
  if output="$(compose config --quiet 2>&1)"; then return 0; fi
  # Other messages can quote a line of .env.
  sed -n 's/^.*required variable \([A-Z_]*\) is missing a value: /\1 /p' <<<"$output" | sort -u | grep . ||
    say 'Compose cannot read .env or compose.yaml. "docker compose config --quiet" shows why, but may print secrets.'
}

require_config() {
  local errors
  [ -f .env ] || die '.env is missing. Restore your copy, or run ./seatplus.sh install for a new installation.'
  errors="$(config_errors)"
  [ -z "$errors" ] || die "$errors"
  require_compose
}

require_compose() { compose config --environment >/dev/null 2>&1 || die 'Docker Compose v2.29 or newer is needed.'; }

create_env() {
  local volumes app_key db_password redis_password line
  volumes="$(docker volume ls --quiet --filter "label=com.docker.compose.project=${COMPOSE_PROJECT_NAME:-seatplus}" \
    --filter label=com.docker.compose.volume=pgdata)" || die 'Docker is not running.'
  [ -z "$volumes" ] || die "The database volume $volumes exists, but .env is missing. Restore your copy of .env, because new secrets do not fit this database."

  app_key="base64:$(head -c 32 /dev/urandom | base64 | tr -d '\n')"
  db_password="$(od -An -tx1 -N24 /dev/urandom | tr -d ' \n')"
  redis_password="$(od -An -tx1 -N24 /dev/urandom | tr -d ' \n')"

  while IFS= read -r line; do
    case "$line" in
      APP_KEY=) line="APP_KEY=$app_key" ;;
      DB_PASSWORD=) line="DB_PASSWORD=$db_password" ;;
      REDIS_PASSWORD=) line="REDIS_PASSWORD=$redis_password" ;;
    esac
    printf '%s\n' "$line"
  done <.env.example >.env.new
  # Otherwise later commands without the variable would act on the default installation.
  [ -z "${COMPOSE_PROJECT_NAME:-}" ] || say "COMPOSE_PROJECT_NAME=$COMPOSE_PROJECT_NAME" >>.env.new
  mv .env.new .env
}

install() {
  if [ ! -e .env ]; then
    create_env
    say 'Created .env with new secrets.'
    say '1. Keep a copy of APP_KEY outside this server. Without it, no backup can bring the EVE tokens back.'
    say '2. Fill in APP_URL, EVE_CLIENT_ID and EVE_CLIENT_SECRET in .env.'
    say '3. Run ./seatplus.sh install again.'
    return
  fi

  require_config
  compose up --detach --wait || die 'Seatplus did not start. Run ./seatplus.sh doctor.'
  say "Seatplus is running. Open $(setting APP_URL)"
  case " $(compose config --services | tr '\n' ' ')" in
    *' proxy '*) ;;
    *) say "Your own proxy has to forward to it on $(compose port web 8080)." ;;
  esac
}

web_container() { compose ps --all --quiet web; }
version_of() { docker inspect --format '{{index .Config.Labels "org.opencontainers.image.version"}}' "$1"; }

# A digest still names the same image after its tag has moved.
exact_image_of() {
  local id digest
  id="$(docker inspect --format '{{.Image}}' "$1")"
  digest="$(docker image inspect --format '{{range .RepoDigests}}{{println .}}{{end}}' "$id" 2>/dev/null | sed -n 1p)" || true
  say "${digest:-$id}"
}

check_for_update() {
  local container="$1" image digest newest
  image="$(setting SEATPLUS_IMAGE)"
  image="${image:-$(docker inspect --format '{{.Config.Image}}' "$container")}"
  digest="$(docker buildx imagetools inspect --format '{{.Manifest.Digest}}' "$image")" ||
    die "Cannot look up $image in its registry."

  case "$(exact_image_of "$container")" in
    *"$digest") say "Seatplus $(version_of "$container") is up to date with $image." ;;
    *)
      newest="$(docker buildx imagetools inspect --format '{{json .Image}}' "$image" |
        sed -n 's/.*"org.opencontainers.image.version": *"\([^"]*\)".*/\1/p' | sed -n 1p)"
      say "$image is on ${newest:-an unknown version}, this installation on $(version_of "$container")."
      say 'To switch to it, run: ./seatplus.sh update'
      ;;
  esac
}

operator_files=(compose.yaml seatplus.sh)

# Renames, because bash still reads the running script.
place() {
  local mode=644
  [[ "$2" != seatplus.sh* ]] || mode=755
  cp "$1" "$2.tmp"
  chmod "$mode" "$2.tmp"
  mv "$2.tmp" "$2"
}

# The image brings the files of its version. Own changes are kept: only a file that Seatplus once released is replaced.
refresh_files() {
  local new file
  new="$(mktemp -d)"
  if ! run_once --no-deps migrate tar -c -C deploy . 2>/dev/null | tar -x -C "$new"; then
    say 'This image does not contain compose.yaml and seatplus.sh, so they stay as they are.'
    rm -rf "${new:?}"
    return
  fi
  for file in "${operator_files[@]}"; do
    if cmp --silent "$new/$file" "$file"; then continue; fi
    if grep -qxF "$(sha256sum "$file")" "$new/known.sha256"; then
      place "$new/$file" "$file"
      say "Updated $file."
    else
      place "$new/$file" "$file.new"
      say "You changed $file, so it stays as it is. The new version is $file.new. Add what is new there to your file."
    fi
  done
  rm -rf "${new:?}"
}

undo_update() {
  local file
  trap '' HUP
  for file in "${operator_files[@]}"; do
    cmp --silent "$backup_path/$file" "$file" || place "$backup_path/$file" "$file"
  done
  restart_stopped
}

restart_stopped() {
  local id
  [ -n "$stopped_containers" ] || return 0
  # The terminal may be gone, for example after a lost SSH session.
  trap '' HUP
  say 'Starting the old containers again. Horizon follows when its running jobs have finished.' || true
  for id in $stopped_containers; do
    # Not "start", which does nothing while an interrupted stop still waits for a job.
    docker restart "$id" >/dev/null 2>&1 &
  done
  wait
}

update() {
  local container version image configured
  require_config
  container="$(web_container)"
  [ -n "$container" ] || die 'Seatplus is not installed yet. Run ./seatplus.sh install.'

  case "${1:-}" in
    '') ;;
    --check)
      check_for_update "$container"
      return
      ;;
    *) die "Unknown option $1." ;;
  esac

  backup
  version="$(cat "$backup_path/VERSION")"
  configured="$(setting SEATPLUS_IMAGE)"
  image="$(exact_image_of "$container")"
  # After a failed "up", this container belongs to the version that did not start.
  [ "$(version_of "$container")" = "$version" ] || image="<the image of version $version>"

  compose pull || die 'The download failed. Nothing was changed.'

  stopped_containers=''
  trap undo_update EXIT
  refresh_files
  # The new compose.yaml can need another setting or image.
  require_config
  compose pull || die 'The download failed. Nothing was changed.'

  # Before migrate, because "up" would keep web down until the last job has finished.
  stopped_containers="$(compose ps --quiet horizon scheduler)"
  say 'Stopping Horizon. Running jobs can take up to 15 minutes to finish; the web interface stays up.'
  compose stop horizon scheduler

  # On its own first, because "up" removes the old containers before it knows whether migrate succeeds.
  if ! run_once migrate; then
    say
    say "The upgrade failed. The database is still on $version, and the web interface was not replaced."
    say 'To stay on it:'
    say "  1. Set SEATPLUS_IMAGE=$image in .env."
    say '  2. Run: docker compose up -d --wait'
    say 'If it no longer works correctly, bring back the database too:'
    say "  3. Run: ./seatplus.sh restore $backup_path"
    say "To get updates again later, set SEATPLUS_IMAGE back to ${configured:-its old value}."
    exit 1
  fi
  trap - EXIT

  if ! compose up --detach --wait --wait-timeout 300; then
    say
    say 'The new version does not become healthy. ./seatplus.sh doctor shows why.'
    say "To go back to $version:"
    say "  1. Set SEATPLUS_IMAGE=$image in .env."
    say "  2. Run: cp $backup_path/compose.yaml $backup_path/seatplus.sh ."
    say "  3. Run: ./seatplus.sh restore $backup_path"
    say "To get updates again later, set SEATPLUS_IMAGE back to ${configured:-its old value}."
    exit 1
  fi

  say "Seatplus is on $(version_of "$(web_container)")."
}

backup() {
  local version keep_days
  require_config
  keep_days="$(setting BACKUP_KEEP_DAYS)"
  keep_days="${keep_days:-90}"
  [[ "$keep_days" =~ ^(0|[1-9][0-9]{0,4})$ ]] || die 'BACKUP_KEEP_DAYS in .env must be a number of days from 1 to 99999, or 0 to keep all backups.'
  quietly up --detach --wait postgres || die 'The database does not start.'
  version="$(sql --command 'select current_version from seatplus_installation' seatplus)" || die 'There is no installation to back up.'
  [ -n "$version" ] || die 'There is no completed installation to back up.'

  backup_path="backups/$(date -u +%Y%m%dT%H%M%SZ)-${version//\//-}"
  mkdir -p backups
  mkdir "$backup_path"
  compose exec -T postgres pg_dump --username seatplus --format custom seatplus >"$backup_path/database.dump" || {
    rm -f "$backup_path/database.dump"
    rmdir "$backup_path"
    die 'The backup failed.'
  }
  cp "${operator_files[@]}" "$backup_path/"
  say "$version" >"$backup_path/VERSION"

  say "Backup of $version: $backup_path"
  say 'You can restore it on this server as it is. On a new server, you also need the APP_KEY from this .env.'
  [ "$keep_days" = 0 ] || remove_backups_older_than "$keep_days"
}

remove_backups_older_than() {
  local oldest path
  oldest="$(date -u -d "@$(($(date +%s) - $1 * 86400))" +%Y%m%dT%H%M%SZ)"
  for path in backups/*; do
    # The time is in the name, because a copy of a backup can have a new modification time.
    [[ "$path" =~ ^backups/([0-9]{8}T[0-9]{6}Z)-[^/]+$ ]] || continue
    if [[ ! -d "$path" || -L "$path" || "$path" = "$backup_path" || ! "${BASH_REMATCH[1]}" < "$oldest" ]]; then continue; fi
    # An update must not stop because an old backup cannot be removed.
    if rm -rf "${path:?}"; then say "Removed $path, which is older than $1 days."; else say "Could not remove $path." >&2; fi
  done
}

restart_after_failed_restore() {
  trap '' HUP
  say 'The restore failed. The database was not changed.' >&2 || true
  sql --command 'drop database if exists seatplus_restore with (force)' postgres || true
  restart_stopped
}

explain_unfinished_restore() {
  say 'The database is restored, but Seatplus is not running yet. Run:' >&2
  say '  docker compose up -d --wait' >&2
  say '  docker compose exec web php artisan seatplus:cache:clear --force' >&2
}

restore() {
  local path="${1:-}" answer version
  [ -n "$path" ] || die 'Usage: ./seatplus.sh restore backups/<backup>'
  case "$path" in
    /*) ;;
    *) path="$called_from/$path" ;;
  esac
  if [ ! -f "$path/database.dump" ] || [ ! -f "$path/VERSION" ]; then die "$path is not a complete backup."; fi
  require_config
  version="$(run_once --no-deps migrate cat VERSION)" || die 'The image does not start.'

  say "Backup: $(cat "$path/VERSION"), image: $version."
  say 'This replaces the whole database and removes waiting jobs and sessions.'
  say 'The EVE tokens stay readable only if .env has the APP_KEY of the backup.'
  printf 'Type "restore" to continue: '
  read -r answer || true
  [ "$answer" = restore ] || die 'Cancelled.'

  quietly up --detach --wait postgres redis || die 'The database does not start.'
  stopped_containers="$(compose ps --quiet web horizon scheduler)"
  trap restart_after_failed_restore EXIT
  say 'Stopping Seatplus. Running jobs can take up to 15 minutes to finish.'
  compose stop web horizon scheduler

  # Checked by the image in a second database, so that a refused backup cannot cost the current one.
  sql --command 'drop database if exists seatplus_restore with (force)' \
    --command 'drop database if exists seatplus_replaced with (force)' \
    --command 'create database seatplus_restore' postgres
  compose exec -T postgres pg_restore --username seatplus --dbname seatplus_restore --exit-on-error --no-owner <"$path/database.dump"
  run_once --no-deps --env DB_DATABASE=seatplus_restore migrate

  sql postgres <<'SQL'
select pg_terminate_backend(pid) from pg_stat_activity where datname = 'seatplus' \g /dev/null
begin;
alter database seatplus rename to seatplus_replaced;
alter database seatplus_restore rename to seatplus;
commit;
SQL
  trap explain_unfinished_restore EXIT
  sql --command 'drop database seatplus_replaced with (force)' postgres

  # The queue belongs to the replaced database.
  run_once --no-deps migrate php artisan seatplus:cache:clear --force
  compose up --detach --wait || die 'Seatplus does not start. Run ./seatplus.sh doctor.'
  trap - EXIT
  say "The backup is restored. Seatplus is on $(version_of "$(web_container)")."
}

findings=0
finding() {
  findings=$((findings + 1))
  printf -- '- %s\n' "$*"
}

# Prints the port that another program or container kept from this service.
taken_port() {
  local container error address='(port|for|tcp[46]?|udp[46]?) (\[[^]]*\]|[0-9.]*|::):([0-9]+)'
  container="$(compose ps --all --quiet "$1")"
  error="$(docker inspect --format '{{.State.Error}}' "$container" 2>/dev/null)" || return 0
  case "$error" in
    *'address already in use'* | *'port is already allocated'*) ;;
    *) return 0 ;;
  esac
  if [[ "$error" =~ $address ]]; then say "${BASH_REMATCH[3]}"; fi
}

check_services() {
  local service status port
  for service in $(compose config --services); do
    status="$(compose ps --all --format '{{.State}} {{.Health}} {{.ExitCode}}' "$service")"
    case "$service: $status" in
      'migrate: exited  0' | *': running healthy '*) ;;
      *': ') finding "$service has no container. Run: docker compose up -d --wait" ;;
      *': running starting '*) finding "$service is still starting. Run doctor again in a minute." ;;
      *)
        port="$(taken_port "$service")"
        case "$service:$port" in
          *:) finding "$service is not healthy ($status). Read: docker compose logs --tail 50 $service" ;;
          proxy:*) finding "Port $port is already in use, but the included Caddy needs ports 80 and 443. Another proxy is probably running. Stop it, or use it instead of Caddy: https://github.com/seatplus/core/blob/main/docs/installation.md#reverse-proxy" ;;
          *) finding "Port $port is already in use. Set HTTP_PORT in .env to a free port and run: ./seatplus.sh install" ;;
        esac
        ;;
    esac
  done
}

doctor() {
  local errors readiness
  docker info >/dev/null 2>&1 || die 'Docker is not running, or you may not use it.'
  compose version >/dev/null 2>&1 || die 'Docker Compose v2 is missing.'
  [ -f .env ] || die '.env is missing. Restore your copy, or run ./seatplus.sh install for a new installation.'

  [ -z "$(find .env \( -perm -040 -o -perm -004 \))" ] || finding 'Other users may read .env. Run: chmod 600 .env'

  errors="$(config_errors)"
  if [ -n "$errors" ]; then
    finding "$errors"
  else
    require_compose
    case "$(setting APP_URL) $(setting TRUSTED_PROXIES)" in
      'https://'*' ') finding 'APP_URL uses https, but TRUSTED_PROXIES is empty, so links use http. Set TRUSTED_PROXIES=private_ranges for a proxy on this server.' ;;
      *'/ '*) finding 'APP_URL ends with a slash, which breaks the EVE login. Remove it.' ;;
    esac
    check_services
    readiness="$(compose exec -T web php artisan about --only=seatplus 2>/dev/null)" || readiness=''
    case "$readiness" in
      *'not ready'*) finding "The database does not match the image. Run: docker compose up -d --wait
$readiness" ;;
    esac
    [ -d backups ] || finding 'There is no backup. Run: ./seatplus.sh backup'
  fi

  [ "$findings" -eq 0 ] || exit 1
  say 'No problems found.'
}

command="${1:-}"
[ $# -eq 0 ] || shift
case "$command" in
  install | update | backup | restore | doctor) "$command" "$@" ;;
  *)
    sed -n 's/^# //p' "${BASH_SOURCE[0]##*/}" | sed -n 1p
    exit 2
    ;;
esac
