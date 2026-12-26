#!/usr/bin/env bash
# Sourced by workspace-setup.sh and worktree-env.test.sh.

# The path hash keeps names unique when basenames are equal, truncated or differ only in punctuation.
worktree_slug() {
  local path="$1" name hash
  name="$(basename "$path" | LC_ALL=C tr '[:upper:]' '[:lower:]' | LC_ALL=C tr -cs 'a-z0-9' '_')"
  name="${name#_}"
  name="${name:0:32}"
  hash="$(printf '%s' "$path" | sha256sum | cut -c1-8)"
  printf '%s_%s\n' "${name%_}" "$hash"
}

worktree_databases() {
  local slug="$1"
  printf '%s\n' \
    "seatplus_${slug}" \
    "seatplus_${slug}_test" \
    "seatplus_${slug}_web_test" \
    "seatplus_${slug}_auth_test" \
    "seatplus_${slug}_eveapi_test"
}

set_env_value() {
  local file="$1" key="$2" value="$3"
  if ! grep -q "^${key}=" "$file"; then
    # A missing final newline would glue the new key onto the last line.
    if [ -n "$(tail -c1 "$file")" ]; then
      echo >>"$file"
    fi
    printf '%s=%s\n' "$key" "$value" >>"$file"
    return
  fi
  if [ "$(grep "^${key}=" "$file")" != "${key}=${value}" ]; then
    sed -i "s|^${key}=.*|${key}=${value}|" "$file"
  fi
}

write_worktree_env() {
  local file="$1" slug="$2"
  set_env_value "$file" DB_CONNECTION pgsql
  set_env_value "$file" DB_HOST 127.0.0.1
  set_env_value "$file" DB_PORT 5432
  set_env_value "$file" DB_DATABASE "seatplus_${slug}"
  set_env_value "$file" DB_USERNAME seatplus
  set_env_value "$file" DB_PASSWORD secret
  set_env_value "$file" REDIS_HOST 127.0.0.1
  set_env_value "$file" REDIS_PORT 6379
  set_env_value "$file" REDIS_PASSWORD null
  set_env_value "$file" REDIS_PREFIX "seatplus_${slug}:"
  # Horizon replaces REDIS_PREFIX with its own prefix for supervisors and metrics.
  set_env_value "$file" HORIZON_PREFIX "seatplus_${slug}_horizon:"
}
