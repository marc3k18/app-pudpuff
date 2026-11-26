<?php
declare(strict_types=1);
/*
 * Produit le logo et les icônes de Pu d'Puff! à partir d'une image fournie par Marc (PNG, JPEG ou WebP, carrée de préférence).
 * Usage (en usager pudpuff, pour que storage lui appartienne) :
 *   runuser -u pudpuff -- php /var/www/pudpuff/bin/icones.php /chemin/vers/logo.png
 * Le même travail se fait dans l'Administration (téléversement du logo).
 */
if (PHP_SAPI !== 'cli') exit(1);
require __DIR__ . '/../src/bootstrap.php';
require __DIR__ . '/../src/images.php';

$src = $argv[1] ?? '';
if ($src === '' || in_array($src, ['-h', '--help'], true)) {
    fwrite(STDERR, "Usage : php bin/icones.php /chemin/vers/logo.(png|jpg|webp)\n");
    exit($src === '' ? 2 : 0);
}
if (!is_file($src)) { fwrite(STDERR, "Fichier introuvable : $src\n"); exit(2); }
$p = probleme_logo($src, (int)filesize($src));
if ($p !== null) { fwrite(STDERR, $p . "\n"); exit(1); }
icones_generer($src);
printf("Icônes produites dans %s (version %s).\n", ICONES_DIR, icones_version());
