<?php
declare(strict_types=1);
/*
 * Pu d'Puff! number tests, no framework. Also run by bin/test.sh and bin/smoke-test.sh.
 * Usage: php tests/run.php   (exit code 1 on any failure).
 * Part 1: pure functions of src/calc.php.
 * Part 2: full scenarios on a throwaway test database "pudpuff_test" (root only), recreated every time.
 *         The real "pudpuff" database is never touched.
 */
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../src/bootstrap.php';
require __DIR__ . '/../src/donnees.php';

$cas = 0; $echecs = 0; $section = '';
function check(string $nom, bool $ok, mixed $vu = null): void
{
    global $cas, $echecs, $section;
    $cas++;
    if (!$ok) { $echecs++; echo "  ÉCHEC [$section] $nom" . ($vu !== null ? ' (obtenu : ' . json_encode($vu, JSON_UNESCAPED_UNICODE) . ')' : '') . "\n"; }
}
function assert_equal(string $nom, mixed $attendu, mixed $vu): void { check($nom, $attendu === $vu, $vu); }
function section(string $s): void { global $section; $section = $s; }

$H = [['effet' => '', 'tz' => 'America/Toronto', 'coupure' => 240]];
/** UTC instant of a Toronto local time, "2026-12-01 09:00". */
function t(string $local): int { return (new DateTimeImmutable($local, new DateTimeZone('America/Toronto')))->getTimestamp(); }

/* ======================= 1. Reference tables ======================= */
section('1. section 0');
assert_equal('coût par cigarette 120 $ / 200 = 0,60 $', 60, amount(1, 12000, 200));
assert_equal('avant : 20 par jour = 12,00 $', 1200, amount(20, 12000, 200));
assert_equal('avant : une cartouche aux 10,0 jours', 10.0, carton_duration(200, 20.0));
assert_equal('objectif : 14 par jour = 8,40 $', 840, amount(14, 12000, 200));
assert_equal('objectif : une cartouche aux 14,3 jours', 14.3, target_carton_duration(200, 14));
assert_equal('économie par jour 6 × 0,60 = 3,60 $', 360, money_of_day(14, 20, 12000, 200)['sauve']);
$p = projection([360, 360, 360, 360, 360, 360, 360], 7);
assert_equal('économie par année 1 314,00 $', 131400, $p['annee']);
assert_equal('économie par mois 109,50 $', 10950, $p['mois']);
assert_equal('jour à 22 : moins 1,20 $', -120, money_of_day(22, 20, 12000, 200)['sauve']);
assert_equal('paquet 16,25 $ / 25 = 0,65 $', 65, amount(1, 1625, 25));
assert_equal('paquet : jour à 14 = 9,10 $ dépensés', 910, money_of_day(14, 20, 1625, 25)['depense']);
assert_equal('paquet : jour à 14 = 3,90 $ sauvés', 390, money_of_day(14, 20, 1625, 25)['sauve']);
assert_equal('prix tapé 16,25', 1625, price_in_cents('16,25'));
assert_equal('prix tapé 120 $', 12000, price_in_cents('120 $'));
assert_equal('prix tapé invalide', false, price_in_cents('-3'));
assert_equal('affichage moins 1,20 $', "moins 1,20\u{00A0}$", money(-120));
assert_equal('affichage 1 314,00 $', "1\u{202F}314,00\u{00A0}$", money(131400));
// Method H, reference table
assert_equal('H jour 1 : 200 / 14 = 14', 14, allowed_h(200, 14, 20));
assert_equal('H jour 2 : 182 / 13 = 14', 14, allowed_h(182, 13, 20));
assert_equal('H jour 3 : 162 / 12 = 13', 13, allowed_h(162, 12, 20));
assert_equal('H jour 4 : 154 / 11 = 14', 14, allowed_h(154, 11, 20));
assert_equal('H lousse : 185 / 11 = 16', 16, allowed_h(200 - 15, 11, 20));
assert_equal('H plafond à 20', 20, allowed_h(400, 10, 20));

/* ======================= 2. Logical day ======================= */
section('2. jour logique');
assert_equal('3 h 59 compte dans la veille', '2026-12-01', logical_day(t('2026-12-02 03:59'), 'America/Toronto', 240));
assert_equal('4 h 00 compte dans le jour même', '2026-12-02', logical_day(t('2026-12-02 04:00'), 'America/Toronto', 240));
assert_equal('jour de mars à 23 heures (jour logique du 7, qui contient 2 h le 8)', 23.0, day_length_hours('2026-03-07', $H));
assert_equal('jour de novembre à 25 heures (jour logique du 31 oct.)', 25.0, day_length_hours('2026-10-31', $H));
assert_equal('jour ordinaire à 24 heures', 24.0, day_length_hours('2026-11-02', $H));
assert_equal('mars : 3 h 30 (heure avancée) compte dans la veille', '2026-03-07', logical_day(t('2026-03-08 03:30'), 'America/Toronto', 240));
assert_equal('novembre : 1 h 30 (deuxième fois) compte dans la veille', '2026-10-31', logical_day(t('2026-11-01 01:30 EST'), 'America/Toronto', 240));
$H2 = [['effet' => '', 'tz' => 'America/Toronto', 'coupure' => 240], ['effet' => '2026-12-10', 'tz' => 'America/Toronto', 'coupure' => 300]];
assert_equal('coupure changée : avant la date d\'effet, l\'ancienne coupure (4 h 30 le 9 déc.)', '2026-12-09', logical_day_hist(t('2026-12-09 04:30'), $H2));
assert_equal('coupure changée : le jour d\'effet à 4 h 30 compte encore avec l\'ancienne', '2026-12-10', logical_day_hist(t('2026-12-10 04:30'), $H2));
assert_equal('coupure changée : le 11 déc. à 4 h 30 compte dans la veille (5 h)', '2026-12-10', logical_day_hist(t('2026-12-11 04:30'), $H2));
assert_equal('coupure changée : le 11 déc. à 5 h 00 compte dans le jour', '2026-12-11', logical_day_hist(t('2026-12-11 05:00'), $H2));
assert_equal('lever avant la coupure refusé', true, schedule_problem(180, 1320, 240) !== null);
assert_equal('coucher à 1 h accepté', null, schedule_problem(360, 60, 240));
assert_equal('coucher après la coupure suivante refusé', true, schedule_problem(360, 300, 240) !== null);
assert_equal('lever 6 h, coucher 22 h : 960 min', 960, awake_minutes(360, 1320));

/* ======================= 3. Method A ======================= */
section('3. méthode A');
$pa = ['depart' => 14, 'n' => 3, 'palier' => 10];
$att = [14, 14, 14, 13, 13, 13, 12, 12, 12, 11, 11, 11, 10, 10, 10, 10, 10, 10, 10, 10];
$vu = []; for ($k = 0; $k < 20; $k++) $vu[] = allowed_a($pa, $k);
assert_equal('départ 14, N = 3, palier 10, 20 jours', $att, $vu);

/* ======================= 4. Method B ======================= */
section('4. méthode B');
$vu = []; for ($s = 0; $s <= 12; $s++) $vu[] = allowed_b(['depart' => 14, 'x' => 10, 'palier' => 0], 7 * $s);
assert_equal('départ 14, 10 %, 12 semaines', [14, 13, 11, 10, 9, 8, 7, 6, 5, 4, 3, 2, 1], $vu);
assert_equal('jours 0 à 6 de la semaine 1 restent à 14', 14, allowed_b(['depart' => 14, 'x' => 10, 'palier' => 0], 6));
$vu = []; for ($s = 0; $s <= 5; $s++) $vu[] = allowed_b(['depart' => 4, 'x' => 10, 'palier' => 0], 7 * $s);
assert_equal('départ 4 : baisse d\'au moins 1 par semaine', [4, 3, 2, 1, 0, 0], $vu);
assert_equal('palier respecté', 10, allowed_b(['depart' => 14, 'x' => 10, 'palier' => 10], 7 * 12));

/* ======================= 5. Method C ======================= */
section('5. méthode C');
$pc = ['d0' => 14, 'cible' => 10, 't' => 30];
$vu = []; for ($k = 0; $k <= 35; $k++) $vu[] = allowed_c($pc, $k);
assert_equal('C k = 0 : 14', 14, $vu[0]);
assert_equal('C k = 7 : 13', 13, $vu[7]);
assert_equal('C k = 15 : 12', 12, $vu[15]);
assert_equal('C k = 30 : 10', 10, $vu[30]);
assert_equal('C après la date : 10', 10, $vu[35]);
$monte = false; for ($k = 1; $k <= 35; $k++) if ($vu[$k] > $vu[$k - 1]) $monte = true;
assert_equal('C ne remonte jamais', false, $monte);
assert_equal('date d\'aujourd\'hui refusée', null, t_method_c('2026-12-01', '2026-12-01'));
assert_equal('date passée refusée', null, t_method_c('2026-12-01', '2026-11-20'));
assert_equal('date de demain : T = 1', 1, t_method_c('2026-12-01', '2026-12-02'));
assert_equal('30 jours : T = 30', 30, t_method_c('2026-12-01', '2026-12-31'));

/* ======================= 6. Method D ======================= */
section('6. méthode D');
assert_equal('intervalle de départ : 960 / 13 = 73 min', 73, start_interval_d(960, 14));
$pd = ['depart' => 73, 'ajout' => 5, 'max_int' => 240, 'palier' => 10];
assert_equal('k = 0 : 73 min, 14 permises', [73, 14], [interval_d($pd, 0, 960), allowed_d($pd, 0, 960)]);
assert_equal('k = 1 : 78 min, 13', [78, 13], [interval_d($pd, 1, 960), allowed_d($pd, 1, 960)]);
assert_equal('k = 2 : 83 min, 12', [83, 12], [interval_d($pd, 2, 960), allowed_d($pd, 2, 960)]);
assert_equal('k = 3 : 88 min, 11', [88, 11], [interval_d($pd, 3, 960), allowed_d($pd, 3, 960)]);
assert_equal('k = 4 : 93 min, 11', [93, 11], [interval_d($pd, 4, 960), allowed_d($pd, 4, 960)]);
assert_equal('k = 5 : 98 min, 10', [98, 10], [interval_d($pd, 5, 960), allowed_d($pd, 5, 960)]);
assert_equal('palier atteint : l\'intervalle arrête de grandir (106 min)', [106, 10], [interval_d($pd, 20, 960), allowed_d($pd, 20, 960)]);
assert_equal('intervalle maximal 240', 240, interval_d(['depart' => 73, 'ajout' => 5, 'max_int' => 240, 'palier' => 1], 100, 960));
assert_equal('palier 1 avec 240 min : 5 permises', 5, allowed_d(['depart' => 73, 'ajout' => 5, 'max_int' => 240, 'palier' => 1], 100, 960));
$lev = t('2026-12-01 06:00');
assert_equal('première permise au lever', $lev, next_allowed_d(null, 73, $lev));
assert_equal('prochaine = dernière + intervalle', t('2026-12-01 09:13'), next_allowed_d(t('2026-12-01 08:00'), 73, $lev));

/* ======================= 7. Method F ======================= */
section('7. méthode F');
$mo = [['id' => 1, 'quantite' => 2, 'difficulte' => 1, 'ordre' => 2], ['id' => 2, 'quantite' => 1, 'difficulte' => 1, 'ordre' => 1], ['id' => 3, 'quantite' => 3, 'difficulte' => 3, 'ordre' => 3]];
assert_equal('égalité de difficulté : l\'ordre d\'affichage décide', [1 => 2, 2 => 0, 3 => 3], remaining_moments($mo, 1));
assert_equal('moment épuisé : on passe au suivant de même difficulté', [1 => 1, 2 => 0, 3 => 3], remaining_moments($mo, 2));
assert_equal('puis au plus facile suivant', [1 => 0, 2 => 0, 3 => 2], remaining_moments($mo, 4));
assert_equal('départ = somme des quantités (6), N = 2', 5, allowed_f(['n' => 2, 'palier' => 4], 2, 6));
assert_equal('palier atteint', 4, allowed_f(['n' => 2, 'palier' => 4], 20, 6));

/* ======================= 8. Method G ======================= */
section('8. méthode G');
$pg = ['depart' => 14, 'palier' => 10];
$diff = false;
for ($k = 0; $k < 60; $k++) if (allowed_by_method('G', $pg, $k, []) !== allowed_a($pg + ['n' => 7], $k)) $diff = true;
assert_equal('G = A avec N = 7 sur 60 jours', false, $diff);
assert_equal('G : 14 la première semaine, 13 la deuxième', [14, 14, 13], [allowed_by_method('G', $pg, 0, []), allowed_by_method('G', $pg, 6, []), allowed_by_method('G', $pg, 7, [])]);

/* ======================= 9. Planned schedule ======================= */
section('9. horaire planifié');
assert_equal('n = 0 : aucun horaire', [], planned_schedule(0, 360, 1320));
assert_equal('n = 1 : au lever', [360], planned_schedule(1, 360, 1320));
assert_equal('n = 2 : lever et coucher', [360, 1320], planned_schedule(2, 360, 1320));
$h14 = planned_schedule(14, 360, 1320);
assert_equal('n = 14 : 14 heures', 14, count($h14));
assert_equal('n = 14 : 6 h 00, 7 h 14, 8 h 28', [360, 434, 508], array_slice($h14, 0, 3));
assert_equal('n = 14 : la dernière à 22 h', 1320, $h14[13]);
assert_equal('prochaine heure après 2 fumées', 508, next_time($h14, 2));
assert_equal('plus d\'heure libre après 14', null, next_time($h14, 14));

/* ======================= 10. Pause and extension ======================= */
section('10. pause et prolongation');
$actC = ['id' => 5, 'methode' => 'C', 'params' => $pc];
$j0 = day_row($actC, null, false, false, []);
$j1 = day_row($actC, ['permises' => $j0['permises'], 'k' => $j0['k'], 'hist_id' => 5, 'pause' => 0, 'prolongation' => 0], false, false, []);
$j2 = day_row($actC, ['permises' => 14, 'k' => 1, 'hist_id' => 5, 'pause' => 0, 'prolongation' => 0], true, false, []);
$j3 = day_row($actC, ['permises' => $j2['permises'], 'k' => $j2['k'], 'hist_id' => 5, 'pause' => 1, 'prolongation' => 0], false, true, []);
$j4 = day_row($actC, ['permises' => $j3['permises'], 'k' => $j3['k'], 'hist_id' => 5, 'pause' => 0, 'prolongation' => 1], false, false, []);
assert_equal('k : 0, 1, puis gelé pendant pause et prolongation, puis 2', [0, 1, 2, 2, 2], [$j0['k'], $j1['k'], $j2['k'], $j3['k'], $j4['k']]);
assert_equal('le permis reste celui du dernier jour actif pendant la pause', $j1['permises'], $j2['permises']);
assert_equal('k n\'avance pas : après pause et prolongation, k = 2 comme sans elles', allowed_c($pc, 2), $j4['permises']);
assert_equal('date cible de C repoussée de 2 jours', '2027-01-02', target_date_c('2026-12-01', 30, 2));
assert_equal('période H : date cible repoussée par la pause', '2026-12-17', period_target_date('2026-12-01', 14, 2));

/* ======================= 12. Zero allowed and day without entries ======================= */
section('12. zéro');
assert_equal('horaire à 0', [], planned_schedule(0, 360, 1320));
assert_equal('cible de durée avec 0 permis : indéfinie', null, target_carton_duration(200, 0));
assert_equal('durée au rythme 0 : indéfinie', null, carton_duration(200, 0.0));
assert_equal('moyenne sans données', null, window_average([], 7));
assert_equal('montant sur 0 cigarette par achat', 0, amount(5, 12000, 0));
assert_equal('jour sans saisie : sauvé complet', 1200, money_of_day(0, 20, 12000, 200)['sauve']);
assert_equal('décompte à la date cible : pas de division', null, countdown(200, 50, '2026-12-01', 14, 0, '2026-12-15')['par_jour']);
assert_equal('permis 0 : ligne de méthode 0 à 0', 0, day_row(['id' => 1, 'methode' => '0', 'params' => ['max' => 0]], null, false, false, [])['permises']);
assert_equal('fenêtre plus courte que 7', 2.0, window_average([1, 3], 7));

/* ======================= 13. Cost per cigarette (function) ======================= */
section('13. coût');
$prixH = [['effet' => '2000-01-01', 'prix_cents' => 12000]];
assert_equal('sans achat : prix de cartouche', ['prix' => 12000, 'nb' => 200], cost_of_day('2026-12-01', [], $prixH, 200));
$ach = [['id' => 1, 'jour' => '2026-12-02', 'prix_cents' => 12500, 'nb' => 200]];
assert_equal('après une cartouche', ['prix' => 12500, 'nb' => 200], cost_of_day('2026-12-03', $ach, $prixH, 200));
assert_equal('la veille de l\'achat : encore le prix de cartouche', ['prix' => 12000, 'nb' => 200], cost_of_day('2026-12-01', $ach, $prixH, 200));
$ach[] = ['id' => 2, 'jour' => '2026-12-05', 'prix_cents' => 1625, 'nb' => 25];
assert_equal('après un paquet simple', ['prix' => 1625, 'nb' => 25], cost_of_day('2026-12-05', $ach, $prixH, 200));
$ach[] = ['id' => 3, 'jour' => '2026-12-07', 'prix_cents' => 12500, 'nb' => 200];
assert_equal('retour à la cartouche', ['prix' => 12500, 'nb' => 200], cost_of_day('2026-12-08', $ach, $prixH, 200));
assert_equal('historique du prix de cartouche', ['prix' => 13000, 'nb' => 200], cost_of_day('2027-02-01', [], [['effet' => '2000-01-01', 'prix_cents' => 12000], ['effet' => '2027-01-01', 'prix_cents' => 13000]], 200));

/* ======================= 16. H (functions) ======================= */
section('16. H');
assert_equal('reste à 0 avant la date cible : 0', 0, allowed_h(0, 5, 20));
assert_equal('reste négatif : 0', 0, allowed_h(-4, 5, 20));
assert_equal('date cible dépassée : permis du dernier jour', 12, allowed_h(30, 0, 20, 12));
assert_equal('date cible dépassée : jamais plus que le reste', 5, allowed_h(5, -3, 20, 12));
assert_equal('deux cartouches : budget et durée doublés', ['budget' => 400, 'duree' => 28], new_period(200, 2, 14));
$ap = preview('H', [], '2026-12-01', ['h' => ['reste' => 200, 'jr' => 14, 'plafond' => 20]]);
assert_equal('aperçu H : 14 jours', 14, count($ap));
assert_equal('aperçu H : total ≤ 200', true, array_sum(array_column($ap, 'permises')) <= 200);
$h = day_row(['id' => 9, 'methode' => 'H', 'params' => []], ['permises' => 13, 'k' => 3, 'hist_id' => 9, 'pause' => 0, 'prolongation' => 0], false, false, ['h' => ['reste' => 154, 'jr' => 11, 'plafond' => 20]]);
assert_equal('H peut remonter d\'un jour à l\'autre (13 puis 14)', 14, $h['permises']);

section('divers');
assert_equal('arrondi demi vers le haut 12,5', 13, round_half_up(12.5));
assert_equal('arrondi_div 25 / 2', 13, round_div(25, 2));
assert_equal('séries', [2, 3], [streak([['fumees' => 15, 'permises' => 14], ['fumees' => 14, 'permises' => 14], ['fumees' => 3, 'permises' => 14]]), best_streak([['fumees' => 1, 'permises' => 14], ['fumees' => 1, 'permises' => 14], ['fumees' => 1, 'permises' => 14], ['fumees' => 20, 'permises' => 14]])]);
$jb = []; for ($i = 1; $i <= 14; $i++) $jb[] = ['jour' => sprintf('2026-12-%02d', $i), 'fumees' => 14, 'permises' => 14, 'sauve' => 360];
$bd = badges_reached($jb, [['id' => 1, 'type' => 'serie', 'seuil' => 7], ['id' => 2, 'type' => 'cartouche', 'seuil' => 14], ['id' => 3, 'type' => 'sauve', 'seuil' => 10000], ['id' => 4, 'type' => 'zero', 'seuil' => 0]], 200, 14);
assert_equal('badges : 7 jours le 7, cartouche le 14, pas 100 $, pas de zéro', [1 => '2026-12-07', 2 => '2026-12-14'], $bd);
assert_equal('uuid valide', true, is_valid_uuid('0b9a7d0e-4c1f-4f6e-9a1b-2c3d4e5f6a7b'));
assert_equal('heure future ramenée à l\'heure du serveur', 100, event_time(200, 100));

/* ======================= Version 1.1: pure functions ======================= */
section('R01 semaine');
assert_equal('lundi de jeudi 3 déc. 2026', '2026-11-30', monday_of('2026-12-03', 1));
assert_equal('lundi d\'un lundi', '2026-11-30', monday_of('2026-11-30', 1));
assert_equal('lundi d\'un dimanche', '2026-11-30', monday_of('2026-12-06', 1));
assert_equal('semaine commençant le dimanche', '2026-11-29', monday_of('2026-12-03', 0));
$tj = fn(int $f, int $p, int $t) => ['fumees' => $f, 'permises' => $p, 'termine' => $t];
$r = period_summary([$tj(15, 14, 1), $tj(15, 14, 1), $tj(15, 14, 1), $tj(0, 14, 0)], 3, 14, 11.0);
assert_equal('3 jours à 15 pour 14 : limite 98, consommé 45, reste 53, par jour 13, projection 105', [98, 45, 53, 13, 105], [$r['limite'], $r['consomme'], $r['reste'], $r['par_jour'], $r['projection']]);
assert_equal('7 fois l\'objectif du jour (98), jamais écrit en dur', 7 * 14, period_summary([$tj(0, 14, 0)], 6, 14, null)['limite']);
assert_equal('semaine commencée un jeudi (jour 1) : limite 56', 56, period_summary([$tj(3, 14, 0)], 3, 14, null)['limite']);
$r = period_summary([$tj(2, 0, 1), $tj(0, 0, 0)], 5, 0, null);
assert_equal('objectif à 0 : aucune division par zéro (pourcentage 0, par jour 0)', [0, 0, 0], [$r['limite'], $r['pct'], $r['par_jour']]);
$r = period_summary([$tj(30, 14, 1), $tj(30, 14, 1), $tj(30, 14, 1), $tj(20, 14, 0)], 3, 14, null);
assert_equal('dépassement de la limite : reste négatif, par jour 0', [-12, 0], [$r['reste'], $r['par_jour']]);
assert_equal('pourcentage', 46, period_summary([$tj(15, 14, 1), $tj(15, 14, 1), $tj(15, 14, 1), $tj(0, 14, 0)], 3, 14, null)['pct']);
assert_equal('sans jour terminé : projection avec la moyenne habituelle (11 × 7)', 77, period_summary([$tj(0, 14, 0)], 6, 14, 11.0)['projection']);
assert_equal('la projection ne descend pas sous le déjà fumé', 25, period_summary([$tj(25, 14, 0)], 0, 14, 5.0)['projection']);
assert_equal('dernier jour de la semaine : par jour = reste', 14, period_summary(array_merge(array_fill(0, 6, $tj(14, 14, 1)), [$tj(0, 14, 0)]), 0, 14, null)['par_jour']);
$sem = aggregate_by_week([['jour' => '2026-11-26', 'fumees' => 10, 'permises' => 14], ['jour' => '2026-11-30', 'fumees' => 12, 'permises' => 14], ['jour' => '2026-12-06', 'fumees' => 9, 'permises' => 14]], 1);
assert_equal('agrégation par semaine : 2 semaines, sommes justes', [['2026-11-23', 10, 1, true], ['2026-11-30', 21, 2, true]], array_map(fn($x) => [$x['debut'], $x['fumees'], $x['jours'], $x['partielle']], $sem));
assert_equal('moyenne mobile sur 3', [1.0, 1.5, 2.0, 3.0], moving_average([1, 2, 3, 4], 3));
$d = countdown(200, 46, '2026-11-20', 14, 0, '2026-11-24', 11.5);
assert_equal('cartouche : pourcentage utilisé', 23, $d['pct']);
assert_equal('cartouche : fin au rythme moyen (154 / 11,5 = 13,4, donc 14 jours)', '2026-12-08', $d['fin_projetee']);
assert_equal('cartouche : moyenne à 0, pas de date de fin', null, countdown(200, 0, '2026-11-20', 14, 0, '2026-11-24', 0.0)['fin_projetee']);

section('R27 régularité');
$jr = array_merge(array_fill(0, 6, ['fumees' => 12, 'permises' => 14]), [['fumees' => 16, 'permises' => 14]]);
assert_equal('6 bons jours, un dépassement : 6 sur 7', [6, 7], regularity($jr));
assert_equal('et la série en cours vaut 0 (elle n\'est donc pas affichée)', 0, streak($jr));
assert_equal('moins de 7 jours terminés : sur ce qui existe', [2, 2], regularity([['fumees' => 1, 'permises' => 14], ['fumees' => 14, 'permises' => 14]]));
assert_equal('aucun jour : 0 sur 0', [0, 0], regularity([]));

section('R06 tendances');
$an = [];
for ($i = 0; $i < 365; $i++) $an[] = ['jour' => add_days('2026-01-01', $i), 'fumees' => $i % 17, 'permises' => 14];
$s365 = aggregate_by_week($an, 1);
assert_equal('365 jours : au plus 53 barres', true, count($s365) <= 53);
assert_equal('somme des barres par semaine = somme des jours', array_sum(array_column($an, 'fumees')), array_sum(array_column($s365, 'fumees')));
assert_equal('première et dernière semaines partielles', [true, true], [$s365[0]['partielle'], end($s365)['partielle']]);
assert_equal('90 jours : 13 ou 14 barres', true, in_array(count(aggregate_by_week(array_slice($an, 0, 90), 1)), [13, 14], true));
assert_equal('moyenne mobile sur 7 : même longueur que la série', 30, count(moving_average(range(1, 30), 7)));

section('R07 bons coups');
$j21 = [];
foreach ([14, 10, 12] as $sx => $f) for ($d = 0; $d < 7; $d++) $j21[] = ['jour' => add_days('2026-11-02', $sx * 7 + $d), 'fumees' => $f + ($d === 6 ? -2 : 0), 'permises' => 14];
$ms = best_weeks(aggregate_by_week($j21, 1), 3);
assert_equal('21 jours : semaines du plus bas au plus haut', [['2026-11-09', 68], ['2026-11-16', 82], ['2026-11-02', 96]], array_map(fn($s) => [$s['debut'], $s['fumees']], $ms));
assert_equal('semaine partielle exclue des meilleures', 0, count(best_weeks([['debut' => '2026-11-02', 'fumees' => 1, 'jours' => 3]])));
$pj = average_by_weekday($j21);
assert_equal('lundi : (14 + 10 + 12) / 3 = 12', 12.0, (float)$pj[1]['moyenne']);
assert_equal('dimanche, le plus léger : (12 + 8 + 10) / 3 = 10', 10.0, (float)$pj[0]['moyenne']);
$m7 = best_7_day_average($j21);
assert_equal('meilleure moyenne sur 7 jours : 68 / 7, du 9 au 15 nov.', [round(68 / 7, 4), '2026-11-09', '2026-11-15'], [round($m7['moyenne'], 4), $m7['debut'], $m7['fin']]);
assert_equal('moins de 7 jours : rien', null, best_7_day_average(array_slice($j21, 0, 6)));

$trou = array_values(array_filter($j21, fn($j) => $j['jour'] !== '2026-11-12'));
$m7t = best_7_day_average($trou);
check('un jour inconnu : la meilleure moyenne prend 7 jours de suite', $m7t === null || days_between($m7t['debut'], $m7t['fin']) === 6 && ($m7t['debut'] > '2026-11-12' || $m7t['fin'] < '2026-11-12'));
$jbt = array_values(array_filter($jb, fn($j) => $j['jour'] !== '2026-12-05'));
assert_equal('un jour inconnu : la série continue sans le compter, la cartouche de 13 jours de suite n\'est pas acquise', [1 => '2026-12-08'], badges_reached($jbt, [['id' => 1, 'type' => 'serie', 'seuil' => 7], ['id' => 2, 'type' => 'cartouche', 'seuil' => 13]], 200, 14));
assert_equal('jour inconnu : 0 non confirmé seulement', [true, false, false], [is_unknown_day(0, false), is_unknown_day(0, true), is_unknown_day(3, false)]);

section('notifications réessayées');
assert_equal('réessai : seulement si aucun appareil joint et une panne passagère', [true, false, false], [should_retry_push(0, 1), should_retry_push(1, 1), should_retry_push(0, 0)]);
assert_equal('panne passagère : sans réponse, 429 et 5xx', [true, true, true, false, false], array_map('is_temporary_push_failure', [0, 429, 503, 403, 410]));

section('R15 argent');
$j7 = array_fill(0, 7, ['depense' => money_of_day(14, 20, 12000, 200)['depense'], 'sauve' => money_of_day(14, 20, 12000, 200)['sauve']]);
assert_equal('7 jours à 14, cartouche à 120,00 $ : 58,80 $ dépensés, 25,20 $ d\'économie', ['depense' => 5880, 'economie' => 2520], money_sum($j7));
assert_equal('aucune journée : 0 et 0', ['depense' => 0, 'economie' => 0], money_sum([]));
assert_equal('projection annuelle : rien avant 14 jours', null, yearly_projection([840, 840], 7, 2));
assert_equal('projection annuelle à 14 jours : 8,40 $ × 365 = 3 066,00 $', 306600, yearly_projection(array_fill(0, 14, 840), 7, 14));
assert_equal('aucune division par zéro sans achat ni prix', 0, amount(14, 0, 1));

section('R26 nouvelles étapes');
$jb2 = [['jour' => '2026-12-01', 'fumees' => 12, 'permises' => 14, 'sauve' => 0], ['jour' => '2026-12-02', 'fumees' => 15, 'permises' => 14, 'sauve' => 0], ['jour' => '2026-12-03', 'fumees' => 12, 'permises' => 13, 'sauve' => 0], ['jour' => '2026-12-04', 'fumees' => 12, 'permises' => 12, 'sauve' => 0]];
$defs2 = [['id' => 1, 'type' => 'serie', 'seuil' => 1], ['id' => 2, 'type' => 'baisse', 'seuil' => 10], ['id' => 3, 'type' => 'periode', 'seuil' => 0], ['id' => 4, 'type' => 'serie', 'seuil' => 30]];
$per2 = [['jour1' => '2026-11-01', 'duree' => 14, 'ferme_le' => '2026-11-12'], ['jour1' => '2026-11-12', 'duree' => 14, 'ferme_le' => '2026-11-27'], ['jour1' => '2026-11-27', 'duree' => 14, 'ferme_le' => null]];
assert_equal('première journée dans l\'objectif dès le jour 1; baisse de 10 % (14 vers 12 : 1200 ≤ 1260); cartouche fermée après 15 jours', [1 => '2026-12-01', 2 => '2026-12-04', 3 => '2026-11-27'], badges_reached($jb2, $defs2, 200, 14, $per2));
assert_equal('13 n\'est pas une baisse de 10 % (1300 > 1260)', [], badges_reached(array_slice($jb2, 0, 3), [['id' => 2, 'type' => 'baisse', 'seuil' => 10]], 200, 14));
assert_equal('cartouche plus courte que la cible : pas d\'étape', [], badges_reached([], [['id' => 3, 'type' => 'periode', 'seuil' => 0]], 200, 14, [$per2[0]]));
assert_equal('objectif de départ à 0 : pas de division, pas d\'étape de baisse', [], badges_reached($jb2, [['id' => 2, 'type' => 'baisse', 'seuil' => 10]], 200, 0));

section('R24 messages');
$base = ['fumees' => 9, 'permises' => 14, 'moy_heure' => 11.0, 'hier' => null, 'semaine' => null, 'regularite' => [0, 0], 'envies' => 0, 'minute' => 720];
assert_equal('9 à midi contre une moyenne de 11 : règle 4', ['habitude', 'À cette heure-ci, t\'en as 2 de moins que d\'habitude.'], [candidate_messages($base)[0]['cle'], candidate_messages($base)[0]['texte']]);
$trop = candidate_messages(['fumees' => 16, 'permises' => 14, 'moy_heure' => 20.0] + $base);
assert_equal('16 sur 14 : règle 1 en premier, chiffres seulement', ['depassement', 'Aujourd\'hui : 16 sur 14.', 'depassement'], [$trop[0]['cle'], $trop[0]['texte'], $trop[0]['phrase']]);
assert_equal('16 sur 14 : jamais la règle 4', false, in_array('habitude', array_column($trop, 'cle'), true));
assert_equal('pile sur l\'objectif : règle 2', 'pile', candidate_messages(['fumees' => 14] + $base)[0]['cle']);
assert_equal('envies battues : règle 3, au singulier', '1 envie battue aujourd\'hui.', candidate_messages(['envies' => 1, 'moy_heure' => null] + $base)[0]['texte']);
assert_equal('envies battues : au pluriel', '2 envies battues aujourd\'hui.', candidate_messages(['envies' => 2, 'moy_heure' => null] + $base)[0]['texte']);
assert_equal('écart de moins de 1 avec l\'habitude : pas de règle 4', false, in_array('habitude', array_column(candidate_messages(['moy_heure' => 9.6] + $base), 'cle'), true));
assert_equal('plus que d\'habitude : jamais dit', false, in_array('habitude', array_column(candidate_messages(['moy_heure' => 5.0] + $base), 'cle'), true));
assert_equal('hier dans l\'objectif : règle 5', 'Hier : 12 sur 14, dans l\'objectif.', candidate_messages(['hier' => ['fumees' => 12, 'permises' => 14], 'moy_heure' => null] + $base)[0]['texte']);
assert_equal('hier au-dessus : rien sur hier', false, in_array('hier', array_column(candidate_messages(['hier' => ['fumees' => 16, 'permises' => 14]] + $base), 'cle'), true));
$sem = ['consomme' => 41, 'limite' => 98, 'avance' => 4, 'jours_termines' => 3];
assert_equal('avance sur la semaine : règle 6', 'Semaine : 41 sur 98, t\'as de l\'avance.', candidate_messages(['semaine' => $sem, 'moy_heure' => null] + $base)[0]['texte']);
assert_equal('pas d\'avance : rien sur la semaine', false, in_array('semaine', array_column(candidate_messages(['semaine' => ['avance' => -2] + $sem] + $base), 'cle'), true));
assert_equal('régularité : règle 7', '6 jours sur 7 dans l\'objectif.', candidate_messages(['regularite' => [6, 7], 'moy_heure' => null] + $base)[0]['texte']);
assert_equal('régularité défavorable (2 sur 7) : rien', false, in_array('regularite', array_column(candidate_messages(['regularite' => [2, 7]] + $base), 'cle'), true));
assert_equal('toujours une phrase de la table en dernier recours (matin)', 'phrase:matin', array_slice(candidate_messages(['fumees' => 0, 'minute' => 400, 'moy_heure' => null] + $base), -1)[0]['cle']);
$cands = candidate_messages(['hier' => ['fumees' => 12, 'permises' => 14]] + $base);
$j1 = pick_message($cands, null)['cle'];
$j2 = pick_message($cands, $j1)['cle'];
assert_equal('même état deux jours de suite : deux messages différents', true, $j1 !== $j2);
$reproches = '~trop|encore|dommage|attention|devrais|faut|échec|raté|mauvais|pire|déçu|malheureusement~iu';
assert_equal('aucun gabarit ne contient de reproche', [], array_keys(array_filter(MESSAGE_TEMPLATES, fn($t) => preg_match($reproches, $t))));
assert_equal('resume_periode : avance sur les jours terminés', [4, 3], [period_summary([$tj(12, 14, 1), $tj(13, 14, 1), $tj(13, 14, 1), $tj(3, 14, 0)], 3, 14, null)['avance'], period_summary([$tj(12, 14, 1), $tj(13, 14, 1), $tj(13, 14, 1), $tj(3, 14, 0)], 3, 14, null)['jours_termines']]);

/* ======================= Part 2: scenarios on the test database ======================= */
$racine = function_exists('posix_geteuid') && posix_geteuid() === 0;
if (!$racine) {
    echo "  (essais sur base sautés : il faut lancer en root pour créer la base jetable pudpuff_test)\n";
} else {
    $sqlDir = __DIR__ . '/../db';
    $root = new PDO('mysql:unix_socket=/run/mysqld/mysqld.sock;charset=utf8mb4', 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    $refaire = function () use ($root, $sqlDir): void {
        $root->exec('DROP DATABASE IF EXISTS pudpuff_test');
        $root->exec('CREATE DATABASE pudpuff_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        foreach (['schema.sql', 'depart.sql'] as $f) {
            $out = []; $rc = 0;
            exec('mariadb pudpuff_test < ' . escapeshellarg($sqlDir . '/' . $f) . ' 2>&1', $out, $rc);
            if ($rc !== 0) throw new RuntimeException("$f : " . implode(' ', $out));
        }
        $p = new PDO('mysql:unix_socket=/run/mysqld/mysqld.sock;dbname=pudpuff_test;charset=utf8mb4', 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]);
        $p->exec("SET time_zone = '+00:00'");
        $GLOBALS['PUDPUFF_PDO'] = $p;
        forget_settings();
        forget_timezones();
    };
    $a = fn(string $local) => $GLOBALS['PUDPUFF_NOW'] = t($local);
    $fumer = function (string $local, int $n) use ($a): void {
        $a($local);
        for ($i = 0; $i < $n; $i++) record_cigarette(uuid_v4(), t($local) + $i);
    };
    $perm = fn(string $j) => (int)(plan_row($j)['permises'] ?? -1);

    try {
        /* ---------- Scenario H: table, catch-up, duplicate, purchase during the day ---------- */
        $refaire();
        section('16. H sur base');
        $a('2026-12-01 09:00');
        start_tracking('2026-12-01');
        activate_method('H', [], false, '2026-12-01');
        record_purchase(3, 1, 12000, '2026-12-01');
        ensure_plan();
        assert_equal('jour 1 : 14', 14, $perm('2026-12-01'));
        $fumer('2026-12-01 10:00', 18);
        $a('2026-12-02 09:00'); ensure_plan();
        assert_equal('jour 2 : reste 182, 14', 14, $perm('2026-12-02'));
        $fumer('2026-12-02 10:00', 20);
        $a('2026-12-03 09:00'); ensure_plan();
        assert_equal('jour 3 : reste 162, 13', 13, $perm('2026-12-03'));
        $fumer('2026-12-03 10:00', 8);
        $a('2026-12-04 09:00'); ensure_plan();
        assert_equal('jour 4 : reste 154, 14', 14, $perm('2026-12-04'));
        assert_equal('aucun écart à décider sous H (décision « continuer » déjà posée, R28)', 0, (int)q('SELECT COUNT(*) FROM ecarts WHERE decision IS NULL')->fetchColumn());
        assert_equal('sous H, l\'écart est noté pour la réflexion (jours 1 et 2)', 2, (int)q("SELECT COUNT(*) FROM ecarts WHERE decision = 'continuer'")->fetchColumn());
        assert_equal('sous H, aucune prolongation', 0, (int)q('SELECT COUNT(*) FROM plan_jours WHERE prolongation = 1')->fetchColumn());

        section('14. rattrapage');
        $a('2026-12-07 09:00'); ensure_plan();
        assert_equal('3 jours sans accès : lignes créées dans l\'ordre', ['2026-12-05', '2026-12-06', '2026-12-07'], array_column(q("SELECT jour FROM plan_jours WHERE jour > '2026-12-04' ORDER BY jour")->fetchAll(), 'jour'));
        assert_equal('journées passées figées', 6, (int)q('SELECT COUNT(*) FROM plan_jours WHERE termine = 1')->fetchColumn());
        assert_equal('jour 5 sans saisie : 154 / 10 = 15', 15, $perm('2026-12-05'));

        section('15. doublon');
        $u = uuid_v4();
        $r1 = record_cigarette($u, t('2026-12-07 10:00'));
        $r2 = record_cigarette($u, t('2026-12-07 10:00'));
        assert_equal('même événement envoyé deux fois : une seule ligne', 1, (int)q('SELECT COUNT(*) FROM cigarettes WHERE uuid = ?', [$u])->fetchColumn());
        assert_equal('le renvoi est reconnu', [true, false], [$r1['nouveau'], $r2['nouveau']]);
        $u2 = uuid_v4();
        record_craving($u2, t('2026-12-07 10:05'), 'bouton', 'resistee');
        record_craving($u2, t('2026-12-07 10:05'), 'bouton', 'resistee');
        assert_equal('envie envoyée deux fois : une seule ligne', 1, (int)q('SELECT COUNT(*) FROM envies WHERE uuid = ?', [$u2])->fetchColumn());

        section('16. H sur base');
        $a('2026-12-07 11:00');
        $avant = $perm('2026-12-07');
        record_purchase(1, 1, 1625, '2026-12-07');
        assert_equal('paquet simple : budget de la période inchangé', 200, (int)period_for('2026-12-07')['budget']);
        assert_equal('paquet simple : permis du jour inchangé', $avant, $perm('2026-12-07'));
        assert_equal('paquet simple : coût du jour suit le dernier achat', ['prix' => 1625, 'nb' => 25], day_cost('2026-12-07'));
        record_purchase(3, 1, 12000, '2026-12-07');
        assert_equal('nouvelle cartouche d\'avance : ancienne période fermée', 1, (int)q('SELECT COUNT(*) FROM periodes_cartouche WHERE ferme_le IS NOT NULL')->fetchColumn());
        assert_equal('nouvelle cartouche : rien de reporté (budget 200)', 200, (int)period_for('2026-12-07')['budget']);
        assert_equal('achat noté en cours de journée : permis recalculé (200 / 14)', 14, $perm('2026-12-07'));
        $dc = current_countdown();
        assert_equal('décompte : la cigarette de ce matin compte dans la nouvelle période (jour 1 au complet)', 199, $dc['reste']);
        start_pause(2);
        $a('2026-12-09 09:00'); ensure_plan();
        assert_equal('pause : jours 8 et 9 en pause', [1, 1], [(int)plan_row('2026-12-08')['pause'], (int)plan_row('2026-12-09')['pause']]);
        assert_equal('pause : permis gelé au dernier jour actif', 14, $perm('2026-12-09'));
        assert_equal('pause : date cible repoussée de 2 jours', '2026-12-23', current_countdown()['cible']);
        $a('2026-12-10 09:00'); ensure_plan();
        assert_equal('après la pause : 199 / 13 = 15', 15, $perm('2026-12-10'));
        $fumer('2026-12-10 10:00', 199);
        $a('2026-12-11 09:00'); ensure_plan();
        assert_equal('reste à 0 avant la date cible : 0', 0, $perm('2026-12-11'));
        $a('2026-12-24 09:00'); ensure_plan();
        assert_equal('date cible dépassée : permis du dernier jour, jamais plus que le reste (0)', 0, $perm('2026-12-24'));

        /* ---------- Scenario method 0: countdown, method change, costs, backdated purchase, slip ---------- */
        $refaire();
        section('17. décompte sous 0');
        $a('2026-11-01 09:00');
        start_tracking('2026-11-01');
        ensure_plan();
        assert_equal('méthode 0 au départ, 14 par jour (200 / 14)', ['0', 14], [plan_row('2026-11-01')['methode'], $perm('2026-11-01')]);
        assert_equal('sans achat : prix de cartouche de l\'Administration', ['prix' => 12000, 'nb' => 200], day_cost('2026-11-01'));
        assert_equal('aucune période : pas de décompte', null, current_countdown());
        record_purchase(3, 1, 12000, '2026-11-01');
        $fumer('2026-11-01 10:00', 3);
        $dc = current_countdown();
        assert_equal('décompte affiché : 197, cible le 15 nov., 14 par jour', [197, '2026-11-15', 14], [$dc['reste'], $dc['cible'], $dc['par_jour']]);
        assert_equal('le décompte ne change pas le permis sous 0', 14, $perm('2026-11-01'));

        section('11. changement de méthode');
        activate_method('A', ['depart' => 14, 'n' => 3, 'palier' => 10], false);
        assert_equal('effet le lendemain : aujourd\'hui reste en méthode 0', ['0', 14], [plan_row('2026-11-01')['methode'], $perm('2026-11-01')]);
        $fumer('2026-11-02 10:00', 15);
        ensure_plan();
        assert_equal('le lendemain : méthode A, k = 0', ['A', 0, 14], [plan_row('2026-11-02')['methode'], (int)plan_row('2026-11-02')['k'], $perm('2026-11-02')]);
        assert_equal('le passé ne change pas', ['0', 14], [plan_row('2026-11-01')['methode'], $perm('2026-11-01')]);

        section('13. coût sur base');
        $a('2026-11-03 09:00');
        record_purchase(1, 1, 1625, '2026-11-03');
        $a('2026-11-04 09:00');
        record_purchase(3, 1, 12500, '2026-11-04');
        $a('2026-11-05 09:00'); ensure_plan();
        assert_equal('jour du paquet figé à 16,25 $ / 25', [1625, 25], [(int)plan_row('2026-11-03')['prix_cents'], (int)plan_row('2026-11-03')['nb_cigs']]);
        assert_equal('retour à la cartouche figé', [12500, 200], [(int)plan_row('2026-11-04')['prix_cents'], (int)plan_row('2026-11-04')['nb_cigs']]);
        $eff = past_purchase_effect('2026-11-02', 1700, 25);
        assert_equal('achat à date passée : seule la journée du 2 nov. est touchée', ['2026-11-02'], array_column($eff, 'jour'));
        assert_equal('achat à date passée : sauvé avant (5 × 0,60) et après (5 × 0,68)', [300, 340], [$eff[0]['avant'], $eff[0]['apres']]);
        record_purchase(1, 1, 1700, '2026-11-02');
        assert_equal('après confirmation : journée recalculée', [1700, 25], [(int)plan_row('2026-11-02')['prix_cents'], (int)plan_row('2026-11-02')['nb_cigs']]);
        assert_equal('les autres journées ne changent pas', [12000, 200], [(int)plan_row('2026-11-01')['prix_cents'], (int)plan_row('2026-11-01')['nb_cigs']]);

        section('4.10 écart');
        assert_equal('15 fumées pour 14 : écart noté', 1, (int)q("SELECT COUNT(*) FROM ecarts WHERE jour = '2026-11-02'")->fetchColumn());
        decide_slip('2026-11-02', 'rester');
        // decision taken on the 3rd: extension on the 4th, 5th and 6th (already created up to the 5th: the past is not recomputed)
        $a('2026-11-07 09:00'); ensure_plan();
        assert_equal('prolongation : le 6 est un jour de prolongation', 1, (int)plan_row('2026-11-06')['prolongation']);
        assert_equal('prolongation : k gelé', (int)plan_row('2026-11-05')['k'] + 1, (int)plan_row('2026-11-06')['k']);

        section('12. jour sans saisie');
        $zeros = fn() => (int)q("SELECT COUNT(*) FROM badges_obtenus b JOIN badges d ON d.id = b.badge_id WHERE d.type = 'zero'")->fetchColumn();
        $avantEco = money_summary()['depuis']['economie'];
        check('jour sans saisie (4 nov.) : inconnu, absent des journées comptées', !in_array('2026-11-04', array_column(finished_days(), 'jour'), true) && in_array('2026-11-04', unknown_days(), true));
        assert_equal('jour inconnu : pas d\'étape « premier jour sans cigarette »', 0, $zeros());
        $effI = array_column(past_price_effect('2026-11-05', 13000), null, 'jour');
        check('prix antidaté : une journée inconnue est listée, sans économie', !isset($effI['2026-11-05']) || $effI['2026-11-05']['avant'] === null);
        assert_equal('saisies en lot : valeurs invalides et jours déjà comptés ignorés', 0, fill_unknown_days(['2026-11-04' => 61, '2026-11-02' => 3, '2027-01-01' => 0, 'x' => 1]));
        assert_equal('le 4 nov. confirmé à zéro', 1, fill_unknown_days(['2026-11-04' => 0]));
        $jt = array_column(finished_days(), null, 'jour');
        assert_equal('jour confirmé (4 nov.) : 0 fumée, économie complète', [0, 1250], [$jt['2026-11-04']['fumees'], $jt['2026-11-04']['sauve']]);
        assert_equal('l\'économie totale monte de cette journée', $avantEco + 1250, money_summary()['depuis']['economie']);
        assert_equal('badge premier jour sans cigarette', 1, (int)q("SELECT COUNT(*) FROM badges_obtenus b JOIN badges d ON d.id = b.badge_id WHERE d.type = 'zero'")->fetchColumn());

        section('11. méthode C sur base');
        $a('2026-11-07 10:00');
        $t = t_method_c(today(), '2026-11-12');
        activate_method('C', ['d0' => $perm('2026-11-07'), 'cible' => 10, 't' => $t], false);
        $a('2026-11-08 09:00'); ensure_plan();
        assert_equal('C activée le lendemain, sans remontée', true, $perm('2026-11-08') <= $perm('2026-11-07'));
        /* ======================= Version 1.1: database scenarios ======================= */
        $refaire();
        section('R10 transactions');
        $a('2026-11-10 09:00');
        start_tracking('2026-11-10');
        ensure_plan();
        // Real failure in the middle of record_purchase(): the carton duration overflows the column (SMALLINT), the purchase is already inserted
        q("UPDATE reglages SET valeur = '70000' WHERE cle = 'h_duree'");
        forget_settings();
        $panne = false;
        try { record_purchase(3, 1, 12000, '2026-11-10'); } catch (Throwable $ex) { $panne = str_contains($ex->getMessage(), "duree"); }
        assert_equal('noter_achat en panne : exception relancée', true, $panne);
        assert_equal('noter_achat en panne : aucune ligne restée dans achats', 0, (int)q('SELECT COUNT(*) FROM achats')->fetchColumn());
        assert_equal('noter_achat en panne : aucune période ouverte', 0, (int)q('SELECT COUNT(*) FROM periodes_cartouche')->fetchColumn());
        assert_equal('noter_achat en panne : plus de transaction ouverte', false, db()->inTransaction());
        q("UPDATE reglages SET valeur = '14' WHERE cle = 'h_duree'");
        forget_settings();
        assert_equal('noter_achat ensuite : achat et période', [1, 1], [(int)record_purchase(3, 1, 12000, '2026-11-10') > 0 ? 1 : 0, (int)q('SELECT COUNT(*) FROM periodes_cartouche')->fetchColumn()]);
        $r = transaction(fn() => transaction(fn() => 7));
        assert_equal('transaction imbriquée : la valeur revient', 7, $r);
        try { transaction(function (): void { q("INSERT INTO ajustements_stock (jour, delta) VALUES ('2026-11-10', 5)"); throw new RuntimeException('x'); }); } catch (RuntimeException $ex) {}
        assert_equal('transaction annulée : rien d\'écrit', 0, (int)q('SELECT COUNT(*) FROM ajustements_stock')->fetchColumn());

        section('R08 événements tardifs');
        $refaire();
        $a('2026-11-10 09:00');
        start_tracking('2026-11-10');
        $fumer('2026-11-10 10:00', 14);
        $a('2026-11-11 09:00'); ensure_plan();
        assert_equal('journée terminée à 14 sur 14 : aucun écart', 0, (int)q('SELECT COUNT(*) FROM ecarts')->fetchColumn());
        $tard = uuid_v4();
        record_cigarette($tard, t('2026-11-10 22:00'));
        assert_equal('cigarette tardive par la file : écart noté pour ce jour', 1, (int)q("SELECT COUNT(*) FROM ecarts WHERE jour = '2026-11-10'")->fetchColumn());
        cancel_cigarette($tard);
        assert_equal('annulation tardive : l\'écart sans décision est retiré', 0, (int)q("SELECT COUNT(*) FROM ecarts WHERE jour = '2026-11-10'")->fetchColumn());
        record_cigarette(uuid_v4(), t('2026-11-10 22:30'));
        decide_slip('2026-11-10', 'continuer');
        cancel_cigarette(q("SELECT uuid FROM cigarettes WHERE jour = '2026-11-10' AND supprimee = 0 ORDER BY ts DESC LIMIT 1")->fetchColumn());
        assert_equal('annulation tardive : un écart déjà décidé reste', 1, (int)q("SELECT COUNT(*) FROM ecarts WHERE jour = '2026-11-10'")->fetchColumn());

        section('R09 cartouche antidatée');
        $refaire();
        $a('2026-11-25 09:00');
        start_tracking('2026-11-01');
        ensure_plan();
        record_purchase(3, 1, 12000, '2026-11-20');
        record_purchase(3, 1, 12000, '2026-11-05');
        $p20 = q("SELECT ferme_le FROM periodes_cartouche WHERE jour1 = '2026-11-20'")->fetch();
        $p05 = q("SELECT ferme_le FROM periodes_cartouche WHERE jour1 = '2026-11-05'")->fetch();
        assert_equal('période du 20 nov. reste ouverte', null, $p20['ferme_le']);
        assert_equal('période du 5 nov. fermée au 20 nov.', '2026-11-20', $p05['ferme_le']);
        assert_equal('durée de 15 jours', 15, days_between('2026-11-05', (string)$p05['ferme_le']));
        assert_equal('période en cours : celle du 20 nov.', '2026-11-20', (string)period_for('2026-11-25')['jour1']);
        record_purchase(3, 1, 12000, '2026-11-25');
        assert_equal('nouvelle cartouche le même jour que la plus récente : ferme celle du 20', '2026-11-25', (string)q("SELECT ferme_le FROM periodes_cartouche WHERE jour1 = '2026-11-20'")->fetchColumn());
        assert_equal('aucune durée négative', 0, (int)q('SELECT COUNT(*) FROM periodes_cartouche WHERE ferme_le < jour1')->fetchColumn());

        section('R03 rétablir');
        $refaire();
        $a('2026-12-01 09:00');
        start_tracking('2026-12-01');
        activate_method('H', [], false, '2026-12-01');
        record_purchase(3, 1, 12000, '2026-12-01');
        $fumer('2026-12-01 10:00', 3);
        $a('2026-12-02 09:00'); ensure_plan();
        $u = uuid_v4();
        record_cigarette($u, t('2026-12-02 09:30'));
        $avant = [smoked_on_day('2026-12-02'), current_countdown()['reste'], $perm('2026-12-02')];
        cancel_cigarette($u);
        assert_equal('annuler : une de moins', $avant[0] - 1, smoked_on_day('2026-12-02'));
        assert_equal('rétablir : retourne vrai', true, restore_cigarette($u));
        assert_equal('rétablir : compteur, reste de la cartouche et permis H reviennent au départ', $avant, [smoked_on_day('2026-12-02'), current_countdown()['reste'], $perm('2026-12-02')]);
        assert_equal('rétablir deux fois : la deuxième ne change rien', [false, $avant[0]], [restore_cigarette($u), smoked_on_day('2026-12-02')]);
        assert_equal('rétablir une cigarette inconnue : rien', false, restore_cigarette(uuid_v4()));
        // Past day: cancelling then restoring reviews the slip
        $fumer('2026-12-02 11:00', 20);
        $a('2026-12-03 09:00'); ensure_plan();
        $der = (string)q("SELECT uuid FROM cigarettes WHERE jour = '2026-12-02' AND supprimee = 0 ORDER BY ts DESC LIMIT 1")->fetchColumn();
        $nb = smoked_on_day('2026-12-02');
        cancel_cigarette($der);
        restore_cigarette($der);
        assert_equal('journée passée : annuler puis rétablir redonne le même total', $nb, smoked_on_day('2026-12-02'));

        section('R01 semaine sur base');
        $refaire();
        $a('2026-12-03 09:00');
        start_tracking('2026-11-30');
        $fumer('2026-11-30 10:00', 15);
        $fumer('2026-12-01 10:00', 15);
        $fumer('2026-12-02 10:00', 15);
        $a('2026-12-03 09:00'); ensure_plan();
        $sc = current_week();
        assert_equal('semaine du lundi 30 nov. : 98, 45, 53, 13, 105', [98, 45, 53, 13, 105, '2026-11-30'], [$sc['limite'], $sc['consomme'], $sc['reste'], $sc['par_jour'], $sc['projection'], $sc['debut']]);
        cancel_cigarette((string)q("SELECT uuid FROM cigarettes WHERE jour = '2026-12-01' LIMIT 1")->fetchColumn());
        assert_equal('une cigarette retirée d\'un jour passé change le consommé', 44, current_week()['consomme']);
        $refaire();
        $a('2026-12-03 09:00');
        start_tracking('2026-12-03');
        ensure_plan();
        assert_equal('jour 1 un jeudi : limite 56', 56, current_week()['limite']);
        q("UPDATE reglages SET valeur = '0' WHERE cle = 'semaine_debut'"); forget_settings();
        assert_equal('semaine qui commence le dimanche : fin le samedi 5 déc.', '2026-12-05', current_week()['fin']);
        q("UPDATE reglages SET valeur = '1' WHERE cle = 'semaine_debut'"); forget_settings();
        $refaire();
        $a('2026-12-24 09:00');
        start_tracking('2026-11-02');
        for ($i = 0; $i < 22; $i++) $fumer(add_days('2026-11-02', $i) . ' 10:00', 10 + $i % 3);
        $a('2026-12-24 09:00'); ensure_plan();
        assert_equal('semaines sans aucune saisie : absentes', '2026-11-23', past_weeks(12)[0]['debut']);
        q('UPDATE plan_jours SET zero_confirme = 1 WHERE termine = 1');
        $sp = past_weeks(12);
        assert_equal('semaines passées : la plus récente d\'abord, sans la semaine en cours', '2026-12-14', $sp[0]['debut']);
        assert_equal('semaines passées : la semaine du 2 nov. a 7 jours et sa somme', [7, 76], [end($sp)['jours'], end($sp)['fumees']]);

        section('jours inconnus');
        $refaire();
        $a('2026-12-31 09:00');
        start_tracking('2026-12-01');
        ensure_plan();
        assert_equal('30 jours sans saisie : aucune étape, aucune économie, aucune série', [0, 0, 0, 30], [(int)q('SELECT COUNT(*) FROM badges_obtenus')->fetchColumn(), money_summary()['depuis']['economie'], best_streak(finished_days()), count(unknown_days())]);
        assert_equal('pas de projection annuelle sur des jours inconnus', null, money_summary()['annee']['depense']);
        assert_equal('semaine en cours : la limite ne compte pas les 3 jours inconnus (4 jours × 14)', [56, 0], [current_week()['limite'], current_week()['consomme']]);
        assert_equal('trois journées complétées d\'un coup', 3, fill_unknown_days(['2026-12-28' => 10, '2026-12-29' => 0, '2026-12-30' => 5]));
        assert_equal('elles comptent ensuite', [3, 15, 27], [count(finished_days()), array_sum(array_column(finished_days(), 'fumees')), count(unknown_days())]);
        assert_equal('semaine en cours : 98 et 15', [98, 15], [current_week()['limite'], current_week()['consomme']]);
        assert_equal('une cigarette retirée laisse une journée inconnue, pas un zéro', 28, (function (): int {
            foreach (q("SELECT id FROM cigarettes WHERE jour = '2026-12-30'")->fetchAll() as $x) correction_remove((int)$x['id']);
            return count(unknown_days());
        })());

        section('R13 corriger');
        $refaire();
        $a('2026-12-03 09:00');
        start_tracking('2026-12-01');
        ensure_plan();
        $fumer('2026-12-03 08:00', 1);
        $cid = (int)q('SELECT id FROM cigarettes LIMIT 1')->fetchColumn();
        assert_equal('heure dans le futur refusée', false, correction_time($cid, 15 * 60));
        assert_equal('heure dans le futur : aucune écriture', t('2026-12-03 08:00'), ts_utc((string)q('SELECT ts FROM cigarettes WHERE id = ?', [$cid])->fetchColumn()));
        assert_equal('heure passée acceptée', true, correction_time($cid, 7 * 60));
        $dcafe = (int)q("SELECT id FROM declencheurs WHERE nom = 'Café'")->fetchColumn();
        assert_equal('déclencheur changé', [true, $dcafe], [correction_trigger($cid, $dcafe), (int)q('SELECT declencheur_id FROM cigarettes WHERE id = ?', [$cid])->fetchColumn()]);
        assert_equal('déclencheur inconnu refusé', false, correction_trigger($cid, 99999));
        assert_equal('remis à « Pas précisé »', [true, null], [correction_trigger($cid, null), q('SELECT declencheur_id FROM cigarettes WHERE id = ?', [$cid])->fetchColumn()]);

        section('R15 argent sur base');
        $refaire();
        $a('2026-12-06 09:00');
        start_tracking('2026-11-30');
        for ($i = 0; $i < 7; $i++) $fumer(add_days('2026-11-30', $i) . ' 10:00', 14);
        $a('2026-12-06 11:00'); ensure_plan();
        $ra = money_summary();
        assert_equal('dimanche, 6 jours terminés à 14 et aujourd\'hui à 14 : semaine 58,80 $ dépensés (aujourd\'hui compris)', 5880, $ra['semaine']['depense']);
        assert_equal('économie de la semaine : jours terminés seulement (6 × 3,60 $)', 2160, $ra['semaine']['economie']);
        assert_equal('aujourd\'hui : économie possible 3,60 $', 360, $ra['aujourdhui']['possible']);
        $a('2026-12-07 09:00'); ensure_plan();
        $ra = money_summary();
        assert_equal('7 jours terminés à 14 : depuis le jour 1, 58,80 $ et 25,20 $', [5880, 2520], [$ra['depuis']['depense'], $ra['depuis']['economie']]);
        assert_equal('somme des journées = total', array_sum(array_column(finished_days(), 'depense')) + $ra['aujourdhui']['depense'], $ra['depuis']['depense']);
        assert_equal('payé en achats sans achat : 0', 0, $ra['paye']);
        assert_equal('pas de projection annuelle avant 14 jours', null, $ra['annee']['depense']);
        record_purchase(3, 1, 12000, '2026-12-07');
        assert_equal('payé en achats : 120,00 $', 12000, money_summary()['paye']);

        section('R19 fiches');
        $refaire();
        $fi = q('SELECT titre, texte, source_nom, source_url, actif FROM fiches_info ORDER BY ordre')->fetchAll();
        assert_equal('5 fiches de départ', 5, count($fi));
        assert_equal('toutes inactives (Marc les relit et les active)', [0], array_values(array_unique(array_map('intval', array_column($fi, 'actif')))));
        foreach ($fi as $x) {
            check('« ' . $x['titre'] . ' » : source en https', str_starts_with((string)$x['source_url'], 'https://') && $x['source_nom'] !== '');
            check('« ' . $x['titre'] . ' » : aucun dosage ni durée de traitement', !preg_match('~\\bmg\\b|milligramme|semaine|\\bjours?\\b|\\bmois\\b~iu', (string)$x['texte']));
            check('« ' . $x['titre'] . ' » : aucun « tu devrais »', !preg_match('~devrais|devriez|il faut~iu', (string)$x['texte']));
            check('« ' . $x['titre'] . ' » : finit par « Parles-en à ton pharmacien ou à ton médecin. »', str_ends_with((string)$x['texte'], 'Parles-en à ton pharmacien ou à ton médecin.'));
            check('« ' . $x['titre'] . ' » : 800 caractères au plus', mb_strlen((string)$x['texte']) <= 800);
        }
        check('fiche du coût : aucun chiffre de couverture', !preg_match('~\\d~u', (string)$fi[4]['texte']));
        q('UPDATE preparation_arret SET fait = 1');
        reset_all();
        assert_equal('remise à zéro : fiches et cases gardées, cases décochées', [5, 4, 0], [(int)q('SELECT COUNT(*) FROM fiches_info')->fetchColumn(), (int)q('SELECT COUNT(*) FROM preparation_arret')->fetchColumn(), (int)q('SELECT SUM(fait) FROM preparation_arret')->fetchColumn()]);
        assert_equal('preparation_arret dans l\'export, pas dans DATA_TABLES', [true, false], [in_array('preparation_arret', EXPORT_TABLES, true), in_array('preparation_arret', DATA_TABLES, true)]);
        assert_equal('fiches_info dans l\'export, pas dans la remise à zéro', [true, false], [in_array('fiches_info', EXPORT_TABLES, true), in_array('fiches_info', DATA_TABLES, true)]);

        section('R26 sur base');
        $refaire();
        $a('2026-12-02 09:00');
        start_tracking('2026-12-01');
        $fumer('2026-12-01 10:00', 12);
        $a('2026-12-02 09:00'); ensure_plan();
        assert_equal('dès la fin du jour 1 : « Première journée dans l\'objectif » obtenue', 1, (int)q("SELECT COUNT(*) FROM badges_obtenus o JOIN badges b ON b.id = o.badge_id WHERE b.type = 'serie' AND b.seuil = 1")->fetchColumn());
        q("UPDATE badges SET seuil = 99 WHERE type = 'serie' AND seuil = 1");
        check_badges();
        assert_equal('une étape déjà obtenue reste obtenue', 1, (int)q("SELECT COUNT(*) FROM badges_obtenus o JOIN badges b ON b.id = o.badge_id WHERE b.type = 'serie' AND b.seuil = 99")->fetchColumn());

        section('R24 sur base');
        $refaire();
        $a('2026-12-01 09:00');
        start_tracking('2026-11-24');
        for ($i = 0; $i < 7; $i++) { $fumer(add_days('2026-11-24', $i) . ' 08:00', 6); $fumer(add_days('2026-11-24', $i) . ' 14:00', 6); }
        $a('2026-12-01 12:00'); ensure_plan();
        $fumer('2026-12-01 08:30', 3);
        $a('2026-12-01 12:00');
        assert_equal('moyenne à cette heure : 6 avant midi sur 7 jours', 6.0, average_at_this_time());
        $m1 = message_of_day();
        assert_equal('3 à midi pour une habitude de 6 : « 3 de moins que d\'habitude »', ['habitude', 'À cette heure-ci, t\'en as 3 de moins que d\'habitude.', 3], [$m1['cle'], $m1['texte'], $m1['fumees']]);
        assert_equal('même jour : même message', 'habitude', message_of_day()['cle']);
        $a('2026-12-02 12:00'); ensure_plan();
        $fumer('2026-12-02 08:30', 3);
        $a('2026-12-02 12:00');
        check('lendemain, même état : un autre message', message_of_day()['cle'] !== 'habitude', message_of_day());
        $fumer('2026-12-02 12:00', 20);
        $a('2026-12-02 12:05');
        $m3 = message_of_day();
        assert_equal('dépassement : chiffres, puis une phrase du contexte', true, str_starts_with($m3['texte'], 'Aujourd\'hui : 23 sur 14.') && strlen($m3['texte']) > 30);

        /* ---------- end of the 1.1 scenarios ---------- */
        $GLOBALS['PUDPUFF_PDO'] = null;
        unset($GLOBALS['PUDPUFF_NOW']);
    } catch (Throwable $ex) {
        check('scénario sur base : ' . $ex->getMessage() . ' (' . basename($ex->getFile()) . ':' . $ex->getLine() . ')', false);
    } finally {
        $root->exec('DROP DATABASE IF EXISTS pudpuff_test');
    }
}

section('R46 : purge des exports');
$now46 = 1_800_000_000;
assert_equal('seuls les fichiers de plus de 90 jours sont purgés', ['vieux.zip'], files_to_purge(['vieux.zip' => $now46 - 91 * 86400, 'recent.zip' => $now46 - 89 * 86400], $now46, 90));
assert_equal('rien à purger', [], files_to_purge([], $now46, 90));

section('R45 : frein global');
assert_equal('20 échecs, seuil 20 : pas de frein', 0, global_login_delay(20, 1000, 20, 1010));
assert_equal('21 échecs : 60 secondes après le dernier', 50, global_login_delay(21, 1000, 20, 1010));
assert_equal('21 échecs, une minute passée : on peut réessayer', 0, global_login_delay(21, 1000, 20, 1060));
assert_equal('aucun échec daté : pas de frein', 0, global_login_delay(30, null, 20, 1010));

section('R40 : bornes des listes');
assert_equal('70 000 cigarettes dans un format : refusé', 'de 0 à 65 535 au plus.', bound_problem('int', '70000', 65535));
assert_equal('65 535 : accepté', null, bound_problem('int', '65535', 65535));
assert_equal('nombre négatif : refusé', 'un nombre entier, sans signe.', bound_problem('int', '-3', 32767));
assert_equal('très long nombre : refusé sans débordement', 'de 0 à 32 767 au plus.', bound_problem('int', '99999999999999999999999', 32767));
assert_equal('texte trop long : refusé', '60 caractères au plus.', bound_problem('texte', str_repeat('é', 61), 60));
assert_equal('texte à la limite : accepté', null, bound_problem('texte', str_repeat('é', 60), 60));
assert_equal('montant mal écrit : refusé', 'un montant comme 12,50.', bound_problem('prix', '12,5,0', null));
assert_equal('« 100,00 » : accepté', null, bound_problem('prix', '100,00', null));
assert_equal('vide : accepté (le champ requis est vérifié à part)', null, bound_problem('int', '', 5));

section('R37 : thème');
$css = (string)file_get_contents(__DIR__ . '/../public/app.css');
$vars = function (string $sel) use ($css): array {
    $a = strpos($css, $sel);
    if ($a === false) return [];
    $b = strpos($css, '}', $a);
    preg_match_all('~(--[a-z0-9-]+):\s*([^;]+);~', substr($css, $a, $b - $a), $m);
    return array_combine($m[1], array_map('trim', $m[2]));
};
$force = $vars(':root[data-theme="clair"] {');
$auto = $vars(':root:not([data-theme]) {');
assert_equal('le thème clair forcé et le clair automatique ont les mêmes couleurs', $auto, $force);
check('le bloc du thème clair n\'est pas vide', count($force) >= 15, count($force));

if ($echecs) { echo "$echecs échec(s) sur $cas essais.\n"; exit(1); }
echo "$cas essais, tous réussis.\n";
