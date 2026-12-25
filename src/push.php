<?php
declare(strict_types=1);
// Web Push notifications (RFC 8030, 8291, 8292), without an external library.
// Started as a copy of the author's Tchin app and adapted: VAPID keys specific to Pu d'Puff!
// in /etc/pudpuff/pudpuff.env (VAPID_PUBLIC, VAPID_PRIVATE_B64), table abonnements_push.

const PUSH_HOSTS = '~^(fcm\.googleapis\.com|[a-z0-9.-]+\.push\.services\.mozilla\.com|[a-z0-9.-]+\.notify\.windows\.com|web\.push\.apple\.com)$~';

function wp_pub_pem(string $raw): string
{
    return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode(hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200') . $raw), 64, "\n") . "-----END PUBLIC KEY-----\n";
}

function wp_new_key(): array
{
    $k = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
    $d = openssl_pkey_get_details($k)['ec'];
    $raw = "\x04" . str_pad($d['x'], 32, "\0", STR_PAD_LEFT) . str_pad($d['y'], 32, "\0", STR_PAD_LEFT);
    return [$k, $raw];
}

function vapid_public(): string
{
    $k = (string)env('VAPID_PUBLIC', '');
    if ($k === '') throw new RuntimeException('Clé VAPID publique absente de /etc/pudpuff/pudpuff.env.');
    return $k;
}

function vapid_private(): OpenSSLAsymmetricKey
{
    $pem = base64_decode((string)env('VAPID_PRIVATE_B64', ''), true);
    $k = $pem ? openssl_pkey_get_private($pem) : false;
    if ($k === false) throw new RuntimeException('Clé VAPID privée absente ou illisible.');
    return $k;
}

function wp_jwt(string $aud): string
{
    $data = b64u_enc('{"typ":"JWT","alg":"ES256"}') . '.' . b64u_enc(json_encode(['aud' => $aud, 'exp' => time() + 12 * 3600, 'sub' => app_url()]));
    openssl_sign($data, $der, vapid_private(), OPENSSL_ALGO_SHA256);
    // DER -> raw r||s
    $o = 3; $sig = '';
    for ($i = 0; $i < 2; $i++) {
        $len = ord($der[$o]); $v = substr($der, $o + 1, $len); $o += $len + 2;
        $sig .= str_pad(ltrim($v, "\0"), 32, "\0", STR_PAD_LEFT);
    }
    return $data . '.' . b64u_enc($sig);
}

function wp_encrypt(string $payload, string $uaPub, string $auth): string
{
    [$k, $asPub] = wp_new_key();
    $ecdh = openssl_pkey_derive(openssl_pkey_get_public(wp_pub_pem($uaPub)), $k, 32);
    $ikm = hash_hkdf('sha256', $ecdh, 32, "WebPush: info\0" . $uaPub . $asPub, $auth);
    $salt = random_bytes(16);
    $cek = hash_hkdf('sha256', $ikm, 16, "Content-Encoding: aes128gcm\0", $salt);
    $nonce = hash_hkdf('sha256', $ikm, 12, "Content-Encoding: nonce\0", $salt);
    $ct = openssl_encrypt($payload . "\x02", 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, $tag);
    return $salt . pack('N', 4096) . chr(65) . $asPub . $ct . $tag;
}

/** Send to one subscription. Returns the HTTP status. */
function push_one(array $s, array $msg): int
{
    try {
        $u = parse_url($s['endpoint']);
        $body = wp_encrypt(json_encode($msg, JSON_UNESCAPED_UNICODE), b64u_dec($s['p256dh']), b64u_dec($s['auth']));
        $ch = curl_init($s['endpoint']);
        curl_setopt_array($ch, [
            CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/octet-stream', 'Content-Encoding: aes128gcm', 'TTL: 172800', 'Urgency: high',
                'Authorization: vapid t=' . wp_jwt($u['scheme'] . '://' . $u['host']) . ', k=' . vapid_public(),
            ],
        ]);
        curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        if ($code === 404 || $code === 410) q('DELETE FROM abonnements_push WHERE id = ?', [$s['id']]);
        return $code;
    } catch (Throwable $ex) {
        error_log('pudpuff push : ' . $ex->getMessage());
        return 0;
    }
}

/** Send to every subscribed device. Returns the number of successes; $temporaires: failures worth another try. */
function push_all(string $titre, string $texte, string $url = '/', ?int &$temporaires = null): int
{
    $n = 0;
    $temporaires = 0;
    foreach (q('SELECT id, endpoint, p256dh, auth FROM abonnements_push')->fetchAll() as $s) {
        $c = push_one($s, ['title' => $titre, 'body' => $texte, 'url' => $url]);
        if ($c >= 200 && $c < 300) $n++;
        elseif (is_temporary_push_failure($c)) $temporaires++;
    }
    return $n;
}

function push_register(array $in): bool
{
    $ep = (string)($in['endpoint'] ?? '');
    $u = parse_url($ep);
    if (($u['scheme'] ?? '') !== 'https' || !preg_match(PUSH_HOSTS, $u['host'] ?? '') || strlen($ep) > 1000) return false;
    if (!empty($in['off'])) { q('DELETE FROM abonnements_push WHERE hash = ?', [hash('sha256', $ep)]); return true; }
    $p = (string)($in['keys']['p256dh'] ?? ''); $a = (string)($in['keys']['auth'] ?? '');
    try {
        if (strlen(b64u_dec($p)) !== 65 || strlen(b64u_dec($a)) !== 16) return false;
    } catch (Throwable) {
        return false;
    }
    q('INSERT INTO abonnements_push (hash, endpoint, p256dh, auth) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE p256dh = VALUES(p256dh), auth = VALUES(auth)',
        [hash('sha256', $ep), $ep, $p, $a]);
    return true;
}
