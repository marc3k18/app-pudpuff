<?php
declare(strict_types=1);
/*
 * Print a one-time access link, valid 24 hours.
 * Used to create the account the first time, then to recover access if it is lost.
 * The link is shown only once here; only its hash is kept in the database. This script writes it to no log.
 * The web server's access log does record the address once the link is opened: use it right away, it then stops working.
 * Usage (root or the app user): php bin/lien-acces.php
 */
if (PHP_SAPI !== 'cli') exit(1);
if (in_array($argv[1] ?? '', ['-h', '--help'], true)) {
    echo "Usage : php " . __FILE__ . "\nDonne un lien à usage unique, valide 24 heures, pour choisir le mot de passe et ajouter une clé d'accès.\n";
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
