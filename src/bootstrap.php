<?php
declare(strict_types=1);

/*
 * Socle de Pu d'Puff! : secrets, base, réglages, session, protection des requêtes.
 * Repris de Tchin par copie (plan 11.2) et adapté : aucun include hors de /var/www/pudpuff.
 */

const APP_ROOT = '/var/www/pudpuff';
const APP_NOM = "Pu d'Puff!";
const ENV_FICHIER = '/etc/pudpuff/pudpuff.env';
const STORAGE = APP_ROOT . '/storage';

require __DIR__ . '/calc.php';

/* Filet : une exception non attrapée est notée en détail dans le journal; l'usager voit un message simple. */
set_exception_handler(function (Throwable $ex): void {
    error_log('pudpuff exception ' . $ex::class . ' : ' . $ex->getMessage() . ' (' . $ex->getFile() . ':' . $ex->getLine() . ")\n" . $ex->getTraceAsString());
    if (PHP_SAPI === 'cli') { fwrite(STDERR, 'Erreur : ' . $ex->getMessage() . PHP_EOL); exit(255); }
    $msg = 'Quelque chose a planté de notre bord. Réessaie dans un instant.';
    $json = veut_json();
    if (!headers_sent()) {
        header_remove('Location');
        http_response_code(500);
        header('Content-Type: ' . ($json ? 'application/json' : 'text/html; charset=utf-8'));
        header('Cache-Control: no-store');
    }
    if ($json) { echo json_encode(['erreur' => $msg], JSON_UNESCAPED_UNICODE); return; }
    echo '<!doctype html><html lang="fr-CA"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<title>Oups : ' . e(APP_NOM) . '</title></head><body style="font-family:system-ui;padding:2rem;background:#121010;color:#f5efe4">'
        . '<h1>Oups.</h1><p>' . e($msg) . '</p><p><a style="color:#f2a531" href="/">Retour à l\'accueil</a></p></body></html>';
});

function veut_json(): bool
{
    return str_contains((string)($_SERVER['HTTP_ACCEPT'] ?? ''), 'json') || str_contains((string)($_SERVER['CONTENT_TYPE'] ?? ''), 'json');
}

function env(string $k, ?string $d = null): ?string
{
    static $e = null;
    if ($e === null) {
        $e = [];
        foreach (@file(ENV_FICHIER, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $l) {
            if ($l === '' || $l[0] === '#' || !str_contains($l, '=')) continue;
            [$a, $b] = explode('=', $l, 2);
            $e[trim($a)] = trim($b);
        }
    }
    return $e[$k] ?? $d;
}

/** Adresse publique de l'appli (secrets), sans barre finale. */
function app_url(): string
{
    return rtrim((string)env('APP_URL', 'https://pudpuff.kaifi.ca'), '/');
}

/** Connexion à la base. Les essais (tests/run.php) peuvent fournir leur propre connexion dans $GLOBALS['PUDPUFF_PDO']. */
function db(): PDO
{
    static $p = null;
    if (isset($GLOBALS['PUDPUFF_PDO']) && $GLOBALS['PUDPUFF_PDO'] instanceof PDO) return $GLOBALS['PUDPUFF_PDO'];
    if ($p === null) {
        $p = new PDO(
            'mysql:host=' . env('DB_HOST', 'localhost') . ';dbname=' . env('DB_NAME') . ';charset=utf8mb4',
            env('DB_USER'), env('DB_PASS'),
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]
        );
        $p->exec("SET time_zone = '+00:00'");
    }
    return $p;
}

/**
 * Transaction autour d'une opération en plusieurs écritures (R10). Déjà dans une transaction : $f est appelée telle quelle.
 * En cas d'exception : retour arrière, caches de réglages et de fuseaux oubliés (ils ont pu changer pendant $f), puis l'exception repart.
 */
function transaction(callable $f): mixed
{
    $pdo = db();
    if ($pdo->inTransaction()) return $f();
    $pdo->beginTransaction();
    try {
        $r = $f();
        $pdo->commit();
        return $r;
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        reglages_oublier();
        // fuseaux_oublier() est dans donnees.php, que bin/lien-acces.php ne charge pas
        if (function_exists('fuseaux_oublier')) fuseaux_oublier();
        throw $ex;
    }
}

/** Requête préparée. Toutes les requêtes passent par ici. */
function q(string $sql, array $args = []): PDOStatement
{
    $s = db()->prepare($sql);
    $s->execute($args);
    return $s;
}

/** Heure courante (secondes UTC). Les essais peuvent la fixer avec $GLOBALS['PUDPUFF_NOW']. */
function maintenant(): int
{
    return isset($GLOBALS['PUDPUFF_NOW']) ? (int)$GLOBALS['PUDPUFF_NOW'] : time();
}

function dt_utc(int $ts): string { return gmdate('Y-m-d H:i:s', $ts); }
function ts_utc(string $dt): int { return (new DateTimeImmutable($dt, utc()))->getTimestamp(); }

/* ---------- Réglages (table reglages, Administration) ---------- */

function reglage(string $k): string
{
    $c = &$GLOBALS['PUDPUFF_REGLAGES'];
    if (!is_array($c)) {
        $c = [];
        foreach (q('SELECT cle, valeur FROM reglages')->fetchAll() as $r) $c[$r['cle']] = (string)$r['valeur'];
    }
    return $c[$k] ?? '';
}

function reglage_int(string $k): int
{
    return (int)reglage($k);
}

function reglage_set(string $k, string $v): void
{
    q('INSERT INTO reglages (cle, valeur) VALUES (?, ?) ON DUPLICATE KEY UPDATE valeur = VALUES(valeur)', [$k, $v]);
    if (is_array($GLOBALS['PUDPUFF_REGLAGES'] ?? null)) $GLOBALS['PUDPUFF_REGLAGES'][$k] = $v;
}

/** Oublie les réglages lus (après une modification hors de reglage_set, ou dans les essais). */
function reglages_oublier(): void
{
    $GLOBALS['PUDPUFF_REGLAGES'] = null;
}

/* ---------- Sorties ---------- */

function e(mixed $s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function redirect(string $to): never
{
    header('Location: ' . $to);
    exit;
}

function json_out(array $d, int $code = 200): never
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function json_in(): array
{
    $j = json_decode((string)file_get_contents('php://input'), true);
    return is_array($j) ? $j : [];
}

function flash(?string $msg = null): ?string
{
    if ($msg !== null) { $_SESSION['flash'] = $msg; return null; }
    $m = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return is_string($m) ? $m : null;
}

function client_ip(): string
{
    $ip = (string)($_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
    return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '0.0.0.0';
}

/** Texte d'un champ : espaces enlevés, coupé à la longueur de la colonne, null si vide. */
function clip(mixed $s, int $max): ?string
{
    $t = trim((string)$s);
    return $t === '' ? null : mb_substr($t, 0, $max);
}

/* ---------- Session et protection des requêtes (plan 11.3 et 11.4) ---------- */

function demarrer_session(): void
{
    $jours = max(1, min(30, reglage_int('session_jours') ?: 30));
    session_name('__Host-pudpuff');
    session_set_cookie_params(['lifetime' => 86400 * $jours, 'path' => '/', 'secure' => true, 'httponly' => true, 'samesite' => 'Strict']);
    ini_set('session.use_strict_mode', '1');
    ini_set('session.gc_maxlifetime', (string)(86400 * $jours));
    session_start();
}

/**
 * Protection contre les requêtes forgées qui ne bloque pas la file hors ligne : vérification de l'origine
 * (en-tête Origin, sinon Sec-Fetch-Site) en plus du cookie SameSite=Strict. Pas de jeton qui périme.
 */
function origine_ok(): bool
{
    $o = (string)($_SERVER['HTTP_ORIGIN'] ?? '');
    if ($o !== '') return hash_equals(app_url(), $o);
    return ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '') === 'same-origin';
}

function verifier_origine(): void
{
    if (origine_ok()) return;
    error_log('pudpuff : requête refusée, origine invalide (' . client_ip() . ')');
    if (veut_json()) json_out(['erreur' => 'Requête refusée.'], 403);
    http_response_code(403);
    exit('Requête refusée.');
}

function compte(): ?array
{
    static $c = false;
    if ($c === false) {
        $c = empty($_SESSION['uid']) ? null : (q('SELECT id, nom, session_v, mdp_hash FROM comptes WHERE id = ?', [$_SESSION['uid']])->fetch() ?: null);
        if ($c && (int)($_SESSION['sv'] ?? 0) !== (int)$c['session_v']) $c = null;
    }
    return $c;
}

function connecter(int $uid): void
{
    session_regenerate_id(true);
    $_SESSION['uid'] = $uid;
    $_SESSION['sv'] = (int)q('SELECT session_v FROM comptes WHERE id = ?', [$uid])->fetchColumn();
    $_SESSION['auth_at'] = time();
}

/** Invalide toutes les autres sessions (après un changement de mot de passe ou de clé). */
function bump_sessions(int $uid): void
{
    q('UPDATE comptes SET session_v = session_v + 1 WHERE id = ?', [$uid]);
    if ((int)($_SESSION['uid'] ?? 0) === $uid) $_SESSION['sv'] = (int)q('SELECT session_v FROM comptes WHERE id = ?', [$uid])->fetchColumn();
}

/* ---------- Tentatives de connexion : délai croissant (plan 11.3) ---------- */

/** Secondes à attendre avant la prochaine tentative pour cette adresse IP (0 si permis). */
/**
 * Attente avant un essai de connexion. Par adresse toujours; $global (R45) ajoute le frein toutes adresses confondues,
 * appelé seulement par le formulaire nom et mot de passe : la clé d'accès n'est jamais bloquée par quelqu'un d'autre.
 */
function attente_connexion(bool $global = false): int
{
    if ($global) {
        $g = q('SELECT COUNT(*) AS n, MAX(ts) AS d FROM tentatives WHERE ok = 0 AND ts > UTC_TIMESTAMP() - INTERVAL 15 MINUTE')->fetch();
        $seuil = max(5, reglage_int('max_tentatives_global') ?: 20);
        $a = attente_globale((int)$g['n'], $g['d'] ? ts_utc((string)$g['d']) : null, $seuil, time());
        if ($a > 0) return max($a, attente_connexion());
    }
    $max = max(3, reglage_int('max_tentatives') ?: 8);
    $r = q('SELECT COUNT(*) AS n, MAX(ts) AS d FROM tentatives WHERE ip = ? AND ok = 0 AND ts > UTC_TIMESTAMP() - INTERVAL 1 DAY', [client_ip()])->fetch();
    $n = (int)$r['n'];
    if ($n < 3) return 0;
    // 3 échecs : 30 s, puis le double à chaque échec, jusqu'à 1 heure; au-delà du maximum : 1 heure fixe
    $delai = $n >= $max ? 3600 : min(3600, 30 * (2 ** ($n - 3)));
    $reste = ts_utc((string)$r['d']) + $delai - time();
    return max(0, $reste);
}

function noter_tentative(bool $ok): void
{
    q('INSERT INTO tentatives (ip, ok, ts) VALUES (?, ?, UTC_TIMESTAMP())', [client_ip(), $ok ? 1 : 0]);
    if ($ok) q('DELETE FROM tentatives WHERE ip = ? AND ok = 0', [client_ip()]);
    q('DELETE FROM tentatives WHERE ts < UTC_TIMESTAMP() - INTERVAL 30 DAY');
    if (!$ok) error_log('pudpuff : échec de connexion depuis ' . client_ip());
}

function hacher_mdp(string $pw): string
{
    return password_hash($pw, PASSWORD_ARGON2ID);
}

/** Nom d'utilisateur : 2 à 40 caractères, lettres, chiffres, espace, point, tiret court, souligné. */
function probleme_nom(string $nom): ?string
{
    if (!preg_match('~^[\p{L}\p{N}._ -]{2,40}$~u', $nom)) return 'Le nom d\'utilisateur doit avoir de 2 à 40 caractères (lettres, chiffres, espace, point, tiret, souligné).';
    return null;
}

function probleme_mdp(string $pw): ?string
{
    $min = max(8, reglage_int('mdp_min') ?: 10);
    if (mb_strlen($pw) < $min) return "Le mot de passe doit avoir au moins $min caractères.";
    if (mb_strlen($pw) > 200) return 'Le mot de passe est trop long.';
    return null;
}
