<?php
declare(strict_types=1);
// Routes publiques sans session : manifeste PWA et icônes (tirées du logo de Marc, dans storage/icones).

if ($chemin === '/manifest.webmanifest') {
    $v = icones_version();
    header('Content-Type: application/manifest+json; charset=utf-8');
    header('Cache-Control: no-cache');
    echo json_encode([
        'name' => APP_NOM,
        'short_name' => APP_NOM,
        'description' => 'Diminuer, puis arrêter la cigarette, une journée à la fois.',
        'lang' => 'fr-CA',
        'start_url' => '/',
        'scope' => '/',
        'display' => 'standalone',
        'orientation' => 'portrait',
        'background_color' => '#0d0c10',
        'theme_color' => '#0d0c10',
        'icons' => [
            ['src' => '/icon-192.png?v=' . $v, 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
            ['src' => '/icon-512.png?v=' . $v, 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
            ['src' => '/maskable-512.png?v=' . $v, 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
        ],
        // R38 : raccourci depuis l'icône. Il ouvre l'accueil et met le bouton en évidence, sans rien noter tout seul.
        'shortcuts' => [
            ['name' => 'J\'en ai fumé une', 'short_name' => 'J\'en ai fumé une', 'url' => '/?noter=1', 'icons' => [['src' => '/icon-192.png?v=' . $v, 'sizes' => '192x192', 'type' => 'image/png']]],
        ],
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if (preg_match('~^/(logo\.webp|icon-192\.png|icon-512\.png|maskable-512\.png|apple-180\.png|favicon-48\.png|badge-96\.png)$~', $chemin, $m)) {
    servir_icone($m[1]);
}
if ($chemin === '/favicon.ico') servir_icone('favicon-48.png');
