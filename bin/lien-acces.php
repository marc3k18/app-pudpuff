<?php
declare(strict_types=1);
/*
 * Produit un lien d'accès à usage unique, valide 24 heures (plan 11.3).
 * Sert à créer le compte la première fois, puis au dépannage si les accès sont perdus.
 * Le lien est affiché une seule fois ici; seul son hachage est gardé dans la base. Il n'est écrit dans aucun journal.
 * Usage (root ou usager pudpuff) : php /var/www/pudpuff/bin/lien-acces.php
 */
if (PHP_SAPI !== 'cli') exit(1);
if (in_array($argv[1] ?? '', ['-h', '--help'], true)) {
    echo "Usage : php /var/www/pudpuff/bin/lien-acces.php\nDonne un lien à usage unique, valide 24 heures, pour choisir le mot de passe et ajouter une clé d'accès.\n";
    exit(0);
}
if (isset($argv[1])) { fwrite(STDERR, "Aucun argument attendu. Voir --help.\n"); exit(2); }
require __DIR__ . '/../src/bootstrap.php';

$jeton = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
q('DELETE FROM liens_acces WHERE expire_le < UTC_TIMESTAMP() - INTERVAL 7 DAY');
q('INSERT INTO liens_acces (hash, expire_le) VALUES (?, UTC_TIMESTAMP() + INTERVAL 24 HOUR)', [hash('sha256', $jeton)]);
$existe = (bool)q('SELECT 1 FROM comptes LIMIT 1')->fetchColumn();
printf("%s\n", $existe ? 'Lien de dépannage (remplace le mot de passe, garde les clés d\'accès) :' : 'Lien de création du compte :');
printf("%s/acces/%s\n", app_url(), $jeton);
printf("Valide 24 heures, une seule fois.\n");
