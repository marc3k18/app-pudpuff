<?php
declare(strict_types=1);
// Public routes without a session: PWA manifest and icons (built from the logo, in storage/icones).

if ($chemin === '/manifest.webmanifest') {
    $v = icons_version();
    header('Content-Type: application/manifest+json; charset=utf-8');
    header('Cache-Control: no-cache');
    echo json_encode([
        'name' => APP_NAME,
        'short_name' => APP_NAME,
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
        // R38: shortcut from the icon. It opens the home screen and highlights the button, without recording anything by itself.
        'shortcuts' => [
            ['name' => 'J\'en ai fumé une', 'short_name' => 'J\'en ai fumé une', 'url' => '/?noter=1', 'icons' => [['src' => '/icon-192.png?v=' . $v, 'sizes' => '192x192', 'type' => 'image/png']]],
        ],
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if (preg_match('~^/(logo\.webp|icon-192\.png|icon-512\.png|maskable-512\.png|apple-180\.png|favicon-48\.png|badge-96\.png)$~', $chemin, $m)) {
    serve_icon($m[1]);
}
if ($chemin === '/favicon.ico') serve_icon('favicon-48.png');
