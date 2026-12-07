#!/bin/bash
# Code checks for Pu d'Puff!: syntax, unit tests, end-to-end tests, static file versions.
# Run in a working copy. Only tests the files of the folder it lives in: no request to a live instance, and the
# real "pudpuff" database is never touched (throwaway database pudpuff_test, PHP built-in server on 127.0.0.1:8099).
# Checks of a deployed instance are in bin/smoke-test.sh.
# Usage (as root): bash bin/test.sh   (ends with "All tests passed.", non-zero exit code on the first failure)
set -uo pipefail
cd "$(dirname "$0")/.." || exit 1
ok() { printf '  ok    %s\n' "$*"; }
ko() { printf '  FAIL  %s\n' "$*" >&2; exit 1; }
[ "$(id -u)" = 0 ] || ko "run as root (throwaway database pudpuff_test)"

echo "1. Syntax"
n=0
while IFS= read -r -d '' f; do
    out=$(php -l "$f" 2>&1) || ko "$f: $out"
    n=$((n + 1))
done < <(find public src bin tests -name '*.php' -print0)
[ "$n" -gt 0 ] || ko "no PHP file found"
ok "php -l on $n files"
command -v node >/dev/null || ko "node is missing: install the nodejs package to check the JavaScript"
while IFS= read -r -d '' f; do node --check "$f" 2>/dev/null || ko "JavaScript syntax: $f"; done < <(find public -name '*.js' -print0)
ok "node --check on the JavaScript files"
bash -n bin/smoke-test.sh || ko "syntax of bin/smoke-test.sh"

echo "2. Tests"
out=$(php tests/run.php 2>&1) || ko "unit tests: $out"
! printf '%s\n' "$out" | grep -qE '(Notice|Warning|Deprecated):' || ko "PHP warning during the unit tests: $(printf '%s\n' "$out" | grep -m3 -E '(Notice|Warning|Deprecated):')"
ok "unit tests: $(printf '%s\n' "$out" | tail -1)"
out=$(php tests/e2e.php 2>&1) || ko "end-to-end tests: $out"
! printf '%s\n' "$out" | grep -qE '(Notice|Warning|Deprecated):' || ko "PHP warning during the end-to-end tests: $(printf '%s\n' "$out" | grep -m3 -E '(Notice|Warning|Deprecated):')"
ok "end-to-end (throwaway database): $(printf '%s\n' "$out" | tail -1)"

echo "3. Static file versions"
vcss=$(grep -oP "const VERSION_CSS = \K[0-9]+" src/vues.php)
vjs=$(grep -oP "const VERSION_JS = \K[0-9]+" src/vues.php)
grep -qF "/app.css?v=$vcss'" public/sw.js || ko "app.css?v=$vcss missing from public/sw.js"
grep -qF "/app.js?v=$vjs'" public/sw.js || ko "app.js?v=$vjs missing from public/sw.js"
ver=$(grep -oP "const APP_VERSION = '\K[^']+" src/changelog.php)
[ -n "$ver" ] || ko "APP_VERSION not found in src/changelog.php"
grep -qF "pudpuff-v$ver'" public/sw.js || ko "the CACHE name in public/sw.js does not contain pudpuff-v$ver"
ok "app.css?v=$vcss, app.js?v=$vjs and pudpuff-v$ver match"

echo "All tests passed."
