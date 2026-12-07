#!/bin/bash
# Checks of a deployed Pu d'Puff! instance: syntax, unit tests, versions, secrets in git, server configuration,
# smoke test against the local Apache, neighbour app still alive.
# Usage: bash bin/smoke-test.sh   (as root: the tests create a throwaway database pudpuff_test)
# Exits with a non-zero code on the first failure.
set -uo pipefail
cd "$(dirname "$0")/.." || exit 1
APP=$(pwd)
BASE=http://127.0.0.1:8080
# Public host name of the instance, and an optional neighbour app on the same server to check afterwards.
HOST="Host: ${PUDPUFF_HOST:-pudpuff.kaifi.ca}"
NEIGHBOUR_HOST=${NEIGHBOUR_HOST-tchin.kaifi.ca}
TMP=$(mktemp -d)
trap 'rm -rf "$TMP"' EXIT

if [ "${1:-}" = "-h" ] || [ "${1:-}" = "--help" ]; then
    printf 'Usage: bash bin/smoke-test.sh\nMust end with "All good.".\n'
    exit 0
fi

ok() { printf '  ok    %s\n' "$*"; }
ko() { printf '  FAIL  %s\n' "$*" >&2; exit 1; }
req() { curl -s -m 15 -o "$TMP/b" -D "$TMP/h" -w '%{http_code}' -H "$HOST" "$BASE$1"; }
attend() {
    local c; c=$(req "$1")
    [ "$c" = "$2" ] || ko "$1 returns $c instead of $2"
    ok "$1 returns $2"
}

echo "1. Syntax and tests"
n=0
while IFS= read -r -d '' f; do
    out=$(php -l "$f" 2>&1) || ko "$f: $out"
    n=$((n + 1))
done < <(find "$APP/public" "$APP/src" "$APP/bin" "$APP/tests" -name '*.php' -print0)
ok "php -l on $n files"
# node is required since version 1.1.0 (Debian package nodejs): missing node is a failure
command -v node >/dev/null || ko "node is missing: install the nodejs package to check the JavaScript"
nj=0
while IFS= read -r -d '' f; do
    node --check "$f" 2>"$TMP/e" || ko "$f: $(head -3 "$TMP/e")"
    nj=$((nj + 1))
done < <(find "$APP/public" -name '*.js' -print0)
ok "node --check on the JavaScript files ($nj)"
if command -v shellcheck >/dev/null; then shellcheck "$APP/bin/smoke-test.sh" || ko "shellcheck bin/smoke-test.sh"; ok "shellcheck"; fi
bash -n "$APP/bin/smoke-test.sh" || ko "syntax of bin/smoke-test.sh"
php "$APP/tests/run.php" > "$TMP/t" 2>&1 || ko "unit tests: $(cat "$TMP/t")"
ok "unit tests: $(tail -1 "$TMP/t")"
if [ "$(id -u)" = 0 ]; then
    php "$APP/tests/e2e.php" > "$TMP/e2e" 2>&1 || ko "end-to-end tests: $(cat "$TMP/e2e")"
    ok "end-to-end (throwaway database): $(tail -1 "$TMP/e2e")"
fi

echo "2. Repository hygiene"
bak=$(find "$APP/public" "$APP/src" "$APP/bin" -name '*.bak*' -print -quit)
[ -z "$bak" ] || ko "backup copy found: $bak"
ok "no .bak file"
if git -C "$APP" ls-files -z | xargs -0 grep -lE '^(DB_PASS|VAPID_PRIVATE_B64)=.+|BEGIN (EC |RSA )?PRIVATE KEY' 2>/dev/null | grep -q .; then ko "a secret seems to be tracked by git"; fi
ok "no secret in the files tracked by git"
if grep -rlP '[\x{2013}\x{2014}]' "$APP/src" "$APP/public" "$APP/bin" "$APP/db" "$APP/docs" "$APP/README.md" 2>/dev/null | grep -q .; then ko "em dash or en dash found: $(grep -rlP '[\x{2013}\x{2014}]' "$APP/src" "$APP/public" "$APP/bin" "$APP/db" "$APP/docs" "$APP/README.md" | head -3)"; fi
ok "no em dash or en dash"
# R14: the word "sauvé" (saved) is never shown in the UI; the internal names sauve, sauves stay
if grep -rniE --exclude=smoke-test.sh "sauvée?s?\b" "$APP/src" "$APP/public" "$APP/bin" "$APP/db/schema.sql" "$APP/db/depart.sql" | grep -q .; then ko "the word sauvé is still shown: $(grep -rniE --exclude=smoke-test.sh "sauvée?s?\b" "$APP/src" "$APP/public" "$APP/bin" "$APP/db/schema.sql" "$APP/db/depart.sql" | head -3)"; fi
ok "money wording: no sauvé on screen"
if grep -rnE "include|require" "$APP/src" "$APP/public" "$APP/bin" | grep -vE "__DIR__|require_once __DIR__" | grep -E "/var/www/(tchin|picsou)|aqara" | grep -q .; then ko "a file includes another application"; fi
ok "isolation: no include outside the app folder"

echo "3. Static file versions"
vcss=$(grep -oP "const VERSION_CSS = \K[0-9]+" "$APP/src/vues.php")
vjs=$(grep -oP "const VERSION_JS = \K[0-9]+" "$APP/src/vues.php")
grep -qF "/app.css?v=$vcss'" "$APP/public/sw.js" || ko "app.css?v=$vcss missing from public/sw.js"
grep -qF "/app.js?v=$vjs'" "$APP/public/sw.js" || ko "app.js?v=$vjs missing from public/sw.js"
ver=$(grep -oP "const APP_VERSION = '\K[^']+" "$APP/src/changelog.php")
grep -qF "pudpuff-v$ver'" "$APP/public/sw.js" || ko "the CACHE name in public/sw.js does not contain pudpuff-v$ver"
ok "app.css?v=$vcss, app.js?v=$vjs and pudpuff-v$ver match"

echo "4. Server configuration"
if [ "$(id -u)" = 0 ]; then
    apache2ctl configtest >/dev/null 2>&1 || ko "apache2ctl configtest"
    php-fpm8.6 -t >/dev/null 2>&1 || ko "php-fpm8.6 -t"
    ok "apache2ctl configtest and php-fpm8.6 -t"
    for p in deploy/apache/pudpuff.conf:/etc/apache2/sites-available/pudpuff.conf deploy/php/pudpuff.conf:/etc/php/8.6/fpm/pool.d/pudpuff.conf deploy/cron/pudpuff:/etc/cron.d/pudpuff; do
        cmp -s "${p%%:*}" "${p#*:}" || ko "${p%%:*} differs from ${p#*:} (copy the real configuration)"
    done
    ok "deploy/ copies are up to date"
    g=$(mariadb -N -e "SHOW GRANTS FOR 'pudpuff'@'localhost'" | grep -F '`pudpuff`.*')
    [ "$g" = 'GRANT SELECT, INSERT, UPDATE, DELETE ON `pudpuff`.* TO `pudpuff`@`localhost`' ] || ko "unexpected MariaDB grants: $g"
    ok "MariaDB account limited to SELECT, INSERT, UPDATE, DELETE"
fi

echo "5. Smoke test"
attend /connexion 200
c=$(req /)
[ "$c" = 302 ] || ko "/ returns $c instead of 302"
grep -qiE '^location: (https?://[^/]+)?/connexion' "$TMP/h" || ko "/ does not redirect to /connexion"
ok "/ redirects to /connexion"
c=$(req /api/etat)
[ "$c" = 401 ] || ko "/api/etat without a session returns $c instead of 401"
ok "/api/etat without a session: 401"
# R32: new URLs (redirect to /connexion when signed out) and old ones (/progres, /achats, /plan)
for u in /suivi /argent /parcours /progres /achats /plan; do
    c=$(req "$u")
    [ "$c" = 302 ] || ko "$u returns $c instead of 302"
done
ok "/suivi, /argent, /parcours and the old URLs respond"
attend /manifest.webmanifest 200
grep -qF "\"name\":\"Pu d'Puff!\"" "$TMP/b" || ko "the manifest does not have the name Pu d'Puff!"
ok "manifest: Pu d'Puff!"
attend /sante 200
[ "$(cat "$TMP/b")" = ok ] || ko "/sante does not return ok"
! grep -qi '^set-cookie' "$TMP/h" || ko "/sante sends a cookie"
ok "/sante returns ok, without a cookie"
for f in /app.css /app.js /sw.js /bricolage.woff2 /logo.webp /icon-192.png /icon-512.png /maskable-512.png /favicon-48.png /badge-96.png; do attend "$f" 200; done
c=$(req /connexion)
grep -qi "^content-security-policy: default-src 'self'" "$TMP/h" || ko "CSP missing"
grep -qi "script-src 'self';" "$TMP/h" || ko "CSP: script-src is not 'self' only"
ok "strict CSP present"
c=$(curl -s -m 10 -o /dev/null -w '%{http_code}' -H "$HOST" -H 'Origin: https://example.com' -X POST "$BASE/connexion")
[ "$c" = 403 ] || ko "POST from another origin returns $c instead of 403"
ok "POST from another origin refused (403)"

echo "6. Forbidden files are refused"
t="$APP/public/zz-check-$$.php.bak"
printf '<?php // test\n' > "$t"
c=$(req "/$(basename "$t")")
rm -f "$t"
[ "$c" = 403 ] || [ "$c" = 404 ] || ko "a .bak file in public/ returns $c"
ok "a .bak file in public/ returns $c"
for f in /../src/bootstrap.php /.git/config /db/schema.sql; do c=$(req "$f"); [ "$c" != 200 ] || ko "$f is served"; done
ok "code, git repository and schema are not served"

if [ -n "$NEIGHBOUR_HOST" ]; then
    echo "7. Neighbour app is fine"
    c=$(curl -s -m 10 -H "Host: $NEIGHBOUR_HOST" "$BASE/sante")
    [ "$c" = ok ] || ko "$NEIGHBOUR_HOST /sante does not return ok"
    ok "$NEIGHBOUR_HOST /sante returns ok"
fi

echo "All good."
