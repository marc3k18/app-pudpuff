<?php
declare(strict_types=1);

/*
 * Pu d'Puff! number rules: pure functions (no database, no HTML, no system clock).
 * Tested by tests/run.php. Every number rule lives here.
 *
 * Conventions:
 *  - logical day: 'Y-m-d' string;
 *  - time of day: minutes since midnight (360 = 6:00);
 *  - money: integer cents. The cost of one cigarette is never stored rounded: we keep (price in cents, count).
 */

/* ===================== Rounding ===================== */

/** Integer division rounded to nearest, half away from zero (25 / 2 = 13, -25 / 2 = -13). Exact, no floating point. */
function round_div(int $num, int $den): int
{
    if ($den <= 0) throw new InvalidArgumentException('Dénominateur nul ou négatif.');
    $signe = $num < 0 ? -1 : 1;
    return $signe * intdiv(2 * abs($num) + $den, 2 * $den);
}

/** Round a float to nearest, half up (12.5 gives 13). */
function round_half_up(float $x): int
{
    return (int)round($x, 0, PHP_ROUND_HALF_UP);
}

/* ===================== Dates and logical day ===================== */

function utc(): DateTimeZone
{
    static $z = null;
    return $z ??= new DateTimeZone('UTC');
}

/** Add $n days to a 'Y-m-d' date (computed in UTC at noon: daylight saving time has no effect). */
function add_days(string $jour, int $n): string
{
    return (new DateTimeImmutable($jour . ' 12:00:00', utc()))->modify(($n >= 0 ? '+' : '') . $n . ' day')->format('Y-m-d');
}

/** Number of days from $a to $b (positive if $b is after $a). */
function days_between(string $a, string $b): int
{
    $da = new DateTimeImmutable($a . ' 12:00:00', utc());
    $db = new DateTimeImmutable($b . ' 12:00:00', utc());
    return (int)round(($db->getTimestamp() - $da->getTimestamp()) / 86400);
}

/** True if the string is a valid 'Y-m-d' date. */
function is_valid_date(string $j): bool
{
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $j, utc());
    return $d !== false && $d->format('Y-m-d') === $j;
}

/**
 * Logical day of an instant: local date of (local time minus the day rollover time).
 * Computed on wall clock time: 3:59 counts in the previous day, 4:00 in the same day, even on a DST change day.
 */
function logical_day(int $ts, string $tz, int $coupure): string
{
    $d = (new DateTimeImmutable('@' . $ts))->setTimezone(new DateTimeZone($tz));
    $min = (int)$d->format('G') * 60 + (int)$d->format('i');
    $date = $d->format('Y-m-d');
    return $min < $coupure ? add_days($date, -1) : $date;
}

/**
 * Logical day using the settings history (time zone, rollover). A change applies from its effective date.
 * $hist: list sorted by ascending effective date of ['effet' => 'Y-m-d' or '' (always), 'tz' => ..., 'coupure' => minutes].
 */
function logical_day_hist(int $ts, array $hist): string
{
    if ($hist === []) throw new InvalidArgumentException('Historique des fuseaux vide.');
    for ($i = count($hist) - 1; $i >= 0; $i--) {
        $h = $hist[$i];
        $j = logical_day($ts, (string)$h['tz'], (int)$h['coupure']);
        if ($i === 0 || $h['effet'] === '' || $j >= $h['effet']) return $j;
    }
    return logical_day($ts, (string)$hist[0]['tz'], (int)$hist[0]['coupure']);
}

/** Settings (time zone, rollover) in effect for a given logical day. */
function timezone_of_day(string $jour, array $hist): array
{
    $r = $hist[0];
    foreach ($hist as $h) if ($h['effet'] === '' || $h['effet'] <= $jour) $r = $h;
    return $r;
}

/** Instant (UTC, seconds) of a local time on a logical day. Minutes may exceed 1440 (next day). */
function local_instant(string $jour, int $minutes, string $tz): int
{
    $j = add_days($jour, intdiv($minutes, 1440));
    $m = $minutes % 1440;
    return (new DateTimeImmutable($j . ' 00:00:00', new DateTimeZone($tz)))->setTime(intdiv($m, 60), $m % 60)->getTimestamp();
}

/** Start (UTC) of a logical day: the date at the rollover time, with that day's settings. */
function day_start(string $jour, array $hist): int
{
    $f = timezone_of_day($jour, $hist);
    return local_instant($jour, (int)$f['coupure'], (string)$f['tz']);
}

/** End (UTC, exclusive) of a logical day: the start of the next one. */
function day_end(string $jour, array $hist): int
{
    return day_start(add_days($jour, 1), $hist);
}

/** Real length of a logical day in hours (23 or 25 on DST changes). */
function day_length_hours(string $jour, array $hist): float
{
    return (day_end($jour, $hist) - day_start($jour, $hist)) / 3600;
}

/** Awake time in minutes. A bedtime before wake time (1:00) is on the next day. */
function awake_minutes(int $lever, int $coucher): int
{
    $d = $coucher - $lever;
    return $d <= 0 ? $d + 1440 : $d;
}

/** Admin constraints. Returns an error message or null. */
function schedule_problem(int $lever, int $coucher, int $coupure): ?string
{
    if ($lever < 0 || $lever >= 1440 || $coucher < 0 || $coucher >= 1440 || $coupure < 0 || $coupure >= 1440) return 'Heure invalide.';
    if ($lever < $coupure) return 'L\'heure de lever doit être égale ou après l\'heure de changement de journée.';
    // Bedtime within the same logical day: between wake time and the next rollover
    $c = $coucher <= $lever ? $coucher + 1440 : $coucher;
    if ($c >= $coupure + 1440) return 'L\'heure de coucher doit être avant le changement de journée suivant.';
    return null;
}

/* ===================== Reduction methods ===================== */

const METHODS = ['0', 'A', 'B', 'C', 'D', 'F', 'G', 'H'];

/** Method 0: fixed target. */
function allowed_0(array $p, int $k): int
{
    return max(0, (int)$p['max']);
}

/** Method A (and G, its preset with N = 7): one less every N days. */
function allowed_a(array $p, int $k): int
{
    $n = max(1, (int)$p['n']);
    return max((int)$p['palier'], (int)$p['depart'] - intdiv($k, $n));
}

/** Method B: percentage per week, from the unrounded starting value, drops by at least 1. */
function allowed_b(array $p, int $k): int
{
    $depart = (int)$p['depart'];
    $palier = (int)$p['palier'];
    $x = (float)$p['x'];
    $v = $depart;
    $s = intdiv($k, 7);
    for ($i = 1; $i <= $s && $v > $palier; $i++) {
        $v = max($palier, min($v - 1, round_half_up($depart * ((1 - $x / 100) ** $i))));
    }
    return max($palier, $v);
}

/** Method C: target date. $p: d0 (allowed on activation day), cible (target), t (days until the target date, 1 or more). */
function allowed_c(array $p, int $k): int
{
    $d0 = (int)$p['d0'];
    $cible = (int)$p['cible'];
    $t = max(1, (int)$p['t']);
    if ($k >= $t) return $cible;
    return max($cible, round_div($d0 * $t - ($d0 - $cible) * $k, $t));
}

/** Method C: the target date must be after today. Returns T, or null if refused. */
function t_method_c(string $aujourdhui, string $dateCible): ?int
{
    if (!is_valid_date($dateCible)) return null;
    $t = days_between($aujourdhui, $dateCible);
    return $t >= 1 ? $t : null;
}

/** Method D: suggested starting interval = floor(awake / (allowed minus 1)). */
function start_interval_d(int $eveil, int $permis): int
{
    return $permis <= 1 ? $eveil : intdiv($eveil, $permis - 1);
}

/** Method D: interval of the day. It stops growing once the floor step is reached. */
function interval_d(array $p, int $k, int $eveil): int
{
    $i = min((int)$p['max_int'], (int)$p['depart'] + (int)$p['ajout'] * $k);
    $palier = max(1, (int)$p['palier']);
    if ($palier > 1) $i = min($i, intdiv($eveil, $palier - 1));
    return max(1, $i);
}

/** Method D: allowed = max(step, floor(awake / interval) + 1). */
function allowed_d(array $p, int $k, int $eveil): int
{
    return max(max(1, (int)$p['palier']), intdiv($eveil, interval_d($p, $k, $eveil)) + 1);
}

/** Method D: time (UTC) of the next allowed cigarette. The first of the day is allowed at wake time. */
function next_allowed_d(?int $derniereAujourdhui, int $intervalleMin, int $leverTs): int
{
    if ($derniereAujourdhui === null) return $leverTs;
    return max($leverTs, $derniereAujourdhui + $intervalleMin * 60);
}

/** Method F: allowed = max(step, start minus floor(k / N)), start = sum of the moment quantities. */
function allowed_f(array $p, int $k, int $depart): int
{
    $n = max(1, (int)$p['n']);
    return max((int)$p['palier'], $depart - intdiv($k, $n));
}

/**
 * Method F: what is still allowed per moment. One cigarette at a time is removed from the easiest moment
 * that still has some (increasing difficulty, then display order). $moments: [['id','quantite','difficulte','ordre']].
 * Returns [id => remaining].
 */
function remaining_moments(array $moments, int $retires): array
{
    $r = [];
    foreach ($moments as $m) $r[(int)$m['id']] = max(0, (int)$m['quantite']);
    $ord = $moments;
    usort($ord, fn($a, $b) => [(int)$a['difficulte'], (int)$a['ordre'], (int)$a['id']] <=> [(int)$b['difficulte'], (int)$b['ordre'], (int)$b['id']]);
    foreach ($ord as $m) {
        if ($retires <= 0) break;
        $id = (int)$m['id'];
        $t = min($r[$id], $retires);
        $r[$id] -= $t;
        $retires -= $t;
    }
    return $r;
}

/**
 * Method H: carton budget. $reste: remaining in the morning. $jr: days left (target date minus today).
 * $dernier: allowed on the last day of the period, used once the target date is passed.
 */
function allowed_h(int $reste, int $jr, int $plafond, ?int $dernier = null): int
{
    if ($reste <= 0) return 0;
    if ($jr <= 0) return max(0, min($dernier ?? $plafond, $reste, $plafond));
    return max(0, min($plafond, intdiv($reste, $jr)));
}

/** Allowed count of an active day for the method. $ctx: eveil, depart_f, h (reste, jr, plafond, dernier) as needed. */
function allowed_by_method(string $m, array $p, int $k, array $ctx): int
{
    return match ($m) {
        '0' => allowed_0($p, $k),
        'A' => allowed_a($p, $k),
        'G' => allowed_a(['n' => 7] + $p, $k),
        'B' => allowed_b($p, $k),
        'C' => allowed_c($p, $k),
        'D' => allowed_d($p, $k, (int)$ctx['eveil']),
        'F' => allowed_f($p, $k, (int)$ctx['depart_f']),
        'H' => isset($ctx['h']) && is_array($ctx['h'])
            ? allowed_h((int)$ctx['h']['reste'], (int)$ctx['h']['jr'], (int)$ctx['h']['plafond'], isset($ctx['h']['dernier']) ? (int)$ctx['h']['dernier'] : null)
            : (int)($ctx['h_defaut'] ?? 0),
        default => throw new InvalidArgumentException('Méthode inconnue : ' . $m),
    };
}

/** Floor step the method never goes below (null for H and 0). */
function method_step(string $m, array $p): ?int
{
    return match ($m) {
        'A', 'G', 'B', 'F' => (int)$p['palier'],
        'C' => (int)$p['cible'],
        'D' => max(1, (int)$p['palier']),
        default => null,
    };
}

/**
 * Row of one day of the plan.
 * $act: activation in effect ['id', 'methode', 'params'].
 * $prec: previous day row ['permises', 'k', 'hist_id', 'pause', 'prolongation'] or null.
 * $pause, $prolong: this day is a pause or extension day (k does not move, allowed stays the last active day's).
 * Returns ['permises', 'k'].
 */
function day_row(array $act, ?array $prec, bool $pause, bool $prolong, array $ctx): array
{
    $meme = $prec !== null && (int)$prec['hist_id'] === (int)$act['id'];
    if (!$meme) {
        $k = 0;
    } else {
        $precActif = !(int)$prec['pause'] && !(int)$prec['prolongation'];
        $k = (int)$prec['k'] + ($precActif ? 1 : 0);
    }
    if (($pause || $prolong) && $prec !== null) {
        return ['permises' => (int)$prec['permises'], 'k' => $k];
    }
    $perm = allowed_by_method((string)$act['methode'], (array)$act['params'], $k, $ctx);
    // The allowed count never goes back up from one day to the next within a method, except under H (the slack is intended)
    if ($meme && $act['methode'] !== 'H') $perm = min($perm, (int)$prec['permises']);
    return ['permises' => max(0, $perm), 'k' => $k];
}

/**
 * Calendar preview before activation: until the final step or 120 days, whichever is shorter.
 * For H: the current period if exactly the allowed count is smoked every day ($ctx['h']: reste, jr, plafond).
 * Returns [['jour', 'permises', 'intervalle' (D only)]].
 */
function preview(string $methode, array $p, string $debut, array $ctx, int $max = 120): array
{
    $out = [];
    if ($methode === 'H') {
        $h = $ctx['h'];
        $reste = (int)$h['reste'];
        $jr = (int)$h['jr'];
        for ($i = 0; $i < $max && $jr - $i > 0; $i++) {
            $perm = allowed_h($reste, $jr - $i, (int)$h['plafond']);
            $out[] = ['jour' => add_days($debut, $i), 'permises' => $perm];
            $reste -= $perm;
        }
        return $out;
    }
    $palier = method_step($methode, $p);
    $prec = null;
    for ($k = 0; $k < $max; $k++) {
        $perm = allowed_by_method($methode, $p, $k, $ctx);
        if ($prec !== null) $perm = min($perm, $prec);
        $ligne = ['jour' => add_days($debut, $k), 'permises' => $perm];
        if ($methode === 'D') $ligne['intervalle'] = interval_d($p, $k, (int)$ctx['eveil']);
        $out[] = $ligne;
        $prec = $perm;
        if ($methode === '0' || ($palier !== null && $perm <= $palier)) break;
    }
    return $out;
}

/** Target date shown for method C: activation + T + pause or extension days. */
function target_date_c(string $activation, int $t, int $joursInactifs): string
{
    return add_days($activation, $t + $joursInactifs);
}

/* ===================== Planned schedule ===================== */

/** Planned times (minutes since midnight, modulo 24 h) for n cigarettes between wake time and bedtime. */
function planned_schedule(int $n, int $lever, int $coucher): array
{
    if ($n <= 0) return [];
    if ($n === 1) return [$lever];
    $e = awake_minutes($lever, $coucher);
    $h = [];
    for ($i = 0; $i < $n; $i++) $h[] = ($lever + round_div($i * $e, $n - 1)) % 1440;
    return $h;
}

/** Next free time: each recorded cigarette uses up the earliest time still free. Null if none is left. */
function next_time(array $heures, int $fumees): ?int
{
    return $heures[$fumees] ?? null;
}

/* ===================== Carton and method H ===================== */

/** Target date of a period: day 1 + duration + pause days. */
function period_target_date(string $jour1, int $duree, int $joursPause): string
{
    return add_days($jour1, $duree + $joursPause);
}

/**
 * Carton countdown for the screen. $fumees: every cigarette of the period so far.
 * Returns remaining, target date, days left and N per day (null once the date is reached).
 */
function countdown(int $budget, int $fumees, string $jour1, int $duree, int $joursPause, string $aujourdhui, ?float $moyenne = null): array
{
    $cible = period_target_date($jour1, $duree, $joursPause);
    $reste = $budget - $fumees;
    $jr = days_between($aujourdhui, $cible);
    return [
        'reste' => $reste,
        'cible' => $cible,
        'jours' => $jr,
        'par_jour' => $jr > 0 ? max(0, intdiv(max(0, $reste), $jr)) : null,
        'depasse' => $jr <= 0 ? -$jr : 0,
        // R01: percentage used, and end date at the average pace (null: average is 0 or unknown)
        'pct' => $budget > 0 ? round_div(max(0, $fumees) * 100, $budget) : 0,
        'fin_projetee' => projected_carton_end($reste, $aujourdhui, $moyenne),
    ];
}

/** At the average pace, the day the carton runs out: today + ceil(remaining / average). Null if the average is zero or unknown. */
function projected_carton_end(int $reste, string $aujourdhui, ?float $moyenne): ?string
{
    if ($moyenne === null || $moyenne <= 0) return null;
    return add_days($aujourdhui, (int)ceil(max(0, $reste) / $moyenne));
}

/** Budget and duration of a new period: quantity x format. */
function new_period(int $nbParFormat, int $quantite, int $dureeBase): array
{
    $q = max(1, $quantite);
    return ['budget' => $nbParFormat * $q, 'duree' => $dureeBase * $q];
}

/* ===================== Money ===================== */

/** Amount for n cigarettes at cost (price in cents / number of cigarettes in the purchase), rounded to the cent. */
function amount(int $n, int $prixCents, int $nbCigs): int
{
    return $nbCigs <= 0 ? 0 : round_div($n * $prixCents, $nbCigs);
}

/**
 * Cost per cigarette on a day: the last purchase made that day or before, otherwise the carton price in effect.
 * $achats: [['jour', 'id', 'prix_cents' (total paid), 'nb' (cigarettes in the purchase)]]. $prix: [['effet', 'prix_cents']] ascending.
 * Returns ['prix' => cents, 'nb' => cigarettes].
 */
function cost_of_day(string $jour, array $achats, array $prix, int $nbCartouche): array
{
    $best = null;
    foreach ($achats as $a) {
        if ($a['jour'] > $jour || (int)$a['nb'] <= 0) continue;
        if ($best === null || [$a['jour'], (int)$a['id']] > [$best['jour'], (int)$best['id']]) $best = $a;
    }
    if ($best !== null) return ['prix' => (int)$best['prix_cents'], 'nb' => (int)$best['nb']];
    $p = null;
    foreach ($prix as $x) if ($x['effet'] <= $jour) $p = $x;
    if ($p === null && $prix !== []) $p = $prix[0];
    return ['prix' => $p === null ? 0 : (int)$p['prix_cents'], 'nb' => max(1, $nbCartouche)];
}

/** Spent and saved for one day compared with the baseline (internal key "sauve", may be negative). */
function money_of_day(int $fumees, int $reference, int $prix, int $nb): array
{
    return ['depense' => amount($fumees, $prix, $nb), 'sauve' => amount($reference - $fumees, $prix, $nb)];
}

/** R15: spent and saved (compared with the baseline) over a list of finished days. Sums of amounts already rounded. */
function money_sum(array $jours): array
{
    return ['depense' => array_sum(array_map(fn($j) => (int)$j['depense'], $jours)), 'economie' => array_sum(array_map(fn($j) => (int)$j['sauve'], $jours))];
}

/** R15: one year projection of a daily average (cents), null before $minJours finished days. */
function yearly_projection(array $montants, int $fenetre, int $nbTermines, int $minJours = 14): ?int
{
    if ($nbTermines < $minJours) return null;
    $m = window_average($montants, $fenetre);
    return $m === null ? null : (int)round($m * 365);
}

/** Format an amount in cents: "1 314,00 $", "moins 1,20 $". */
function money(int $cents): string
{
    $s = number_format(abs($cents) / 100, 2, ',', "\u{202F}") . "\u{00A0}$";
    return $cents < 0 ? 'moins ' . $s : $s;
}

/** Average of the last $fenetre values (fewer if there are not enough, at least 1). Null if none. */
function window_average(array $vals, int $fenetre): ?float
{
    $vals = array_values($vals);
    if ($vals === []) return null;
    $f = array_slice($vals, -max(1, $fenetre));
    return array_sum($f) / count($f);
}

/** Duration of a carton at the average pace, one decimal. Null: undefined duration (average is 0 or no data). */
function carton_duration(int $nbCartouche, ?float $moyenne): ?float
{
    if ($moyenne === null || $moyenne <= 0) return null;
    return round($nbCartouche / $moyenne, 1);
}

/** Target carton duration = cigarettes per carton / allowed (null if allowed is 0). */
function target_carton_duration(int $nbCartouche, int $permis): ?float
{
    return $permis <= 0 ? null : round($nbCartouche / $permis, 1);
}

/** Projection: average saved per day x 365 for the year, year / 12 for the month (cents). */
function projection(array $sauves, int $fenetre): ?array
{
    $m = window_average($sauves, $fenetre);
    if ($m === null) return null;
    $jour = (int)round($m);
    $annee = (int)round($m * 365);
    return ['jour' => $jour, 'annee' => $annee, 'mois' => round_div($annee, 12)];
}

/** Estimated stock: bought minus smoked since the first purchase, plus adjustments, never below 0. */
function estimated_stock(int $achetees, int $fumeesDepuis, int $ajustements): int
{
    return max(0, $achetees - $fumeesDepuis + $ajustements);
}

/* ===================== Week and periods (R01, R06, R07) ===================== */

/**
 * First day of the week that contains $jour. $debut: 1 = Monday, 0 = Sunday (setting semaine_debut).
 * Dates are logical days: so the week runs from Monday 4:00 to the next Monday 4:00.
 */
function monday_of(string $jour, int $debut): string
{
    $w = (int)(new DateTimeImmutable($jour . ' 12:00:00', utc()))->format('w');
    return add_days($jour, -((($w - $debut) % 7 + 7) % 7));
}

/**
 * Summary of a period (week or carton), same computation for both.
 * $jours: rows ['fumees', 'permises', 'termine'] of the period up to today (today not finished).
 * $joursAVenir: days of the period after today, estimated at $objectifAVenir (today's target).
 * $moyenneSecours: usual average, used for the projection when no day is finished yet.
 * Returns limit, used, remaining, pct (0 if limit is 0), per day (floor, never below 0), days left, projection.
 * The projection never goes below what is already smoked.
 */
function period_summary(array $jours, int $joursAVenir, int $objectifAVenir, ?float $moyenneSecours): array
{
    $limite = max(0, $joursAVenir) * max(0, $objectifAVenir);
    $consomme = 0; $consTermines = 0; $nTermines = 0; $nonTermines = max(0, $joursAVenir);
    foreach ($jours as $j) {
        $limite += (int)$j['permises'];
        $consomme += (int)$j['fumees'];
        if ((int)$j['termine']) { $consTermines += (int)$j['fumees']; $nTermines++; } else $nonTermines++;
    }
    $reste = $limite - $consomme;
    $permTermines = 0;
    foreach ($jours as $j) if ((int)$j['termine']) $permTermines += (int)$j['permises'];
    $moy = $nTermines > 0 ? $consTermines / $nTermines : ($moyenneSecours ?? 0.0);
    $proj = $consTermines + round_half_up($moy * $nonTermines);
    return [
        'limite' => $limite,
        'consomme' => $consomme,
        'reste' => $reste,
        'pct' => $limite > 0 ? round_div($consomme * 100, $limite) : 0,
        'par_jour' => $nonTermines > 0 ? intdiv(max(0, $reste), $nonTermines) : 0,
        'jours_restants' => $nonTermines,
        'projection' => max($consomme, $proj),
        // R24: margin over the finished days of the period (targets minus smoked), and how many there are
        'avance' => $permTermines - $consTermines,
        'jours_termines' => $nTermines,
    ];
}

/* ===================== Computed messages (R24) ===================== */

/**
 * Templates of the computed messages. Each one is used only if its number is true and favourable or neutral.
 * No unfavourable comparison exists (there is no "more than usual").
 */
const MESSAGE_TEMPLATES = [
    'depassement' => 'Aujourd\'hui : {f} sur {p}.',
    'pile' => 'Pile sur ton objectif : {p} sur {p}.',
    'envies' => '{n} battue{s} aujourd\'hui.',
    'habitude' => 'À cette heure-ci, t\'en as {n} de moins que d\'habitude.',
    'hier' => 'Hier : {hf} sur {hp}, dans l\'objectif.',
    'semaine' => 'Semaine : {c} sur {l}, t\'as de l\'avance.',
    'regularite' => '{ok} jours sur {n} dans l\'objectif.',
];

/**
 * R24: candidate messages, highest priority first. Each item: ['cle', 'texte', 'phrase' (context of the sentence
 * table to append, or null)]. $c: fumees, permises, moy_heure (average of the last 7 days at this time, or null),
 * hier (['fumees', 'permises'] or null), semaine (week summary or null), regularite ([in target, counted]), envies (cravings
 * beaten today), minute (local time in minutes).
 */
function candidate_messages(array $c): array
{
    $f = (int)$c['fumees']; $p = (int)$c['permises'];
    $trop = $f > $p;
    $g = fn(string $k, array $v) => strtr(MESSAGE_TEMPLATES[$k], $v);
    $out = [];
    if ($trop) $out[] = ['cle' => 'depassement', 'texte' => $g('depassement', ['{f}' => (string)$f, '{p}' => (string)$p]), 'phrase' => 'depassement'];
    elseif ($p > 0 && $f === $p) $out[] = ['cle' => 'pile', 'texte' => $g('pile', ['{p}' => (string)$p]), 'phrase' => 'pile'];
    $n = (int)($c['envies'] ?? 0);
    if ($n >= 1) $out[] = ['cle' => 'envies', 'texte' => $g('envies', ['{n}' => $n === 1 ? '1 envie' : $n . ' envies', '{s}' => $n === 1 ? '' : 's']), 'phrase' => null];
    $moy = $c['moy_heure'] ?? null;
    if (!$trop && $moy !== null && (int)floor($moy - $f) >= 1) $out[] = ['cle' => 'habitude', 'texte' => $g('habitude', ['{n}' => (string)(int)floor($moy - $f)]), 'phrase' => null];
    $h = $c['hier'] ?? null;
    if ($h !== null && (int)$h['fumees'] <= (int)$h['permises']) $out[] = ['cle' => 'hier', 'texte' => $g('hier', ['{hf}' => (string)(int)$h['fumees'], '{hp}' => (string)(int)$h['permises']]), 'phrase' => null];
    $s = $c['semaine'] ?? null;
    if ($s !== null && (int)$s['jours_termines'] >= 1 && (int)$s['avance'] >= 1 && (int)$s['consomme'] <= (int)$s['limite']) {
        $out[] = ['cle' => 'semaine', 'texte' => $g('semaine', ['{c}' => (string)(int)$s['consomme'], '{l}' => (string)(int)$s['limite']]), 'phrase' => null];
    }
    [$ok, $nb] = $c['regularite'] ?? [0, 0];
    if ($nb >= 2 && $ok * 2 > $nb) $out[] = ['cle' => 'regularite', 'texte' => $g('regularite', ['{ok}' => (string)$ok, '{n}' => (string)$nb]), 'phrase' => null];
    $m = (int)($c['minute'] ?? 720);
    $ctx = $trop ? 'depassement' : (($p > 0 && $f === $p) ? 'pile' : (($f === 0 && $m < 660) ? 'matin' : ($m >= 1200 ? 'soir' : 'sous')));
    $out[] = ['cle' => 'phrase:' . $ctx, 'texte' => '', 'phrase' => $ctx];
    return $out;
}

/** R24: the first candidate whose key differs from yesterday's (never the same message two days in a row). */
function pick_message(array $candidats, ?string $cleHier): ?array
{
    foreach ($candidats as $m) if ($m['cle'] !== $cleHier) return $m;
    return $candidats[0] ?? null;
}

/**
 * Group days by week. $jours: chronological rows ['jour', 'fumees', 'permises', ...].
 * Returns, in order, ['debut', 'fumees', 'permises', 'jours', 'partielle' (fewer than 7 days)].
 * The sum of the weeks always equals the sum of the days.
 */
function aggregate_by_week(array $jours, int $debut): array
{
    $out = [];
    foreach ($jours as $j) {
        $l = monday_of((string)$j['jour'], $debut);
        $out[$l] ??= ['debut' => $l, 'fumees' => 0, 'permises' => 0, 'jours' => 0, 'partielle' => true];
        $out[$l]['fumees'] += (int)$j['fumees'];
        $out[$l]['permises'] += (int)$j['permises'];
        $out[$l]['jours']++;
    }
    foreach ($out as &$s) $s['partielle'] = $s['jours'] < 7;
    unset($s);
    return array_values($out);
}

/** Moving average: for each position, the average of the last $n values (fewer at the start of the series). */
function moving_average(array $vals, int $n): array
{
    $vals = array_values($vals);
    $n = max(1, $n);
    $out = [];
    $somme = 0;
    foreach ($vals as $i => $v) {
        $somme += $v;
        if ($i >= $n) $somme -= $vals[$i - $n];
        $out[] = (float)$somme / min($n, $i + 1);
    }
    return $out;
}

/** R07: the $n full weeks (7 days) with the lowest total. On a tie, the oldest first. */
function best_weeks(array $semaines, int $n = 3): array
{
    $c = array_values(array_filter($semaines, fn($s) => (int)$s['jours'] === 7));
    usort($c, fn($a, $b) => [(int)$a['fumees'], $a['debut']] <=> [(int)$b['fumees'], $b['debut']]);
    return array_slice($c, 0, $n);
}

/** R07: average by weekday. Returns [w => ['moyenne', 'n']] with w from 0 (Sunday) to 6 (Saturday), present days only. */
function average_by_weekday(array $jours): array
{
    $t = [];
    foreach ($jours as $j) {
        $w = (int)(new DateTimeImmutable($j['jour'] . ' 12:00:00', utc()))->format('w');
        $t[$w] ??= [0, 0];
        $t[$w][0] += (int)$j['fumees'];
        $t[$w][1]++;
    }
    ksort($t);
    return array_map(fn($x) => ['moyenne' => $x[0] / $x[1], 'n' => $x[1]], $t);
}

/** R07: best average over 7 days in a row (chronological finished days). Null if there are fewer than 7. */
function best_7_day_average(array $jours): ?array
{
    $j = array_values($jours);
    if (count($j) < 7) return null;
    $somme = 0; $best = null;
    foreach ($j as $i => $x) {
        $somme += (int)$x['fumees'];
        if ($i >= 7) $somme -= (int)$j[$i - 7]['fumees'];
        // 7 days in a row only: an unknown day in between would make the average look better than it was
        if ($i >= 6 && days_between((string)$j[$i - 6]['jour'], (string)$x['jour']) === 6 && ($best === null || $somme < $best['somme'])) $best = ['somme' => $somme, 'fin' => $x['jour']];
    }
    if ($best === null) return null;
    return ['moyenne' => $best['somme'] / 7, 'fin' => $best['fin'], 'debut' => add_days($best['fin'], -6)];
}

/* ===================== Streaks and badges ===================== */

/** Streak: finished days in a row (starting from the most recent) where smoked <= allowed. $jours is chronological. */
function streak(array $jours): int
{
    $n = 0;
    for ($i = count($jours) - 1; $i >= 0; $i--) {
        if ((int)$jours[$i]['fumees'] > (int)$jours[$i]['permises']) break;
        $n++;
    }
    return $n;
}

/** Regularity (R27): [days within target, days counted] over the last $n finished days. A bad day erases nothing. */
function regularity(array $jours, int $n = 7): array
{
    $f = array_slice(array_values($jours), -max(1, $n));
    $ok = 0;
    foreach ($f as $j) if ((int)$j['fumees'] <= (int)$j['permises']) $ok++;
    return [$ok, count($f)];
}

/** Longest streak. */
function best_streak(array $jours): int
{
    $best = 0; $cur = 0;
    foreach ($jours as $j) {
        $cur = (int)$j['fumees'] <= (int)$j['permises'] ? $cur + 1 : 0;
        $best = max($best, $cur);
    }
    return $best;
}

/**
 * A finished day with no cigarette is only a zero once the user said so; until then nobody knows what happened,
 * so it must not count anywhere (savings, streaks, averages, weeks, milestones).
 */
function is_unknown_day(int $fumees, bool $zeroConfirme): bool
{
    return $fumees === 0 && !$zeroConfirme;
}

/** Push: try again only when no device got the message and at least one failure looks temporary (no double message). */
function should_retry_push(int $reussis, int $temporaires): bool
{
    return $reussis === 0 && $temporaires > 0;
}

/** True for a failure worth another try: no answer (0), too many requests, or an error on the push service side. */
function is_temporary_push_failure(int $code): bool
{
    return $code === 0 || $code === 429 || $code >= 500;
}

/**
 * Badges reached. $jours: chronological finished days ['jour', 'fumees', 'permises', 'sauve'].
 * Unknown days are not in the list: they neither count in a streak nor break it. 'cartouche' needs days in a row.
 * $defs: [['id', 'type', 'seuil']]; types: serie, cartouche, sauve, palier, zero, baisse (R26), periode (R26).
 * $periodes: closed cartons ['jour1', 'duree', 'ferme_le'] (type periode).
 * Returns [id => day it was reached].
 */
function badges_reached(array $jours, array $defs, int $nbCartouche, ?int $permisDepart, array $periodes = []): array
{
    $out = [];
    foreach ($defs as $d) {
        $id = (int)$d['id'];
        $seuil = (int)$d['seuil'];
        $quand = null;
        switch ($d['type']) {
            case 'serie':
                $cur = 0;
                foreach ($jours as $j) {
                    $cur = (int)$j['fumees'] <= (int)$j['permises'] ? $cur + 1 : 0;
                    if ($seuil > 0 && $cur >= $seuil) { $quand = $j['jour']; break; }
                }
                break;
            case 'cartouche':
                $n = count($jours);
                for ($i = $seuil - 1; $seuil > 0 && $i < $n; $i++) {
                    if (days_between((string)$jours[$i - $seuil + 1]['jour'], (string)$jours[$i]['jour']) !== $seuil - 1) continue;
                    $tot = 0;
                    for ($x = $i - $seuil + 1; $x <= $i; $x++) $tot += (int)$jours[$x]['fumees'];
                    if ($tot <= $nbCartouche) { $quand = $jours[$i]['jour']; break; }
                }
                break;
            case 'sauve':
                $tot = 0;
                foreach ($jours as $j) {
                    $tot += (int)$j['sauve'];
                    if ($tot >= $seuil) { $quand = $j['jour']; break; }
                }
                break;
            case 'palier':
                foreach ($jours as $j) {
                    if ($permisDepart !== null && (int)$j['permises'] < $permisDepart) { $quand = $j['jour']; break; }
                }
                break;
            case 'zero':
                foreach ($jours as $j) if ((int)$j['fumees'] === 0) { $quand = $j['jour']; break; }
                break;
            case 'baisse':
                // First day the target is at (100 minus threshold) % of the starting one or lower. Integer math.
                foreach ($jours as $j) {
                    if ($permisDepart !== null && $permisDepart > 0 && $seuil > 0 && (int)$j['permises'] * 100 <= $permisDepart * (100 - $seuil)) { $quand = $j['jour']; break; }
                }
                break;
            case 'periode':
                // A closed carton whose real duration reaches its target duration: earned on the day it was closed
                $ok = array_filter($periodes, fn($p) => $p['ferme_le'] !== null && days_between((string)$p['jour1'], (string)$p['ferme_le']) >= (int)$p['duree']);
                usort($ok, fn($a, $b) => strcmp((string)$a['ferme_le'], (string)$b['ferme_le']));
                if ($ok) $quand = (string)$ok[0]['ferme_le'];
                break;
        }
        if ($quand !== null) $out[$id] = $quand;
    }
    return $out;
}

/** Slip: finished day where smoked > allowed. */
function is_slip(int $fumees, int $permises): bool
{
    return $fumees > $permises;
}

/* ===================== Input ===================== */

/** Event ID created on the phone (UUID). */
function is_valid_uuid(string $u): bool
{
    return (bool)preg_match('~^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$~', $u);
}

/** Time kept for an event: the phone's, brought back to the server's if it is in the future. */
function event_time(int $tsTelephone, int $tsServeur): int
{
    return min($tsTelephone, $tsServeur);
}

/** Typed price ("16,25", "120 $", "1 024,95") in cents. Null if empty, false if invalid. */
function price_in_cents(mixed $s): int|false|null
{
    $t = trim((string)$s);
    if ($t === '') return null;
    $t = str_replace(['$', ' ', "\u{00A0}", "\u{202F}"], '', $t);
    $t = str_replace(',', '.', $t);
    if (!preg_match('~^(\d{1,6})(?:\.(\d{1,2}))?$~', $t, $m)) return false;
    return (int)$m[1] * 100 + (int)str_pad($m[2] ?? '0', 2, '0');
}

/**
 * R46: files to purge. $mtimes: [name => modification time]. Keeps those younger than $jours days.
 * @return list<string>
 */
function files_to_purge(array $mtimes, int $maintenant, int $jours): array
{
    $limite = $maintenant - $jours * 86400;
    $out = [];
    foreach ($mtimes as $nom => $t) if ((int)$t < $limite) $out[] = (string)$nom;
    sort($out);
    return $out;
}

/**
 * R45: global brake on password sign-in. $echecs: failures in the last 15 minutes, all addresses;
 * $dernier: timestamp of the last failure. Above the threshold, wait 60 seconds after the last failure.
 * Returns the seconds to wait (0: may try).
 */
function global_login_delay(int $echecs, ?int $dernier, int $seuil, int $maintenant): int
{
    if ($echecs <= $seuil || $dernier === null) return 0;
    return max(0, $dernier + 60 - $maintenant);
}

/**
 * R40: bound problem of a value typed in an admin list, null if the value is acceptable.
 * $type: int, prix, texte (other types are bounded by their list of choices). An empty value is accepted
 * (the first required field is checked separately).
 */
function bound_problem(string $type, string $brut, ?int $max): ?string
{
    $v = trim($brut);
    if ($v === '') return null;
    if ($type === 'int') {
        if (!preg_match('~^\d+$~', $v)) return 'un nombre entier, sans signe.';
        if ($max !== null && (strlen(ltrim($v, '0')) > 12 || (int)$v > $max)) return 'de 0 à ' . number_format($max, 0, ',', ' ') . ' au plus.';
        return null;
    }
    if ($type === 'prix') return price_in_cents($v) === false ? 'un montant comme 12,50.' : null;
    if ($type === 'texte' && $max !== null && mb_strlen($v) > $max) return $max . ' caractères au plus.';
    return null;
}

/** "06:30" in minutes since midnight, null if invalid. */
function hm_to_minutes(string $s): ?int
{
    if (!preg_match('~^([01]?\d|2[0-3])[:h]([0-5]\d)$~', trim($s), $m)) return null;
    return (int)$m[1] * 60 + (int)$m[2];
}

/** Minutes since midnight as "6 h 30". */
function minutes_to_hm(int $m): string
{
    $m = (($m % 1440) + 1440) % 1440;
    return intdiv($m, 60) . ' h ' . str_pad((string)($m % 60), 2, '0', STR_PAD_LEFT);
}
