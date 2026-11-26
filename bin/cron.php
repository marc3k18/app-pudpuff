<?php
declare(strict_types=1);
/*
 * Cron de Pu d'Puff! (plan 11.5), chaque minute, usager pudpuff (/etc/cron.d/pudpuff) :
 *  1. crée la ligne du jour et les jours manqués, fige les journées terminées;
 *  2. envoie les notifications dues (une seule fois chacune grâce à la clé unique de notifications_envois).
 * Rien n'est envoyé pendant les heures silencieuses, et rien n'est rattrapé après (fenêtre de 10 minutes).
 * Journal : /var/log/pudpuff-cron.log (seulement quand il se passe quelque chose).
 * Essai sans rien envoyer : php bin/cron.php --essai
 */
if (PHP_SAPI !== 'cli') exit(1);
require_once __DIR__ . '/../src/bootstrap.php';
require_once __DIR__ . '/../src/donnees.php';
require_once __DIR__ . '/../src/webauthn.php';
require_once __DIR__ . '/../src/push.php';

$essai = in_array('--essai', $argv, true);
const FENETRE_MIN = 10;

function journal(string $m): void { printf("%s %s\n", gmdate('Y-m-d H:i:s'), $m); }

// R46 : une fois l'heure, les exports de plus de 90 jours sont effacés (même avant le jour 1)
if ((int)gmdate('i') === 17 && !$essai) { $np = purger_exports(); if ($np) journal("exports purgés : $np"); }

if (date_depart() === '') exit(0);
assurer_plan();

$auj = aujourdhui();
$l = ligne_plan($auj);
if (!$l) exit(0);
$maintenant = maintenant();
$minute = minutes_locales($maintenant);

/** Minute locale dans la fenêtre [debut, debut + 10 min) (en tenant compte de minuit). */
function dans_fenetre(int $minute, int $debut): bool
{
    $d = (($minute - $debut) % 1440 + 1440) % 1440;
    return $d < FENETRE_MIN;
}

function silence(int $minute): bool
{
    $a = reglage_int('silence_debut_min');
    $b = reglage_int('silence_fin_min');
    if ($a === $b) return false;
    return $a < $b ? ($minute >= $a && $minute < $b) : ($minute >= $a || $minute < $b);
}

/** Envoie une seule fois par clé. */
function notifier(string $type, string $jour, string $cle, string $texte, string $url = '/'): void
{
    global $essai;
    if ($essai) { journal("[essai] $type : $texte"); return; }
    if (q('INSERT IGNORE INTO notifications_envois (type, jour, cle) VALUES (?, ?, ?)', [$type, $jour, $cle])->rowCount() !== 1) return;
    $n = (int)q('SELECT COUNT(*) FROM abonnements_push')->fetchColumn();
    $ok = $n ? push_tous(APP_NOM, $texte, $url) : 0;
    journal("$type envoyé à $ok appareil(s) sur $n");
}

/** R30 : avec les notifications discrètes, le texte sans chiffre remplace le texte complet. */
function texte_notif(string $complet, string $discret): string
{
    return reglage('notif_discret') === '1' ? $discret : $complet;
}

if (silence($minute)) exit(0);
$permises = (int)$l['permises'];
$fumees = fumees_jour($auj);

// Rappel du matin : l'objectif du jour
if (reglage('notif_matin') === '1' && dans_fenetre($minute, reglage_int('notif_matin_min'))) {
    $txt = $permises === 0 ? 'Objectif du jour : zéro. Une journée à la fois.' : 'Objectif du jour : ' . pluriel_txt($permises) . '.';
    if ((int)$l['pause']) $txt .= ' (pause en cours)';
    notifier('matin', $auj, 'matin:' . $auj, texte_notif($txt, 'Nouvelle journée : ton objectif t\'attend dans l\'appli.'));
}

// Méthode D : « c'est permis »
if (reglage('notif_permise') === '1' && $l['methode'] === 'D' && (int)$l['intervalle_min'] > 0) {
    $der = q('SELECT MAX(ts) FROM cigarettes WHERE jour = ? AND supprimee = 0', [$auj])->fetchColumn();
    if ($der) {
        $proch = prochaine_permise_d(ts_utc((string)$der), (int)$l['intervalle_min'], instant_du_jour($auj, reglage_int('lever_min')));
        if ($maintenant >= $proch && $maintenant < $proch + FENETRE_MIN * 60 && $fumees < $permises) {
            notifier('permise', $auj, 'permise:' . $auj . ':' . $proch, texte_notif('C\'est permis. Si tu peux attendre encore, c\'est du bonus.', 'Petit rappel de ton plan.'));
        }
    }
}

// Horaire planifié : heure prévue
if (reglage('notif_horaire') === '1' && (int)$l['horaire'] && !in_array($l['methode'], ['D', 'F'], true)) {
    foreach (horaire_du_jour($auj, $permises) as $i => $h) {
        if ($i < $fumees) continue;
        if (dans_fenetre($minute, $h)) notifier('horaire', $auj, 'horaire:' . $auj . ':' . $i, texte_notif('Heure prévue : ' . minutes_hm($h) . '.', 'Petit rappel de ton horaire.'));
    }
}

// Bilan du soir, avec la question « c'est bien zéro? » s'il n'y a aucune saisie (plan 5.4)
if (reglage('notif_soir') === '1' && dans_fenetre($minute, reglage_int('notif_soir_min'))) {
    if ($fumees === 0) notifier('soir', $auj, 'soir:' . $auj, texte_notif('Rien de noté aujourd\'hui, c\'est bien zéro?', 'Un petit retour sur ta journée?'), '/?bilan=' . $auj);
    else notifier('soir', $auj, 'soir:' . $auj, texte_notif('Bilan du jour : ' . $fumees . ' sur ' . $permises . '. ' . ($fumees <= $permises ? 'Belle journée!' : 'Demain, on repart à neuf.'), 'Ton bilan du jour t\'attend dans l\'appli.'));
}

// Achat attendu bientôt (R49) : le reste de la cartouche quand une période est ouverte, sinon le stock estimé,
// sous un jour de consommation (seuil réglable). Des paquets en plus de la cartouche peuvent faire arriver l'alerte un peu tôt.
if (reglage('notif_achat') === '1' && q('SELECT 1 FROM achats LIMIT 1')->fetchColumn()) {
    $conso = max(1, $permises);
    $dc = decompte_courant();
    $reste = $dc ? max(0, (int)$dc['reste']) : stock_courant();
    if ($reste < $conso * max(1, reglage_int('notif_achat_seuil_jours'))) {
        notifier('achat', $auj, 'achat:' . $auj, texte_notif(($dc ? 'Ta cartouche achève' : 'Ton stock achève') . ' : il t\'en reste environ ' . $reste . '. Pense à ton prochain achat.', 'Pense à ton prochain achat.'), '/argent');
    }
}

function pluriel_txt(int $n): string { return $n . ' cigarette' . ($n > 1 ? 's' : ''); }
