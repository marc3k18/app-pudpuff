<?php
declare(strict_types=1);

/* ================= Health check (uptime monitor): first, without session or cookie ================= */
$chemin = rtrim((string)parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), '/') ?: '/';
if ($chemin === '/sante') {
    header('Content-Type: text/plain; charset=utf-8');
    header('Cache-Control: no-store');
    try {
        require __DIR__ . '/../src/bootstrap.php';
        $ok = (int)db()->query('SELECT 1')->fetchColumn() === 1;
    } catch (Throwable $ex) {
        error_log('pudpuff /sante : ' . $ex->getMessage());
        $ok = false;
    }
    http_response_code($ok ? 200 : 503);
    exit($ok ? 'ok' : 'base de données injoignable');
}

require __DIR__ . '/../src/bootstrap.php';
require __DIR__ . '/../src/donnees.php';
require __DIR__ . '/../src/images.php';
require __DIR__ . '/../src/vues.php';
require __DIR__ . '/../src/changelog.php';
require __DIR__ . '/../src/webauthn.php';
require __DIR__ . '/../src/push.php';

$methodeHttp = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$post = $methodeHttp === 'POST';

/* Public files: manifest and icons (no session) */
require __DIR__ . '/../src/routes/publics.php';

/* Android widget: its own key, no session, no cookie */
require __DIR__ . '/../src/routes/widget.php';

start_session();
if ($post) check_origin();

/* Sign-in, access link, sign-out */
require __DIR__ . '/../src/routes/connexion.php';

/* ================= Everything else requires a session ================= */
if (!account()) {
    if (str_starts_with($chemin, '/api/')) json_out(['erreur' => 'Connexion requise.', 'connexion' => true], 401);
    redirect('/connexion');
}

/* First sign-in: day 1 is asked */
if (start_date() === '' && $chemin !== '/premiere') {
    if (str_starts_with($chemin, '/api/')) json_out(['erreur' => 'Choisis d\'abord ton jour 1.', 'premiere' => true], 409);
    redirect('/premiere');
}
if (start_date() !== '') ensure_plan();

require __DIR__ . '/../src/routes/jour.php';
require __DIR__ . '/../src/routes/suivi.php';
require __DIR__ . '/../src/routes/argent.php';
require __DIR__ . '/../src/routes/plan.php';
require __DIR__ . '/../src/routes/plus.php';
require __DIR__ . '/../src/routes/admin.php';

http_response_code(404);
page('Introuvable', '<section class="bloc"><h1>Page introuvable</h1><p><a href="/">Retour à aujourd\'hui</a></p></section>');
