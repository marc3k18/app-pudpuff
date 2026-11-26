# Skills lus pour la version 1.1.0

Lus le 25 novembre 2026, avant toute ligne de code de la version 1.1.0, avec `lister_skills` puis `lire_skill` (MCP kaifi-home-app), et le skill Frontend Design du compte claude.ai.
Ordre en cas de conflit (plan de correction, section 5) : documentation officielle du produit, puis le plan, puis le skill le plus prudent.

Pour chaque skill : trois règles tirées de son texte, et l'endroit où elles s'appliquent dans ce travail.

## php-pro

1. « Declare strict types » et « type hints for all properties, parameters, returns ». Chaque nouvelle fonction (calc.php, donnees.php, routes) garde `declare(strict_types=1)` et des types sur les paramètres et les retours : `lundi_de(string, int): string`, `resume_periode(...): array`, `transaction(callable): mixed`.
2. « Mix business logic with controllers » est interdit. Toute règle de chiffres (semaine, régularité, argent par période, messages, badges) va dans src/calc.php en fonction pure, et les routes ne font qu'afficher.
3. « Deploy without running tests and static analysis » est interdit. Chaque lot finit par tests/run.php et bin/verifier.sh. Écart assumé : le skill demande PHPStan niveau 9, Composer et PSR-12. Le plan l'exclut (décision 6 : pas de PHPStan, aucune librairie). La vérification passe par `php -l`, les essais et `node --check`.

## sql-pro

1. « Use set-based operations over row-by-row processing ». La semaine et l'historique des 12 semaines se calculent en une seule requête qui joint plan_jours et le compte des cigarettes par jour, pas une requête par jour.
2. « Use EXISTS over COUNT for existence checks ». R39 (élément de liste déjà utilisé) teste `EXISTS (SELECT 1 FROM cigarettes WHERE declencheur_id = ?)`.
3. « Handle NULLs explicitly in comparisons and aggregations ». `COALESCE(SUM(prix_total_cents), 0)` pour « Payé en achats », `COALESCE(c.n, 0)` pour un jour sans cigarette, et les colonnes `declencheur_id` et `note` de `ecarts` testées avec `IS NULL` (R28).

## secure-code-guardian

1. « Implement rate limiting on auth endpoints ». R45 : frein global sur le formulaire nom et mot de passe, en plus du frein par adresse, réglable dans `REGLAGES_DEFS`.
2. « Validate and sanitize all user input before use ». Chaque nouvelle route POST (`/plan/ajuster`, `/ecart/note`, `/parcours/plan-declencheur`, `/parcours/date-arret`, `/parcours/preparation`) borne ses valeurs : delta limité à -1 ou +1, textes coupés à la longueur de la colonne, identifiants vérifiés en base.
3. « Expose sensitive data in logs or error responses » est interdit. R44 efface les données du téléphone à la déconnexion (Clear-Site-Data). Les messages d'erreur à l'écran restent simples; le détail va au journal.

## mariadb-features

1. Version réelle constatée : MariaDB 12.3.4. Les fonctions utilisées existent toutes sur cette version (le skill rappelle de nommer la version minimale).
2. « Use ALGORITHM=INSTANT explicitly when you need to guarantee a metadata-only change ». Les ajouts de colonnes (R20, R25, R28) passent par `ALTER TABLE ... ADD COLUMN IF NOT EXISTS`, qui reste rejouable; le changement d'ENUM de `badges.type` (R26) est essayé sur une copie de la base avant la vraie.
3. « Atomic DDL » (10.6+) et `innodb_snapshot_isolation` actif par défaut. Les transactions de R10 restent courtes (une action de l'usager) pour éviter les conflits d'écriture; un DDL ne se fait jamais dans une transaction de l'appli.

## linux-mysql-mariadb

1. « A backup you have not test-restored is not a backup ». Le dump de départ (/root/pudpuff-avant-1.1.0-20261125.sql.gz) est relu, et la marche arrière du rapport donne la commande exacte de restauration.
2. « Passing database passwords on the command line » est interdit. Les migrations et les essais passent par le socket en root (`mariadb pudpuff < ...`), sans mot de passe.
3. « Restore into an isolated instance, reconcile objects and row counts ». Après chaque migration : comparaison des lignes de départ de cigarettes, plan_jours, achats, comptes et cles_acces (script /root/pudpuff-controle.sh), et R42 est essayé sur une copie de la base avant la vraie.

## linux-webstack

1. « Validate configs before reload every time ». `apache2ctl configtest` et `php-fpm8.6 -t` avant chaque rechargement (vhost pour R36).
2. « Verify with real request behavior, not just successful daemon restarts ». Après chaque rechargement : `curl` sur /sante de Pu d'Puff! et de Tchin, puis le test de fumée de bin/verifier.sh.
3. « Restarting every web service at once » est un anti-modèle. Seul `systemctl reload apache2` est fait quand le vhost de Pu d'Puff! change; aucun redémarrage de MariaDB ni de PHP-FPM n'est nécessaire.

## linux-bash-scripting

1. « set -uo pipefail » et jamais `set -e`. bin/verifier.sh garde cette entête quand j'y ajoute les nouvelles adresses et `node --check`.
2. « Quote every variable ». Toutes les variables ajoutées au script sont entre guillemets, et les boucles lisent avec `IFS= read -r`.
3. « Every script passes shellcheck » et `bash -n`. bin/verifier.sh passe `bash -n` à chaque exécution (déjà dans le script); shellcheck est lancé s'il est installé, et le rapport dit s'il ne l'est pas.

## security-reviewer

1. « Check authentication/authorization first ». La revue finale commence par les nouvelles routes : toutes passent après le contrôle de connexion de public/index.php, et tout POST passe par `verifier_origine()`.
2. « Run automated tools before manual review » puis « Skip manual review » est interdit. Semgrep d'abord, puis lecture des changements (XSS : tout texte de la base passe par `e()` côté serveur et `textContent` côté téléphone).
3. « Provide specific file/line locations » et « Include remediation for each finding ». Les résultats de semgrep et de la revue sont triés ligne par ligne dans docs/semgrep.md.

## sharp-edges

1. « Zero/empty/null: What happens with 0? ». Objectif à 0 : la semaine, le pourcentage et la moyenne nécessaire ne divisent jamais par zéro (essais). `max_tentatives_global` à 0 ne doit pas désactiver le frein : borne minimale dans `REGLAGES_DEFS`.
2. « Silent failures ». R11 : un événement refusé par le serveur s'affiche dans le bandeau au lieu de disparaître. Une suppression d'élément de liste refusée (R39) le dit à l'écran.
3. « Configuration cliffs ». R45 : le frein global ne touche jamais la clé d'accès, pour qu'un attaquant ne puisse pas bloquer Marc. R44 : l'avertissement de déconnexion dit qu'il reste des saisies non envoyées.

## semgrep

1. « Always use --metrics=off ». Toutes les analyses passent par run-scans.sh avec --metrics=off.
2. « Report what did not run » : les jeux de règles en échec ou sautés sont écrits dans docs/semgrep.md.
3. « User must approve the scan plan ». L'approbation de Marc est déjà donnée par le plan de correction (section 5.5 : mêmes jeux de règles que docs/semgrep.md). Je ne change pas la liste.

## Frontend Design (compte claude.ai)

1. « Spend your boldness in one place ». Le moment fort reste le compteur avec la barre oblique rouge. Les nouvelles jauges (semaine, cartouche), l'argent et l'historique restent sobres, sans cartes arrondies identiques ni ombres.
2. « Visual structure is information ». Pas de numéros décoratifs; les hachures du dépassement (R29, R35) portent l'information au lieu de la couleur seule. Pas d'étiquettes en majuscules espacées au-dessus des blocs.
3. « Write from the end user's perspective » et « an action keeps the same name through the whole flow ». « Retirer » produit « Cigarette de 14 h 05 retirée. Rétablir »; « Je suis prêt à baisser d'une » produit « À partir de demain : 13 par jour ». Qualité de base : focus visible au clavier (R34), mouvement réduit respecté, contrastes calculés.
