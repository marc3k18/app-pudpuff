#!/bin/bash
# Vérification avant publication de Pu d'Puff! (repris de Tchin) : syntaxe, essais des chiffres, versions,
# secrets dans git, configuration du serveur, test de fumée sur Apache local, Tchin toujours en vie.
# Usage : bash bin/verifier.sh   (en root : les essais créent une base jetable pudpuff_test)
# Sort avec un code non nul au premier échec.
set -uo pipefail
cd "$(dirname "$0")/.." || exit 1
APP=$(pwd)
BASE=http://127.0.0.1:8080
HOST="Host: pudpuff.kaifi.ca"
TMP=$(mktemp -d)
trap 'rm -rf "$TMP"' EXIT

if [ "${1:-}" = "-h" ] || [ "${1:-}" = "--help" ]; then
    printf 'Usage : bash bin/verifier.sh\nDoit finir par « Tout est beau. ».\n'
    exit 0
fi

ok() { printf '  ok    %s\n' "$*"; }
ko() { printf '  ÉCHEC %s\n' "$*" >&2; exit 1; }
req() { curl -s -m 15 -o "$TMP/b" -D "$TMP/h" -w '%{http_code}' -H "$HOST" "$BASE$1"; }
attend() {
    local c; c=$(req "$1")
    [ "$c" = "$2" ] || ko "$1 répond $c au lieu de $2"
    ok "$1 répond $2"
}

echo "1. Syntaxe et essais"
n=0
while IFS= read -r -d '' f; do
    out=$(php -l "$f" 2>&1) || ko "$f : $out"
    n=$((n + 1))
done < <(find "$APP/public" "$APP/src" "$APP/bin" "$APP/tests" -name '*.php' -print0)
ok "php -l sur $n fichiers"
# node est installé depuis la version 1.1.0 (paquet Debian nodejs, R43) : son absence est un échec
command -v node >/dev/null || ko "node absent : installe le paquet nodejs pour vérifier le JavaScript"
nj=0
while IFS= read -r -d '' f; do
    node --check "$f" 2>"$TMP/e" || ko "$f : $(head -3 "$TMP/e")"
    nj=$((nj + 1))
done < <(find "$APP/public" -name '*.js' -print0)
ok "node --check sur les fichiers JavaScript ($nj)"
if command -v shellcheck >/dev/null; then shellcheck "$APP/bin/verifier.sh" || ko "shellcheck bin/verifier.sh"; ok "shellcheck"; fi
bash -n "$APP/bin/verifier.sh" || ko "syntaxe de bin/verifier.sh"
php "$APP/tests/run.php" > "$TMP/t" 2>&1 || ko "essais des chiffres : $(cat "$TMP/t")"
ok "essais : $(tail -1 "$TMP/t")"
if [ "$(id -u)" = 0 ]; then
    php "$APP/tests/e2e.php" > "$TMP/e2e" 2>&1 || ko "essais de bout en bout : $(cat "$TMP/e2e")"
    ok "bout en bout (base jetable) : $(tail -1 "$TMP/e2e")"
fi

echo "2. Hygiène du dépôt"
bak=$(find "$APP/public" "$APP/src" "$APP/bin" -name '*.bak*' -print -quit)
[ -z "$bak" ] || ko "copie de sauvegarde trouvée : $bak"
ok "aucun fichier .bak"
if git -C "$APP" ls-files -z | xargs -0 grep -lE '^(DB_PASS|VAPID_PRIVATE_B64)=.+|BEGIN (EC |RSA )?PRIVATE KEY' 2>/dev/null | grep -q .; then ko "un secret semble suivi par git"; fi
ok "aucun secret dans les fichiers suivis par git"
if grep -rlP '[\x{2013}\x{2014}]' "$APP/src" "$APP/public" "$APP/bin" "$APP/db" "$APP/docs" "$APP/README.md" 2>/dev/null | grep -q .; then ko "tiret long ou moyen trouvé : $(grep -rlP '[\x{2013}\x{2014}]' "$APP/src" "$APP/public" "$APP/bin" "$APP/db" "$APP/docs" "$APP/README.md" | head -3)"; fi
ok "aucun tiret long ni moyen"
# R14 : le mot « sauvé » ne s'affiche plus nulle part (les noms internes sauve, sauves restent)
if grep -rniE --exclude=verifier.sh "sauvée?s?\b" "$APP/src" "$APP/public" "$APP/bin" "$APP/db/schema.sql" "$APP/db/depart.sql" | grep -q .; then ko "le mot sauvé est encore affiché : $(grep -rniE --exclude=verifier.sh "sauvée?s?\b" "$APP/src" "$APP/public" "$APP/bin" "$APP/db/schema.sql" "$APP/db/depart.sql" | head -3)"; fi
ok "vocabulaire de l'argent : aucun « sauvé » à l'écran"
if grep -rnE "include|require" "$APP/src" "$APP/public" "$APP/bin" | grep -vE "__DIR__|require_once __DIR__" | grep -E "/var/www/(tchin|picsou)|aqara" | grep -q .; then ko "un fichier inclut une autre application"; fi
ok "cloisonnement : aucun include hors de /var/www/pudpuff"

echo "3. Versions des fichiers statiques"
vcss=$(grep -oP "const VERSION_CSS = \K[0-9]+" "$APP/src/vues.php")
vjs=$(grep -oP "const VERSION_JS = \K[0-9]+" "$APP/src/vues.php")
grep -qF "/app.css?v=$vcss'" "$APP/public/sw.js" || ko "app.css?v=$vcss absent de public/sw.js"
grep -qF "/app.js?v=$vjs'" "$APP/public/sw.js" || ko "app.js?v=$vjs absent de public/sw.js"
ver=$(grep -oP "const APP_VERSION = '\K[^']+" "$APP/src/changelog.php")
grep -qF "pudpuff-v$ver'" "$APP/public/sw.js" || ko "le CACHE de public/sw.js ne contient pas pudpuff-v$ver"
ok "app.css?v=$vcss, app.js?v=$vjs et pudpuff-v$ver concordent"

echo "4. Configuration du serveur"
if [ "$(id -u)" = 0 ]; then
    apache2ctl configtest >/dev/null 2>&1 || ko "apache2ctl configtest"
    php-fpm8.6 -t >/dev/null 2>&1 || ko "php-fpm8.6 -t"
    ok "apache2ctl configtest et php-fpm8.6 -t"
    for p in deploy/apache/pudpuff.conf:/etc/apache2/sites-available/pudpuff.conf deploy/php/pudpuff.conf:/etc/php/8.6/fpm/pool.d/pudpuff.conf deploy/cron/pudpuff:/etc/cron.d/pudpuff; do
        cmp -s "${p%%:*}" "${p#*:}" || ko "${p%%:*} diffère de ${p#*:} (recopier la configuration réelle)"
    done
    ok "copies de deploy/ à jour"
    g=$(mariadb -N -e "SHOW GRANTS FOR 'pudpuff'@'localhost'" | grep -F '`pudpuff`.*')
    [ "$g" = 'GRANT SELECT, INSERT, UPDATE, DELETE ON `pudpuff`.* TO `pudpuff`@`localhost`' ] || ko "droits MariaDB inattendus : $g"
    ok "compte MariaDB limité à SELECT, INSERT, UPDATE, DELETE"
fi

echo "5. Test de fumée"
attend /connexion 200
c=$(req /)
[ "$c" = 302 ] || ko "/ répond $c au lieu de 302"
grep -qiE '^location: (https?://[^/]+)?/connexion' "$TMP/h" || ko "/ ne redirige pas vers /connexion"
ok "/ redirige vers /connexion"
c=$(req /api/etat)
[ "$c" = 401 ] || ko "/api/etat sans connexion répond $c au lieu de 401"
ok "/api/etat sans connexion : 401"
# R32 : nouvelles adresses (sans connexion : vers /connexion) et anciennes (/progres, /achats, /plan)
for u in /suivi /argent /parcours /progres /achats /plan; do
    c=$(req "$u")
    [ "$c" = 302 ] || ko "$u répond $c au lieu de 302"
done
ok "/suivi, /argent, /parcours et les anciennes adresses répondent"
attend /manifest.webmanifest 200
grep -qF "\"name\":\"Pu d'Puff!\"" "$TMP/b" || ko "le manifeste n'a pas le nom Pu d'Puff!"
ok "manifeste : Pu d'Puff!"
attend /sante 200
[ "$(cat "$TMP/b")" = ok ] || ko "/sante ne répond pas ok"
! grep -qi '^set-cookie' "$TMP/h" || ko "/sante envoie un cookie"
ok "/sante répond ok, sans cookie"
for f in /app.css /app.js /sw.js /bricolage.woff2 /logo.webp /icon-192.png /icon-512.png /maskable-512.png /favicon-48.png /badge-96.png; do attend "$f" 200; done
c=$(req /connexion)
grep -qi "^content-security-policy: default-src 'self'" "$TMP/h" || ko "CSP absente"
grep -qi "script-src 'self';" "$TMP/h" || ko "CSP : script-src n'est pas 'self' seulement"
ok "CSP stricte présente"
c=$(curl -s -m 10 -o /dev/null -w '%{http_code}' -H "$HOST" -H 'Origin: https://exemple.com' -X POST "$BASE/connexion")
[ "$c" = 403 ] || ko "POST d'une autre origine répond $c au lieu de 403"
ok "POST d'une autre origine refusé (403)"

echo "6. Fichiers non autorisés refusés"
t="$APP/public/zz-verif-$$.php.bak"
printf '<?php // essai\n' > "$t"
c=$(req "/$(basename "$t")")
rm -f "$t"
[ "$c" = 403 ] || [ "$c" = 404 ] || ko "un fichier .bak dans public/ répond $c"
ok "un fichier .bak dans public/ répond $c"
for f in /../src/bootstrap.php /.git/config /db/schema.sql; do c=$(req "$f"); [ "$c" != 200 ] || ko "$f est servi"; done
ok "code, dépôt git et schéma non servis"

echo "7. Les voisins vont bien"
c=$(curl -s -m 10 -H 'Host: tchin.kaifi.ca' "$BASE/sante")
[ "$c" = ok ] || ko "Tchin /sante ne répond pas ok"
ok "Tchin /sante répond ok"

echo "Tout est beau."
