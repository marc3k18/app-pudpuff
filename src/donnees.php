<?php
declare(strict_types=1);

/*
 * Pu d'Puff! data layer: reads the database and calls the pure functions of calc.php.
 * No HTML here. Routes call these functions.
 */

/* ===================== Logical day ===================== */

function timezone_history(): array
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

function forget_timezones(): void { $GLOBALS['PUDPUFF_FUSEAUX'] = null; }

function day_of(int $ts): string { return logical_day_hist($ts, timezone_history()); }
function today(): string { return day_of(now()); }
function tz_of_day(string $jour): string { return (string)timezone_of_day($jour, timezone_history())['tz']; }

/** UTC instant of a local time (minutes) on a logical day. */
function instant_of_day(string $jour, int $minutes): int
{
    $f = timezone_of_day($jour, timezone_history());
    // A time before the rollover belongs to the next calendar day (for example a 1:00 bedtime)
    if ($minutes < (int)$f['coupure']) $minutes += 1440;
    return local_instant($jour, $minutes, (string)$f['tz']);
}

/** Local time "21 h 05" of a UTC instant, in the time zone of its logical day. */
function local_time(int $ts): string
{
    $d = (new DateTimeImmutable('@' . $ts))->setTimezone(new DateTimeZone(tz_of_day(day_of($ts))));
    return $d->format('G') . ' h ' . $d->format('i');
}

/** Minutes since midnight (local time) of a UTC instant. */
function local_minutes(int $ts): int
{
    $d = (new DateTimeImmutable('@' . $ts))->setTimezone(new DateTimeZone(tz_of_day(day_of($ts))));
    return (int)$d->format('G') * 60 + (int)$d->format('i');
}

/** Change of time zone or rollover time: takes effect on the next logical day. */
function change_timezone(string $tz, int $coupure): void
{
    $demain = add_days(today(), 1);
    q('INSERT INTO fuseaux (effet, tz, coupure_min) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE tz = VALUES(tz), coupure_min = VALUES(coupure_min)', [$demain, $tz, $coupure]);
    forget_timezones();
}

/** Time zone and rollover in effect, and the planned change if there is one. */
function current_timezone(): array
{
    $h = timezone_history();
    $auj = today();
    $cur = timezone_of_day($auj, $h);
    $futur = null;
    foreach ($h as $x) if ($x['effet'] !== '' && $x['effet'] > $auj) $futur = $x;
    return ['courant' => $cur, 'prevu' => $futur];
}

/* ===================== Basic facts ===================== */

function start_date(): string { return setting('date_depart'); }

function smoked_on_day(string $jour): int
{
    return (int)q('SELECT COUNT(*) FROM cigarettes WHERE jour = ? AND supprimee = 0', [$jour])->fetchColumn();
}

/** Cigarettes smoked from day $a to day $b inclusive (0 if $b < $a). */
function smoked_between(string $a, string $b): int
{
    if ($b < $a) return 0;
    return (int)q('SELECT COUNT(*) FROM cigarettes WHERE jour BETWEEN ? AND ? AND supprimee = 0', [$a, $b])->fetchColumn();
}

function activation_for(string $jour): ?array
{
    $r = q('SELECT id, effet, methode, params, horaire FROM methodes_historique WHERE effet <= ? ORDER BY effet DESC, id DESC LIMIT 1', [$jour])->fetch();
    if (!$r) return null;
    $r['params'] = json_decode((string)$r['params'], true) ?: [];
    return $r;
}

/** Activation that takes effect after today (change planned for tomorrow). */
function planned_activation(): ?array
{
    $r = q('SELECT id, effet, methode, params, horaire FROM methodes_historique WHERE effet > ? ORDER BY effet DESC, id DESC LIMIT 1', [today()])->fetch();
    if (!$r) return null;
    $r['params'] = json_decode((string)$r['params'], true) ?: [];
    return $r;
}

function pause_on(string $jour): bool
{
    return (bool)q('SELECT 1 FROM pauses WHERE debut <= ? AND (fin IS NULL OR fin >= ?) LIMIT 1', [$jour, $jour])->fetchColumn();
}

/** Extension after a slip: the X days following the day of the decision. */
function extension_on(string $jour): bool
{
    return (bool)q("SELECT 1 FROM ecarts WHERE decision = 'rester' AND ? BETWEEN DATE_ADD(jour, INTERVAL 2 DAY) AND DATE_ADD(jour, INTERVAL 1 + jours DAY) LIMIT 1", [$jour])->fetchColumn();
}

function active_moments(): array
{
    return q('SELECT id, nom, quantite, difficulte, ordre, declencheur_id FROM moments WHERE actif = 1 ORDER BY ordre, id')->fetchAll();
}

function plan_row(string $jour): ?array
{
    return q('SELECT jour, permises, methode, hist_id, k, reference, prix_cents, nb_cigs, pause, prolongation, horaire, intervalle_min, termine, zero_confirme FROM plan_jours WHERE jour = ?', [$jour])->fetch() ?: null;
}

/* ===================== Carton periods ===================== */

function period_for(string $jour): ?array
{
    return q('SELECT id, achat_id, jour1, budget, duree, date_cible, jours_pause, ferme_le FROM periodes_cartouche WHERE jour1 <= ? ORDER BY jour1 DESC, id DESC LIMIT 1', [$jour])->fetch() ?: null;
}

/** Pause days in the period, from day 1 up to the given day inclusive. */
function period_pause_days(array $per, string $jusqua): int
{
    $n = 0;
    foreach (q('SELECT debut, fin FROM pauses WHERE debut <= ? AND (fin IS NULL OR fin >= ?)', [$jusqua, $per['jour1']])->fetchAll() as $p) {
        $a = max((string)$p['debut'], (string)$per['jour1']);
        $b = min((string)($p['fin'] ?? $jusqua), $jusqua);
        if ($b >= $a) $n += days_between($a, $b) + 1;
    }
    return $n;
}

/** H context of a day: remaining in the morning, days left, cap, allowed on the period's last day. Null without a period. */
function context_h(string $jour): ?array
{
    $per = period_for($jour);
    if (!$per) return null;
    $pause = period_pause_days($per, $jour);
    $cible = period_target_date((string)$per['jour1'], (int)$per['duree'], $pause);
    $jr = days_between($jour, $cible);
    $reste = (int)$per['budget'] - smoked_between((string)$per['jour1'], add_days($jour, -1));
    $dernier = null;
    if ($jr <= 0) {
        $d = plan_row(add_days($cible, -1));
        $dernier = $d ? (int)$d['permises'] : null;
    }
    return ['reste' => $reste, 'jr' => $jr, 'plafond' => setting_int('h_plafond'), 'dernier' => $dernier, 'cible' => $cible, 'periode' => $per];
}

/** Live countdown for the main screen. Null without an open period. */
function current_countdown(): ?array
{
    $auj = today();
    $per = period_for($auj);
    if (!$per) return null;
    $pause = period_pause_days($per, $auj);
    $d = countdown((int)$per['budget'], smoked_between((string)$per['jour1'], $auj), (string)$per['jour1'], (int)$per['duree'], $pause, $auj, usual_average());
    return $d + ['jour1' => (string)$per['jour1'], 'budget' => (int)$per['budget'], 'periode_id' => (int)$per['id']];
}

/**
 * Open a period (purchase of a format that opens a countdown, or manual entry).
 * Only closes open periods that start before or on the same day (R09). If a more recent period already exists
 * (backdated purchase), the new one is closed right away at that period's date.
 */
function open_period(?int $achatId, string $jour1, int $budget, int $duree): int
{
    q('UPDATE periodes_cartouche SET ferme_le = ? WHERE ferme_le IS NULL AND jour1 <= ?', [$jour1, $jour1]);
    $suivante = q('SELECT MIN(jour1) FROM periodes_cartouche WHERE jour1 > ?', [$jour1])->fetchColumn();
    q('INSERT INTO periodes_cartouche (achat_id, jour1, budget, duree, date_cible, ferme_le) VALUES (?, ?, ?, ?, ?, ?)',
        [$achatId, $jour1, $budget, $duree, add_days($jour1, $duree), $suivante ? (string)$suivante : null]);
    return (int)db()->lastInsertId();
}

/** Base duration of the next carton, then days added for the following one ("add days with each new carton"). */
function take_carton_duration(): int
{
    $d = max(1, setting_int('h_duree'));
    $ajout = setting_int('h_ajout');
    if ($ajout > 0) setting_set('h_duree', (string)($d + $ajout));
    return $d;
}

/** Manual entry when activating H: purchase date and what is left at the time of entry. */
function manual_period(string $jour1, int $reste): int
{
    $deja = smoked_between($jour1, today());
    return open_period(null, $jour1, max(0, $reste) + $deja, take_carton_duration());
}

/* ===================== Daily plan ===================== */

/** Computation context of a day: awake time, F start, H context. */
function day_context(string $jour, ?array $prec): array
{
    $ctx = [
        'eveil' => awake_minutes(setting_int('lever_min'), setting_int('coucher_min')),
        'depart_f' => array_sum(array_map(fn($m) => (int)$m['quantite'], active_moments())),
        'h_defaut' => $prec ? (int)$prec['permises'] : setting_int('h_plafond'),
    ];
    $h = context_h($jour);
    if ($h) $ctx['h'] = $h;
    return $ctx;
}

/** Create (or recompute, for today only) the row of a day. */
function compute_row(string $jour, ?array $prec): ?array
{
    $act = activation_for($jour);
    if (!$act) return null;
    $pause = pause_on($jour);
    $prolong = !$pause && $act['methode'] !== 'H' && extension_on($jour);
    $l = day_row($act, $prec, $pause, $prolong, day_context($jour, $prec));
    $int = null;
    if ($act['methode'] === 'D') $int = interval_d($act['params'], $l['k'], awake_minutes(setting_int('lever_min'), setting_int('coucher_min')));
    return [
        'jour' => $jour, 'permises' => $l['permises'], 'methode' => $act['methode'], 'hist_id' => (int)$act['id'], 'k' => $l['k'],
        'reference' => setting_int('reference'), 'pause' => $pause ? 1 : 0, 'prolongation' => $prolong ? 1 : 0,
        'horaire' => (int)$act['horaire'], 'intervalle_min' => $int,
    ];
}

function insert_row(array $l): void
{
    q('INSERT IGNORE INTO plan_jours (jour, permises, methode, hist_id, k, reference, pause, prolongation, horaire, intervalle_min) VALUES (?,?,?,?,?,?,?,?,?,?)',
        [$l['jour'], $l['permises'], $l['methode'], $l['hist_id'], $l['k'], $l['reference'], $l['pause'], $l['prolongation'], $l['horaire'], $l['intervalle_min']]);
}

/**
 * Create today's row and the missed days (catch-up in order), then freeze the finished days.
 * Called on the first access of the day and by the cron, whichever comes first.
 */
function ensure_plan(?string $jusqua = null): void
{
    $depart = start_date();
    if ($depart === '') return;
    $jusqua ??= today();
    if ($jusqua < $depart) return;
    $verrou = (int)q("SELECT GET_LOCK('pudpuff_plan', 10)")->fetchColumn();
    try {
        $der = q('SELECT jour FROM plan_jours ORDER BY jour DESC LIMIT 1')->fetchColumn();
        $j = $der ? add_days((string)$der, 1) : $depart;
        $prec = $der ? plan_row((string)$der) : null;
        while ($j <= $jusqua) {
            $l = compute_row($j, $prec);
            if ($l === null) break;
            insert_row($l);
            $prec = plan_row($j);
            $j = add_days($j, 1);
        }
        freeze_days($jusqua);
    } finally {
        if ($verrou === 1) q("SELECT RELEASE_LOCK('pudpuff_plan')");
    }
}

/** Freeze finished days: cost per cigarette, slip to offer, badges. A frozen row is never recomputed. */
function freeze_days(string $aujourdhui): void
{
    $lignes = q('SELECT jour, permises, methode FROM plan_jours WHERE termine = 0 AND jour < ? ORDER BY jour', [$aujourdhui])->fetchAll();
    if ($lignes === []) return;
    $achats = purchases_for_cost();
    $prix = price_history();
    $nbC = setting_int('nb_cartouche');
    foreach ($lignes as $l) {
        $c = cost_of_day((string)$l['jour'], $achats, $prix, $nbC);
        q('UPDATE plan_jours SET termine = 1, prix_cents = ?, nb_cigs = ? WHERE jour = ? AND termine = 0', [$c['prix'], $c['nb'], $l['jour']]);
        if (is_slip(smoked_on_day((string)$l['jour']), (int)$l['permises'])) record_slip((string)$l['jour'], (string)$l['methode']);
    }
    check_badges();
}

/**
 * Record the slip of a finished day. Under H (R28), the "continue" decision is set right away:
 * the next day's card only offers a reflection, never an extension.
 */
function record_slip(string $jour, string $methode): void
{
    if ($methode === 'H') q("INSERT IGNORE INTO ecarts (jour, decision) VALUES (?, 'continuer')", [$jour]);
    else q('INSERT IGNORE INTO ecarts (jour) VALUES (?)', [$jour]);
}

/** Recompute today's row (not finished): carton purchase or correction under H. */
function recompute_today(): void
{
    $auj = today();
    $cur = plan_row($auj);
    if (!$cur || (int)$cur['termine']) return;
    $prec = plan_row(add_days($auj, -1));
    $l = compute_row($auj, $prec);
    if (!$l) return;
    q('UPDATE plan_jours SET permises = ?, k = ?, intervalle_min = ? WHERE jour = ? AND termine = 0', [$l['permises'], $l['k'], $l['intervalle_min'], $auj]);
}

/** Under H, anything that changes what is left in the period recomputes today. */
function after_period_change(): void
{
    $cur = plan_row(today());
    if ($cur && $cur['methode'] === 'H') recompute_today();
}

/* ===================== Money ===================== */

function purchases_for_cost(): array
{
    return q('SELECT id, jour, prix_total_cents AS prix_cents, nb_cigs AS nb FROM achats ORDER BY jour, id')->fetchAll();
}

function price_history(): array
{
    return q('SELECT effet, prix_cents FROM prix_cartouche ORDER BY effet')->fetchAll();
}

/** Cost of a day: frozen if the day is finished, otherwise computed live. */
function day_cost(string $jour): array
{
    $l = plan_row($jour);
    if ($l && (int)$l['termine'] && $l['nb_cigs'] !== null) return ['prix' => (int)$l['prix_cents'], 'nb' => (int)$l['nb_cigs']];
    return cost_of_day($jour, purchases_for_cost(), price_history(), setting_int('nb_cartouche'));
}

/**
 * Finished days since the start, chronological, with smoked count and money.
 * Each row: jour, fumees, permises, reference, depense, sauve, zero_confirme, pause, methode, inconnue.
 * Unknown days (no entry, zero not confirmed) are left out unless $inconnues is true.
 * $derniers: only the last rows, counted after unknown days are left out.
 */
function finished_days(?int $derniers = null, bool $inconnues = false): array
{
    $depart = start_date();
    if ($depart === '') return [];
    $rows = q('SELECT p.jour, p.permises, p.reference, p.prix_cents, p.nb_cigs, p.zero_confirme, p.pause, p.methode, COALESCE(c.n, 0) AS fumees
               FROM plan_jours p LEFT JOIN (SELECT jour, COUNT(*) AS n FROM cigarettes WHERE supprimee = 0 GROUP BY jour) c ON c.jour = p.jour
               WHERE p.termine = 1 AND p.jour >= ? ORDER BY p.jour', [$depart])->fetchAll();
    if (!$inconnues) $rows = array_values(array_filter($rows, fn($r) => !is_unknown_day((int)$r['fumees'], (bool)$r['zero_confirme'])));
    if ($derniers !== null) $rows = array_slice($rows, -$derniers);
    $out = [];
    foreach ($rows as $r) {
        $a = money_of_day((int)$r['fumees'], (int)$r['reference'], (int)$r['prix_cents'], (int)$r['nb_cigs']);
        $out[] = [
            'jour' => (string)$r['jour'], 'fumees' => (int)$r['fumees'], 'permises' => (int)$r['permises'], 'reference' => (int)$r['reference'],
            'depense' => $a['depense'], 'sauve' => $a['sauve'], 'zero_confirme' => (int)$r['zero_confirme'], 'pause' => (int)$r['pause'],
            'methode' => (string)$r['methode'], 'inconnue' => is_unknown_day((int)$r['fumees'], (bool)$r['zero_confirme']),
        ];
    }
    return $out;
}

/** Finished days nobody answered for yet (no entry, zero not confirmed), chronological: list of dates. */
function unknown_days(): array
{
    return array_column(array_filter(finished_days(null, true), fn($j) => $j['inconnue']), 'jour');
}

/**
 * Fill in unknown days in one go. $nombres: [day => cigarettes smoked]; 0 confirms a zero.
 * A day that is no longer unknown is left alone. Returns the number of days filled in.
 */
function fill_unknown_days(array $nombres): int
{
    return transaction(function () use ($nombres): int {
        $faites = 0;
        foreach (unknown_days() as $jour) {
            $n = $nombres[$jour] ?? null;
            if (!is_int($n) || $n < 0 || $n > 60) continue;
            if ($n === 0) q('UPDATE plan_jours SET zero_confirme = 1 WHERE jour = ?', [$jour]);
            else correction_add($jour, $n);
            $faites++;
        }
        if ($faites) check_badges();
        return $faites;
    });
}

/**
 * Days (logical days) from day $a to day $b, chronological, with the smoked count recounted (R01).
 * A single query: plan_jours joined to the count of non-deleted cigarettes. Never a timestamp here.
 * Unknown finished days are left out, target included: a forgotten day must not leave room in the week.
 */
function period_days(string $a, string $b): array
{
    if ($b < $a) return [];
    return array_map(fn($r) => ['jour' => (string)$r['jour'], 'fumees' => (int)$r['fumees'], 'permises' => (int)$r['permises'], 'termine' => (int)$r['termine']],
        q('SELECT p.jour, p.permises, p.termine, COALESCE(c.n, 0) AS fumees
           FROM plan_jours p LEFT JOIN (SELECT jour, COUNT(*) AS n FROM cigarettes WHERE supprimee = 0 AND jour BETWEEN ? AND ? GROUP BY jour) c ON c.jour = p.jour
           WHERE p.jour BETWEEN ? AND ? AND (p.termine = 0 OR p.zero_confirme = 1 OR COALESCE(c.n, 0) > 0) ORDER BY p.jour', [$a, $b, $a, $b])->fetchAll());
}

function week_start(): int { return setting('semaine_debut') === '0' ? 0 : 1; }

/** Usual average over finished days (averaging window), null if there are none. */
function usual_average(): ?float
{
    $f = max(1, setting_int('fenetre_moyenne'));
    return window_average(array_column(finished_days($f), 'fumees'), $f);
}

/** Current week (R01): from the first day of the week (or day 1 if later) to the end of the week. */
function current_week(): array
{
    $auj = today();
    $lundi = monday_of($auj, week_start());
    $fin = add_days($lundi, 6);
    $debut = max($lundi, start_date());
    $l = plan_row($auj);
    $r = period_summary(period_days($debut, $auj), days_between($auj, $fin), (int)($l['permises'] ?? 0), usual_average());
    return $r + ['debut' => $lundi, 'fin' => $fin];
}

/** The last $n finished weeks (before the current week), most recent first: total, limit, margin. */
function past_weeks(int $n = 12): array
{
    $depart = start_date();
    if ($depart === '') return [];
    $lundi = monday_of(today(), week_start());
    $sem = aggregate_by_week(period_days(max($depart, add_days($lundi, -7 * $n)), add_days($lundi, -1)), week_start());
    return array_reverse(array_map(fn($s) => $s + ['ecart' => $s['fumees'] - $s['permises']], $sem));
}

/**
 * R15: money per period. "Spent" counts the current day live; a day's savings only
 * exist once the day is finished. Yearly projection only after 14 finished days.
 */
function money_summary(): array
{
    $auj = today();
    $tous = finished_days();
    $l = plan_row($auj);
    $c = day_cost($auj);
    $fum = smoked_on_day($auj);
    $depAuj = amount($fum, $c['prix'], $c['nb']);
    $ref = (int)($l['reference'] ?? setting_int('reference'));
    $possible = amount($ref - (int)($l['permises'] ?? 0), $c['prix'], $c['nb']);
    $lundi = max(monday_of($auj, week_start()), start_date());
    $il30 = add_days($auj, -29);
    $per = fn(string $depuis) => money_sum(array_filter($tous, fn($j) => $j['jour'] >= $depuis));
    $sem = $per($lundi); $j30 = $per($il30); $tout = money_sum($tous);
    $fen = max(1, setting_int('fenetre_moyenne'));
    return [
        'aujourdhui' => ['depense' => $depAuj, 'economie' => null, 'possible' => $possible],
        'semaine' => ['depense' => $sem['depense'] + $depAuj, 'economie' => $sem['economie'], 'termines' => $sem['depense']],
        'trente' => ['depense' => $j30['depense'] + $depAuj, 'economie' => $j30['economie']],
        'depuis' => ['depense' => $tout['depense'] + $depAuj, 'economie' => $tout['economie']],
        'annee' => ['depense' => yearly_projection(array_column($tous, 'depense'), $fen, count($tous)), 'economie' => yearly_projection(array_column($tous, 'sauve'), $fen, count($tous))],
        'termines' => count($tous),
        'reference' => $ref,
        'paye' => (int)q('SELECT COALESCE(SUM(prix_total_cents), 0) FROM achats WHERE jour >= ?', [start_date()])->fetchColumn(),
    ];
}

/** R15: where today's cost per cigarette comes from (last purchase, or carton price from the admin). */
function cost_origin(): array
{
    $auj = today();
    $c = day_cost($auj);
    $a = q('SELECT jour, nom_format, quantite, prix_total_cents FROM achats WHERE jour <= ? ORDER BY jour DESC, id DESC LIMIT 1', [$auj])->fetch();
    return ['prix' => $c['prix'], 'nb' => $c['nb'], 'achat' => $a ?: null];
}

/** Effect of a purchase entered with a past date: finished days affected, before and after (null savings for an unknown day). */
function past_purchase_effect(string $jour, int $prixTotal, int $nb): array
{
    $suivant = q('SELECT MIN(jour) FROM achats WHERE jour > ?', [$jour])->fetchColumn();
    $fin = $suivant ? add_days((string)$suivant, -1) : add_days(today(), -1);
    $out = [];
    foreach (finished_days(null, true) as $j) {
        if ($j['jour'] < $jour || $j['jour'] > $fin) continue;
        $l = plan_row($j['jour']);
        $apres = money_of_day($j['fumees'], $j['reference'], $prixTotal, $nb);
        $out[] = ['jour' => $j['jour'], 'avant' => $j['inconnue'] ? null : $j['sauve'], 'apres' => $j['inconnue'] ? null : $apres['sauve'], 'prix_avant' => (int)$l['prix_cents'], 'nb_avant' => (int)$l['nb_cigs']];
    }
    return $out;
}

/**
 * R17: effect of a carton price entered with a past date. Finished days whose cost would change
 * (those with no earlier purchase that this price would affect), with savings before and after (null for an unknown day).
 */
function past_price_effect(string $effet, int $prixCents): array
{
    $hist = array_values(array_filter(price_history(), fn($x) => (string)$x['effet'] !== $effet));
    $hist[] = ['effet' => $effet, 'prix_cents' => $prixCents];
    usort($hist, fn($a, $b) => strcmp((string)$a['effet'], (string)$b['effet']));
    $achats = purchases_for_cost();
    $nbC = setting_int('nb_cartouche');
    $out = [];
    foreach (finished_days(null, true) as $j) {
        if ($j['jour'] < $effet) continue;
        $l = plan_row($j['jour']);
        $c = cost_of_day($j['jour'], $achats, $hist, $nbC);
        if ($c['prix'] === (int)$l['prix_cents'] && $c['nb'] === (int)$l['nb_cigs']) continue;
        $out[] = ['jour' => $j['jour'], 'avant' => $j['inconnue'] ? null : $j['sauve'],
            'apres' => $j['inconnue'] ? null : money_of_day($j['fumees'], $j['reference'], $c['prix'], $c['nb'])['sauve']];
    }
    return $out;
}

/** Freeze again the cost of the finished days affected by a backdated purchase (the one exception to frozen days). */
function refreeze_costs(string $depuis): int
{
    $achats = purchases_for_cost();
    $prix = price_history();
    $nbC = setting_int('nb_cartouche');
    $n = 0;
    foreach (q('SELECT jour FROM plan_jours WHERE termine = 1 AND jour >= ?', [$depuis])->fetchAll() as $l) {
        $c = cost_of_day((string)$l['jour'], $achats, $prix, $nbC);
        $n += q('UPDATE plan_jours SET prix_cents = ?, nb_cigs = ? WHERE jour = ?', [$c['prix'], $c['nb'], $l['jour']])->rowCount();
    }
    return $n;
}

/** Record a purchase. Returns the id. Opens a period if the format opens a countdown. */
function record_purchase(int $formatId, int $quantite, int $prixTotal, string $jour): int
{
    return transaction(function () use ($formatId, $quantite, $prixTotal, $jour): int {
        $f = q('SELECT id, nom, nb_cigs, prix_cents, ouvre_decompte FROM formats_achat WHERE id = ?', [$formatId])->fetch();
        if (!$f) throw new RuntimeException('Format inconnu.');
        $q = max(1, min(50, $quantite));
        $nb = (int)$f['nb_cigs'] * $q;
        q('INSERT INTO achats (jour, format_id, nom_format, quantite, prix_total_cents, nb_cigs) VALUES (?, ?, ?, ?, ?, ?)', [$jour, $f['id'], $f['nom'], $q, $prixTotal, $nb]);
        $id = (int)db()->lastInsertId();
        // Usual price: an empty price is asked on the first purchase, then suggested afterwards (price of one unit)
        if ($f['prix_cents'] === null) q('UPDATE formats_achat SET prix_cents = ? WHERE id = ?', [intdiv($prixTotal, $q), $f['id']]);
        if ((int)$f['ouvre_decompte']) {
            $p = new_period((int)$f['nb_cigs'], $q, take_carton_duration());
            open_period($id, $jour, $p['budget'], $p['duree']);
        }
        if ($jour < today()) refreeze_costs($jour);
        after_period_change();
        return $id;
    });
}

/** Estimated stock. */
function current_stock(): int
{
    $premier = q('SELECT MIN(jour) FROM achats')->fetchColumn();
    if (!$premier) return 0;
    $achetees = (int)q('SELECT COALESCE(SUM(nb_cigs), 0) FROM achats')->fetchColumn();
    $aj = (int)q('SELECT COALESCE(SUM(delta), 0) FROM ajustements_stock')->fetchColumn();
    return estimated_stock($achetees, smoked_between((string)$premier, today()), $aj);
}

/* ===================== Recording cigarettes and cravings ===================== */

/** A late event is accepted, but not before day 1 nor more than 30 days back. */
function event_too_old(int $ts): bool
{
    $j = day_of(min($ts, now()));
    return $j < start_date() || days_between($j, today()) > 30;
}

/**
 * Record a cigarette (resending the same ID never creates a duplicate).
 * Returns ['ok', 'nouveau', 'jour', 'avant_temps', 'hors_plan'].
 */
function record_cigarette(string $uuid, int $tsTel, ?int $declencheur = null, ?int $moment = null, bool $apresCoup = false): array
{
    if (!is_valid_uuid($uuid)) throw new RuntimeException('Identifiant invalide.');
    $ts = event_time($tsTel, now());
    $jour = day_of($ts);
    $auj = today();
    ensure_plan($auj);
    $l = plan_row($jour);
    $avant = 0; $hors = 0;
    if ($l && $l['methode'] === 'D' && !(int)$l['termine']) {
        $der = q('SELECT MAX(ts) FROM cigarettes WHERE jour = ? AND supprimee = 0 AND ts < ?', [$jour, dt_utc($ts)])->fetchColumn();
        $prochaine = next_allowed_d($der ? ts_utc((string)$der) : null, (int)$l['intervalle_min'], instant_of_day($jour, setting_int('lever_min')));
        $avant = $ts < $prochaine ? 1 : 0;
    }
    if ($moment !== null && $l && $l['methode'] === 'F') $hors = moment_used_up($jour, $moment) ? 1 : 0;
    $s = q('INSERT IGNORE INTO cigarettes (uuid, ts, jour, declencheur_id, moment_id, avant_temps, hors_plan, apres_coup) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
        [$uuid, dt_utc($ts), $jour, $declencheur, $moment, $avant, $hors, $apresCoup ? 1 : 0]);
    $nouveau = $s->rowCount() === 1;
    // Late cigarette on a finished day: handled as a correction (slip and milestones reviewed, R08)
    if ($nouveau && $jour < $auj) after_correction($jour);
    return ['ok' => true, 'nouveau' => $nouveau, 'jour' => $jour, 'avant_temps' => (bool)$avant, 'hors_plan' => (bool)$hors];
}

/** Method F: the moment has no allowed cigarette left today (removed or used up). */
function moment_used_up(string $jour, int $momentId): bool
{
    $l = plan_row($jour);
    if (!$l) return false;
    $moments = active_moments();
    $depart = array_sum(array_map(fn($m) => (int)$m['quantite'], $moments));
    $rest = remaining_moments($moments, max(0, $depart - (int)$l['permises']));
    $deja = (int)q('SELECT COUNT(*) FROM cigarettes WHERE jour = ? AND moment_id = ? AND supprimee = 0', [$jour, $momentId])->fetchColumn();
    return $deja >= ($rest[$momentId] ?? 0);
}

/** Trigger or moment picked after the tap. Under F, the trigger is the one linked to the moment. */
function detail_cigarette(string $uuid, ?int $declencheur, ?int $moment): bool
{
    $c = q('SELECT id, jour FROM cigarettes WHERE uuid = ?', [$uuid])->fetch();
    if (!$c) return false;
    $hors = 0;
    if ($moment !== null) {
        $m = q('SELECT declencheur_id FROM moments WHERE id = ?', [$moment])->fetch();
        if ($m && $m['declencheur_id'] !== null) $declencheur = (int)$m['declencheur_id'];
        $l = plan_row((string)$c['jour']);
        if ($l && $l['methode'] === 'F') $hors = moment_used_up((string)$c['jour'], $moment) ? 1 : 0;
    }
    q('UPDATE cigarettes SET declencheur_id = ?, moment_id = ?, hors_plan = ? WHERE id = ?', [$declencheur, $moment, $hors, $c['id']]);
    return true;
}

/** Cancel a cigarette (mistaken tap): it stays in the database, out of the computations. By ID, otherwise the last one of today. */
function cancel_cigarette(?string $uuid): bool
{
    if ($uuid !== null && $uuid !== '') {
        $c = q('SELECT id, jour FROM cigarettes WHERE uuid = ? AND supprimee = 0', [$uuid])->fetch();
    } else {
        $c = q('SELECT id, jour FROM cigarettes WHERE jour = ? AND supprimee = 0 ORDER BY ts DESC, id DESC LIMIT 1', [today()])->fetch();
    }
    if (!$c) return false;
    $r = q('UPDATE cigarettes SET supprimee = 1 WHERE id = ? AND supprimee = 0', [$c['id']])->rowCount();
    if ($r) after_day_touched((string)$c['jour']);
    return $r > 0;
}

/** Restore a cancelled cigarette (R03). No effect if it is not cancelled: sending it twice changes nothing. */
function restore_cigarette(string $uuid): bool
{
    $c = q('SELECT id, jour FROM cigarettes WHERE uuid = ? AND supprimee = 1', [$uuid])->fetch();
    if (!$c) return false;
    $r = q('UPDATE cigarettes SET supprimee = 0 WHERE id = ? AND supprimee = 1', [$c['id']])->rowCount();
    if ($r) after_day_touched((string)$c['jour']);
    return $r > 0;
}

/** After an add, a removal or a restore: a past day is reviewed like a correction (R08), otherwise H recomputes today. */
function after_day_touched(string $jour): void
{
    if ($jour < today()) after_correction($jour);
    else after_period_change();
}

function record_craving(string $uuid, int $tsTel, string $origine, string $resultat): bool
{
    if (!is_valid_uuid($uuid)) throw new RuntimeException('Identifiant invalide.');
    if (!in_array($origine, ['bouton', 'minuteur'], true) || !in_array($resultat, ['en_cours', 'resistee', 'pas_resistee', 'abandonnee'], true)) throw new RuntimeException('Envie invalide.');
    $ts = event_time($tsTel, now());
    return q('INSERT IGNORE INTO envies (uuid, ts, jour, origine, resultat) VALUES (?, ?, ?, ?, ?)', [$uuid, dt_utc($ts), day_of($ts), $origine, $resultat])->rowCount() === 1;
}

function finish_craving(string $uuid, string $resultat): bool
{
    if (!in_array($resultat, ['resistee', 'pas_resistee', 'abandonnee'], true)) throw new RuntimeException('Résultat invalide.');
    return q("UPDATE envies SET resultat = ? WHERE uuid = ? AND resultat = 'en_cours'", [$resultat, $uuid])->rowCount() === 1;
}

/* ===================== Correcting a past day (admin) ===================== */

/** Add n cigarettes to a past day (time: local noon, or the given time). The day's allowed count does not change. */
function correction_add(string $jour, int $n, ?int $minute = null): int
{
    return transaction(function () use ($jour, $n, $minute): int {
        $f = timezone_of_day($jour, timezone_history());
        $m = $minute ?? 720;
        if ($m < (int)$f['coupure']) $m += 1440;
        $ts = local_instant($jour, $m, (string)$f['tz']);
        $ok = 0;
        for ($i = 0; $i < max(0, min(60, $n)); $i++) {
            q('INSERT INTO cigarettes (uuid, ts, jour, apres_coup) VALUES (?, ?, ?, 1)', [uuid_v4(), dt_utc($ts + $i), $jour]);
            $ok++;
        }
        after_correction($jour);
        return $ok;
    });
}

function correction_remove(int $id): bool
{
    $c = q('SELECT jour FROM cigarettes WHERE id = ? AND supprimee = 0', [$id])->fetch();
    if (!$c) return false;
    q('UPDATE cigarettes SET supprimee = 1 WHERE id = ?', [$id]);
    after_correction((string)$c['jour']);
    return true;
}

function correction_time(int $id, int $minute): bool
{
    $c = q('SELECT jour FROM cigarettes WHERE id = ? AND supprimee = 0', [$id])->fetch();
    if (!$c) return false;
    $f = timezone_of_day((string)$c['jour'], timezone_history());
    $m = $minute < (int)$f['coupure'] ? $minute + 1440 : $minute;
    $ts = local_instant((string)$c['jour'], $m, (string)$f['tz']);
    // R13: a time later than now is refused (current day)
    if ($ts > now()) return false;
    q('UPDATE cigarettes SET ts = ? WHERE id = ?', [dt_utc($ts), $id]);
    return true;
}

/** R13: change the trigger of a cigarette (null: not specified). False if the cigarette or the trigger does not exist. */
function correction_trigger(int $id, ?int $declencheur): bool
{
    if (!q('SELECT 1 FROM cigarettes WHERE id = ? AND supprimee = 0', [$id])->fetchColumn()) return false;
    if ($declencheur !== null && !q('SELECT 1 FROM declencheurs WHERE id = ?', [$declencheur])->fetchColumn()) return false;
    q('UPDATE cigarettes SET declencheur_id = ? WHERE id = ?', [$declencheur, $id]);
    return true;
}

/** After a correction: that day's slip is reviewed, H recomputes today. Earned badges stay. */
function after_correction(string $jour): void
{
    $l = plan_row($jour);
    if ($l && (int)$l['termine']) {
        if (is_slip(smoked_on_day($jour), (int)$l['permises'])) record_slip($jour, (string)$l['methode']);
        // No longer a slip: removed if it got neither a decision from the user (decide_le) nor a reflection
        else q('DELETE FROM ecarts WHERE jour = ? AND decide_le IS NULL AND declencheur_id IS NULL AND note IS NULL', [$jour]);
    }
    after_period_change();
    check_badges();
}

function uuid_v4(): string
{
    $b = random_bytes(16);
    $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
    $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
    $h = bin2hex($b);
    return substr($h, 0, 8) . '-' . substr($h, 8, 4) . '-' . substr($h, 12, 4) . '-' . substr($h, 16, 4) . '-' . substr($h, 20);
}

/* ===================== Methods, pause, slip ===================== */

/** Activate a method: takes effect on the next logical day. The current day keeps its allowed count. */
function activate_method(string $methode, array $params, bool $horaire, ?string $effet = null): int
{
    return transaction(function () use ($methode, $params, $horaire, $effet): int {
        if (!in_array($methode, METHODS, true)) throw new RuntimeException('Méthode inconnue.');
        if (in_array($methode, ['D', 'F'], true)) $horaire = false;
        $effet ??= add_days(today(), 1);
        // Only one planned activation at a time: replace tomorrow's if it exists
        q('DELETE FROM methodes_historique WHERE effet = ? AND effet > ?', [$effet, today()]);
        q('INSERT INTO methodes_historique (effet, methode, params, horaire) VALUES (?, ?, ?, ?)', [$effet, $methode, json_encode($params), $horaire ? 1 : 0]);
        return (int)db()->lastInsertId();
    });
}

/** Pause: takes effect on the next logical day, for N days or until resumed. */
function start_pause(?int $jours): void
{
    $debut = add_days(today(), 1);
    $fin = $jours !== null ? add_days($debut, max(1, $jours) - 1) : null;
    q('INSERT INTO pauses (debut, fin) VALUES (?, ?)', [$debut, $fin]);
}

/** Resume: the pause ends today (the plan restarts tomorrow). A pause not started yet is removed. */
function resume(): void
{
    $auj = today();
    q('DELETE FROM pauses WHERE debut > ?', [$auj]);
    q('UPDATE pauses SET fin = ? WHERE debut <= ? AND (fin IS NULL OR fin > ?)', [$auj, $auj, $auj]);
}

function current_pause(): ?array
{
    $auj = today();
    return q('SELECT id, debut, fin FROM pauses WHERE (fin IS NULL OR fin >= ?) ORDER BY debut LIMIT 1', [$auj])->fetch() ?: null;
}

/** Yesterday's slip waiting for a decision (not under H). */
function slip_to_decide(): ?array
{
    $hier = add_days(today(), -1);
    $e = q('SELECT jour FROM ecarts WHERE jour = ? AND decision IS NULL', [$hier])->fetch();
    if (!$e) return null;
    $l = plan_row($hier);
    if (!$l || $l['methode'] === 'H') return null;
    return ['jour' => $hier, 'fumees' => smoked_on_day($hier), 'permises' => (int)$l['permises'], 'jours' => setting_int('jours_prolongation')];
}

/** R28: yesterday's slip, whatever the decision and the method. Null if there is none. */
function yesterday_slip(): ?array
{
    $hier = add_days(today(), -1);
    $e = q('SELECT jour, decision, declencheur_id, note FROM ecarts WHERE jour = ?', [$hier])->fetch();
    $l = plan_row($hier);
    if (!$e || !$l) return null;
    return $e + ['fumees' => smoked_on_day($hier), 'permises' => (int)$l['permises'], 'methode' => (string)$l['methode'], 'jours' => setting_int('jours_prolongation')];
}

/** R28: reflection on yesterday's slip (optional trigger and note). False if there is nothing to record. */
function record_reflection(string $jour, ?int $declencheur, ?string $note): bool
{
    if ($declencheur === null && $note === null) return false;
    if ($declencheur !== null && !q('SELECT 1 FROM declencheurs WHERE id = ?', [$declencheur])->fetchColumn()) $declencheur = null;
    return q('UPDATE ecarts SET declencheur_id = COALESCE(?, declencheur_id), note = COALESCE(?, note) WHERE jour = ?', [$declencheur, $note, $jour])->rowCount() > 0;
}

function decide_slip(string $jour, string $decision): void
{
    if (!in_array($decision, ['continuer', 'rester'], true)) throw new RuntimeException('Décision invalide.');
    q('UPDATE ecarts SET decision = ?, jours = ?, decide_le = UTC_TIMESTAMP() WHERE jour = ? AND decision IS NULL',
        [$decision, $decision === 'rester' ? setting_int('jours_prolongation') : 0, $jour]);
}

/* ===================== Badges ===================== */

function check_badges(): array
{
    $defs = q('SELECT id, type, seuil FROM badges WHERE actif = 1')->fetchAll();
    if ($defs === []) return [];
    $jours = finished_days();
    $premier = q('SELECT permises FROM plan_jours ORDER BY jour LIMIT 1')->fetchColumn();
    $nouveaux = [];
    $periodes = q('SELECT jour1, duree, ferme_le FROM periodes_cartouche WHERE ferme_le IS NOT NULL')->fetchAll();
    foreach (badges_reached($jours, $defs, setting_int('nb_cartouche'), $premier === false ? null : (int)$premier, $periodes) as $id => $jour) {
        if (q('INSERT IGNORE INTO badges_obtenus (badge_id, jour) VALUES (?, ?)', [$id, $jour])->rowCount()) $nouveaux[] = $id;
    }
    return $nouveaux;
}

/* ===================== Computed messages (R24) ===================== */

/** Average, over the last 7 finished days, of the cigarettes smoked between the start of the day and the same time as now. */
function average_at_this_time(): ?float
{
    $auj = today();
    $ecoule = now() - day_start($auj, timezone_history());
    $jours = array_column(finished_days(7), 'jour');
    if (!$jours) return null;
    $ts = q('SELECT jour, ts FROM cigarettes WHERE supprimee = 0 AND jour BETWEEN ? AND ?', [$jours[0], end($jours)])->fetchAll();
    $n = array_fill_keys($jours, 0);
    $lim = [];
    foreach ($jours as $j) $lim[$j] = day_start($j, timezone_history()) + $ecoule;
    foreach ($ts as $c) if (isset($n[$c['jour']]) && ts_utc((string)$c['ts']) < $lim[$c['jour']]) $n[$c['jour']]++;
    return array_sum($n) / count($n);
}

/** Sentence from the table for a context, the same all day long (picked from the day). '' if there is none. */
function sentence_of_day(string $contexte): string
{
    $l = array_column(q('SELECT texte FROM phrases WHERE contexte = ? AND actif = 1 ORDER BY id', [$contexte])->fetchAll(), 'texte');
    if (!$l) return '';
    return (string)$l[abs(crc32(today() . $contexte)) % count($l)];
}

/**
 * R24: message of the day. First candidate of candidate_messages() whose key differs from yesterday's (setting msg_veille).
 * Returns ['cle', 'texte', 'fumees']: the phone only shows it while its counter still equals "fumees".
 */
function message_of_day(): ?array
{
    $auj = today();
    $hier = add_days($auj, -1);
    $l = plan_row($auj);
    $fumees = smoked_on_day($auj);
    $term = finished_days(7);
    $dern = $term ? end($term) : null;
    $c = [
        'fumees' => $fumees, 'permises' => (int)($l['permises'] ?? 0), 'moy_heure' => average_at_this_time(),
        'hier' => $dern && $dern['jour'] === $hier ? ['fumees' => $dern['fumees'], 'permises' => $dern['permises']] : null,
        'semaine' => current_week(), 'regularite' => regularity($term, 7),
        'envies' => (int)q("SELECT COUNT(*) FROM envies WHERE jour = ? AND resultat = 'resistee'", [$auj])->fetchColumn(),
        'minute' => local_minutes(now()),
    ];
    $cands = [];
    foreach (candidate_messages($c) as $m) {
        $p = $m['phrase'] !== null ? sentence_of_day($m['phrase']) : '';
        $t = trim($m['texte'] . ' ' . $p);
        if ($t !== '') $cands[] = ['cle' => $m['cle'], 'texte' => $t];
    }
    if (!$cands) return null;
    $v = json_decode(setting('msg_veille'), true);
    $v = is_array($v) ? $v : [];
    $avant = ($v['auj']['jour'] ?? '') === $auj ? ($v['hier'] ?? null) : (($v['auj']['jour'] ?? '') === $hier ? $v['auj'] : null);
    $m = pick_message($cands, ($avant['jour'] ?? '') === $hier ? (string)($avant['cle'] ?? '') : null);
    $neuf = ['hier' => $avant, 'auj' => ['jour' => $auj, 'cle' => $m['cle']]];
    if ($neuf != $v) setting_set('msg_veille', (string)json_encode($neuf));
    return $m + ['fumees' => $fumees];
}

/* ===================== Planned schedule of the day ===================== */

function schedule_of_day(string $jour, int $permises): array
{
    $h = planned_schedule($permises, setting_int('lever_min'), setting_int('coucher_min'));
    foreach (q('SELECT idx, minute FROM horaire_jour WHERE jour = ?', [$jour])->fetchAll() as $d) {
        if (isset($h[(int)$d['idx']])) $h[(int)$d['idx']] = (int)$d['minute'];
    }
    return $h;
}

/* ===================== Reset and export ===================== */

/* Reset: data is erased. Settings, sentences, the chosen method and the account stay. */
/**
 * R41: write the export (one CSV per table of EXPORT_TABLES) into a ZIP. $bom: UTF-8 mark at the start of each CSV
 * (for Excel), like the admin export; the export taken before a reset has none.
 */
function write_export_zip(string $chemin, bool $bom): void
{
    $zip = new ZipArchive();
    if ($zip->open($chemin, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) throw new RuntimeException('Export impossible.');
    foreach (EXPORT_TABLES as $t) {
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

/** R46: exports kept before a reset are deleted after this many days. */
const EXPORT_DAYS = 90;

/** R46: purge exports older than 90 days in storage/exports. Returns the number of deleted files. */
function purge_exports(): int
{
    $dir = STORAGE . '/exports';
    if (!is_dir($dir)) return 0;
    $m = [];
    foreach (glob($dir . '/*.zip') ?: [] as $f) $m[basename($f)] = (int)filemtime($f);
    $n = 0;
    foreach (files_to_purge($m, time(), EXPORT_DAYS) as $nom) if (@unlink($dir . '/' . $nom)) $n++;
    return $n;
}

/** R46: after a new logo, only one source is kept (the new one), readable by the app only. */
function keep_one_logo_source(string $garder): void
{
    @chmod($garder, 0640);
    foreach (glob(STORAGE . '/logo-source*') ?: [] as $f) if ($f !== $garder) @unlink($f);
}

const DATA_TABLES = ['cigarettes', 'envies', 'achats', 'ajustements_stock', 'periodes_cartouche', 'plan_jours', 'badges_obtenus', 'notifications_envois', 'ecarts', 'pauses', 'horaire_jour'];

/**
 * Day 1 (first sign-in or after a reset): start date, and the method in effect that day.
 * Without a method: method 0 with a maximum = cigarettes per carton / target duration (200 / 14 = 14).
 */
function start_tracking(string $jour): void
{
    transaction(function () use ($jour): void {
        setting_set('date_depart', $jour);
        $der = q('SELECT id, effet, methode, params, horaire FROM methodes_historique ORDER BY effet DESC, id DESC LIMIT 1')->fetch();
        if (!$der) {
            $max = round_div(setting_int('nb_cartouche'), max(1, setting_int('h_duree')));
            q('INSERT INTO methodes_historique (effet, methode, params, horaire) VALUES (?, ?, ?, 0)', [$jour, '0', json_encode(['max' => $max])]);
        } elseif ((string)$der['effet'] > $jour) {
            q('INSERT INTO methodes_historique (effet, methode, params, horaire) VALUES (?, ?, ?, ?)', [$jour, $der['methode'], $der['params'], $der['horaire']]);
        }
    });
}

function reset_all(): void
{
    transaction(function (): void {
        foreach (DATA_TABLES as $t) db()->exec('DELETE FROM ' . $t);
        q('DELETE FROM methodes_historique WHERE id NOT IN (SELECT id FROM (SELECT id FROM methodes_historique ORDER BY effet DESC, id DESC LIMIT 1) x)');
        q("UPDATE methodes_historique SET effet = '2000-01-01'");
        setting_set('date_depart', '');
        // The preparation checkboxes stay (like the sentences), unchecked
        q('UPDATE preparation_arret SET fait = 0');
    });
}
const EXPORT_TABLES = ['reglages', 'fuseaux', 'prix_cartouche', 'methodes_historique', 'plan_jours', 'pauses', 'ecarts', 'declencheurs', 'moments', 'cigarettes', 'envies', 'horaire_jour', 'formats_achat', 'achats', 'ajustements_stock', 'periodes_cartouche', 'phrases', 'trucs', 'badges', 'badges_obtenus', 'etapes_sante', 'ressources', 'objectif_epargne', 'notifications_envois', 'fiches_info', 'preparation_arret'];
