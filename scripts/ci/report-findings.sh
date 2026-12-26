#!/usr/bin/env bash
# Usage: report-findings.sh <title> <trivy.json> <gate: true|false>
# Prints a Markdown summary. With the gate it fails on critical findings that have a fix.
set -euo pipefail

title="$1" report="$2" gate="$3"

jq --raw-output --arg title "$title" '
  [.Results[]?.Vulnerabilities[]?] | unique_by([.VulnerabilityID, .PkgName, .InstalledVersion]) as $all
  | [$all[] | select((.FixedVersion // "") != "")] as $fixable
  | [$fixable[] | select(.Severity == "CRITICAL" or .Severity == "HIGH")] | sort_by(.Severity, .PkgName) as $shown
  | "### \($title)\n",
    "| Severity | Fixable | Without a fix |", "|---|---|---|",
    (("CRITICAL", "HIGH", "MEDIUM", "LOW") as $severity
      | ([$fixable[] | select(.Severity == $severity)] | length) as $count
      | "| \($severity) | \($count) | \(([$all[] | select(.Severity == $severity)] | length) - $count) |"),
    (if ($shown | length) > 0 then
      "\n| Severity | Advisory | Package | Installed | Fixed in |", "|---|---|---|---|---|",
      ($shown[] | "| \(.Severity) | [\(.VulnerabilityID)](\(.PrimaryURL // "")) | \(.PkgName) | \(.InstalledVersion) | \(.FixedVersion) |")
    else empty end),
    ""
' "$report"

critical="$(jq '[.Results[]?.Vulnerabilities[]? | select(.Severity == "CRITICAL" and (.FixedVersion // "") != "")] | length' "$report")"
[ "$critical" -gt 0 ] || exit 0

level=warning
if [ "$gate" = true ]; then level=error; fi
echo "::$level title=$title::$critical critical findings have a fix" >&2
[ "$gate" != true ]
