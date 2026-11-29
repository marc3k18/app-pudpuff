# Pu d'Puff!

L'appli de Marc pour diminuer, puis arrêter la cigarette : compteur du jour, rangée de cigarettes, envies et minuteur, méthodes de réduction, décompte de cartouche, semaine, argent (dépensé et économie), suivi, parcours vers l'arrêt et notifications. Version 1.1.0 (plan PU_DPUFF_CORRECTION_PLAN.md).
PWA pour Android, un seul usager, utilisable hors ligne. PHP sans framework, aucune librairie, aucune compilation. Plan de référence : PU_DPUFF_PLAN.md (projet « Infrastructure Maison »).
Fiche du serveur : /opt/kaifi/projets/pudpuff.md.

## Carte du code

| Fichier | Rôle |
|---|---|
| `public/index.php` | Point d'entrée, /sante, aiguillage vers `src/routes/*.php`, contrôle de connexion, jour 1 |
| `src/calc.php` | Toutes les règles de chiffres, en fonctions pures (jour logique, méthodes 0 A B C D F G H, horaire, cartouche, argent, séries, badges) |
| `src/donnees.php` | Lecture et écriture de la base, plan des jours (création, rattrapage, journée figée), saisie, achats, pauses, écarts |
| `src/bootstrap.php` | Secrets, base (`q()`, requêtes préparées), réglages, session, vérification de l'origine, tentatives |
| `src/vues.php` | Gabarit (`page()`), icônes, composants, graphiques SVG. CSP stricte, aucun script ni style en ligne |
| `src/routes/jour.php` | Écran principal, état du jour (`/api/etat`), file d'événements hors ligne (`/api/evenements`), jour 1, écart, bilan zéro |
| `src/routes/suivi.php`, `argent.php`, `plan.php` (Parcours), `plus.php`, `admin.php` | Les autres onglets et l'Administration. Les anciennes adresses `/progres`, `/achats` et `/plan` redirigent (302) |
| `src/webauthn.php`, `src/push.php` | Clés d'accès et Web Push : copies adaptées de Tchin |
| `src/images.php` | Logo et icônes avec GD |
| `bin/cron.php` | Cron à la minute : ligne du jour, rattrapage, notifications |
| `bin/lien-acces.php` | Lien d'accès à usage unique (création du compte, dépannage) |
| `bin/icones.php` | Refaire les icônes à partir d'un logo |
| `bin/essais.sh` | Essais du code dans la copie de travail (syntaxe, essais des chiffres, bout en bout, versions), lancés par `projet-git commit` et `projet-git publier` |
| `bin/verifier.sh` | Vérification de l'application en ligne, lancée par `projet-git publier` après la publication (doit finir par « Tout est beau. ») |
| `tests/run.php` | Essais des chiffres (plan 11.8), dont des scénarios complets sur une base jetable |
| `tests/e2e.php`, `tests/e2e/` | Essais de bout en bout : vraies requêtes HTTP sur le serveur intégré de PHP (port 8099) et la base jetable pudpuff_test, jamais la vraie base. Root seulement, lancés par bin/verifier.sh |
| `public/app.js`, `public/app.css`, `public/sw.js` | Interface, file IndexedDB, service worker |
| `db/schema.sql`, `db/depart.sql`, `db/migrations/` | Schéma, valeurs de départ, migrations (en root) |
| `deploy/` | Copies de la configuration du serveur (sans secret) |
| `docs/skills.md`, `docs/skills-1.1.md` | Preuve de lecture des skills et règles appliquées (1.0 et 1.1) |
| `docs/semgrep.md` | Analyses semgrep et leur tri |
| `docs/police-OFL.txt` | Licence de la police Bricolage Grotesque (servie en WOFF2 réduit aux caractères latins) |

## Publier un changement

Règle commune à tous les projets du serveur : /opt/kaifi/README.md, section « Git, la règle ». On ne modifie jamais un fichier directement dans /var/www/pudpuff.

1. Ouvrir la copie de travail : `/opt/kaifi/bin/projet-git travail pudpuff`, puis éditer dans /root/travail/pudpuff (en root).
2. Si app.js ou app.css change : monter `VERSION_JS` ou `VERSION_CSS` dans src/vues.php et le même numéro dans `STATIC` de public/sw.js.
3. Nouvelle version en tête de src/changelog.php (`APP_VERSION`); le `CACHE` de public/sw.js doit contenir `pudpuff-v` suivi de cette version.
4. Un commit par changement : `/opt/kaifi/bin/projet-git commit pudpuff "message"`. Il lance `bin/essais.sh` (node --check sur le JavaScript, essais des chiffres, essais de bout en bout sur la base jetable, versions) et ne valide rien si un essai échoue.
5. Mettre en production : `/opt/kaifi/bin/projet-git publier pudpuff`. Il relance les essais, publie, remet les permissions (root:pudpuff, fichiers en 640, dossiers en 750; storage reste à pudpuff), lance `bash bin/verifier.sh` et pose l'étiquette `v` suivie de la version si elle a monté. Revenir en arrière : `/opt/kaifi/bin/projet-git retour pudpuff`.
6. Textes : français québécois, tutoiement, jamais de tiret long ni de tiret moyen, jamais culpabilisant.
7. Migration de la base : en root, selon db/migrations/README.md, avec l'accord de Marc et avant de publier le code qui en dépend. Publier ensuite avec `projet-git publier pudpuff --migrations`.

## Choix assumés

- Les chiffres vivent dans `src/calc.php` et sont testés avant l'interface. Tous les nombres métier sont dans la table `reglages` (Administration).
- Une journée terminée est figée (`plan_jours`) : un changement de réglage ne réécrit jamais le passé, sauf un achat à date passée (avec confirmation) et le recalcul du jour en cours sous la méthode H.
- Messages : tirés des vrais chiffres (`messages_candidats()` dans calc.php), jamais de comparaison défavorable; l'objectif ne baisse jamais sans un choix de Marc.
- Dépassement en ambre hachuré; le rouge reste pour la barre oblique du compteur et les suppressions. Contrastes vérifiés par calcul (4,5 pour 1 au moins pour le texte).
- Hors ligne : chaque événement a un identifiant créé sur le téléphone; un renvoi ne crée jamais de doublon. Protection contre les requêtes forgées par l'origine et le cookie SameSite=Strict, sans jeton qui périme.

## Licence

Logiciel privé de Marc (marc3k18). Tous droits réservés : voir `LICENSE`.

Composant de tiers inclus dans le dépôt :

| Composant | Fichier | Licence |
|---|---|---|
| Bricolage Grotesque (police) | `public/bricolage.woff2` | SIL Open Font License 1.1 |
