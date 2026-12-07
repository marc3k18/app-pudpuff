<?php
declare(strict_types=1);
/*
 * Build the Pu d'Puff! logo and icons from a supplied image (PNG, JPEG or WebP, square preferably).
 * Usage (as the app user, so that it owns storage):
 *   runuser -u pudpuff -- php bin/icones.php /path/to/logo.png
 * The same work is done from the admin (logo upload).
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
$p = logo_problem($src, (int)filesize($src));
if ($p !== null) { fwrite(STDERR, $p . "\n"); exit(1); }
generate_icons($src);
printf("Icônes produites dans %s (version %s).\n", ICONS_DIR, icons_version());
