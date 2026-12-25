<?php
declare(strict_types=1);
/*
 * Pu d'Puff! cron, every minute, as the app user (see deploy/cron/pudpuff):
 *  1. creates today's row and the missed days, freezes finished days;
 *  2. sends the notifications that are due (only once each, thanks to the unique key of notifications_envois);
 *     when no device could be reached, the next run tries again until the window closes.
 * Nothing is sent during quiet hours, and nothing is caught up afterwards (10 minute window).
 * Log: /var/log/pudpuff-cron.log (only when something happens).
 * Dry run without sending anything: php bin/cron.php --essai
 */
if (PHP_SAPI !== 'cli') exit(1);
require_once __DIR__ . '/../src/bootstrap.php';
require_once __DIR__ . '/../src/donnees.php';
require_once __DIR__ . '/../src/webauthn.php';
require_once __DIR__ . '/../src/push.php';

$essai = in_array('--essai', $argv, true);
const WINDOW_MIN = 10;

function log_line(string $m): void { printf("%s %s\n", gmdate('Y-m-d H:i:s'), $m); }

// R46: once an hour, exports older than 90 days are deleted (even before day 1)
if ((int)gmdate('i') === 17 && !$essai) { $np = purge_exports(); if ($np) log_line("exports purgés : $np"); }

if (start_date() === '') exit(0);
ensure_plan();

$auj = today();
$l = plan_row($auj);
if (!$l) exit(0);
$maintenant = now();
$minute = local_minutes($maintenant);

/** Local minute within the window [start, start + 10 min) (midnight aware). */
function in_window(int $minute, int $debut): bool
{
    $d = (($minute - $debut) % 1440 + 1440) % 1440;
    return $d < WINDOW_MIN;
}

function quiet_hours(int $minute): bool
{
    $a = setting_int('silence_debut_min');
    $b = setting_int('silence_fin_min');
    if ($a === $b) return false;
    return $a < $b ? ($minute >= $a && $minute < $b) : ($minute >= $a || $minute < $b);
}

/**
 * Send only once per key. If every device failed for a temporary reason, the key is freed: the next run tries again,
 * as long as the caller's window is open. $reessayer is false for a notification without a window.
 */
function notify(string $type, string $jour, string $cle, string $texte, string $url = '/', bool $reessayer = true): void
{
    global $essai;
    if ($essai) { log_line("[essai] $type : $texte"); return; }
    if (q('INSERT IGNORE INTO notifications_envois (type, jour, cle) VALUES (?, ?, ?)', [$type, $jour, $cle])->rowCount() !== 1) return;
    $n = (int)q('SELECT COUNT(*) FROM abonnements_push')->fetchColumn();
    $temporaires = 0;
    $ok = $n ? push_all(APP_NAME, $texte, $url, $temporaires) : 0;
    if ($reessayer && should_retry_push($ok, $temporaires)) {
        q('DELETE FROM notifications_envois WHERE cle = ?', [$cle]);
        log_line("$type : aucun appareil joint, nouvel essai à la prochaine minute");
        return;
    }
    log_line("$type envoyé à $ok appareil(s) sur $n");
}

/** R30: with discreet notifications, the text without numbers replaces the full text. */
function notification_text(string $complet, string $discret): string
{
    return setting('notif_discret') === '1' ? $discret : $complet;
}

if (quiet_hours($minute)) exit(0);
$permises = (int)$l['permises'];
$fumees = smoked_on_day($auj);

// Morning reminder: today's target
if (setting('notif_matin') === '1' && in_window($minute, setting_int('notif_matin_min'))) {
    $txt = $permises === 0 ? 'Objectif du jour : zéro. Une journée à la fois.' : 'Objectif du jour : ' . plural_text($permises) . '.';
    if ((int)$l['pause']) $txt .= ' (pause en cours)';
    notify('matin', $auj, 'matin:' . $auj, notification_text($txt, 'Nouvelle journée : ton objectif t\'attend dans l\'appli.'));
}

// Method D: "it's allowed"
if (setting('notif_permise') === '1' && $l['methode'] === 'D' && (int)$l['intervalle_min'] > 0) {
    $der = q('SELECT MAX(ts) FROM cigarettes WHERE jour = ? AND supprimee = 0', [$auj])->fetchColumn();
    if ($der) {
        $proch = next_allowed_d(ts_utc((string)$der), (int)$l['intervalle_min'], instant_of_day($auj, setting_int('lever_min')));
        if ($maintenant >= $proch && $maintenant < $proch + WINDOW_MIN * 60 && $fumees < $permises) {
            notify('permise', $auj, 'permise:' . $auj . ':' . $proch, notification_text('C\'est permis. Si tu peux attendre encore, c\'est du bonus.', 'Petit rappel de ton plan.'));
        }
    }
}

// Planned schedule: planned time
if (setting('notif_horaire') === '1' && (int)$l['horaire'] && !in_array($l['methode'], ['D', 'F'], true)) {
    foreach (schedule_of_day($auj, $permises) as $i => $h) {
        if ($i < $fumees) continue;
        if (in_window($minute, $h)) notify('horaire', $auj, 'horaire:' . $auj . ':' . $i, notification_text('Heure prévue : ' . minutes_to_hm($h) . '.', 'Petit rappel de ton horaire.'));
    }
}

// Evening summary, with the "is it really zero?" question when there is no entry
if (setting('notif_soir') === '1' && in_window($minute, setting_int('notif_soir_min'))) {
    if ($fumees === 0) notify('soir', $auj, 'soir:' . $auj, notification_text('Rien de noté aujourd\'hui, c\'est bien zéro?', 'Un petit retour sur ta journée?'), '/?bilan=' . $auj);
    else notify('soir', $auj, 'soir:' . $auj, notification_text('Bilan du jour : ' . $fumees . ' sur ' . $permises . '. ' . ($fumees <= $permises ? 'Belle journée!' : 'Demain, on repart à neuf.'), 'Ton bilan du jour t\'attend dans l\'appli.'));
}

// Purchase expected soon (R49): what is left of the carton when a period is open, otherwise the estimated stock,
// below one day of use (configurable threshold). Packs bought on top of the carton can make the alert come a little early.
if (setting('notif_achat') === '1' && q('SELECT 1 FROM achats LIMIT 1')->fetchColumn()) {
    $conso = max(1, $permises);
    $dc = current_countdown();
    $reste = $dc ? max(0, (int)$dc['reste']) : current_stock();
    if ($reste < $conso * max(1, setting_int('notif_achat_seuil_jours'))) {
        notify('achat', $auj, 'achat:' . $auj, notification_text(($dc ? 'Ta cartouche achève' : 'Ton stock achève') . ' : il t\'en reste environ ' . $reste . '. Pense à ton prochain achat.', 'Pense à ton prochain achat.'), '/argent', false);
    }
}

function plural_text(int $n): string { return $n . ' cigarette' . ($n > 1 ? 's' : ''); }
