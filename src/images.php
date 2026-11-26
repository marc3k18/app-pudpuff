<?php
declare(strict_types=1);

/*
 * Logo et icônes (plan 13.2). Le logo vient de Marc; aucune image n'est dessinée ici.
 * Conversion avec l'extension GD de PHP (déjà présente), sans librairie ajoutée à l'appli.
 * Fichiers dans /var/www/pudpuff/storage/icones, remplaçables dans l'Administration.
 */

const ICONES_DIR = STORAGE . '/icones';
const ICONES = [
    'logo.webp' => 'image/webp',
    'icon-192.png' => 'image/png',
    'icon-512.png' => 'image/png',
    'maskable-512.png' => 'image/png',
    'apple-180.png' => 'image/png',
    'favicon-48.png' => 'image/png',
    'badge-96.png' => 'image/png',
];
const LOGO_MAX_OCTETS = 4 * 1024 * 1024;
const LOGO_MIN_PX = 512;

/** Version des icônes (pour le cache des navigateurs). */
function icones_version(): string
{
    $v = @file_get_contents(ICONES_DIR . '/version.txt');
    return $v === false ? '0' : trim($v);
}

/** Valide un fichier téléversé : type réel (pas l'extension), taille, dimensions. Retourne un message d'erreur ou null. */
function probleme_logo(string $chemin, int $taille): ?string
{
    if ($taille <= 0 || $taille > LOGO_MAX_OCTETS) return 'Le fichier doit faire au plus 4 Mo.';
    $info = @getimagesize($chemin);
    if ($info === false) return 'Ce fichier n\'est pas une image lisible. Utilise un PNG, un JPEG ou un WebP.';
    if (!in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_WEBP], true)) return 'Format refusé : utilise un PNG, un JPEG ou un WebP (le SVG ne peut pas être converti ici sans librairie).';
    if (min($info[0], $info[1]) < LOGO_MIN_PX) return 'L\'image doit faire au moins ' . LOGO_MIN_PX . ' pixels de côté.';
    // Limite de dimensions : une image décompressée trop grande épuiserait la mémoire de PHP
    if ($info[0] > 4096 || $info[1] > 4096) return 'L\'image est trop grande (4096 pixels de côté au plus).';
    return null;
}

function image_ouvrir(string $chemin): GdImage
{
    $info = getimagesize($chemin);
    $im = match ($info[2] ?? 0) {
        IMAGETYPE_PNG => imagecreatefrompng($chemin),
        IMAGETYPE_JPEG => imagecreatefromjpeg($chemin),
        IMAGETYPE_WEBP => imagecreatefromwebp($chemin),
        default => false,
    };
    if (!$im instanceof GdImage) throw new RuntimeException('Image illisible.');
    imagepalettetotruecolor($im);
    return $im;
}

/** Recadre au carré, centré (le logo de Marc n'est pas modifié autrement). */
function carre(GdImage $src): GdImage
{
    $w = imagesx($src); $h = imagesy($src); $c = min($w, $h);
    $dst = imagecreatetruecolor($c, $c);
    imagealphablending($dst, false); imagesavealpha($dst, true);
    imagecopy($dst, $src, 0, 0, intdiv($w - $c, 2), intdiv($h - $c, 2), $c, $c);
    return $dst;
}

function redim(GdImage $src, int $taille, ?array $fond = null, float $echelle = 1.0): GdImage
{
    $dst = imagecreatetruecolor($taille, $taille);
    imagealphablending($dst, false); imagesavealpha($dst, true);
    if ($fond === null) {
        imagefill($dst, 0, 0, imagecolorallocatealpha($dst, 0, 0, 0, 127));
    } else {
        imagefill($dst, 0, 0, imagecolorallocate($dst, $fond[0], $fond[1], $fond[2]));
    }
    imagealphablending($dst, true);
    $t = (int)round($taille * $echelle);
    $o = intdiv($taille - $t, 2);
    imagecopyresampled($dst, $src, $o, $o, 0, 0, $t, $t, imagesx($src), imagesy($src));
    return $dst;
}

/** Couleur du fond du logo (coin en haut à gauche), pour la marge de l'icône masquable. */
function couleur_fond(GdImage $im): array
{
    $c = imagecolorsforindex($im, imagecolorat($im, 2, 2));
    return [$c['red'], $c['green'], $c['blue']];
}

/** Icône de notification monochrome : blanc là où le logo se distingue du fond, transparent ailleurs. */
function monochrome(GdImage $src, int $taille, array $fond): GdImage
{
    $petit = redim($src, $taille, $fond, 1.0);
    $dst = imagecreatetruecolor($taille, $taille);
    imagealphablending($dst, false); imagesavealpha($dst, true);
    for ($x = 0; $x < $taille; $x++) {
        for ($y = 0; $y < $taille; $y++) {
            $c = imagecolorsforindex($petit, imagecolorat($petit, $x, $y));
            $d = max(abs($c['red'] - $fond[0]), abs($c['green'] - $fond[1]), abs($c['blue'] - $fond[2]));
            $alpha = 127 - (int)min(127, max(0, ($d - 40) * 127 / 80));
            imagesetpixel($dst, $x, $y, imagecolorallocatealpha($dst, 255, 255, 255, $alpha));
        }
    }
    return $dst;
}

/** Produit toutes les icônes à partir d'une image source. Écrit dans un dossier temporaire puis remplace d'un coup. */
function icones_generer(string $source): void
{
    $src = carre(image_ouvrir($source));
    $fond = couleur_fond($src);
    $tmp = ICONES_DIR . '.tmp';
    if (!is_dir($tmp) && !mkdir($tmp, 0750, true)) throw new RuntimeException('Dossier temporaire impossible.');
    imagewebp(redim($src, min(1024, imagesx($src))), $tmp . '/logo.webp', 82);
    imagepng(redim($src, 192), $tmp . '/icon-192.png', 9);
    imagepng(redim($src, 512), $tmp . '/icon-512.png', 9);
    imagepng(redim($src, 512, $fond, 0.78), $tmp . '/maskable-512.png', 9);
    imagepng(redim($src, 180, $fond, 1.0), $tmp . '/apple-180.png', 9);
    imagepng(redim($src, 48), $tmp . '/favicon-48.png', 9);
    imagepng(monochrome($src, 96, $fond), $tmp . '/badge-96.png', 9);
    file_put_contents($tmp . '/version.txt', (string)time());
    if (!is_dir(ICONES_DIR)) mkdir(ICONES_DIR, 0750, true);
    foreach (array_merge(array_keys(ICONES), ['version.txt']) as $f) {
        if (!rename($tmp . '/' . $f, ICONES_DIR . '/' . $f)) throw new RuntimeException('Remplacement impossible : ' . $f);
    }
    @rmdir($tmp);
}

/** Sert une icône depuis storage avec un cache long (le numéro de version change à chaque remplacement). */
function servir_icone(string $nom): never
{
    $type = ICONES[$nom] ?? null;
    $f = ICONES_DIR . '/' . $nom;
    if ($type === null || !is_file($f)) { http_response_code(404); exit; }
    header('Content-Type: ' . $type);
    header('Cache-Control: public, max-age=31536000, immutable');
    header('X-Content-Type-Options: nosniff');
    header('Content-Length: ' . filesize($f));
    readfile($f);
    exit;
}
