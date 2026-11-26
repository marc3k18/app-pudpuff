<?php
declare(strict_types=1);
/*
 * Essais de bout en bout de Pu d'Puff! (version 1.1.0) : vraies requêtes HTTP sur le code de l'appli,
 * servi par le serveur intégré de PHP (tests/e2e/routeur.php), sur la base jetable pudpuff_test.
 * La base réelle « pudpuff » n'est jamais touchée. Root seulement.
 * Usage : php tests/e2e.php   (code de sortie 1 s'il y a un échec)
 */
if (PHP_SAPI !== 'cli') exit;
if (!function_exists('posix_geteuid') || posix_geteuid() !== 0) { fwrite(STDERR, "Lancer en root.\n"); exit(2); }

const PORT = 8099;
const ORIGINE = 'https://pudpuff.kaifi.ca';
$racine = dirname(__DIR__);
$cas = 0; $echecs = 0; $section = '';
function verifie(string $nom, bool $ok, mixed $vu = null): void
{
    global $cas, $echecs, $section;
    $cas++;
    if (!$ok) { $echecs++; echo "  ÉCHEC [$section] $nom" . ($vu !== null ? ' (obtenu : ' . mb_substr(is_string($vu) ? $vu : json_encode($vu, JSON_UNESCAPED_UNICODE), 0, 300) . ')' : '') . "\n"; }
}
function egal(string $nom, mixed $attendu, mixed $vu): void { verifie($nom, $attendu === $vu, $vu); }
function contient(string $nom, string $aiguille, string $texte): void { verifie($nom, str_contains($texte, $aiguille), $aiguille); }
function absent(string $nom, string $aiguille, string $texte): void { verifie($nom, !str_contains($texte, $aiguille), $aiguille); }
function section(string $s): void { global $section; $section = $s; }
/** Instant UTC d'une heure locale de Toronto. */
function t(string $local): int { return (new DateTimeImmutable($local, new DateTimeZone('America/Toronto')))->getTimestamp(); }

/* ---------- Base jetable ---------- */
$root = new PDO('mysql:unix_socket=/run/mysqld/mysqld.sock;charset=utf8mb4', 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
function refaire_base(): PDO
{
    global $root, $racine;
    $root->exec('DROP DATABASE IF EXISTS pudpuff_test');
    $root->exec('CREATE DATABASE pudpuff_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    foreach (['schema.sql', 'depart.sql'] as $f) {
        exec('mariadb pudpuff_test < ' . escapeshellarg("$racine/db/$f") . ' 2>&1', $out, $rc);
        if ($rc !== 0) throw new RuntimeException("$f : " . implode(' ', $out));
    }
    $p = new PDO('mysql:unix_socket=/run/mysqld/mysqld.sock;dbname=pudpuff_test;charset=utf8mb4', 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    $p->exec("SET time_zone = '+00:00'");
    $p->prepare('INSERT INTO comptes (nom, mdp_hash) VALUES (?, ?)')->execute(['essai', password_hash('mot-de-passe-essai', PASSWORD_ARGON2ID)]);
    return $p;
}
function sql(string $q, array $a = []): array { global $bd; $s = $bd->prepare($q); $s->execute($a); return $s->fetchAll(); }
function val(string $q, array $a = []): mixed { $r = sql($q, $a); return $r ? array_values($r[0])[0] : null; }

/* ---------- Client HTTP avec cookie de session et heure fixée ---------- */
$cookie = '';
$heure = null;
/** Requête. Retourne [code, en-têtes (minuscules), corps]. */
function req(string $methode, string $chemin, array|string|null $donnees = null, array $entetes = []): array
{
    global $cookie, $heure;
    $c = curl_init('http://127.0.0.1:' . PORT . $chemin);
    $h = ['Origin: ' . ORIGINE];
    if ($cookie !== '') $h[] = 'Cookie: __Host-pudpuff=' . $cookie;
    if ($heure !== null) $h[] = 'X-Essai-Maintenant: ' . $heure;
    foreach ($entetes as $e) $h[] = $e;
    $opts = [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_CUSTOMREQUEST => $methode, CURLOPT_HTTPHEADER => $h, CURLOPT_TIMEOUT => 20];
    if ($donnees !== null) $opts[CURLOPT_POSTFIELDS] = is_array($donnees) ? http_build_query($donnees) : $donnees;
    curl_setopt_array($c, $opts);
    $r = (string)curl_exec($c);
    $code = (int)curl_getinfo($c, CURLINFO_HTTP_CODE);
    $taille = (int)curl_getinfo($c, CURLINFO_HEADER_SIZE);
    $brut = substr($r, 0, $taille);
    $corps = substr($r, $taille);
    $ent = [];
    foreach (explode("\r\n", $brut) as $l) {
        if (!str_contains($l, ':')) continue;
        [$k, $v] = explode(':', $l, 2);
        $ent[strtolower(trim($k))][] = trim($v);
        if (strtolower(trim($k)) === 'set-cookie' && preg_match('~^__Host-pudpuff=([^;]*)~', trim($v), $m)) $cookie = $m[1] === 'deleted' ? '' : $m[1];
    }
    return [$code, $ent, $corps];
}
function get(string $chemin): array { return req('GET', $chemin); }
function post(string $chemin, array $d = []): array { return req('POST', $chemin, $d, ['Content-Type: application/x-www-form-urlencoded']); }
function api(string $chemin, array $d): array { $r = req('POST', $chemin, json_encode($d), ['Content-Type: application/json', 'Accept: application/json']); $r[3] = json_decode($r[2], true); return $r; }
function lieu(array $r): string { return $r[1]['location'][0] ?? ''; }
/** État du jour tel que la page le donne au téléphone (attribut data-etat). */
function etat_page(string $html): ?array
{
    if (!preg_match('~data-etat="([^"]*)"~', $html, $m)) return null;
    return json_decode(html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'), true);
}
function e_html(string $s): string { return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function uuid(): string { $h = bin2hex(random_bytes(16)); return substr($h, 0, 8) . '-' . substr($h, 8, 4) . '-4' . substr($h, 13, 3) . '-8' . substr($h, 17, 3) . '-' . substr($h, 20, 12); }
function connexion(): void
{
    global $cookie;
    $cookie = '';
    $r = post('/connexion', ['nom' => 'essai', 'mdp' => 'mot-de-passe-essai']);
    if ($r[0] !== 302 || lieu($r) !== '/') throw new RuntimeException('connexion impossible : ' . $r[0] . ' ' . lieu($r));
}
/** Démarre le suivi à une date (route du jour 1). */
function jour1(string $jour): void
{
    $r = post('/premiere', ['jour' => $jour]);
    if ($r[0] !== 302) throw new RuntimeException('jour 1 refusé : ' . $r[0]);
}
function fumer(int $ts, int $n = 1): void
{
    $evs = [];
    for ($i = 0; $i < $n; $i++) $evs[] = ['type' => 'cigarette', 'uuid' => uuid(), 'ts' => ($ts + $i) * 1000];
    $r = api('/api/evenements', ['evenements' => $evs]);
    if ($r[0] !== 200) throw new RuntimeException('événements refusés : ' . $r[0] . ' ' . $r[2]);
}

/* ---------- Serveur ---------- */
$bd = refaire_base();
$journal = tempnam(sys_get_temp_dir(), 'pp-e2e');
$srv = proc_open(['php', '-S', '127.0.0.1:' . PORT, '-t', "$racine/public", "$racine/tests/e2e/routeur.php"], [0 => ['pipe', 'r'], 1 => ['file', $journal, 'a'], 2 => ['file', $journal, 'a']], $tuyaux);
for ($i = 0; $i < 50; $i++) { usleep(100000); if (@fsockopen('127.0.0.1', PORT)) break; }

try {
    require __DIR__ . '/e2e/scenarios.php';
} catch (Throwable $ex) {
    verifie('scénario interrompu : ' . $ex->getMessage() . ' (' . basename($ex->getFile()) . ':' . $ex->getLine() . ')', false);
} finally {
    proc_terminate($srv);
    proc_close($srv);
    $root->exec('DROP DATABASE IF EXISTS pudpuff_test');
    $erreursPhp = array_filter(file($journal) ?: [], fn($l) => preg_match('~PHP (Fatal|Warning|Notice|Deprecated)|pudpuff exception~', $l));
    if ($erreursPhp) { $echecs++; echo "  ÉCHEC erreurs PHP pendant les essais :\n" . implode('', array_slice($erreursPhp, 0, 10)); }
    unlink($journal);
}
if ($echecs) { echo "$echecs échec(s) sur $cas essais de bout en bout.\n"; exit(1); }
echo "$cas essais de bout en bout, tous réussis.\n";
