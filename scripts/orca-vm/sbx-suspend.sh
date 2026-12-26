#!/bin/sh
# Lifecycle script for the sbx-project-sandbox recipe in orca.yaml. Orca runs
# it from the repo root; helpers and provenance live in sbx-common.sh.
# shellcheck source=scripts/orca-vm/sbx-common.sh
. "$(dirname "$0")/sbx-common.sh"

# suspend: deliberate no-op — the sandbox is shared by every workspace of this
# project, and a sibling may be awake. Orca tears down its own relay regardless.
cat > /dev/null
printf 'orca-sbx: suspend is a no-op for the shared project sandbox\n' >&2
exit 0
