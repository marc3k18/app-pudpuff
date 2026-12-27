<?php
declare(strict_types=1);
/*
 * Android widget (android/): reads the count of the day and the last cigarettes, records one, cancels a mistaken tap. Nothing else.
 * No session: the request carries its own key (X-Widget-Cle), made on the Security page.
 * Not Authorization: Apache does not hand that header to PHP-FPM by default. Only the SHA-256 of
 * the key is stored, which is enough for a random 256-bit value.
 */

const WIDGET_KEY = 'widget_cle';

/** New key for the widget. The previous one stops working. */
function widget_new_key(): string
{
    $cle = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    setting_set(WIDGET_KEY, hash('sha256', $cle));
    return $cle;
}

/** Android link that opens the widget app, and only that app, with the key. Not installed: back to the Security page. */
function widget_link(string $cle): string
{
    return 'intent://relier?cle=' . $cle . '#Intent;scheme=pudpuff;package=ca.kaifi.pudpuff.widget;S.browser_fallback_url='
        . rawurlencode(app_url() . '/plus/securite') . ';end';
}

function widget_allowed(): bool
{
    $h = setting(WIDGET_KEY);
    return $h !== '' && hash_equals($h, hash('sha256', (string)($_SERVER['HTTP_X_WIDGET_CLE'] ?? '')));
}

/**
 * Count and target of the day, with its bounds: the widget starts over by itself at the rollover, even offline.
 * The last two cigarettes: it still knows the previous one when the last one is cancelled offline.
 */
function widget_state(): array
{
    $auj = today();
    $l = q('SELECT uuid, ts FROM cigarettes WHERE supprimee = 0 ORDER BY ts DESC, id DESC LIMIT 2')->fetchAll();
    return ['ok' => true, 'fumees' => smoked_on_day($auj), 'permises' => (int)(plan_row($auj)['permises'] ?? 0),
        'debut_ts' => day_start($auj, timezone_history()) * 1000, 'fin_ts' => day_end($auj, timezone_history()) * 1000,
        'dernieres' => array_map(fn($c) => ['uuid' => $c['uuid'], 'ts' => ts_utc((string)$c['ts']) * 1000], $l)];
}

if ($chemin === '/api/widget') {
    if (!widget_allowed()) json_out(['erreur' => 'Widget pas relié.'], 401);
    if (start_date() === '') json_out(['erreur' => 'Choisis d\'abord ton jour 1.'], 409);
    ensure_plan();
    if ($post) {
        $in = json_in();
        $uuid = is_string($in['uuid'] ?? null) ? strtolower($in['uuid']) : '';
        if (!is_valid_uuid($uuid)) json_out(['erreur' => 'Identifiant invalide.'], 422);
        $type = $in['type'] ?? '';
        if ($type === 'cigarette') {
            $ts = is_numeric($in['ts'] ?? null) ? intdiv((int)$in['ts'], 1000) : 0;
            if ($ts <= 0 || event_too_old($ts)) json_out(['erreur' => 'Heure trop ancienne : pas enregistrée.'], 422);
            record_cigarette($uuid, $ts);
        } elseif ($type === 'annuler') {
            cancel_cigarette($uuid);
        } else {
            json_out(['erreur' => 'Type inconnu.'], 422);
        }
    }
    json_out(widget_state());
}
