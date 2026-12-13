#!/usr/bin/env bash
# Runs the browser checks against the local sandbox (WordPress :8080 by default; see tests/e2e/README.md).
# Prerequisites: plugin built and active, fixtures loaded (see tests/e2e/README.md).
# Uses its own headless playwright-cli session and closes only that session.
#
# Usage: tests/e2e/run.sh [suite]    (suite: popups (default) | form-bridge | picker;
#                                     POPUPS_E2E_BASE overrides http://localhost:8080;
#                                     POPUPS_E2E_STATIC=1 when the base is a static export;
#                                     POPUPS_E2E_URLS=<file> with the {scenario: path} JSON printed
#                                     by joomla-fixtures.php, for Joomla;
#                                     POPUPS_E2E_LOGIN=user:password adds the logged-in check;
#                                     picker needs it, and on Joomla POPUPS_E2E_CUSTOMIZER=<path>)
set -euo pipefail

root="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
cli="${PLAYWRIGHT_CLI:-$HOME/.claude/node_modules/.bin/playwright-cli}"
session="popups-e2e"
out="$(mktemp)"
code="$(mktemp --suffix=.js)"
base="${POPUPS_E2E_BASE:-http://localhost:8080}"
suite="${1:-popups}"
case "$suite" in popups | form-bridge | picker) ;; *) echo "e2e: unknown suite '$suite' (popups|form-bridge|picker)" >&2; exit 2 ;; esac
trap 'rm -f "$out" "$code"; (cd "$root" && "$cli" -s="$session" close >/dev/null 2>&1 || true)' EXIT

# The nearest .playwright/ scopes the session to this repository (never shared with other projects).
mkdir -p "$root/.playwright"
cd "$root"

# run-code has no process.env: write a copy of the checks with the settings filled in (done in
# node, so URLs with & or # need no sed escaping).
# shellcheck disable=SC2016 # the ${...} below is JavaScript, not shell
POPUPS_E2E_BASE="$base" node -e '
  const fs = require("fs");
  const [src, dst] = process.argv.slice(1);
  const env = process.env;
  const urls = env.POPUPS_E2E_URLS ? JSON.parse(fs.readFileSync(env.POPUPS_E2E_URLS, "utf8")) : null;
  const out = fs.readFileSync(src, "utf8")
    .replace("\x27http://localhost:8080\x27", () => JSON.stringify(env.POPUPS_E2E_BASE))
    .replace("const isStatic = false;", () => `const isStatic = ${env.POPUPS_E2E_STATIC === "1"};`)
    .replace("const urls = null;", () => `const urls = ${JSON.stringify(urls)};`)
    .replace("const login = null;", () => `const login = ${JSON.stringify(env.POPUPS_E2E_LOGIN || null)};`)
    .replace("const customizer = null;", () => `const customizer = ${JSON.stringify(env.POPUPS_E2E_CUSTOMIZER || null)};`);
  fs.writeFileSync(dst, out);
' "$root/tests/e2e/$suite.e2e.js" "$code"

taskset -c 0-7 "$cli" -s="$session" open about:blank >/dev/null
taskset -c 0-7 "$cli" -s="$session" --raw run-code --filename="$code" >"$out"

# shellcheck disable=SC2016 # the ${...} below is JavaScript, not shell
node -e '
  const raw = require("fs").readFileSync(process.argv[1], "utf8").trim();
  let results;
  try { results = JSON.parse(raw); if (typeof results === "string") results = JSON.parse(results); }
  catch { console.error("e2e: unexpected output:\n" + raw); process.exit(2); }
  let failed = 0;
  // A result with skip: true could not run here (missing fixture): shown, but not counted.
  const skipped = results.filter((r) => r.skip);
  const counted = results.filter((r) => !r.skip);
  for (const r of results) {
    if (!r.skip && !r.pass) failed++;
    console.log(`${r.skip ? "SKIP" : r.pass ? "PASS" : "FAIL"}  ${r.name}${r.detail ? "  (" + r.detail + ")" : ""}`);
  }
  console.log(`\n${counted.length - failed}/${counted.length} passed${skipped.length ? `, ${skipped.length} skipped` : ""}`);
  process.exit(failed ? 1 : 0);
' "$out"
