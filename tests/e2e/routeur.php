<?php
declare(strict_types=1);
/*
 * Router of the end-to-end test bench (tests/e2e.php). Never served by Apache: started with
 * "php -S 127.0.0.1:8099 -t public tests/e2e/routeur.php" as root, on the throwaway database pudpuff_test.
 * The real "pudpuff" database is never touched: the connection is forced to pudpuff_test.
 * The time can be pinned with the X-Essai-Maintenant header (UTC seconds), like $GLOBALS['PUDPUFF_NOW'] in tests/run.php.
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
