<?php
declare(strict_types=1);

/*
 * Couche de données de Pu d'Puff! : lit la base et appelle les fonctions pures de calc.php.
 * Aucun HTML ici. Les routes appellent ces fonctions.
 */

/* ===================== Jour logique ===================== */

function fuseaux_hist(): array
{
    $h = &$GLOBALS['PUDPUFF_FUSEAUX'];
    if (!is_array($h)) {
        $h = [];
        foreach (q('SELECT effet, tz, coupure_min FROM fuseaux ORDER BY effet IS NOT NULL, effet, id')->fetchAll() as $r) {
            $h[] = ['effet' => (string)($r['effet'] ?? ''), 'tz' => $r['tz'], 'coupure' => (int)$r['coupure_min']];
        }
        if ($h === []) $h = [['effet' => '', 'tz' => 'America/Toronto', 'coupure' => 240]];
    }
    return $h;
}

function fuseaux_oublier(): void { $GLOBALS['PUDPUFF_FUSEAUX'] = null; }

function jour_de(int $ts): string { return jour_logique_hist($ts, fuseaux_hist()); }
function aujourdhui(): string { return jour_de(maintenant()); }
function tz_du_jour(string $jour): string { return (string)fuseau_du_jour($jour, fuseaux_hist())['tz']; }

/** Instant UTC d'une heure locale (minutes) d'un jour logique. */
function instant_du_jour(string $jour, int $minutes): int
{
    $f = fuseau_du_jour($jour, fuseaux_hist());
    // Une heure avant la coupure appartient au lendemain civil (ex. coucher à 1 h)
    if ($minutes < (int)$f['coupure']) $minutes += 1440;
    return instant_local($jour, $minutes, (string)$f['tz']);
}

/** Heure locale « 21 h 05 » d'un instant UTC, dans le fuseau du jour logique. */
function heure_locale(int $ts): string
{
    $d = (new DateTimeImmutable('@' . $ts))->setTimezone(new DateTimeZone(tz_du_jour(jour_de($ts))));
    return $d->format('G') . ' h ' . $d->format('i');
}

/** Minutes depuis minuit (heure locale) d'un instant UTC. */
function minutes_locales(int $ts): int
{
    $d = (new DateTimeImmutable('@' . $ts))->setTimezone(new DateTimeZone(tz_du_jour(jour_de($ts))));
    return (int)$d->format('G') * 60 + (int)$d->format('i');
}

/** Changement de fuseau ou d'heure de coupure : effet au prochain jour logique. */
function changer_fuseau(string $tz, int $coupure): void
{
    $demain = jour_ajoute(aujourdhui(), 1);
    q('INSERT INTO fuseaux (effet, tz, coupure_min) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE tz = VALUES(tz), coupure_min = VALUES(coupure_min)', [$demain, $tz, $coupure]);
    fuseaux_oublier();
}

/** Fuseau et coupure en vigueur, et le changement prévu s'il y en a un. */
function fuseau_courant(): array
{
    $h = fuseaux_hist();
    $auj = aujourdhui();
    $cur = fuseau_du_jour($auj, $h);
    $futur = null;
    foreach ($h as $x) if ($x['effet'] !== '' && $x['effet'] > $auj) $futur = $x;
    return ['courant' => $cur, 'prevu' => $futur];
}

/* ===================== Faits de base ===================== */

function date_depart(): string { return reglage('date_depart'); }

function fumees_jour(string $jour): int
{
    return (int)q('SELECT COUNT(*) FROM cigarettes WHERE jour = ? AND supprimee = 0', [$jour])->fetchColumn();
}

/** Cigarettes fumées du jour $a au jour $b inclus (0 si $b < $a). */
function fumees_entre(string $a, string $b): int
{
    if ($b < $a) return 0;
    return (int)q('SELECT COUNT(*) FROM cigarettes WHERE jour BETWEEN ? AND ? AND supprimee = 0', [$a, $b])->fetchColumn();
}

function activation_pour(string $jour): ?array
{
    $r = q('SELECT id, effet, methode, params, horaire FROM methodes_historique WHERE effet <= ? ORDER BY effet DESC, id DESC LIMIT 1', [$jour])->fetch();
    if (!$r) return null;
    $r['params'] = json_decode((string)$r['params'], true) ?: [];
    return $r;
}

/** Activation qui entrera en vigueur après aujourd'hui (changement prévu pour demain). */
function activation_prevue(): ?array
{
    $r = q('SELECT id, effet, methode, params, horaire FROM methodes_historique WHERE effet > ? ORDER BY effet DESC, id DESC LIMIT 1', [aujourdhui()])->fetch();
    if (!$r) return null;
    $r['params'] = json_decode((string)$r['params'], true) ?: [];
    return $r;
}

function pause_le(string $jour): bool
{
    return (bool)q('SELECT 1 FROM pauses WHERE debut <= ? AND (fin IS NULL OR fin >= ?) LIMIT 1', [$jour, $jour])->fetchColumn();
}

/** Prolongation après un écart : les X jours qui suivent le jour de la décision. */
function prolongation_le(string $jour): bool
{
    return (bool)q("SELECT 1 FROM ecarts WHERE decision = 'rester' AND ? BETWEEN DATE_ADD(jour, INTERVAL 2 DAY) AND DATE_ADD(jour, INTERVAL 1 + jours DAY) LIMIT 1", [$jour])->fetchColumn();
}

function moments_actifs(): array
{
    return q('SELECT id, nom, quantite, difficulte, ordre, declencheur_id FROM moments WHERE actif = 1 ORDER BY ordre, id')->fetchAll();
}

function ligne_plan(string $jour): ?array
{
    return q('SELECT jour, permises, methode, hist_id, k, reference, prix_cents, nb_cigs, pause, prolongation, horaire, intervalle_min, termine, zero_confirme FROM plan_jours WHERE jour = ?', [$jour])->fetch() ?: null;
}

/* ===================== Périodes de cartouche (plan 4.9) ===================== */

function periode_pour(string $jour): ?array
{
    return q('SELECT id, achat_id, jour1, budget, duree, date_cible, jours_pause, ferme_le FROM periodes_cartouche WHERE jour1 <= ? ORDER BY jour1 DESC, id DESC LIMIT 1', [$jour])->fetch() ?: null;
}

/** Jours de pause dans la période, du jour 1 jusqu'au jour donné inclus. */
function jours_pause_periode(array $per, string $jusqua): int
{
    $n = 0;
    foreach (q('SELECT debut, fin FROM pauses WHERE debut <= ? AND (fin IS NULL OR fin >= ?)', [$jusqua, $per['jour1']])->fetchAll() as $p) {
        $a = max((string)$p['debut'], (string)$per['jour1']);
        $b = min((string)($p['fin'] ?? $jusqua), $jusqua);
        if ($b >= $a) $n += jours_entre($a, $b) + 1;
    }
    return $n;
}

/** Contexte H d'un jour : reste au matin, jours restants, plafond, permis du dernier jour de la période. Null sans période. */
function contexte_h(string $jour): ?array
{
    $per = periode_pour($jour);
    if (!$per) return null;
    $pause = jours_pause_periode($per, $jour);
    $cible = date_cible_periode((string)$per['jour1'], (int)$per['duree'], $pause);
    $jr = jours_entre($jour, $cible);
    $reste = (int)$per['budget'] - fumees_entre((string)$per['jour1'], jour_ajoute($jour, -1));
    $dernier = null;
    if ($jr <= 0) {
        $d = ligne_plan(jour_ajoute($cible, -1));
        $dernier = $d ? (int)$d['permises'] : null;
    }
    return ['reste' => $reste, 'jr' => $jr, 'plafond' => reglage_int('h_plafond'), 'dernier' => $dernier, 'cible' => $cible, 'periode' => $per];
}

/** Décompte de l'écran principal (plan 6.5), en direct. Null sans période ouverte. */
function decompte_courant(): ?array
{
    $auj = aujourdhui();
    $per = periode_pour($auj);
    if (!$per) return null;
    $pause = jours_pause_periode($per, $auj);
    $d = decompte((int)$per['budget'], fumees_entre((string)$per['jour1'], $auj), (string)$per['jour1'], (int)$per['duree'], $pause, $auj, moyenne_habituelle());
    return $d + ['jour1' => (string)$per['jour1'], 'budget' => (int)$per['budget'], 'periode_id' => (int)$per['id']];
}

/**
 * Ouvre une période (achat d'un format qui ouvre un décompte, ou saisie manuelle).
 * Ferme seulement les périodes ouvertes qui commencent avant ou le même jour (R09). S'il existe déjà une période
 * plus récente (achat antidaté), la nouvelle est fermée tout de suite à la date de cette période.
 */
function ouvrir_periode(?int $achatId, string $jour1, int $budget, int $duree): int
{
    q('UPDATE periodes_cartouche SET ferme_le = ? WHERE ferme_le IS NULL AND jour1 <= ?', [$jour1, $jour1]);
    $suivante = q('SELECT MIN(jour1) FROM periodes_cartouche WHERE jour1 > ?', [$jour1])->fetchColumn();
    q('INSERT INTO periodes_cartouche (achat_id, jour1, budget, duree, date_cible, ferme_le) VALUES (?, ?, ?, ?, ?, ?)',
        [$achatId, $jour1, $budget, $duree, jour_ajoute($jour1, $duree), $suivante ? (string)$suivante : null]);
    return (int)db()->lastInsertId();
}

/** Durée de base de la prochaine cartouche, puis ajout de jours pour la suivante (plan 4.9, « ajout de jours à chaque nouvelle cartouche »). */
function prendre_duree_cartouche(): int
{
    $d = max(1, reglage_int('h_duree'));
    $ajout = reglage_int('h_ajout');
    if ($ajout > 0) reglage_set('h_duree', (string)($d + $ajout));
    return $d;
}

/** Saisie manuelle à l'activation de H : date d'achat et reste au moment de la saisie. */
function periode_manuelle(string $jour1, int $reste): int
{
    $deja = fumees_entre($jour1, aujourdhui());
    return ouvrir_periode(null, $jour1, max(0, $reste) + $deja, prendre_duree_cartouche());
}

/* ===================== Plan des jours (plan 3.2) ===================== */

/** Contexte de calcul d'un jour : éveil, départ de F, contexte H. */
function contexte_jour(string $jour, ?array $prec): array
{
    $ctx = [
        'eveil' => eveil_minutes(reglage_int('lever_min'), reglage_int('coucher_min')),
        'depart_f' => array_sum(array_map(fn($m) => (int)$m['quantite'], moments_actifs())),
        'h_defaut' => $prec ? (int)$prec['permises'] : reglage_int('h_plafond'),
    ];
    $h = contexte_h($jour);
    if ($h) $ctx['h'] = $h;
    return $ctx;
}

/** Crée (ou recalcule, pour aujourd'hui seulement) la ligne d'un jour. */
function calculer_ligne(string $jour, ?array $prec): ?array
{
    $act = activation_pour($jour);
    if (!$act) return null;
    $pause = pause_le($jour);
    $prolong = !$pause && $act['methode'] !== 'H' && prolongation_le($jour);
    $l = ligne_jour($act, $prec, $pause, $prolong, contexte_jour($jour, $prec));
    $int = null;
    if ($act['methode'] === 'D') $int = intervalle_d($act['params'], $l['k'], eveil_minutes(reglage_int('lever_min'), reglage_int('coucher_min')));
    return [
        'jour' => $jour, 'permises' => $l['permises'], 'methode' => $act['methode'], 'hist_id' => (int)$act['id'], 'k' => $l['k'],
        'reference' => reglage_int('reference'), 'pause' => $pause ? 1 : 0, 'prolongation' => $prolong ? 1 : 0,
        'horaire' => (int)$act['horaire'], 'intervalle_min' => $int,
    ];
}

function inserer_ligne(array $l): void
{
    q('INSERT IGNORE INTO plan_jours (jour, permises, methode, hist_id, k, reference, pause, prolongation, horaire, intervalle_min) VALUES (?,?,?,?,?,?,?,?,?,?)',
        [$l['jour'], $l['permises'], $l['methode'], $l['hist_id'], $l['k'], $l['reference'], $l['pause'], $l['prolongation'], $l['horaire'], $l['intervalle_min']]);
}

/**
 * Crée la ligne du jour et les jours manqués (rattrapage dans l'ordre), puis fige les journées terminées.
 * Appelé au premier accès de la journée et par le cron, selon ce qui arrive en premier.
 */
function assurer_plan(?string $jusqua = null): void
{
    $depart = date_depart();
    if ($depart === '') return;
    $jusqua ??= aujourdhui();
    if ($jusqua < $depart) return;
    $verrou = (int)q("SELECT GET_LOCK('pudpuff_plan', 10)")->fetchColumn();
    try {
        $der = q('SELECT jour FROM plan_jours ORDER BY jour DESC LIMIT 1')->fetchColumn();
        $j = $der ? jour_ajoute((string)$der, 1) : $depart;
        $prec = $der ? ligne_plan((string)$der) : null;
        while ($j <= $jusqua) {
            $l = calculer_ligne($j, $prec);
            if ($l === null) break;
            inserer_ligne($l);
            $prec = ligne_plan($j);
            $j = jour_ajoute($j, 1);
        }
        figer_jours($jusqua);
    } finally {
        if ($verrou === 1) q("SELECT RELEASE_LOCK('pudpuff_plan')");
    }
}

/** Fige les journées terminées : coût par cigarette, écart à proposer, badges. Une ligne figée n'est plus recalculée. */
function figer_jours(string $aujourdhui): void
{
    $lignes = q('SELECT jour, permises, methode FROM plan_jours WHERE termine = 0 AND jour < ? ORDER BY jour', [$aujourdhui])->fetchAll();
    if ($lignes === []) return;
    $achats = achats_pour_cout();
    $prix = prix_hist();
    $nbC = reglage_int('nb_cartouche');
    foreach ($lignes as $l) {
        $c = cout_du_jour((string)$l['jour'], $achats, $prix, $nbC);
        q('UPDATE plan_jours SET termine = 1, prix_cents = ?, nb_cigs = ? WHERE jour = ? AND termine = 0', [$c['prix'], $c['nb'], $l['jour']]);
        if (est_ecart(fumees_jour((string)$l['jour']), (int)$l['permises'])) noter_ecart((string)$l['jour'], (string)$l['methode']);
    }
    verifier_badges();
}

/**
 * Note l'écart d'une journée terminée. Sous H (R28), la décision « continuer » est posée tout de suite :
 * la carte du lendemain propose seulement la réflexion, jamais une prolongation.
 */
function noter_ecart(string $jour, string $methode): void
{
    if ($methode === 'H') q("INSERT IGNORE INTO ecarts (jour, decision) VALUES (?, 'continuer')", [$jour]);
    else q('INSERT IGNORE INTO ecarts (jour) VALUES (?)', [$jour]);
}

/** Recalcule la ligne d'aujourd'hui (non terminée) : achat de cartouche ou correction sous H (plan 3.2, 4.9). */
function recalculer_aujourdhui(): void
{
    $auj = aujourdhui();
    $cur = ligne_plan($auj);
    if (!$cur || (int)$cur['termine']) return;
    $prec = ligne_plan(jour_ajoute($auj, -1));
    $l = calculer_ligne($auj, $prec);
    if (!$l) return;
    q('UPDATE plan_jours SET permises = ?, k = ?, intervalle_min = ? WHERE jour = ? AND termine = 0', [$l['permises'], $l['k'], $l['intervalle_min'], $auj]);
}

/** Sous H, tout ce qui change le reste de la période recalcule aujourd'hui. */
function apres_changement_periode(): void
{
    $cur = ligne_plan(aujourdhui());
    if ($cur && $cur['methode'] === 'H') recalculer_aujourdhui();
}

/* ===================== Argent ===================== */

function achats_pour_cout(): array
{
    return q('SELECT id, jour, prix_total_cents AS prix_cents, nb_cigs AS nb FROM achats ORDER BY jour, id')->fetchAll();
}

function prix_hist(): array
{
    return q('SELECT effet, prix_cents FROM prix_cartouche ORDER BY effet')->fetchAll();
}

/** Coût d'un jour : figé si la journée est terminée, sinon calculé en direct. */
function cout_jour(string $jour): array
{
    $l = ligne_plan($jour);
    if ($l && (int)$l['termine'] && $l['nb_cigs'] !== null) return ['prix' => (int)$l['prix_cents'], 'nb' => (int)$l['nb_cigs']];
    return cout_du_jour($jour, achats_pour_cout(), prix_hist(), reglage_int('nb_cartouche'));
}

/**
 * Journées terminées depuis le départ, chronologiques, avec fumées et argent.
 * Chaque ligne : jour, fumees, permises, reference, depense, sauve, saisies (cigarettes notées), zero_confirme, pause.
 */
function jours_termines(?int $derniers = null): array
{
    $depart = date_depart();
    if ($depart === '') return [];
    $rows = q('SELECT p.jour, p.permises, p.reference, p.prix_cents, p.nb_cigs, p.zero_confirme, p.pause, p.methode, COALESCE(c.n, 0) AS fumees
               FROM plan_jours p LEFT JOIN (SELECT jour, COUNT(*) AS n FROM cigarettes WHERE supprimee = 0 GROUP BY jour) c ON c.jour = p.jour
               WHERE p.termine = 1 AND p.jour >= ? ORDER BY p.jour', [$depart])->fetchAll();
    if ($derniers !== null) $rows = array_slice($rows, -$derniers);
    $out = [];
    foreach ($rows as $r) {
        $a = argent_jour((int)$r['fumees'], (int)$r['reference'], (int)$r['prix_cents'], (int)$r['nb_cigs']);
        $out[] = [
            'jour' => (string)$r['jour'], 'fumees' => (int)$r['fumees'], 'permises' => (int)$r['permises'], 'reference' => (int)$r['reference'],
            'depense' => $a['depense'], 'sauve' => $a['sauve'], 'zero_confirme' => (int)$r['zero_confirme'], 'pause' => (int)$r['pause'],
            'methode' => (string)$r['methode'],
        ];
    }
    return $out;
}

/**
 * Journées (jours logiques) du jour $a au jour $b, chronologiques, avec le nombre fumé recompté (R01).
 * Une seule requête : plan_jours joint au compte des cigarettes non supprimées. Jamais d'horodatage ici.
 */
function jours_periode(string $a, string $b): array
{
    if ($b < $a) return [];
    return array_map(fn($r) => ['jour' => (string)$r['jour'], 'fumees' => (int)$r['fumees'], 'permises' => (int)$r['permises'], 'termine' => (int)$r['termine']],
        q('SELECT p.jour, p.permises, p.termine, COALESCE(c.n, 0) AS fumees
           FROM plan_jours p LEFT JOIN (SELECT jour, COUNT(*) AS n FROM cigarettes WHERE supprimee = 0 AND jour BETWEEN ? AND ? GROUP BY jour) c ON c.jour = p.jour
           WHERE p.jour BETWEEN ? AND ? ORDER BY p.jour', [$a, $b, $a, $b])->fetchAll());
}

function semaine_debut(): int { return reglage('semaine_debut') === '0' ? 0 : 1; }

/** Moyenne habituelle des jours terminés (fenêtre des moyennes), null s'il n'y en a pas. */
function moyenne_habituelle(): ?float
{
    $f = max(1, reglage_int('fenetre_moyenne'));
    return moyenne_fenetre(array_column(jours_termines($f), 'fumees'), $f);
}

/** Semaine en cours (R01) : du premier jour de la semaine (ou du jour 1 s'il est plus tard) à la fin de la semaine. */
function semaine_courante(): array
{
    $auj = aujourdhui();
    $lundi = lundi_de($auj, semaine_debut());
    $fin = jour_ajoute($lundi, 6);
    $debut = max($lundi, date_depart());
    $l = ligne_plan($auj);
    $r = resume_periode(jours_periode($debut, $auj), jours_entre($auj, $fin), (int)($l['permises'] ?? 0), moyenne_habituelle());
    return $r + ['debut' => $lundi, 'fin' => $fin];
}

/** Les $n dernières semaines terminées (avant la semaine en cours), de la plus récente à la plus ancienne : total, limite, écart. */
function semaines_passees(int $n = 12): array
{
    $depart = date_depart();
    if ($depart === '') return [];
    $lundi = lundi_de(aujourdhui(), semaine_debut());
    $sem = agreger_par_semaine(jours_periode(max($depart, jour_ajoute($lundi, -7 * $n)), jour_ajoute($lundi, -1)), semaine_debut());
    return array_reverse(array_map(fn($s) => $s + ['ecart' => $s['fumees'] - $s['permises']], $sem));
}

/**
 * R15 : l'argent par période. « Dépensé » compte la journée en cours en direct; l'économie d'une journée
 * n'existe qu'une fois la journée terminée. Projection annuelle seulement après 14 jours terminés.
 */
function resume_argent(): array
{
    $auj = aujourdhui();
    $tous = jours_termines();
    $l = ligne_plan($auj);
    $c = cout_jour($auj);
    $fum = fumees_jour($auj);
    $depAuj = montant($fum, $c['prix'], $c['nb']);
    $ref = (int)($l['reference'] ?? reglage_int('reference'));
    $possible = montant($ref - (int)($l['permises'] ?? 0), $c['prix'], $c['nb']);
    $lundi = max(lundi_de($auj, semaine_debut()), date_depart());
    $il30 = jour_ajoute($auj, -29);
    $per = fn(string $depuis) => somme_argent(array_filter($tous, fn($j) => $j['jour'] >= $depuis));
    $sem = $per($lundi); $j30 = $per($il30); $tout = somme_argent($tous);
    $fen = max(1, reglage_int('fenetre_moyenne'));
    return [
        'aujourdhui' => ['depense' => $depAuj, 'economie' => null, 'possible' => $possible],
        'semaine' => ['depense' => $sem['depense'] + $depAuj, 'economie' => $sem['economie'], 'termines' => $sem['depense']],
        'trente' => ['depense' => $j30['depense'] + $depAuj, 'economie' => $j30['economie']],
        'depuis' => ['depense' => $tout['depense'] + $depAuj, 'economie' => $tout['economie']],
        'annee' => ['depense' => projection_annuelle(array_column($tous, 'depense'), $fen, count($tous)), 'economie' => projection_annuelle(array_column($tous, 'sauve'), $fen, count($tous))],
        'termines' => count($tous),
        'reference' => $ref,
        'paye' => (int)q('SELECT COALESCE(SUM(prix_total_cents), 0) FROM achats WHERE jour >= ?', [date_depart()])->fetchColumn(),
    ];
}

/** R15 : d'où vient le coût d'une cigarette aujourd'hui (dernier achat, ou prix de cartouche de l'Administration). */
function origine_cout(): array
{
    $auj = aujourdhui();
    $c = cout_jour($auj);
    $a = q('SELECT jour, nom_format, quantite, prix_total_cents FROM achats WHERE jour <= ? ORDER BY jour DESC, id DESC LIMIT 1', [$auj])->fetch();
    return ['prix' => $c['prix'], 'nb' => $c['nb'], 'achat' => $a ?: null];
}

/** Effet d'un achat entré avec une date passée : journées terminées touchées, avant et après (plan 6.2). */
function effet_achat_passe(string $jour, int $prixTotal, int $nb): array
{
    $suivant = q('SELECT MIN(jour) FROM achats WHERE jour > ?', [$jour])->fetchColumn();
    $fin = $suivant ? jour_ajoute((string)$suivant, -1) : jour_ajoute(aujourdhui(), -1);
    $out = [];
    foreach (jours_termines() as $j) {
        if ($j['jour'] < $jour || $j['jour'] > $fin) continue;
        $l = ligne_plan($j['jour']);
        $apres = argent_jour($j['fumees'], $j['reference'], $prixTotal, $nb);
        $out[] = ['jour' => $j['jour'], 'avant' => $j['sauve'], 'apres' => $apres['sauve'], 'prix_avant' => (int)$l['prix_cents'], 'nb_avant' => (int)$l['nb_cigs']];
    }
    return $out;
}

/**
 * R17 : effet d'un prix de cartouche entré avec une date passée. Journées terminées dont le coût changerait
 * (celles qui n'ont pas d'achat antérieur et que ce prix toucherait), avec l'économie avant et après.
 */
function effet_prix_passe(string $effet, int $prixCents): array
{
    $hist = array_values(array_filter(prix_hist(), fn($x) => (string)$x['effet'] !== $effet));
    $hist[] = ['effet' => $effet, 'prix_cents' => $prixCents];
    usort($hist, fn($a, $b) => strcmp((string)$a['effet'], (string)$b['effet']));
    $achats = achats_pour_cout();
    $nbC = reglage_int('nb_cartouche');
    $out = [];
    foreach (jours_termines() as $j) {
        if ($j['jour'] < $effet) continue;
        $l = ligne_plan($j['jour']);
        $c = cout_du_jour($j['jour'], $achats, $hist, $nbC);
        if ($c['prix'] === (int)$l['prix_cents'] && $c['nb'] === (int)$l['nb_cigs']) continue;
        $out[] = ['jour' => $j['jour'], 'avant' => $j['sauve'], 'apres' => argent_jour($j['fumees'], $j['reference'], $c['prix'], $c['nb'])['sauve']];
    }
    return $out;
}

/** Fige à nouveau le coût des journées terminées touchées par un achat à date passée (exception 1 du plan 3.2). */
function refiger_couts(string $depuis): int
{
    $achats = achats_pour_cout();
    $prix = prix_hist();
    $nbC = reglage_int('nb_cartouche');
    $n = 0;
    foreach (q('SELECT jour FROM plan_jours WHERE termine = 1 AND jour >= ?', [$depuis])->fetchAll() as $l) {
        $c = cout_du_jour((string)$l['jour'], $achats, $prix, $nbC);
        $n += q('UPDATE plan_jours SET prix_cents = ?, nb_cigs = ? WHERE jour = ?', [$c['prix'], $c['nb'], $l['jour']])->rowCount();
    }
    return $n;
}

/** Note un achat. Retourne l'id. Ouvre une période si le format ouvre un décompte. */
function noter_achat(int $formatId, int $quantite, int $prixTotal, string $jour): int
{
    return transaction(function () use ($formatId, $quantite, $prixTotal, $jour): int {
        $f = q('SELECT id, nom, nb_cigs, prix_cents, ouvre_decompte FROM formats_achat WHERE id = ?', [$formatId])->fetch();
        if (!$f) throw new RuntimeException('Format inconnu.');
        $q = max(1, min(50, $quantite));
        $nb = (int)$f['nb_cigs'] * $q;
        q('INSERT INTO achats (jour, format_id, nom_format, quantite, prix_total_cents, nb_cigs) VALUES (?, ?, ?, ?, ?, ?)', [$jour, $f['id'], $f['nom'], $q, $prixTotal, $nb]);
        $id = (int)db()->lastInsertId();
        // Prix habituel : un prix vide est demandé au premier achat, puis proposé ensuite (prix d'une unité)
        if ($f['prix_cents'] === null) q('UPDATE formats_achat SET prix_cents = ? WHERE id = ?', [intdiv($prixTotal, $q), $f['id']]);
        if ((int)$f['ouvre_decompte']) {
            $p = nouvelle_periode((int)$f['nb_cigs'], $q, prendre_duree_cartouche());
            ouvrir_periode($id, $jour, $p['budget'], $p['duree']);
        }
        if ($jour < aujourdhui()) refiger_couts($jour);
        apres_changement_periode();
        return $id;
    });
}

/** Stock estimé (plan 6.3). */
function stock_courant(): int
{
    $premier = q('SELECT MIN(jour) FROM achats')->fetchColumn();
    if (!$premier) return 0;
    $achetees = (int)q('SELECT COALESCE(SUM(nb_cigs), 0) FROM achats')->fetchColumn();
    $aj = (int)q('SELECT COALESCE(SUM(delta), 0) FROM ajustements_stock')->fetchColumn();
    return stock_estime($achetees, fumees_entre((string)$premier, aujourdhui()), $aj);
}

/* ===================== Saisie des cigarettes et des envies ===================== */

/**
 * Note une cigarette (un renvoi du même identifiant ne crée jamais de doublon).
 * Retourne ['ok', 'nouveau', 'jour', 'avant_temps', 'hors_plan'].
 */
function noter_cigarette(string $uuid, int $tsTel, ?int $declencheur = null, ?int $moment = null, bool $apresCoup = false): array
{
    if (!uuid_valide($uuid)) throw new RuntimeException('Identifiant invalide.');
    $ts = heure_evenement($tsTel, maintenant());
    $jour = jour_de($ts);
    $auj = aujourdhui();
    assurer_plan($auj);
    $l = ligne_plan($jour);
    $avant = 0; $hors = 0;
    if ($l && $l['methode'] === 'D' && !(int)$l['termine']) {
        $der = q('SELECT MAX(ts) FROM cigarettes WHERE jour = ? AND supprimee = 0 AND ts < ?', [$jour, dt_utc($ts)])->fetchColumn();
        $prochaine = prochaine_permise_d($der ? ts_utc((string)$der) : null, (int)$l['intervalle_min'], instant_du_jour($jour, reglage_int('lever_min')));
        $avant = $ts < $prochaine ? 1 : 0;
    }
    if ($moment !== null && $l && $l['methode'] === 'F') $hors = moment_epuise($jour, $moment) ? 1 : 0;
    $s = q('INSERT IGNORE INTO cigarettes (uuid, ts, jour, declencheur_id, moment_id, avant_temps, hors_plan, apres_coup) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
        [$uuid, dt_utc($ts), $jour, $declencheur, $moment, $avant, $hors, $apresCoup ? 1 : 0]);
    $nouveau = $s->rowCount() === 1;
    // Cigarette tardive dans une journée terminée : traitée comme une correction (écart et étapes revus, R08)
    if ($nouveau && $jour < $auj) apres_correction($jour);
    return ['ok' => true, 'nouveau' => $nouveau, 'jour' => $jour, 'avant_temps' => (bool)$avant, 'hors_plan' => (bool)$hors];
}

/** Méthode F : le moment n'a plus de cigarette permise aujourd'hui (éliminé ou épuisé). */
function moment_epuise(string $jour, int $momentId): bool
{
    $l = ligne_plan($jour);
    if (!$l) return false;
    $moments = moments_actifs();
    $depart = array_sum(array_map(fn($m) => (int)$m['quantite'], $moments));
    $rest = moments_restants($moments, max(0, $depart - (int)$l['permises']));
    $deja = (int)q('SELECT COUNT(*) FROM cigarettes WHERE jour = ? AND moment_id = ? AND supprimee = 0', [$jour, $momentId])->fetchColumn();
    return $deja >= ($rest[$momentId] ?? 0);
}

/** Déclencheur ou moment choisi après le tap. Sous F, le déclencheur est celui lié au moment. */
function preciser_cigarette(string $uuid, ?int $declencheur, ?int $moment): bool
{
    $c = q('SELECT id, jour FROM cigarettes WHERE uuid = ?', [$uuid])->fetch();
    if (!$c) return false;
    $hors = 0;
    if ($moment !== null) {
        $m = q('SELECT declencheur_id FROM moments WHERE id = ?', [$moment])->fetch();
        if ($m && $m['declencheur_id'] !== null) $declencheur = (int)$m['declencheur_id'];
        $l = ligne_plan((string)$c['jour']);
        if ($l && $l['methode'] === 'F') $hors = moment_epuise((string)$c['jour'], $moment) ? 1 : 0;
    }
    q('UPDATE cigarettes SET declencheur_id = ?, moment_id = ?, hors_plan = ? WHERE id = ?', [$declencheur, $moment, $hors, $c['id']]);
    return true;
}

/** Annule une cigarette (erreur de tap) : elle reste dans la base, hors des calculs. Par identifiant, sinon la dernière d'aujourd'hui. */
function annuler_cigarette(?string $uuid): bool
{
    if ($uuid !== null && $uuid !== '') {
        $c = q('SELECT id, jour FROM cigarettes WHERE uuid = ? AND supprimee = 0', [$uuid])->fetch();
    } else {
        $c = q('SELECT id, jour FROM cigarettes WHERE jour = ? AND supprimee = 0 ORDER BY ts DESC, id DESC LIMIT 1', [aujourdhui()])->fetch();
    }
    if (!$c) return false;
    $r = q('UPDATE cigarettes SET supprimee = 1 WHERE id = ? AND supprimee = 0', [$c['id']])->rowCount();
    if ($r) apres_jour_touche((string)$c['jour']);
    return $r > 0;
}

/** Rétablit une cigarette annulée (R03). Sans effet si elle n'est pas annulée : un deuxième envoi ne change rien. */
function retablir_cigarette(string $uuid): bool
{
    $c = q('SELECT id, jour FROM cigarettes WHERE uuid = ? AND supprimee = 1', [$uuid])->fetch();
    if (!$c) return false;
    $r = q('UPDATE cigarettes SET supprimee = 0 WHERE id = ? AND supprimee = 1', [$c['id']])->rowCount();
    if ($r) apres_jour_touche((string)$c['jour']);
    return $r > 0;
}

/** Après un ajout, un retrait ou un rétablissement : une journée passée est revue comme une correction (R08), sinon H recalcule aujourd'hui. */
function apres_jour_touche(string $jour): void
{
    if ($jour < aujourdhui()) apres_correction($jour);
    else apres_changement_periode();
}

function noter_envie(string $uuid, int $tsTel, string $origine, string $resultat): bool
{
    if (!uuid_valide($uuid)) throw new RuntimeException('Identifiant invalide.');
    if (!in_array($origine, ['bouton', 'minuteur'], true) || !in_array($resultat, ['en_cours', 'resistee', 'pas_resistee', 'abandonnee'], true)) throw new RuntimeException('Envie invalide.');
    $ts = heure_evenement($tsTel, maintenant());
    return q('INSERT IGNORE INTO envies (uuid, ts, jour, origine, resultat) VALUES (?, ?, ?, ?, ?)', [$uuid, dt_utc($ts), jour_de($ts), $origine, $resultat])->rowCount() === 1;
}

function finir_envie(string $uuid, string $resultat): bool
{
    if (!in_array($resultat, ['resistee', 'pas_resistee', 'abandonnee'], true)) throw new RuntimeException('Résultat invalide.');
    return q("UPDATE envies SET resultat = ? WHERE uuid = ? AND resultat = 'en_cours'", [$resultat, $uuid])->rowCount() === 1;
}

/* ===================== Correction d'une journée passée (Administration) ===================== */

/** Ajoute n cigarettes à une journée passée (heure : midi local, ou l'heure donnée). Le permis de la journée ne change pas. */
function corriger_ajouter(string $jour, int $n, ?int $minute = null): int
{
    return transaction(function () use ($jour, $n, $minute): int {
        $f = fuseau_du_jour($jour, fuseaux_hist());
        $m = $minute ?? 720;
        if ($m < (int)$f['coupure']) $m += 1440;
        $ts = instant_local($jour, $m, (string)$f['tz']);
        $ok = 0;
        for ($i = 0; $i < max(0, min(60, $n)); $i++) {
            q('INSERT INTO cigarettes (uuid, ts, jour, apres_coup) VALUES (?, ?, ?, 1)', [uuid_v4(), dt_utc($ts + $i), $jour]);
            $ok++;
        }
        apres_correction($jour);
        return $ok;
    });
}

function corriger_retirer(int $id): bool
{
    $c = q('SELECT jour FROM cigarettes WHERE id = ? AND supprimee = 0', [$id])->fetch();
    if (!$c) return false;
    q('UPDATE cigarettes SET supprimee = 1 WHERE id = ?', [$id]);
    apres_correction((string)$c['jour']);
    return true;
}

function corriger_heure(int $id, int $minute): bool
{
    $c = q('SELECT jour FROM cigarettes WHERE id = ? AND supprimee = 0', [$id])->fetch();
    if (!$c) return false;
    $f = fuseau_du_jour((string)$c['jour'], fuseaux_hist());
    $m = $minute < (int)$f['coupure'] ? $minute + 1440 : $minute;
    $ts = instant_local((string)$c['jour'], $m, (string)$f['tz']);
    // R13 : une heure plus tard que maintenant est refusée (journée en cours)
    if ($ts > maintenant()) return false;
    q('UPDATE cigarettes SET ts = ? WHERE id = ?', [dt_utc($ts), $id]);
    return true;
}

/** R13 : change le déclencheur d'une cigarette (null : pas précisé). Faux si la cigarette ou le déclencheur n'existe pas. */
function corriger_declencheur(int $id, ?int $declencheur): bool
{
    if (!q('SELECT 1 FROM cigarettes WHERE id = ? AND supprimee = 0', [$id])->fetchColumn()) return false;
    if ($declencheur !== null && !q('SELECT 1 FROM declencheurs WHERE id = ?', [$declencheur])->fetchColumn()) return false;
    q('UPDATE cigarettes SET declencheur_id = ? WHERE id = ?', [$declencheur, $id]);
    return true;
}

/** Après une correction : l'écart de ce jour est revu, H recalcule aujourd'hui. Les badges obtenus restent. */
function apres_correction(string $jour): void
{
    $l = ligne_plan($jour);
    if ($l && (int)$l['termine']) {
        if (est_ecart(fumees_jour($jour), (int)$l['permises'])) noter_ecart($jour, (string)$l['methode']);
        // Plus d'écart : retiré s'il n'a reçu ni décision de Marc (decide_le) ni réflexion
        else q('DELETE FROM ecarts WHERE jour = ? AND decide_le IS NULL AND declencheur_id IS NULL AND note IS NULL', [$jour]);
    }
    apres_changement_periode();
    verifier_badges();
}

function uuid_v4(): string
{
    $b = random_bytes(16);
    $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
    $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
    $h = bin2hex($b);
    return substr($h, 0, 8) . '-' . substr($h, 8, 4) . '-' . substr($h, 12, 4) . '-' . substr($h, 16, 4) . '-' . substr($h, 20);
}

/* ===================== Méthodes, pause, écart ===================== */

/** Active une méthode : effet au prochain jour logique (plan 3.5). La journée en cours garde son permis. */
function activer_methode(string $methode, array $params, bool $horaire, ?string $effet = null): int
{
    return transaction(function () use ($methode, $params, $horaire, $effet): int {
        if (!in_array($methode, METHODES, true)) throw new RuntimeException('Méthode inconnue.');
        if (in_array($methode, ['D', 'F'], true)) $horaire = false;
        $effet ??= jour_ajoute(aujourdhui(), 1);
        // Une seule activation prévue à la fois : on remplace celle de demain si elle existe
        q('DELETE FROM methodes_historique WHERE effet = ? AND effet > ?', [$effet, aujourdhui()]);
        q('INSERT INTO methodes_historique (effet, methode, params, horaire) VALUES (?, ?, ?, ?)', [$effet, $methode, json_encode($params), $horaire ? 1 : 0]);
        return (int)db()->lastInsertId();
    });
}

/** Pause : effet au prochain jour logique, pour N jours ou jusqu'à ce qu'il reprenne. */
function demarrer_pause(?int $jours): void
{
    $debut = jour_ajoute(aujourdhui(), 1);
    $fin = $jours !== null ? jour_ajoute($debut, max(1, $jours) - 1) : null;
    q('INSERT INTO pauses (debut, fin) VALUES (?, ?)', [$debut, $fin]);
}

/** Reprendre : la pause finit aujourd'hui (le plan repart demain). Une pause pas encore commencée est retirée. */
function reprendre(): void
{
    $auj = aujourdhui();
    q('DELETE FROM pauses WHERE debut > ?', [$auj]);
    q('UPDATE pauses SET fin = ? WHERE debut <= ? AND (fin IS NULL OR fin > ?)', [$auj, $auj, $auj]);
}

function pause_en_cours(): ?array
{
    $auj = aujourdhui();
    return q('SELECT id, debut, fin FROM pauses WHERE (fin IS NULL OR fin >= ?) ORDER BY debut LIMIT 1', [$auj])->fetch() ?: null;
}

/** Écart d'hier en attente de décision (pas sous H). */
function ecart_a_decider(): ?array
{
    $hier = jour_ajoute(aujourdhui(), -1);
    $e = q('SELECT jour FROM ecarts WHERE jour = ? AND decision IS NULL', [$hier])->fetch();
    if (!$e) return null;
    $l = ligne_plan($hier);
    if (!$l || $l['methode'] === 'H') return null;
    return ['jour' => $hier, 'fumees' => fumees_jour($hier), 'permises' => (int)$l['permises'], 'jours' => reglage_int('jours_prolongation')];
}

/** R28 : l'écart d'hier, peu importe la décision et la méthode (document 11). Null s'il n'y en a pas. */
function ecart_hier(): ?array
{
    $hier = jour_ajoute(aujourdhui(), -1);
    $e = q('SELECT jour, decision, declencheur_id, note FROM ecarts WHERE jour = ?', [$hier])->fetch();
    $l = ligne_plan($hier);
    if (!$e || !$l) return null;
    return $e + ['fumees' => fumees_jour($hier), 'permises' => (int)$l['permises'], 'methode' => (string)$l['methode'], 'jours' => reglage_int('jours_prolongation')];
}

/** R28 : réflexion sur l'écart d'hier (déclencheur et note facultatifs). Faux si rien à noter. */
function noter_reflexion(string $jour, ?int $declencheur, ?string $note): bool
{
    if ($declencheur === null && $note === null) return false;
    if ($declencheur !== null && !q('SELECT 1 FROM declencheurs WHERE id = ?', [$declencheur])->fetchColumn()) $declencheur = null;
    return q('UPDATE ecarts SET declencheur_id = COALESCE(?, declencheur_id), note = COALESCE(?, note) WHERE jour = ?', [$declencheur, $note, $jour])->rowCount() > 0;
}

function decider_ecart(string $jour, string $decision): void
{
    if (!in_array($decision, ['continuer', 'rester'], true)) throw new RuntimeException('Décision invalide.');
    q('UPDATE ecarts SET decision = ?, jours = ?, decide_le = UTC_TIMESTAMP() WHERE jour = ? AND decision IS NULL',
        [$decision, $decision === 'rester' ? reglage_int('jours_prolongation') : 0, $jour]);
}

/* ===================== Badges (plan 8) ===================== */

function verifier_badges(): array
{
    $defs = q('SELECT id, type, seuil FROM badges WHERE actif = 1')->fetchAll();
    if ($defs === []) return [];
    $jours = jours_termines();
    $premier = q('SELECT permises FROM plan_jours ORDER BY jour LIMIT 1')->fetchColumn();
    $nouveaux = [];
    $periodes = q('SELECT jour1, duree, ferme_le FROM periodes_cartouche WHERE ferme_le IS NOT NULL')->fetchAll();
    foreach (badges_atteints($jours, $defs, reglage_int('nb_cartouche'), $premier === false ? null : (int)$premier, $periodes) as $id => $jour) {
        if (q('INSERT IGNORE INTO badges_obtenus (badge_id, jour) VALUES (?, ?)', [$id, $jour])->rowCount()) $nouveaux[] = $id;
    }
    return $nouveaux;
}

/* ===================== Messages calculés (R24) ===================== */

/** Moyenne, sur les 7 derniers jours terminés, des cigarettes fumées entre le début de la journée et la même heure qu'en ce moment. */
function moyenne_a_cette_heure(): ?float
{
    $auj = aujourdhui();
    $ecoule = maintenant() - debut_jour($auj, fuseaux_hist());
    $jours = array_column(jours_termines(7), 'jour');
    if (!$jours) return null;
    $ts = q('SELECT jour, ts FROM cigarettes WHERE supprimee = 0 AND jour BETWEEN ? AND ?', [$jours[0], end($jours)])->fetchAll();
    $n = array_fill_keys($jours, 0);
    $lim = [];
    foreach ($jours as $j) $lim[$j] = debut_jour($j, fuseaux_hist()) + $ecoule;
    foreach ($ts as $c) if (isset($n[$c['jour']]) && ts_utc((string)$c['ts']) < $lim[$c['jour']]) $n[$c['jour']]++;
    return array_sum($n) / count($n);
}

/** Phrase de la table pour un contexte, la même toute la journée (choix selon le jour). '' s'il n'y en a pas. */
function phrase_du_jour(string $contexte): string
{
    $l = array_column(q('SELECT texte FROM phrases WHERE contexte = ? AND actif = 1 ORDER BY id', [$contexte])->fetchAll(), 'texte');
    if (!$l) return '';
    return (string)$l[abs(crc32(aujourdhui() . $contexte)) % count($l)];
}

/**
 * R24 : message du jour. Premier candidat de messages_candidats() dont la clé diffère de celle d'hier (réglage msg_veille).
 * Retourne ['cle', 'texte', 'fumees'] : le téléphone ne l'affiche que tant que son compteur vaut encore « fumees ».
 */
function message_du_jour(): ?array
{
    $auj = aujourdhui();
    $hier = jour_ajoute($auj, -1);
    $l = ligne_plan($auj);
    $fumees = fumees_jour($auj);
    $term = jours_termines(7);
    $dern = $term ? end($term) : null;
    $c = [
        'fumees' => $fumees, 'permises' => (int)($l['permises'] ?? 0), 'moy_heure' => moyenne_a_cette_heure(),
        'hier' => $dern && $dern['jour'] === $hier ? ['fumees' => $dern['fumees'], 'permises' => $dern['permises']] : null,
        'semaine' => semaine_courante(), 'regularite' => regularite($term, 7),
        'envies' => (int)q("SELECT COUNT(*) FROM envies WHERE jour = ? AND resultat = 'resistee'", [$auj])->fetchColumn(),
        'minute' => minutes_locales(maintenant()),
    ];
    $cands = [];
    foreach (messages_candidats($c) as $m) {
        $p = $m['phrase'] !== null ? phrase_du_jour($m['phrase']) : '';
        $t = trim($m['texte'] . ' ' . $p);
        if ($t !== '') $cands[] = ['cle' => $m['cle'], 'texte' => $t];
    }
    if (!$cands) return null;
    $v = json_decode(reglage('msg_veille'), true);
    $v = is_array($v) ? $v : [];
    $avant = ($v['auj']['jour'] ?? '') === $auj ? ($v['hier'] ?? null) : (($v['auj']['jour'] ?? '') === $hier ? $v['auj'] : null);
    $m = choisir_message($cands, ($avant['jour'] ?? '') === $hier ? (string)($avant['cle'] ?? '') : null);
    $neuf = ['hier' => $avant, 'auj' => ['jour' => $auj, 'cle' => $m['cle']]];
    if ($neuf != $v) reglage_set('msg_veille', (string)json_encode($neuf));
    return $m + ['fumees' => $fumees];
}

/* ===================== Horaire planifié du jour ===================== */

function horaire_du_jour(string $jour, int $permises): array
{
    $h = horaire_planifie($permises, reglage_int('lever_min'), reglage_int('coucher_min'));
    foreach (q('SELECT idx, minute FROM horaire_jour WHERE jour = ?', [$jour])->fetchAll() as $d) {
        if (isset($h[(int)$d['idx']])) $h[(int)$d['idx']] = (int)$d['minute'];
    }
    return $h;
}

/* ===================== Remise à zéro et export (plan 10) ===================== */

/* Remise à zéro : données effacées. Les réglages, les phrases, la méthode choisie et le compte restent. */
/**
 * R41 : écrit l'export (un CSV par table de TABLES_EXPORT) dans un ZIP. $bom : marque UTF-8 au début de chaque CSV
 * (pour Excel), comme l'export de l'Administration; l'export d'avant une remise à zéro n'en a pas.
 */
function ecrire_export_zip(string $chemin, bool $bom): void
{
    $zip = new ZipArchive();
    if ($zip->open($chemin, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) throw new RuntimeException('Export impossible.');
    foreach (TABLES_EXPORT as $t) {
        $rows = q('SELECT * FROM ' . $t)->fetchAll();
        $fh = fopen('php://temp', 'w+');
        if ($bom) fwrite($fh, "\xEF\xBB\xBF");
        if ($rows) fputcsv($fh, array_keys($rows[0]), ',', '"', '');
        foreach ($rows as $r) fputcsv($fh, array_values($r), ',', '"', '');
        rewind($fh);
        $zip->addFromString($t . '.csv', (string)stream_get_contents($fh));
        fclose($fh);
    }
    $zip->close();
}

/** R46 : les exports gardés avant une remise à zéro sont effacés après ce nombre de jours. */
const JOURS_EXPORTS = 90;

/** R46 : purge des exports de plus de 90 jours dans storage/exports. Retourne le nombre de fichiers effacés. */
function purger_exports(): int
{
    $dir = STORAGE . '/exports';
    if (!is_dir($dir)) return 0;
    $m = [];
    foreach (glob($dir . '/*.zip') ?: [] as $f) $m[basename($f)] = (int)filemtime($f);
    $n = 0;
    foreach (fichiers_a_purger($m, time(), JOURS_EXPORTS) as $nom) if (@unlink($dir . '/' . $nom)) $n++;
    return $n;
}

/** R46 : après un nouveau logo, une seule source gardée (la nouvelle), lisible par l'appli seulement. */
function garder_une_source_logo(string $garder): void
{
    @chmod($garder, 0640);
    foreach (glob(STORAGE . '/logo-source*') ?: [] as $f) if ($f !== $garder) @unlink($f);
}

const TABLES_DONNEES = ['cigarettes', 'envies', 'achats', 'ajustements_stock', 'periodes_cartouche', 'plan_jours', 'badges_obtenus', 'notifications_envois', 'ecarts', 'pauses', 'horaire_jour'];

/**
 * Jour 1 (première connexion ou après une remise à zéro) : date de départ, et méthode en vigueur ce jour-là.
 * Sans méthode : méthode 0 avec un maximum = nombre par cartouche / durée cible (200 / 14 = 14).
 */
function demarrer_suivi(string $jour): void
{
    transaction(function () use ($jour): void {
        reglage_set('date_depart', $jour);
        $der = q('SELECT id, effet, methode, params, horaire FROM methodes_historique ORDER BY effet DESC, id DESC LIMIT 1')->fetch();
        if (!$der) {
            $max = arrondi_div(reglage_int('nb_cartouche'), max(1, reglage_int('h_duree')));
            q('INSERT INTO methodes_historique (effet, methode, params, horaire) VALUES (?, ?, ?, 0)', [$jour, '0', json_encode(['max' => $max])]);
        } elseif ((string)$der['effet'] > $jour) {
            q('INSERT INTO methodes_historique (effet, methode, params, horaire) VALUES (?, ?, ?, ?)', [$jour, $der['methode'], $der['params'], $der['horaire']]);
        }
    });
}

function remise_a_zero(): void
{
    transaction(function (): void {
        foreach (TABLES_DONNEES as $t) db()->exec('DELETE FROM ' . $t);
        q('DELETE FROM methodes_historique WHERE id NOT IN (SELECT id FROM (SELECT id FROM methodes_historique ORDER BY effet DESC, id DESC LIMIT 1) x)');
        q("UPDATE methodes_historique SET effet = '2000-01-01'");
        reglage_set('date_depart', '');
        // Les cases de préparation restent (comme les phrases), décochées (document 11)
        q('UPDATE preparation_arret SET fait = 0');
    });
}
const TABLES_EXPORT = ['reglages', 'fuseaux', 'prix_cartouche', 'methodes_historique', 'plan_jours', 'pauses', 'ecarts', 'declencheurs', 'moments', 'cigarettes', 'envies', 'horaire_jour', 'formats_achat', 'achats', 'ajustements_stock', 'periodes_cartouche', 'phrases', 'trucs', 'badges', 'badges_obtenus', 'etapes_sante', 'ressources', 'objectif_epargne', 'notifications_envois', 'fiches_info', 'preparation_arret'];
