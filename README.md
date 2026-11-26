# Pu d'Puff!

L'appli de Marc pour diminuer, puis arrêter la cigarette : compteur du jour, rangée de cigarettes, envies et minuteur, méthodes de réduction, décompte de cartouche, argent sauvé, progrès et notifications.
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
| `src/routes/progres.php`, `achats.php`, `plan.php`, `plus.php`, `admin.php` | Les autres écrans et l'Administration |
| `src/webauthn.php`, `src/push.php` | Clés d'accès et Web Push : copies adaptées de Tchin |
| `src/images.php` | Logo et icônes avec GD |
| `bin/cron.php` | Cron à la minute : ligne du jour, rattrapage, notifications |
| `bin/lien-acces.php` | Lien d'accès à usage unique (création du compte, dépannage) |
| `bin/icones.php` | Refaire les icônes à partir d'un logo |
| `bin/verifier.sh` | Vérification avant publication (doit finir par « Tout est beau. ») |
| `tests/run.php` | Essais des chiffres (plan 11.8), dont des scénarios complets sur une base jetable |
| `public/app.js`, `public/app.css`, `public/sw.js` | Interface, file IndexedDB, service worker |
| `db/schema.sql`, `db/depart.sql`, `db/migrations/` | Schéma, valeurs de départ, migrations (en root) |
| `deploy/` | Copies de la configuration du serveur (sans secret) |
| `docs/skills.md` | Preuve de lecture des skills et règles appliquées |

## Publier un changement

1. Éditer dans /var/www/pudpuff (en root); fichiers root:pudpuff en 640, dossiers en 750; storage reste à pudpuff.
2. Si app.js ou app.css change : monter `VERSION_JS` ou `VERSION_CSS` dans src/vues.php et le même numéro dans `STATIC` de public/sw.js.
3. Nouvelle version en tête de src/changelog.php (`APP_VERSION`); le `CACHE` de public/sw.js doit contenir `pudpuff-v` suivi de cette version.
4. `bash bin/verifier.sh` en root.
5. Un commit git par changement.
6. Textes : français québécois, tutoiement, jamais de tiret long ni de tiret moyen, jamais culpabilisant.

## Choix assumés

- Les chiffres vivent dans `src/calc.php` et sont testés avant l'interface. Tous les nombres métier sont dans la table `reglages` (Administration).
- Une journée terminée est figée (`plan_jours`) : un changement de réglage ne réécrit jamais le passé, sauf un achat à date passée (avec confirmation) et le recalcul du jour en cours sous la méthode H.
- Hors ligne : chaque événement a un identifiant créé sur le téléphone; un renvoi ne crée jamais de doublon. Protection contre les requêtes forgées par l'origine et le cookie SameSite=Strict, sans jeton qui périme.
