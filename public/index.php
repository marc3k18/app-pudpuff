<?php
declare(strict_types=1);

/* ================= Santé (Uptime Kuma) : avant tout, sans session ni cookie ================= */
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

/* Fichiers publics : manifeste et icônes (sans session) */
require __DIR__ . '/../src/routes/publics.php';

demarrer_session();
if ($post) verifier_origine();

/* Connexion, lien d'accès, déconnexion */
require __DIR__ . '/../src/routes/connexion.php';

/* ================= Tout le reste exige une connexion ================= */
if (!compte()) {
    if (str_starts_with($chemin, '/api/')) json_out(['erreur' => 'Connexion requise.', 'connexion' => true], 401);
    redirect('/connexion');
}

/* Première connexion : le jour 1 est demandé (plan, décision 14) */
if (date_depart() === '' && $chemin !== '/premiere') {
    if (str_starts_with($chemin, '/api/')) json_out(['erreur' => 'Choisis d\'abord ton jour 1.', 'premiere' => true], 409);
    redirect('/premiere');
}
if (date_depart() !== '') assurer_plan();

require __DIR__ . '/../src/routes/jour.php';
require __DIR__ . '/../src/routes/progres.php';
require __DIR__ . '/../src/routes/argent.php';
require __DIR__ . '/../src/routes/plan.php';
require __DIR__ . '/../src/routes/plus.php';
require __DIR__ . '/../src/routes/admin.php';

http_response_code(404);
page('Introuvable', '<section class="bloc"><h1>Page introuvable</h1><p><a href="/">Retour à aujourd\'hui</a></p></section>');
