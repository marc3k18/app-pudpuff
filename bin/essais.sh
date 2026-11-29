#!/bin/bash
# Essais du code de Pu d'Puff! : syntaxe, essais des chiffres, essais de bout en bout, versions des fichiers statiques.
# Lancé par « projet-git commit pudpuff » et « projet-git publier pudpuff » dans la copie de travail (/root/travail/pudpuff).
# Ne teste que les fichiers du dossier où il se trouve : aucune requête sur l'application en ligne, et la vraie base
# « pudpuff » n'est jamais touchée (base jetable pudpuff_test, serveur intégré de PHP sur 127.0.0.1:8099).
# La vérification de l'application en ligne, c'est bin/verifier.sh, après la publication.
# Usage (en root) : bash bin/essais.sh   (finit par « Essais réussis. », code de sortie non nul au premier échec)
set -uo pipefail
cd "$(dirname "$0")/.." || exit 1
ok() { printf '  ok    %s\n' "$*"; }
ko() { printf '  ÉCHEC %s\n' "$*" >&2; exit 1; }
[ "$(id -u)" = 0 ] || ko "à lancer en root (base jetable pudpuff_test)"

echo "1. Syntaxe"
n=0
while IFS= read -r -d '' f; do
    out=$(php -l "$f" 2>&1) || ko "$f : $out"
    n=$((n + 1))
done < <(find public src bin tests -name '*.php' -print0)
[ "$n" -gt 0 ] || ko "aucun fichier PHP trouvé"
ok "php -l sur $n fichiers"
command -v node >/dev/null || ko "node absent : installe le paquet nodejs pour vérifier le JavaScript"
while IFS= read -r -d '' f; do node --check "$f" 2>/dev/null || ko "syntaxe JavaScript : $f"; done < <(find public -name '*.js' -print0)
ok "node --check sur les fichiers JavaScript"
bash -n bin/verifier.sh || ko "syntaxe de bin/verifier.sh"

echo "2. Essais"
out=$(php tests/run.php 2>&1) || ko "essais des chiffres : $out"
! printf '%s\n' "$out" | grep -qE '(Notice|Warning|Deprecated):' || ko "avertissement PHP pendant les essais : $(printf '%s\n' "$out" | grep -m3 -E '(Notice|Warning|Deprecated):')"
ok "essais des chiffres : $(printf '%s\n' "$out" | tail -1)"
out=$(php tests/e2e.php 2>&1) || ko "essais de bout en bout : $out"
! printf '%s\n' "$out" | grep -qE '(Notice|Warning|Deprecated):' || ko "avertissement PHP pendant le bout en bout : $(printf '%s\n' "$out" | grep -m3 -E '(Notice|Warning|Deprecated):')"
ok "bout en bout (base jetable) : $(printf '%s\n' "$out" | tail -1)"

echo "3. Versions des fichiers statiques"
vcss=$(grep -oP "const VERSION_CSS = \K[0-9]+" src/vues.php)
vjs=$(grep -oP "const VERSION_JS = \K[0-9]+" src/vues.php)
grep -qF "/app.css?v=$vcss'" public/sw.js || ko "app.css?v=$vcss absent de public/sw.js"
grep -qF "/app.js?v=$vjs'" public/sw.js || ko "app.js?v=$vjs absent de public/sw.js"
ver=$(grep -oP "const APP_VERSION = '\K[^']+" src/changelog.php)
[ -n "$ver" ] || ko "APP_VERSION introuvable dans src/changelog.php"
grep -qF "pudpuff-v$ver'" public/sw.js || ko "le CACHE de public/sw.js ne contient pas pudpuff-v$ver"
ok "app.css?v=$vcss, app.js?v=$vjs et pudpuff-v$ver concordent"

echo "Essais réussis."
