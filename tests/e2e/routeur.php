<?php
declare(strict_types=1);
/*
 * Routeur du banc d'essai de bout en bout (tests/e2e.php). Jamais servi par Apache : lancé par
 * « php -S 127.0.0.1:8099 -t public tests/e2e/routeur.php » en root, sur la base jetable pudpuff_test.
 * La base réelle « pudpuff » n'est jamais touchée : la connexion est forcée vers pudpuff_test.
 * L'heure peut être fixée par l'en-tête X-Essai-Maintenant (secondes UTC), comme $GLOBALS['PUDPUFF_NOW'] dans tests/run.php.
 */
if (PHP_SAPI !== 'cli-server') exit(1);
$f = __DIR__ . '/../../public' . parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
if ($f !== __DIR__ . '/../../public/' && is_file($f) && !str_ends_with($f, '.php')) return false;
$GLOBALS['PUDPUFF_PDO'] = new PDO('mysql:unix_socket=/run/mysqld/mysqld.sock;dbname=pudpuff_test;charset=utf8mb4', 'root', '', [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false,
]);
$GLOBALS['PUDPUFF_PDO']->exec("SET time_zone = '+00:00'");
if (isset($_SERVER['HTTP_X_ESSAI_MAINTENANT']) && ctype_digit((string)$_SERVER['HTTP_X_ESSAI_MAINTENANT'])) {
    $GLOBALS['PUDPUFF_NOW'] = (int)$_SERVER['HTTP_X_ESSAI_MAINTENANT'];
}
$_SERVER['HTTPS'] = 'on';
require __DIR__ . '/../../public/index.php';
