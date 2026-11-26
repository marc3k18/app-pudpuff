<?php
declare(strict_types=1);

/*
 * Gabarit HTML de Pu d'Puff! : page, navigation, icônes au trait, composants.
 * CSP stricte : aucun script en ligne, aucun style en ligne (pas d'attribut style).
 */

const VERSION_CSS = 26;
const VERSION_JS = 13;

function entetes_securite(): void
{
    header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; script-src 'self'; style-src 'self'; font-src 'self'; connect-src 'self'; manifest-src 'self'; worker-src 'self'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'; object-src 'none'");
    header('Cache-Control: no-store');
    // R47 : isole la fenêtre et interdit l'usage des réponses par un autre site
    header('Cross-Origin-Opener-Policy: same-origin');
    header('Cross-Origin-Resource-Policy: same-origin');
}

/** Icônes au trait faites maison (24 × 24). */
function icone(string $n, int $t = 22): string
{
    $d = match ($n) {
        'jour' => '<circle cx="12" cy="12" r="4"/><path d="M12 3v2M12 19v2M3 12h2M19 12h2M5.6 5.6l1.4 1.4M17 17l1.4 1.4M5.6 18.4 7 17M17 7l1.4-1.4"/>',
        'progres' => '<path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/>',
        'achats' => '<path d="M5 8h14l-1.2 11.1a1 1 0 0 1-1 .9H7.2a1 1 0 0 1-1-.9L5 8Z"/><path d="M9 8V6a3 3 0 0 1 6 0v2"/>',
        'plan' => '<rect x="4" y="5" width="16" height="15" rx="2"/><path d="M4 10h16M9 3v4M15 3v4"/>',
        'plus' => '<circle cx="5" cy="12" r="1.5"/><circle cx="12" cy="12" r="1.5"/><circle cx="19" cy="12" r="1.5"/>',
        'envie' => '<circle cx="12" cy="13" r="8"/><path d="M12 9v4l2.5 2M9 2h6"/>',
        'resiste' => '<path d="M12 3 4 6v6c0 4.4 3.4 8 8 9 4.6-1 8-4.6 8-9V6l-8-3Z"/><path d="m8.5 12 2.5 2.5 4.5-5"/>',
        'annuler' => '<path d="M9 14 4 9l5-5"/><path d="M4 9h11a5 5 0 0 1 0 10h-3"/>',
        'aide' => '<circle cx="12" cy="12" r="9"/><path d="M9.5 9.5a2.5 2.5 0 1 1 3.5 2.3c-.6.3-1 .9-1 1.6v.6M12 17.5v.01"/>',
        'reglages' => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1.1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1.1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8V9a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1Z"/>',
        'horloge' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'cartouche' => '<rect x="3" y="7" width="18" height="11" rx="1.5"/><path d="M3 11h18M8 7v4M13 7v4"/>',
        'cle' => '<circle cx="8" cy="15" r="4"/><path d="m11 12 9-9M17 6l3 3M14 9l2 2"/>',
        'cloche' => '<path d="M6 16V11a6 6 0 1 1 12 0v5l2 2H4l2-2Z"/><path d="M10 20a2 2 0 0 0 4 0"/>',
        'sortir' => '<path d="M15 4h3a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2h-3M10 17l-5-5 5-5M5 12h11"/>',
        'coeur' => '<path d="M12 20s-7-4.4-7-10a4 4 0 0 1 7-2.6A4 4 0 0 1 19 10c0 5.6-7 10-7 10Z"/>',
        'hors' => '<path d="M2 2l20 20M8.5 16.5a5 5 0 0 1 7 0M5 13a10 10 0 0 1 5.2-2.8M19 13a10 10 0 0 0-2.4-1.7M2 8.8a15 15 0 0 1 4.2-2.6M22 8.8A15 15 0 0 0 10.7 5M12 20h.01"/>',
        'etoile' => '<path d="M12 3.5l2.6 5.3 5.9.9-4.3 4.1 1 5.8L12 16.8l-5.2 2.8 1-5.8-4.3-4.1 5.9-.9L12 3.5Z"/>',
        'semaine' => '<rect x="4" y="5" width="16" height="15" rx="2"/><path d="M4 10h16M9 3v4M15 3v4M8 14h2M14 14h2M8 17h2"/>',
        'courbe' => '<path d="M3 17l5-5 4 3 8-8"/><path d="M15 7h5v5"/>',
        'zero' => '<circle cx="12" cy="12" r="9"/><path d="m8.5 12 2.5 2.5 4.5-5"/>',
        'eclair' => '<path d="M13 2 4 14h7l-1 8 9-12h-7l1-8Z"/>',
        'trophee' => '<path d="M8 4h8v5a4 4 0 0 1-8 0V4Z"/><path d="M8 6H5a3 3 0 0 0 3 4M16 6h3a3 3 0 0 1-3 4M12 13v4M8 21h8M9 17h6"/>',
        'bulle' => '<path d="M4 5h16v11H9l-5 4V5Z"/>',
        'recu' => '<path d="M6 3h12v18l-3-2-3 2-3-2-3 2V3Z"/><path d="M9 8h6M9 12h6"/>',
        'tirelire' => '<path d="M5 11a7 6 0 0 1 12-3h2v3l2 1v3l-2 1a7 6 0 0 1-3 3v2h-3v-1.5a8 8 0 0 1-2 0V20H8v-2.5A6 6 0 0 1 5 11Z"/><path d="M10 6.5h4M16 11h.01"/>',
        'ajouter' => '<circle cx="12" cy="12" r="9"/><path d="M12 8v8M8 12h8"/>',
        'drapeau' => '<path d="M5 21V4M5 4h12l-2.5 4L17 12H5"/>',
        'chemin' => '<circle cx="6" cy="19" r="2"/><circle cx="18" cy="5" r="2"/><path d="M8 19h7a3.5 3.5 0 0 0 0-7H9a3.5 3.5 0 0 1 0-7h7"/>',
        'bouee' => '<circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="4"/><path d="m5.6 5.6 3.6 3.6M14.8 14.8l3.6 3.6M18.4 5.6l-3.6 3.6M9.2 14.8l-3.6 3.6"/>',
        'personnes' => '<circle cx="9" cy="8" r="3"/><path d="M3 20a6 6 0 0 1 12 0"/><circle cx="17" cy="9" r="2.5"/><path d="M16.5 14a5 5 0 0 1 4.5 5"/>',
        'pause' => '<circle cx="12" cy="12" r="9"/><path d="M10 9v6M14 9v6"/>',
        'fusee' => '<path d="M12 3c3 2 5 5.5 5 9.5L15 16H9l-2-3.5C7 8.5 9 5 12 3Z"/><circle cx="12" cy="10" r="1.6"/><path d="M9 16l-2 4 3-1M15 16l2 4-3-1"/>',
        'telecharger' => '<path d="M12 4v11M7 10l5 5 5-5M5 20h14"/>',
        'image' => '<rect x="3" y="5" width="18" height="14" rx="2"/><circle cx="9" cy="10" r="1.8"/><path d="m21 16-5-5-8 8"/>',
        'crayon' => '<path d="M4 20h4L19 9l-4-4L4 16v4Z"/><path d="m13.5 6.5 4 4"/>',
        'contraste' => '<circle cx="12" cy="12" r="9"/><path d="M12 3a9 9 0 0 1 0 18Z" fill="currentColor"/>',
        default => '<circle cx="12" cy="12" r="9"/>',
    };
    return '<svg class="ic" viewBox="0 0 24 24" width="' . $t . '" height="' . $t . '" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $d . '</svg>';
}

/** Sprite des cigarettes illustrées (blanche, fumée, dépassement), utilisé par la rangée de l'écran principal et les écrans d'aide. */
function sprite(): string
{
    return '<svg class="sprite" aria-hidden="true" width="0" height="0"><defs>'
        . '<symbol id="cig-blanche" viewBox="0 0 16 64"><rect class="c-papier" x="3" y="2" width="10" height="40" rx="2"/><rect class="c-filtre" x="3" y="42" width="10" height="20" rx="2"/><path class="c-grain" d="M6 46h1M9 50h1M6 55h1M10 58h1"/></symbol>'
        . '<symbol id="cig-fumee" viewBox="0 0 16 64"><rect class="c-cendre" x="3" y="40" width="10" height="4" rx="1"/><rect class="c-filtre-f" x="3" y="44" width="10" height="18" rx="2"/></symbol>'
        . '<symbol id="cig-trop" viewBox="0 0 16 64"><rect class="c-trop" x="3" y="2" width="10" height="60" rx="2"/><path class="c-braise" d="M3 6h10"/></symbol>'
        // R29 et R35 : hachures du dépassement, pour la rangée et les graphiques
        . '<pattern id="hachures" patternUnits="userSpaceOnUse" width="6" height="6" patternTransform="rotate(45)"><rect class="h-fond" width="6" height="6"/><rect class="h-trait" width="2.4" height="6"/></pattern>'
        . '</defs></svg>';
}

function logo(int $t = 40, string $classe = 'logo'): string
{
    return '<img class="' . e($classe) . '" src="/logo.webp?v=' . e(icones_version()) . '" width="' . $t . '" height="' . $t . '" alt="">';
}

function page(string $titre, string $corps, string $actif = '', array $opts = []): never
{
    $c = compte();
    $nav = '';
    if ($c && empty($opts['sans_nav'])) {
        // R32, R60, R61 : 4 sections en haut sous le logo, comme Tchin; le reste est dans le menu du compte. Les anciennes adresses (/progres, /achats, /plan) redirigent vers les nouvelles.
        $liens = ['/' => ['jour', 'Aujourd\'hui'], '/suivi' => ['progres', 'Suivi'], '/argent' => ['achats', 'Argent'], '/parcours' => ['plan', 'Parcours']];
        foreach ($liens as $href => [$ic, $tx]) {
            $on = $actif === $href ? ' aria-current="page"' : '';
            $nav .= '<a href="' . $href . '"' . $on . '>' . icone($ic, 24) . '<span>' . e($tx) . '</span></a>';
        }
        $nav = '<nav class="nav" aria-label="Navigation principale">' . $nav . '</nav>';
    }
    $f = flash();
    $flash = $f ? '<p class="flash" role="status">' . e($f) . '</p>' : '';
    $v = e(icones_version());
    header('Content-Type: text/html; charset=utf-8');
    entetes_securite();
    // R37 : thème forcé par un attribut; sans attribut, le CSS suit le téléphone
    $theme = reglage('theme');
    $theme = in_array($theme, ['sombre', 'clair'], true) ? $theme : '';
    $couleurs = ['sombre' => '#0d0c10', 'clair' => '#f4f0e2'];
    echo '<!doctype html><html lang="fr-CA"' . ($theme !== '' ? ' data-theme="' . $theme . '"' : '') . '><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">'
        . '<title>' . e($titre === APP_NOM ? APP_NOM : $titre . ' : ' . APP_NOM) . '</title>'
        . '<link rel="manifest" href="/manifest.webmanifest?v=' . $v . '">'
        . ($theme !== '' ? '<meta name="theme-color" content="' . $couleurs[$theme] . '">' : '<meta name="theme-color" content="#0d0c10" media="(prefers-color-scheme: dark)"><meta name="theme-color" content="#f4f0e2" media="(prefers-color-scheme: light)">')
        . '<link rel="icon" href="/favicon-48.png?v=' . $v . '" type="image/png"><link rel="apple-touch-icon" href="/apple-180.png?v=' . $v . '">'
        . '<link rel="preload" href="/bricolage.woff2" as="font" type="font/woff2" crossorigin>'
        . '<link rel="stylesheet" href="/app.css?v=' . VERSION_CSS . '"><script src="/app.js?v=' . VERSION_JS . '" defer></script></head>'
        . '<body class="' . e($opts['classe'] ?? '') . '">' . sprite()
        . ($c && empty($opts['sans_nav']) ? '<header class="haut"><a class="marque" href="/">' . logo(36) . '<span>' . e(APP_NOM) . '</span></a><div class="outils"><span class="hors-ligne" id="hors-ligne" hidden>' . icone('hors', 18) . 'Hors ligne</span>' . menu_compte($c) . '</div></header>' . $nav : '')
        . '<main id="contenu">' . $flash . $corps . '</main></body></html>';
    exit;
}

/** R60 : menu du compte en haut à droite (repris du style de Tchin) : initiale, liens avec icônes, déconnexion. */
function menu_compte(array $c): string
{
    $nom = trim((string)($c['nom'] ?? ''));
    $init = $nom !== '' ? mb_strtoupper(mb_substr($nom, 0, 1)) : '?';
    $ici = (string)parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
    $liens = [
        ['/plus/notifications', 'cloche', 'Notifications'],
        ['/plus/corriger', 'annuler', 'Corriger une journée'],
        ['/plus/securite', 'cle', 'Sécurité'],
        ['/admin', 'reglages', 'Administration'],
        ['/plus/changements', 'etoile', 'Nouveautés'],
    ];
    $h = '';
    foreach ($liens as [$href, $ic, $t]) {
        $on = ($ici === $href || str_starts_with($ici, $href . '/')) ? ' aria-current="page"' : '';
        $h .= '<a href="' . $href . '"' . $on . '>' . icone($ic, 20) . '<span>' . e($t) . '</span></a>';
    }
    // R44 : avant de sortir, la file d'attente est envoyée; s'il en reste, on le dit et on demande (app.js)
    $h .= '<form method="post" action="/deconnexion" id="f-deconnexion"><button type="submit">' . icone('sortir', 20) . '<span>Me déconnecter<small>Efface les données de ce téléphone</small></span></button>'
        . '<div class="carte" id="deco-reste" role="alert" hidden><p id="deco-texte"></p><div class="rangee"><button type="button" class="btn" id="deco-rester">Rester connecté</button><button type="submit" class="btn secondaire" id="deco-quand-meme">Me déconnecter quand même</button></div></div></form>';
    return '<details class="menu-compte" id="menu-compte"><summary aria-label="' . e('Menu de ' . ($nom !== '' ? $nom : 'ton compte')) . '"><span class="avatar" aria-hidden="true">' . e($init) . '</span><span class="fleche" aria-hidden="true">▾</span></summary>'
        . '<div class="dd">' . ($nom !== '' ? '<p class="dd-nom">' . e($nom) . '</p>' : '') . $h . '</div></details>';
}

/** Bloc de formulaire POST. Protection : vérification de l'origine (plan 11.4), aucun jeton. */
function form(string $action, string $contenu, string $classe = 'form'): string
{
    return '<form method="post" action="' . e($action) . '" class="' . e($classe) . '">' . $contenu . '</form>';
}

function champ(string $nom, string $libelle, string $valeur = '', string $type = 'text', array $attr = []): string
{
    // Un attribut id donné remplace l'identifiant tiré du nom (champ répété dans une page)
    $id = isset($attr['id']) ? (string)$attr['id'] : 'f-' . preg_replace('~[^a-z0-9_-]~', '-', $nom);
    unset($attr['id']);
    $a = '';
    foreach ($attr as $k => $v) $a .= $v === true ? ' ' . e($k) : ' ' . e($k) . '="' . e($v) . '"';
    return '<label class="champ" for="' . e($id) . '"><span>' . e($libelle) . '</span><input id="' . e($id) . '" name="' . e($nom) . '" type="' . e($type) . '" value="' . e($valeur) . '"' . $a . '></label>';
}

function case_a_cocher(string $nom, string $libelle, bool $coche): string
{
    $id = 'f-' . preg_replace('~[^a-z0-9_-]~', '-', $nom);
    return '<label class="case" for="' . e($id) . '"><input type="hidden" name="' . e($nom) . '" value="0"><input id="' . e($id) . '" type="checkbox" name="' . e($nom) . '" value="1"' . ($coche ? ' checked' : '') . '><span>' . e($libelle) . '</span></label>';
}

function choix(string $nom, string $libelle, array $options, string $valeur, string $suffixe = ''): string
{
    // $suffixe : rend l'identifiant unique quand le même champ revient plusieurs fois dans une page
    $id = 'f-' . preg_replace('~[^a-z0-9_-]~', '-', $nom . $suffixe);
    $o = '';
    foreach ($options as $k => $t) $o .= '<option value="' . e($k) . '"' . ((string)$k === $valeur ? ' selected' : '') . '>' . e($t) . '</option>';
    return '<label class="champ" for="' . e($id) . '"><span>' . e($libelle) . '</span><select id="' . e($id) . '" name="' . e($nom) . '">' . $o . '</select></label>';
}

function bouton(string $texte, string $classe = 'btn', string $nom = '', string $valeur = ''): string
{
    return '<button type="submit" class="' . e($classe) . '"' . ($nom !== '' ? ' name="' . e($nom) . '" value="' . e($valeur) . '"' : '') . '>' . e($texte) . '</button>';
}

/** Date en français : « 20 nov. », « jeudi 20 novembre ». */
function date_fr(string $jour, bool $longue = false): string
{
    $mois = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];
    $moisL = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
    $jours = ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'];
    $d = new DateTimeImmutable($jour . ' 12:00:00', utc());
    $n = (int)$d->format('j');
    $j = $n === 1 ? '1er' : (string)$n;
    if ($longue) return $jours[(int)$d->format('w')] . ' ' . $j . ' ' . $moisL[(int)$d->format('n') - 1];
    return $j . ' ' . $mois[(int)$d->format('n') - 1];
}

function pluriel(int $n, string $un, string $plusieurs): string
{
    return $n . ' ' . (abs($n) >= 2 ? $plusieurs : $un);
}

/**
 * Petit graphique à barres SVG (sans style en ligne). $vals : valeurs; $limites : ligne d'objectif (facultative);
 * $etiquettes : une par barre; $courbe : moyenne mobile (R06); $reperes : [indice => libellé] sous l'axe (R35, ex. 6 h, 12 h, 18 h).
 * R35 : valeur maximale écrite sur l'axe, chaque barre porte data-e et data-v (le téléphone écrit « étiquette : valeur »
 * sous le graphique quand on la touche), dépassement hachuré en plus de la couleur.
 */
function barres(array $vals, ?array $limites = null, string $titre = '', array $etiquettes = [], ?array $courbe = null, array $reperes = []): string
{
    $n = count($vals);
    if ($n === 0) return '<p class="vide">Pas encore de données.</p>';
    $max = max(1, max($vals), $limites ? max($limites) : 0, $courbe ? (int)ceil(max($courbe)) : 0);
    $w = 320; $h = 120; $bw = $w / $n; $haut = 12;
    $s = '<figure class="graphique"><svg class="graph" viewBox="0 -' . $haut . ' ' . $w . ' ' . ($h + 16 + $haut) . '" role="img" aria-label="' . e($titre) . '">'
        . '<text class="t" x="0" y="-2">' . e((string)$max) . '</text><line class="axe" x1="0" y1="0" x2="' . $w . '" y2="0"/>';
    foreach ($vals as $i => $v) {
        $bh = $h * $v / $max;
        $over = $limites !== null && $v > ($limites[$i] ?? PHP_INT_MAX);
        $et = (string)($etiquettes[$i] ?? '');
        // Zone tactile pleine hauteur (invisible), puis la barre
        $s .= '<rect class="zone" data-e="' . e($et) . '" data-v="' . e((string)$v) . ($limites !== null ? '" data-l="' . e((string)($limites[$i] ?? '')) : '') . '" x="' . round($i * $bw, 1) . '" y="0" width="' . round($bw, 1) . '" height="' . $h . '"/>'
            . '<rect class="' . ($over ? 'b-trop' : 'b') . '" x="' . round($i * $bw + 1, 1) . '" y="' . round($h - $bh, 1) . '" width="' . round(max(1, $bw - 2), 1) . '" height="' . round($bh, 1) . '"><title>' . e($et . ' : ' . $v) . '</title></rect>';
    }
    if ($limites !== null) {
        $pts = [];
        foreach ($limites as $i => $l) {
            $y = round($h - $h * $l / $max, 1);
            $pts[] = round($i * $bw, 1) . ',' . $y;
            $pts[] = round(($i + 1) * $bw, 1) . ',' . $y;
        }
        $s .= '<polyline class="lim" points="' . implode(' ', $pts) . '"/>';
    }
    // R06 : courbe facultative (moyenne mobile), un point au milieu de chaque barre
    if ($courbe !== null && count($courbe) === $n) {
        $pts = [];
        foreach (array_values($courbe) as $i => $v) $pts[] = round(($i + .5) * $bw, 1) . ',' . round($h - $h * $v / $max, 1);
        $s .= '<polyline class="moy" points="' . implode(' ', $pts) . '"/>';
    }
    if ($reperes) {
        foreach ($reperes as $i => $lib) $s .= '<text class="t" x="' . round(($i + .5) * $bw, 1) . '" y="' . ($h + 13) . '" text-anchor="middle">' . e($lib) . '</text>';
    } elseif ($etiquettes) {
        $s .= '<text class="t" x="0" y="' . ($h + 13) . '">' . e($etiquettes[0]) . '</text><text class="t" x="' . $w . '" y="' . ($h + 13) . '" text-anchor="end">' . e($etiquettes[$n - 1]) . '</text>';
    }
    return $s . '</svg><figcaption class="graph-valeur petit" aria-live="polite">Touche une barre pour voir sa valeur.</figcaption></figure>';
}

/**
 * R16 : courbes cumulées en SVG (sans style en ligne). $series : [['nom', 'classe', 'valeurs' (cents)]], même longueur.
 * La dernière valeur de chaque courbe est écrite en texte au bout, et la légende est en texte.
 */
function courbes(array $series, array $etiquettes, string $titre): string
{
    $n = count($etiquettes);
    if ($n < 2 || $series === []) return '<p class="vide">Pas encore assez de jours.</p>';
    $max = 1;
    foreach ($series as $se) $max = max($max, ...array_map('intval', $se['valeurs']));
    $w = 320; $h = 120; $dx = $w / ($n - 1);
    $s = '<svg class="graph courbes" viewBox="0 0 ' . ($w + 70) . ' ' . ($h + 18) . '" role="img" aria-label="' . e($titre) . '">';
    $leg = '';
    foreach ($series as $se) {
        $pts = [];
        foreach (array_values($se['valeurs']) as $i => $v) $pts[] = round($i * $dx, 1) . ',' . round($h - $h * (int)$v / $max + 2, 1);
        $der = (int)end($se['valeurs']);
        $s .= '<polyline class="' . e($se['classe']) . '" points="' . implode(' ', $pts) . '"/>'
            . '<text class="t fin ' . e($se['classe']) . '" x="' . ($w + 4) . '" y="' . round($h - $h * $der / $max + 6, 1) . '">' . e(argent($der)) . '</text>';
        $leg .= '<span class="l-' . e($se['classe']) . '">' . e($se['nom']) . ' : ' . e(argent($der)) . '</span>';
    }
    $s .= '<text class="t" x="0" y="' . ($h + 16) . '">' . e($etiquettes[0]) . '</text><text class="t" x="' . $w . '" y="' . ($h + 16) . '" text-anchor="end">' . e($etiquettes[$n - 1]) . '</text></svg>';
    return $s . '<p class="legende">' . $leg . '</p>';
}
