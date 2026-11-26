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
