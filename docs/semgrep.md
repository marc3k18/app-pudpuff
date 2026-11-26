# Analyse semgrep du 25 novembre 2026

semgrep 1.187.0, lancé avec run-scans.sh du skill semgrep (--metrics=off), sur /var/www/pudpuff.
Résultats bruts : /root/static_analysis_semgrep_1 (scans.json et raw/).

| Analyse | Résultats |
|---|---|
| p/secrets | 0 |
| p/security-audit | 0 |
| p/php | 2 |
| p/phpcs-security-audit | 0 |
| p/javascript | 0 |
| Trail of Bits | 0 |
| elttam (partielle : règles Java illisibles, sans effet sur PHP et JS) | 0 |
| kondukto | 0 |
| dotta | 7 |
| Apiiro | 10 |

## Tri, ligne par ligne

Aucun vrai problème. Rien n'a été modifié dans le code.

- **tainted-sql-string et sql-injection-php-potential** (src/routes/admin.php 160, 171, 173, 183, 215, 245; src/donnees.php 666) : le nom de table vient de LISTES, TABLES_EXPORT ou TABLES_DONNEES, des constantes. Dans l'Administration, le nom pris dans l'adresse doit être une clé de LISTES (isset) et les noms de colonnes sont les clés de LISTES, jamais celles de $_POST. Les valeurs passent toujours par des paramètres liés (?). Faux positifs.
- **php-obfuscation-declarations** (src/bootstrap.php 46, src/push.php 52, src/routes/admin.php 156 et 182, src/routes/plan.php 119, src/webauthn.php 193) : la règle prend la déstructuration [$a, $b] = ... pour du code caché. Faux positifs.
- **generic-one-liners** (src/routes/admin.php 305, src/routes/jour.php 223, src/routes/plan.php 88, src/vues.php 31) : longues lignes de gabarit HTML ou de tracés SVG. Faux positifs.

# Analyse semgrep du 26 novembre 2026 (version 1.1.0)

semgrep 1.187.0, run-scans.sh du skill semgrep (--metrics=off), mêmes analyses que le 25 (/root/pudpuff-rulesets.json), sur l'arbre de travail de la 1.1.0.
Résultats bruts : /root/static_analysis_semgrep_2 (scans.json et raw/).

| Analyse | Résultats |
|---|---|
| p/secrets | 0 |
| p/security-audit | 0 |
| p/php et p/phpcs-security-audit | 2 (voir la note) |
| p/javascript | 0 |
| Trail of Bits | 0 |
| elttam (partielle, comme le 25) | 0 |
| kondukto | 0 |
| dotta | 7 |
| Apiiro | 14 |

Note : dans run-scans.sh, les deux analyses PHP ont lu 0 fichier sur l'arbre de travail. Elles ont été relancées à la main
(`semgrep --metrics=off --config p/php --config p/phpcs-security-audit --severity WARNING --severity ERROR` sur src, bin, public, tests : 20 fichiers lus).

## Tri, ligne par ligne

Aucun vrai problème. Rien n'a été modifié dans le code à cause de ces résultats.

- **tainted-sql-string** (src/routes/admin.php 256 et 258) et **sql-injection-php-potential** (src/routes/admin.php 233, 256, 258, 268; src/donnees.php 873, 930) : noms de table et de colonne tirés de constantes (LISTES, TABLES_EXPORT, TABLES_DONNEES, REFERENCES_LISTES). Le nom de table pris dans l'adresse doit être une clé de LISTES; les valeurs passent par des paramètres liés. Faux positifs, les mêmes qu'avant aux numéros de ligne près.
- **php-obfuscation-declarations** (src/bootstrap.php 46, src/calc.php 590, src/push.php 52, src/routes/admin.php 225 et 267, src/routes/plan.php 124, src/webauthn.php 193) : déstructuration `[$a, $b] = ...`. Faux positifs.
- **generic-one-liners** (src/donnees.php 938, src/routes/admin.php 277 et 375, src/routes/jour.php 39 et 295, src/routes/plan.php 89, src/vues.php 34) : longues lignes de gabarit HTML, de tracés SVG ou de listes de tables. Faux positifs.

## Revue manuelle (security-reviewer et sharp-edges)

- Toutes les nouvelles routes POST sont derrière la connexion et le contrôle d'origine de public/index.php. Aucune nouvelle route publique, sauf le message de /connexion?sortie=1 (texte fixe).
- JavaScript : les textes venant de la base (déclencheurs, plans, moments) passent par textContent; les innerHTML ne reçoivent que des nombres et des dates produites par le serveur.
- Administration : bornes par colonne (R40) avant toute écriture; un élément utilisé ne se supprime pas (R39) et la base le refuse aussi (R42).
- Frein global (R45) : quelqu'un peut, en échouant exprès, retarder la connexion par mot de passe d'une minute à la fois. Accepté : la clé d'accès et le lien en ligne de commande ne sont jamais freinés.
- Déconnexion (R44) : Clear-Site-Data efface aussi l'inscription aux notifications de l'appareil; l'abonnement reste en base jusqu'à ce que le service de push le refuse.
- Aucun envoi de données vers un service externe n'a été ajouté.
