# Skills lus pour Pu d'Puff! (preuve de lecture, section 14.2 du plan)

Lus le 25 novembre 2026 par Opus, avant toute ligne de code, avec `lister_skills` et `lire_skill` (MCP kaifi-home-app), après /opt/kaifi/README.md et /var/www/tchin/README.md.
Pour chaque skill : trois règles tirées de son texte, et l'endroit où elles s'appliquent dans Pu d'Puff!.
Ordre en cas de conflit (plan, 14.2.7) : documentation officielle du produit, puis le plan, puis le skill le plus prudent. La sécurité n'est jamais sacrifiée.

Les skills de revue (security-reviewer, sharp-edges, semgrep) sont lus à l'étape 8 et ajoutés plus bas à ce moment-là.

## 1. linux-site-deployment

1. « Validate web server config and TLS before making the site live » et « Reloading without Nginx/Apache syntax validation. Fix: block reload on any config-test failure. » : chaque changement du vhost `pudpuff.conf` ou du pool passe par `apache2ctl configtest` et `php-fpm8.6 -t` avant le rechargement, dans `bin/verifier.sh` et à la main.
2. « Copying secrets into the repository or web root. Fix: use the authorised runtime secret source outside served paths. » : les secrets sont dans /etc/pudpuff/pudpuff.env seulement; le dépôt n'a qu'un modèle sans valeurs (`deploy/pudpuff.env.exemple`).
3. « Declaring success from a local 200 alone. Fix: test DNS, TLS, redirects, assets, backend health, and the external URL » : à l'étape 9, on vérifie https://pudpuff.kaifi.ca/sante de l'extérieur (DNS, TLS de Cloudflare, fichiers statiques), pas seulement le curl local sur 127.0.0.1:8080.
Note : le skill parle surtout de Nginx, certbot et RHEL, et demande d'arrêter sans autorisation de mise en ligne. Le README du serveur a priorité (Apache seul derrière cloudflared, TLS chez Cloudflare) et le plan vaut l'autorisation (14.2.6).

## 2. linux-webstack

1. « Validate configs before reload every time. » : même règle que plus haut, appliquée aussi au pool PHP-FPM (`php-fpm8.6 -t`).
2. « Verify with real request behavior, not just successful daemon restarts. » : après chaque rechargement d'Apache ou de PHP-FPM, curl sur /sante de Pu d'Puff! et de Tchin (plan 14.4).
3. « Restarting every web service at once. Fix: trace the request and isolate the first failing hop. » : on fait des `reload` ciblés (apache2, php8.6-fpm), jamais de redémarrage global du serveur partagé.

## 3. linux-service-management

1. « Status and logs come before restart loops. » : en cas d'erreur, lire /var/log/php/pudpuff-error.log et /var/log/apache2/pudpuff-error.log avant toute action.
2. « Prefer reloads when safe and supported. » (`php8.3-fpm`: « reload finishes active requests ») : `systemctl reload php8.6-fpm` et `reload apache2`, pas `restart`, pour ne pas couper Tchin.
3. « Treating active (running) as application health. Fix: probe the service's real socket, protocol, or job outcome. » : le cron de Pu d'Puff! écrit son résultat dans /var/log/pudpuff-cron.log, et la route /sante interroge vraiment la base.

## 4. linux-mysql-mariadb

1. « Passing database passwords on the command line. Fix: use socket auth or a protected option file. » : les migrations se font en root par socket (`mariadb pudpuff < fichier`), jamais avec `-p` en clair.
2. « Leaving anonymous users ... Correction: remove them before exposure and verify grants. » appliqué au moindre privilège : le compte `pudpuff`@`localhost` est ramené à SELECT, INSERT, UPDATE, DELETE après la création du schéma (plan 11.1), et on vérifie avec SHOW GRANTS.
3. « A backup you have not test-restored is not a backup. » : à l'étape 9, le dump de pudpuff produit par `sauvegarde-bd` est relu (gunzip -t et lecture du contenu), pas seulement listé.

## 5. mariadb-features

1. « Server context ... Do not treat 12.x / 13.0 items as available on 11.8 » : la version réelle de MariaDB est constatée à l'étape 2 avant d'utiliser une fonction récente (les README disent 12.3 et 11.8). Le code n'utilise que des fonctions de 10.5 et moins pour rester portable.
2. « Command-Line Tool Names (10.5+) ... Always generate the current names » : scripts et documentation utilisent `mariadb` et `mariadb-dump`, pas `mysql` et `mysqldump`.
3. « Default Unicode collation ... utf8mb4 » et `INSERT ... RETURNING` (10.5+) : tables en utf8mb4 (les phrases contiennent des accents et des émojis possibles); RETURNING est permis mais on garde `lastInsertId()` de PDO, plus simple et identique partout.

## 6. sql-pro

1. « MUST NOT DO: Use SELECT * in production queries » : toutes les requêtes nomment leurs colonnes.
2. « Use EXISTS over COUNT for existence checks » : vérifications d'existence (journée déjà créée, envoi déjà fait) par EXISTS ou par une clé unique avec INSERT IGNORE.
3. « Create covering indexes for frequent queries » et « Handle NULLs explicitly » : index (jour_logique, supprimee) sur `cigarettes`, clé unique sur l'identifiant d'événement, et COALESCE sur les sommes (une journée sans cigarette donne 0, pas NULL).

## 7. php-pro

1. « Declare strict types (declare(strict_types=1)) » et « Use type hints for all properties, parameters, returns » : chaque fichier PHP de Pu d'Puff! commence par `declare(strict_types=1);` et les fonctions de calcul sont entièrement typées.
2. « Hardcode configuration (use .env) » (MUST NOT) : les secrets viennent de /etc/pudpuff/pudpuff.env, et tous les chiffres métier viennent de la table `reglages` (plan section 10).
3. « Mix business logic with controllers » (MUST NOT) et « Deploy without running tests » : les calculs sont dans `src/calc.php`, des fonctions pures sans base ni HTML, testées par `tests/run.php`. Les routes ne font qu'appeler ces fonctions. Écart assumé : pas de PHPStan ni PHPUnit, parce que le plan interdit Composer; les essais maison de Tchin sont repris.

## 8. secure-code-guardian

1. « Hash passwords with bcrypt/argon2 » : `password_hash(..., PASSWORD_ARGON2ID)`.
2. « Implement rate limiting on auth endpoints » et « Log security events (failed auth ...) » : table `tentatives` avec délai croissant, journal des échecs dans le journal PHP de l'appli, sans le mot de passe.
3. « Set security headers (CSP, HSTS, X-Frame-Options) » et « Expose sensitive data in logs or error responses » (MUST NOT) : CSP stricte sans script en ligne en plus des en-têtes communs du serveur, messages d'erreur génériques, `display_errors` coupé dans le pool.

## 9. linux-secrets

1. « Credential files are mode 0600, owned by the process that needs them. » : /etc/pudpuff/pudpuff.env reste 640 root:pudpuff (convention du serveur, lisible par le pool seulement), et la clé privée VAPID y est.
2. « Credentials never live in a git-tracked file in plain text. Secret scanning is a pre-commit requirement. » : `bin/verifier.sh` cherche des motifs de secrets (DB_PASS=, VAPID_PRIVATE=, clés PEM) dans les fichiers suivis par git et échoue s'il en trouve.
3. « Printing secret values into logs or evidence. Fix: record identifiers ... only. » : le script de lien d'accès affiche le lien une seule fois à l'écran et ne l'écrit nulle part; la base ne garde que le hachage du jeton. Aucun mot de passe dans le rapport.

## 10. linux-bash-scripting

1. « set -uo pipefail ... Never set -e » : les scripts `bin/*.sh` de Pu d'Puff! utilisent `set -uo pipefail` et gèrent les erreurs attendues explicitement. Écart noté : `nouvelle-app` du serveur utilise `set -e`, on n'y touche pas.
2. « Quote every variable » et « printf over echo » : appliqué dans `bin/verifier.sh` et `bin/lien-acces.sh`.
3. « Exit codes matter: 0 success, 1 generic failure, 2 usage/flag error ... » et « Help text must be complete » : les scripts répondent à `--help` et sortent avec 2 sur un mauvais argument. common.sh du dépôt linux-skills n'est pas installé sur le serveur : les scripts restent autonomes et courts.

## 11. linux-log-management

1. « Use time-bounded inspection instead of dumping entire logs. » : diagnostic avec `tail -n` ou `--since`, jamais le journal complet.
2. « Keep rotation and retention changes deliberate. » : une seule règle logrotate ajoutée, /etc/logrotate.d/pudpuff pour /var/log/pudpuff-cron.log (hebdomadaire, 8 copies), validée avec `logrotate -d`.
3. « Publishing raw secrets or tokens. Fix: redact values » : le journal du cron et les journaux d'erreur n'écrivent jamais un jeton, une adresse d'abonnement push complète ni une clé.

## 12. cloudflare-one

1. « If account access is available, inspect existing resources before proposing or making changes » : la configuration complète du tunnel kaifi-home-app est relue avant l'ajout de pudpuff.kaifi.ca (plan 11.6).
2. « Propose the change set with prerequisites, validation, and rollback. » : un seul changement (une règle d'entrée avant la règle 404, plus un CNAME), validé par tchin.kaifi.ca qui répond encore; retour arrière : retirer cette règle.
3. « Never guess ... API request bodies. Retrieve the current schema/docs and existing account objects. » : le corps de la requête de configuration du tunnel est construit à partir de la configuration lue, en gardant toutes les autres règles telles quelles. Pas de Cloudflare Access ici, par décision de Marc (décision 9).

## 13. cloudflare

1. « Connect an existing server to Cloudflare: Cloudflare Tunnel » : Pu d'Puff! est publié seulement par le tunnel existant, aucun port ouvert.
2. « Preserve the project's architecture and make the smallest change that satisfies the request. » : pas de Worker, pas de nouveau produit; seulement une règle de tunnel et un CNAME proxifié.
3. « 520 to 526 are Cloudflare pages for a failed origin connection ... Start at the origin » : si l'adresse publique répond 502 ou 530, diagnostic d'abord à l'origine (curl local avec Host: pudpuff.kaifi.ca), puis la règle du tunnel.

## 14. linux-disaster-recovery

1. « Restore the smallest correct scope first when possible. » : la fiche du projet documente la restauration de la base pudpuff seule à partir de /var/backups/apps/pudpuff, sans toucher aux autres applications.
2. « Restoring over live data without confirmation. Fix: record authority, target, impact, and before-state backup. » : la remise à zéro de l'Administration produit un export CSV juste avant et demande une confirmation dans l'appli (plan section 10).
3. « Choosing the latest backup blindly. Fix: select a verified point before the incident » : la fiche indique comment choisir le dump du jour (N = jour de la semaine) et prendre un dump de l'état actuel avant de restaurer.

## 15. Frontend Design (skill Anthropic du compte claude.ai)

Lu dans claude.ai (skill `frontend-design`), absent du serveur.
1. « Ground your designs in the subject matter » : l'identité part du logo de Marc (cigarette en lunettes fumées, cercle d'interdiction rouge, lettrage brossé blanc et orange, fond noir) : couleurs et formes tirées de lui, rangée de cigarettes illustrées comme élément central.
2. « Spend your boldness in one place. » : l'audace est dans le grand compteur du jour et la rangée de cigarettes; le reste (achats, réglages, stats) reste sobre et discipliné.
3. Liste des marques d'une page générée à éviter (étiquettes en majuscules espacées, « A · B · C », flèches ajoutées aux boutons, cartes identiques avec la même ombre) et « A CTA says exactly what happens when it is used » : boutons nommés par l'action (« J'en ai fumé une », « Annuler la dernière »), mêmes mots dans les confirmations, aucun tiret long ni moyen.
Skills Web Design Guidelines et UI UX Pro Max : non installés, non cherchés, non lus.

## 16. security-reviewer (étape 8)

1. « Check authentication/authorization first » : revue de l'aiguillage `public/index.php` : seules /sante, le manifeste, les icônes, /connexion, /acces/JETON et /cle/connexion/* répondent sans connexion; tout le reste exige `compte()`, et /api/* répond 401 en JSON.
2. « Run automated tools before manual review » : semgrep a tourné le 25 novembre 2026 (voir 18 et docs/semgrep.md); `bin/verifier.sh` fait les vérifications automatiques possibles (syntaxe, secrets dans git, CSP, origine, fichiers servis), puis revue manuelle.
3. « Include remediation for each finding » : chaque point trouvé a été corrigé dans le même commit (voir le rapport final) : messages de la base masqués (503), événements trop anciens refusés, dimensions d'image limitées.

## 17. sharp-edges (étape 8)

1. « Dangerous Defaults ... What happens with timeout=0? max_attempts=0? » : chaque réglage numérique de l'Administration a un minimum et un maximum (`REGLAGES_DEFS`); durée de connexion bornée de 1 à 30 jours, tentatives au moins 3, durée de cartouche au moins 1.
2. « Silent Failures ... Errors that don't surface » : une erreur de base pendant l'envoi de la file répond 503 au lieu d'un faux succès, pour que le téléphone garde ses événements.
3. « Stringly-Typed Security » : les noms de tables et de colonnes de l'Administration viennent de listes constantes (`LISTES`), jamais de la requête; les liens externes doivent commencer par https://.

## 18. semgrep (étape 8)

1. « Always use --metrics=off » : appliqué. semgrep 1.187.0 est installé dans /opt/semgrep (venv, avec l'accord de Marc du 25 novembre 2026) et toutes les commandes passent par run-scans.sh du skill, qui ajoute --metrics=off.
2. « User must approve the scan plan » : Marc a donné son go. Plan : p/security-audit, p/secrets, p/php, p/phpcs-security-audit, p/javascript et les règles de Trail of Bits, elttam, kondukto, dotta et Apiiro.
3. « Report what did not run » : les 10 analyses ont tourné. Celle d'elttam est partielle : ses règles Java ne se compilent pas, ce qui ne touche pas un projet en PHP et JavaScript. Le détail du tri est dans docs/semgrep.md.
