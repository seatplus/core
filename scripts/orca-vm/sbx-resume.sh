#!/bin/sh
# Lifecycle script for the sbx-project-sandbox recipe in orca.yaml. Orca runs
# it from the repo root; helpers and provenance live in sbx-common.sh.
# shellcheck source=scripts/orca-vm/sbx-common.sh
. "$(dirname "$0")/sbx-common.sh"

# resume: ensure the shared sandbox is running, then re-emit connection JSON
# (the recipe contract requires a fresh result on every resume).
PAYLOAD_NAME="$(payload_sandbox_name)"
require_env
require_sbx
NAME="$(sandbox_name "$PAYLOAD_NAME")"
acquire_project_lock "$NAME"
sandbox_exists "$NAME" \
  || fail "sandbox $NAME no longer exists (removed manually?); delete this workspace and create a new one"
# v0.38 has no `sbx start`; `sbx exec` auto-starts a stopped sandbox (~2s, spike).
sbx exec "$NAME" -- true 1>&2 || fail "sandbox $NAME failed to start"
ensure_setup_egress "$NAME"
ensure_sshd "$NAME"
ensure_keepalive "$NAME"
emit_connection_json "$NAME"
