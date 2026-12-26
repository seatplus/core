#!/usr/bin/env bash
# Usage: audit.sh <gate: true|false>
# Prints the known advisories of the locked production dependencies. With the gate it fails on critical ones.
set -euo pipefail

cd "$(dirname "${BASH_SOURCE[0]}")/../.."
work="$(mktemp -d)"
trap 'rm -rf "${work:?}"' EXIT

# Both tools exit with an error for a finding, so only the shape of the report tells a failed audit apart.
composer audit --locked --no-dev --abandoned=ignore --format=json >"$work/composer.json" || true
npm audit --omit=dev --json >"$work/npm.json" || true
jq --exit-status 'has("advisories")' "$work/composer.json" >/dev/null || { echo 'composer audit failed' >&2; exit 1; }
jq --exit-status 'has("vulnerabilities")' "$work/npm.json" >/dev/null || { echo 'npm audit failed' >&2; exit 1; }

jq --null-input --slurpfile composer "$work/composer.json" --slurpfile npm "$work/npm.json" '
  [$composer[0].advisories[]? | .[] | {tool: "composer", severity: (.severity // "unknown"), package: .packageName, title, url: .link}]
  + [$npm[0].vulnerabilities[].via[] | objects | {tool: "npm", severity, package: .name, title, url}]
  | unique
' >"$work/findings.json"

jq --raw-output '
  "### Dependency audit\n",
  if length == 0 then "No known advisories."
  else
    "| Tool | Severity | Package | Advisory |", "|---|---|---|---|",
    (.[] | "| \(.tool) | \(.severity) | \(.package) | [\(.title | gsub("[|\\[\\]\n]"; " "))](\(.url)) |")
  end,
  ""
' "$work/findings.json"

[ "$1" != true ] || jq --exit-status 'all(.[]; .severity != "critical")' "$work/findings.json" >/dev/null || {
  echo '::error title=Dependency audit::A production dependency has a critical advisory' >&2
  exit 1
}
