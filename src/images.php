<?php
declare(strict_types=1);

/*
 * Logo and icons. The logo is supplied by the user; no image is drawn here.
 * Converted with PHP's GD extension, without any added library.
 * Files live in storage/icones and can be replaced from the admin.
 */

const ICONS_DIR = STORAGE . '/icones';
const ICONS = [
    'logo.webp' => 'image/webp',
    'icon-192.png' => 'image/png',
    'icon-512.png' => 'image/png',
    'maskable-512.png' => 'image/png',
    'apple-180.png' => 'image/png',
    'favicon-48.png' => 'image/png',
    'badge-96.png' => 'image/png',
];
const LOGO_MAX_BYTES = 4 * 1024 * 1024;
const LOGO_MIN_PX = 512;

/** Icons version (for browser caches). */
function icons_version(): string
{
    $v = @file_get_contents(ICONS_DIR . '/version.txt');
    return $v === false ? '0' : trim($v);
}

/** Validate an uploaded file: real type (not the extension), size, dimensions. Returns an error message or null. */
function logo_problem(string $chemin, int $taille): ?string
{
    if ($taille <= 0 || $taille > LOGO_MAX_BYTES) return 'Le fichier doit faire au plus 4 Mo.';
    $info = @getimagesize($chemin);
    if ($info === false) return 'Ce fichier n\'est pas une image lisible. Utilise un PNG, un JPEG ou un WebP.';
    if (!in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_WEBP], true)) return 'Format refusé : utilise un PNG, un JPEG ou un WebP (le SVG ne peut pas être converti ici sans librairie).';
    if (min($info[0], $info[1]) < LOGO_MIN_PX) return 'L\'image doit faire au moins ' . LOGO_MIN_PX . ' pixels de côté.';
    // Dimension limit: a decompressed image that is too large would exhaust PHP's memory
    if ($info[0] > 4096 || $info[1] > 4096) return 'L\'image est trop grande (4096 pixels de côté au plus).';
    return null;
}

function open_image(string $chemin): GdImage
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

/** Crop to a centred square (the logo is not changed otherwise). */
function square(GdImage $src): GdImage
{
    $w = imagesx($src); $h = imagesy($src); $c = min($w, $h);
    $dst = imagecreatetruecolor($c, $c);
    imagealphablending($dst, false); imagesavealpha($dst, true);
    imagecopy($dst, $src, 0, 0, intdiv($w - $c, 2), intdiv($h - $c, 2), $c, $c);
    return $dst;
}

function resize(GdImage $src, int $taille, ?array $fond = null, float $echelle = 1.0): GdImage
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

/** Background colour of the logo (top left corner), for the margin of the maskable icon. */
function background_color(GdImage $im): array
{
    $c = imagecolorsforindex($im, imagecolorat($im, 2, 2));
    return [$c['red'], $c['green'], $c['blue']];
}

/** Monochrome notification icon: white where the logo stands out from the background, transparent elsewhere. */
function monochrome(GdImage $src, int $taille, array $fond): GdImage
{
    $petit = resize($src, $taille, $fond, 1.0);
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

/** Build every icon from a source image. Writes to a temporary folder, then swaps everything at once. */
function generate_icons(string $source): void
{
    $src = square(open_image($source));
    $fond = background_color($src);
    $tmp = ICONS_DIR . '.tmp';
    if (!is_dir($tmp) && !mkdir($tmp, 0750, true)) throw new RuntimeException('Dossier temporaire impossible.');
    imagewebp(resize($src, min(1024, imagesx($src))), $tmp . '/logo.webp', 82);
    imagepng(resize($src, 192), $tmp . '/icon-192.png', 9);
    imagepng(resize($src, 512), $tmp . '/icon-512.png', 9);
    imagepng(resize($src, 512, $fond, 0.78), $tmp . '/maskable-512.png', 9);
    imagepng(resize($src, 180, $fond, 1.0), $tmp . '/apple-180.png', 9);
    imagepng(resize($src, 48), $tmp . '/favicon-48.png', 9);
    imagepng(monochrome($src, 96, $fond), $tmp . '/badge-96.png', 9);
    file_put_contents($tmp . '/version.txt', (string)time());
    if (!is_dir(ICONS_DIR)) mkdir(ICONS_DIR, 0750, true);
    foreach (array_merge(array_keys(ICONS), ['version.txt']) as $f) {
        if (!rename($tmp . '/' . $f, ICONS_DIR . '/' . $f)) throw new RuntimeException('Remplacement impossible : ' . $f);
    }
    @rmdir($tmp);
}

/** Serve an icon from storage with a long cache (the version number changes on each replacement). */
function serve_icon(string $nom): never
{
    $type = ICONS[$nom] ?? null;
    $f = ICONS_DIR . '/' . $nom;
    if ($type === null || !is_file($f)) { http_response_code(404); exit; }
    header('Content-Type: ' . $type);
    header('Cache-Control: public, max-age=31536000, immutable');
    header('X-Content-Type-Options: nosniff');
    header('Content-Length: ' . filesize($f));
    readfile($f);
    exit;
}
