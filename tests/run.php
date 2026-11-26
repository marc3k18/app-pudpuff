<?php
declare(strict_types=1);
/*
 * Essais des chiffres de Pu d'Puff! (plan 11.8), sans cadriciel. Lancé par bin/verifier.sh.
 * Usage : php tests/run.php   (code de sortie 1 s'il y a un échec).
 * Partie 1 : fonctions pures de src/calc.php.
 * Partie 2 : scénarios complets sur une base d'essai jetable « pudpuff_test » (root seulement), recréée à chaque fois.
 *            La base réelle « pudpuff » n'est jamais touchée.
 */
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../src/bootstrap.php';
require __DIR__ . '/../src/donnees.php';

$cas = 0; $echecs = 0; $section = '';
function verifie(string $nom, bool $ok, mixed $vu = null): void
{
    global $cas, $echecs, $section;
    $cas++;
    if (!$ok) { $echecs++; echo "  ÉCHEC [$section] $nom" . ($vu !== null ? ' (obtenu : ' . json_encode($vu, JSON_UNESCAPED_UNICODE) . ')' : '') . "\n"; }
}
function egal(string $nom, mixed $attendu, mixed $vu): void { verifie($nom, $attendu === $vu, $vu); }
function section(string $s): void { global $section; $section = $s; }

$H = [['effet' => '', 'tz' => 'America/Toronto', 'coupure' => 240]];
/** Instant UTC d'une heure locale de Toronto, « 2026-12-01 09:00 ». */
function t(string $local): int { return (new DateTimeImmutable($local, new DateTimeZone('America/Toronto')))->getTimestamp(); }

/* ======================= 1. Tableaux de la section 0 ======================= */
section('1. section 0');
egal('coût par cigarette 120 $ / 200 = 0,60 $', 60, montant(1, 12000, 200));
egal('avant : 20 par jour = 12,00 $', 1200, montant(20, 12000, 200));
egal('avant : une cartouche aux 10,0 jours', 10.0, duree_cartouche(200, 20.0));
egal('objectif : 14 par jour = 8,40 $', 840, montant(14, 12000, 200));
egal('objectif : une cartouche aux 14,3 jours', 14.3, cible_duree_cartouche(200, 14));
egal('économie par jour 6 × 0,60 = 3,60 $', 360, argent_jour(14, 20, 12000, 200)['sauve']);
$p = projection([360, 360, 360, 360, 360, 360, 360], 7);
egal('économie par année 1 314,00 $', 131400, $p['annee']);
egal('économie par mois 109,50 $', 10950, $p['mois']);
egal('jour à 22 : moins 1,20 $', -120, argent_jour(22, 20, 12000, 200)['sauve']);
egal('paquet 16,25 $ / 25 = 0,65 $', 65, montant(1, 1625, 25));
egal('paquet : jour à 14 = 9,10 $ dépensés', 910, argent_jour(14, 20, 1625, 25)['depense']);
egal('paquet : jour à 14 = 3,90 $ sauvés', 390, argent_jour(14, 20, 1625, 25)['sauve']);
egal('prix tapé 16,25', 1625, prix_en_cents('16,25'));
egal('prix tapé 120 $', 12000, prix_en_cents('120 $'));
egal('prix tapé invalide', false, prix_en_cents('-3'));
egal('affichage moins 1,20 $', "moins 1,20\u{00A0}$", argent(-120));
egal('affichage 1 314,00 $', "1\u{202F}314,00\u{00A0}$", argent(131400));
// Méthode H, tableau de la section 0
egal('H jour 1 : 200 / 14 = 14', 14, permis_h(200, 14, 20));
egal('H jour 2 : 182 / 13 = 14', 14, permis_h(182, 13, 20));
egal('H jour 3 : 162 / 12 = 13', 13, permis_h(162, 12, 20));
egal('H jour 4 : 154 / 11 = 14', 14, permis_h(154, 11, 20));
egal('H lousse : 185 / 11 = 16', 16, permis_h(200 - 15, 11, 20));
egal('H plafond à 20', 20, permis_h(400, 10, 20));

/* ======================= 2. Jour logique ======================= */
section('2. jour logique');
egal('3 h 59 compte dans la veille', '2026-12-01', jour_logique(t('2026-12-02 03:59'), 'America/Toronto', 240));
egal('4 h 00 compte dans le jour même', '2026-12-02', jour_logique(t('2026-12-02 04:00'), 'America/Toronto', 240));
egal('jour de mars à 23 heures (jour logique du 7, qui contient 2 h le 8)', 23.0, duree_jour_heures('2026-03-07', $H));
egal('jour de novembre à 25 heures (jour logique du 31 oct.)', 25.0, duree_jour_heures('2026-10-31', $H));
egal('jour ordinaire à 24 heures', 24.0, duree_jour_heures('2026-11-02', $H));
egal('mars : 3 h 30 (heure avancée) compte dans la veille', '2026-03-07', jour_logique(t('2026-03-08 03:30'), 'America/Toronto', 240));
egal('novembre : 1 h 30 (deuxième fois) compte dans la veille', '2026-10-31', jour_logique(t('2026-11-01 01:30 EST'), 'America/Toronto', 240));
$H2 = [['effet' => '', 'tz' => 'America/Toronto', 'coupure' => 240], ['effet' => '2026-12-10', 'tz' => 'America/Toronto', 'coupure' => 300]];
egal('coupure changée : avant la date d\'effet, l\'ancienne coupure (4 h 30 le 9 déc.)', '2026-12-09', jour_logique_hist(t('2026-12-09 04:30'), $H2));
egal('coupure changée : le jour d\'effet à 4 h 30 compte encore avec l\'ancienne', '2026-12-10', jour_logique_hist(t('2026-12-10 04:30'), $H2));
egal('coupure changée : le 11 déc. à 4 h 30 compte dans la veille (5 h)', '2026-12-10', jour_logique_hist(t('2026-12-11 04:30'), $H2));
egal('coupure changée : le 11 déc. à 5 h 00 compte dans le jour', '2026-12-11', jour_logique_hist(t('2026-12-11 05:00'), $H2));
egal('lever avant la coupure refusé', true, probleme_horaire(180, 1320, 240) !== null);
egal('coucher à 1 h accepté', null, probleme_horaire(360, 60, 240));
egal('coucher après la coupure suivante refusé', true, probleme_horaire(360, 300, 240) !== null);
egal('lever 6 h, coucher 22 h : 960 min', 960, eveil_minutes(360, 1320));

/* ======================= 3. Méthode A ======================= */
section('3. méthode A');
$pa = ['depart' => 14, 'n' => 3, 'palier' => 10];
$att = [14, 14, 14, 13, 13, 13, 12, 12, 12, 11, 11, 11, 10, 10, 10, 10, 10, 10, 10, 10];
$vu = []; for ($k = 0; $k < 20; $k++) $vu[] = permis_a($pa, $k);
egal('départ 14, N = 3, palier 10, 20 jours', $att, $vu);

/* ======================= 4. Méthode B ======================= */
section('4. méthode B');
$vu = []; for ($s = 0; $s <= 12; $s++) $vu[] = permis_b(['depart' => 14, 'x' => 10, 'palier' => 0], 7 * $s);
egal('départ 14, 10 %, 12 semaines', [14, 13, 11, 10, 9, 8, 7, 6, 5, 4, 3, 2, 1], $vu);
egal('jours 0 à 6 de la semaine 1 restent à 14', 14, permis_b(['depart' => 14, 'x' => 10, 'palier' => 0], 6));
$vu = []; for ($s = 0; $s <= 5; $s++) $vu[] = permis_b(['depart' => 4, 'x' => 10, 'palier' => 0], 7 * $s);
egal('départ 4 : baisse d\'au moins 1 par semaine', [4, 3, 2, 1, 0, 0], $vu);
egal('palier respecté', 10, permis_b(['depart' => 14, 'x' => 10, 'palier' => 10], 7 * 12));

/* ======================= 5. Méthode C ======================= */
section('5. méthode C');
$pc = ['d0' => 14, 'cible' => 10, 't' => 30];
$vu = []; for ($k = 0; $k <= 35; $k++) $vu[] = permis_c($pc, $k);
egal('C k = 0 : 14', 14, $vu[0]);
egal('C k = 7 : 13', 13, $vu[7]);
egal('C k = 15 : 12', 12, $vu[15]);
egal('C k = 30 : 10', 10, $vu[30]);
egal('C après la date : 10', 10, $vu[35]);
$monte = false; for ($k = 1; $k <= 35; $k++) if ($vu[$k] > $vu[$k - 1]) $monte = true;
egal('C ne remonte jamais', false, $monte);
egal('date d\'aujourd\'hui refusée', null, t_methode_c('2026-12-01', '2026-12-01'));
egal('date passée refusée', null, t_methode_c('2026-12-01', '2026-11-20'));
egal('date de demain : T = 1', 1, t_methode_c('2026-12-01', '2026-12-02'));
egal('30 jours : T = 30', 30, t_methode_c('2026-12-01', '2026-12-31'));

/* ======================= 6. Méthode D ======================= */
section('6. méthode D');
egal('intervalle de départ : 960 / 13 = 73 min', 73, intervalle_depart_d(960, 14));
$pd = ['depart' => 73, 'ajout' => 5, 'max_int' => 240, 'palier' => 10];
egal('k = 0 : 73 min, 14 permises', [73, 14], [intervalle_d($pd, 0, 960), permis_d($pd, 0, 960)]);
egal('k = 1 : 78 min, 13', [78, 13], [intervalle_d($pd, 1, 960), permis_d($pd, 1, 960)]);
egal('k = 2 : 83 min, 12', [83, 12], [intervalle_d($pd, 2, 960), permis_d($pd, 2, 960)]);
egal('k = 3 : 88 min, 11', [88, 11], [intervalle_d($pd, 3, 960), permis_d($pd, 3, 960)]);
egal('k = 4 : 93 min, 11', [93, 11], [intervalle_d($pd, 4, 960), permis_d($pd, 4, 960)]);
egal('k = 5 : 98 min, 10', [98, 10], [intervalle_d($pd, 5, 960), permis_d($pd, 5, 960)]);
egal('palier atteint : l\'intervalle arrête de grandir (106 min)', [106, 10], [intervalle_d($pd, 20, 960), permis_d($pd, 20, 960)]);
egal('intervalle maximal 240', 240, intervalle_d(['depart' => 73, 'ajout' => 5, 'max_int' => 240, 'palier' => 1], 100, 960));
egal('palier 1 avec 240 min : 5 permises', 5, permis_d(['depart' => 73, 'ajout' => 5, 'max_int' => 240, 'palier' => 1], 100, 960));
$lev = t('2026-12-01 06:00');
egal('première permise au lever', $lev, prochaine_permise_d(null, 73, $lev));
egal('prochaine = dernière + intervalle', t('2026-12-01 09:13'), prochaine_permise_d(t('2026-12-01 08:00'), 73, $lev));

/* ======================= 7. Méthode F ======================= */
section('7. méthode F');
$mo = [['id' => 1, 'quantite' => 2, 'difficulte' => 1, 'ordre' => 2], ['id' => 2, 'quantite' => 1, 'difficulte' => 1, 'ordre' => 1], ['id' => 3, 'quantite' => 3, 'difficulte' => 3, 'ordre' => 3]];
egal('égalité de difficulté : l\'ordre d\'affichage décide', [1 => 2, 2 => 0, 3 => 3], moments_restants($mo, 1));
egal('moment épuisé : on passe au suivant de même difficulté', [1 => 1, 2 => 0, 3 => 3], moments_restants($mo, 2));
egal('puis au plus facile suivant', [1 => 0, 2 => 0, 3 => 2], moments_restants($mo, 4));
egal('départ = somme des quantités (6), N = 2', 5, permis_f(['n' => 2, 'palier' => 4], 2, 6));
egal('palier atteint', 4, permis_f(['n' => 2, 'palier' => 4], 20, 6));

/* ======================= 8. Méthode G ======================= */
section('8. méthode G');
$pg = ['depart' => 14, 'palier' => 10];
$diff = false;
for ($k = 0; $k < 60; $k++) if (permis_methode('G', $pg, $k, []) !== permis_a($pg + ['n' => 7], $k)) $diff = true;
egal('G = A avec N = 7 sur 60 jours', false, $diff);
egal('G : 14 la première semaine, 13 la deuxième', [14, 14, 13], [permis_methode('G', $pg, 0, []), permis_methode('G', $pg, 6, []), permis_methode('G', $pg, 7, [])]);

/* ======================= 9. Horaire planifié ======================= */
section('9. horaire planifié');
egal('n = 0 : aucun horaire', [], horaire_planifie(0, 360, 1320));
egal('n = 1 : au lever', [360], horaire_planifie(1, 360, 1320));
egal('n = 2 : lever et coucher', [360, 1320], horaire_planifie(2, 360, 1320));
$h14 = horaire_planifie(14, 360, 1320);
egal('n = 14 : 14 heures', 14, count($h14));
egal('n = 14 : 6 h 00, 7 h 14, 8 h 28', [360, 434, 508], array_slice($h14, 0, 3));
egal('n = 14 : la dernière à 22 h', 1320, $h14[13]);
egal('prochaine heure après 2 fumées', 508, prochaine_heure($h14, 2));
egal('plus d\'heure libre après 14', null, prochaine_heure($h14, 14));

/* ======================= 10. Pause et prolongation ======================= */
section('10. pause et prolongation');
$actC = ['id' => 5, 'methode' => 'C', 'params' => $pc];
$j0 = ligne_jour($actC, null, false, false, []);
$j1 = ligne_jour($actC, ['permises' => $j0['permises'], 'k' => $j0['k'], 'hist_id' => 5, 'pause' => 0, 'prolongation' => 0], false, false, []);
$j2 = ligne_jour($actC, ['permises' => 14, 'k' => 1, 'hist_id' => 5, 'pause' => 0, 'prolongation' => 0], true, false, []);
$j3 = ligne_jour($actC, ['permises' => $j2['permises'], 'k' => $j2['k'], 'hist_id' => 5, 'pause' => 1, 'prolongation' => 0], false, true, []);
$j4 = ligne_jour($actC, ['permises' => $j3['permises'], 'k' => $j3['k'], 'hist_id' => 5, 'pause' => 0, 'prolongation' => 1], false, false, []);
egal('k : 0, 1, puis gelé pendant pause et prolongation, puis 2', [0, 1, 2, 2, 2], [$j0['k'], $j1['k'], $j2['k'], $j3['k'], $j4['k']]);
egal('le permis reste celui du dernier jour actif pendant la pause', $j1['permises'], $j2['permises']);
egal('k n\'avance pas : après pause et prolongation, k = 2 comme sans elles', permis_c($pc, 2), $j4['permises']);
egal('date cible de C repoussée de 2 jours', '2027-01-02', date_cible_c('2026-12-01', 30, 2));
egal('période H : date cible repoussée par la pause', '2026-12-17', date_cible_periode('2026-12-01', 14, 2));

/* ======================= 12. Zéro permis et jour sans saisie ======================= */
section('12. zéro');
egal('horaire à 0', [], horaire_planifie(0, 360, 1320));
egal('cible de durée avec 0 permis : indéfinie', null, cible_duree_cartouche(200, 0));
egal('durée au rythme 0 : indéfinie', null, duree_cartouche(200, 0.0));
egal('moyenne sans données', null, moyenne_fenetre([], 7));
egal('montant sur 0 cigarette par achat', 0, montant(5, 12000, 0));
egal('jour sans saisie : sauvé complet', 1200, argent_jour(0, 20, 12000, 200)['sauve']);
egal('décompte à la date cible : pas de division', null, decompte(200, 50, '2026-12-01', 14, 0, '2026-12-15')['par_jour']);
egal('permis 0 : ligne de méthode 0 à 0', 0, ligne_jour(['id' => 1, 'methode' => '0', 'params' => ['max' => 0]], null, false, false, [])['permises']);
egal('fenêtre plus courte que 7', 2.0, moyenne_fenetre([1, 3], 7));

/* ======================= 13. Coût par cigarette (fonction) ======================= */
section('13. coût');
$prixH = [['effet' => '2000-01-01', 'prix_cents' => 12000]];
egal('sans achat : prix de cartouche', ['prix' => 12000, 'nb' => 200], cout_du_jour('2026-12-01', [], $prixH, 200));
$ach = [['id' => 1, 'jour' => '2026-12-02', 'prix_cents' => 12500, 'nb' => 200]];
egal('après une cartouche', ['prix' => 12500, 'nb' => 200], cout_du_jour('2026-12-03', $ach, $prixH, 200));
egal('la veille de l\'achat : encore le prix de cartouche', ['prix' => 12000, 'nb' => 200], cout_du_jour('2026-12-01', $ach, $prixH, 200));
$ach[] = ['id' => 2, 'jour' => '2026-12-05', 'prix_cents' => 1625, 'nb' => 25];
egal('après un paquet simple', ['prix' => 1625, 'nb' => 25], cout_du_jour('2026-12-05', $ach, $prixH, 200));
$ach[] = ['id' => 3, 'jour' => '2026-12-07', 'prix_cents' => 12500, 'nb' => 200];
egal('retour à la cartouche', ['prix' => 12500, 'nb' => 200], cout_du_jour('2026-12-08', $ach, $prixH, 200));
egal('historique du prix de cartouche', ['prix' => 13000, 'nb' => 200], cout_du_jour('2027-02-01', [], [['effet' => '2000-01-01', 'prix_cents' => 12000], ['effet' => '2027-01-01', 'prix_cents' => 13000]], 200));

/* ======================= 16. H (fonctions) ======================= */
section('16. H');
egal('reste à 0 avant la date cible : 0', 0, permis_h(0, 5, 20));
egal('reste négatif : 0', 0, permis_h(-4, 5, 20));
egal('date cible dépassée : permis du dernier jour', 12, permis_h(30, 0, 20, 12));
egal('date cible dépassée : jamais plus que le reste', 5, permis_h(5, -3, 20, 12));
egal('deux cartouches : budget et durée doublés', ['budget' => 400, 'duree' => 28], nouvelle_periode(200, 2, 14));
$ap = apercu('H', [], '2026-12-01', ['h' => ['reste' => 200, 'jr' => 14, 'plafond' => 20]]);
egal('aperçu H : 14 jours', 14, count($ap));
egal('aperçu H : total ≤ 200', true, array_sum(array_column($ap, 'permises')) <= 200);
$h = ligne_jour(['id' => 9, 'methode' => 'H', 'params' => []], ['permises' => 13, 'k' => 3, 'hist_id' => 9, 'pause' => 0, 'prolongation' => 0], false, false, ['h' => ['reste' => 154, 'jr' => 11, 'plafond' => 20]]);
egal('H peut remonter d\'un jour à l\'autre (13 puis 14)', 14, $h['permises']);

section('divers');
egal('arrondi demi vers le haut 12,5', 13, arrondi(12.5));
egal('arrondi_div 25 / 2', 13, arrondi_div(25, 2));
egal('séries', [2, 3], [serie([['fumees' => 15, 'permises' => 14], ['fumees' => 14, 'permises' => 14], ['fumees' => 3, 'permises' => 14]]), meilleure_serie([['fumees' => 1, 'permises' => 14], ['fumees' => 1, 'permises' => 14], ['fumees' => 1, 'permises' => 14], ['fumees' => 20, 'permises' => 14]])]);
$jb = []; for ($i = 1; $i <= 14; $i++) $jb[] = ['jour' => sprintf('2026-12-%02d', $i), 'fumees' => 14, 'permises' => 14, 'sauve' => 360];
$bd = badges_atteints($jb, [['id' => 1, 'type' => 'serie', 'seuil' => 7], ['id' => 2, 'type' => 'cartouche', 'seuil' => 14], ['id' => 3, 'type' => 'sauve', 'seuil' => 10000], ['id' => 4, 'type' => 'zero', 'seuil' => 0]], 200, 14);
egal('badges : 7 jours le 7, cartouche le 14, pas 100 $, pas de zéro', [1 => '2026-12-07', 2 => '2026-12-14'], $bd);
egal('uuid valide', true, uuid_valide('0b9a7d0e-4c1f-4f6e-9a1b-2c3d4e5f6a7b'));
egal('heure future ramenée à l\'heure du serveur', 100, heure_evenement(200, 100));

/* ======================= Version 1.1 : fonctions pures ======================= */
section('R01 semaine');
egal('lundi de jeudi 3 déc. 2026', '2026-11-30', lundi_de('2026-12-03', 1));
egal('lundi d\'un lundi', '2026-11-30', lundi_de('2026-11-30', 1));
egal('lundi d\'un dimanche', '2026-11-30', lundi_de('2026-12-06', 1));
egal('semaine commençant le dimanche', '2026-11-29', lundi_de('2026-12-03', 0));
$tj = fn(int $f, int $p, int $t) => ['fumees' => $f, 'permises' => $p, 'termine' => $t];
$r = resume_periode([$tj(15, 14, 1), $tj(15, 14, 1), $tj(15, 14, 1), $tj(0, 14, 0)], 3, 14, 11.0);
egal('3 jours à 15 pour 14 : limite 98, consommé 45, reste 53, par jour 13, projection 105', [98, 45, 53, 13, 105], [$r['limite'], $r['consomme'], $r['reste'], $r['par_jour'], $r['projection']]);
egal('7 fois l\'objectif du jour (98), jamais écrit en dur', 7 * 14, resume_periode([$tj(0, 14, 0)], 6, 14, null)['limite']);
egal('semaine commencée un jeudi (jour 1) : limite 56', 56, resume_periode([$tj(3, 14, 0)], 3, 14, null)['limite']);
$r = resume_periode([$tj(2, 0, 1), $tj(0, 0, 0)], 5, 0, null);
egal('objectif à 0 : aucune division par zéro (pourcentage 0, par jour 0)', [0, 0, 0], [$r['limite'], $r['pct'], $r['par_jour']]);
$r = resume_periode([$tj(30, 14, 1), $tj(30, 14, 1), $tj(30, 14, 1), $tj(20, 14, 0)], 3, 14, null);
egal('dépassement de la limite : reste négatif, par jour 0', [-12, 0], [$r['reste'], $r['par_jour']]);
egal('pourcentage', 46, resume_periode([$tj(15, 14, 1), $tj(15, 14, 1), $tj(15, 14, 1), $tj(0, 14, 0)], 3, 14, null)['pct']);
egal('sans jour terminé : projection avec la moyenne habituelle (11 × 7)', 77, resume_periode([$tj(0, 14, 0)], 6, 14, 11.0)['projection']);
egal('la projection ne descend pas sous le déjà fumé', 25, resume_periode([$tj(25, 14, 0)], 0, 14, 5.0)['projection']);
egal('dernier jour de la semaine : par jour = reste', 14, resume_periode(array_merge(array_fill(0, 6, $tj(14, 14, 1)), [$tj(0, 14, 0)]), 0, 14, null)['par_jour']);
$sem = agreger_par_semaine([['jour' => '2026-11-26', 'fumees' => 10, 'permises' => 14], ['jour' => '2026-11-30', 'fumees' => 12, 'permises' => 14], ['jour' => '2026-12-06', 'fumees' => 9, 'permises' => 14]], 1);
egal('agrégation par semaine : 2 semaines, sommes justes', [['2026-11-23', 10, 1, true], ['2026-11-30', 21, 2, true]], array_map(fn($x) => [$x['debut'], $x['fumees'], $x['jours'], $x['partielle']], $sem));
egal('moyenne mobile sur 3', [1.0, 1.5, 2.0, 3.0], moyenne_mobile([1, 2, 3, 4], 3));
$d = decompte(200, 46, '2026-11-20', 14, 0, '2026-11-24', 11.5);
egal('cartouche : pourcentage utilisé', 23, $d['pct']);
egal('cartouche : fin au rythme moyen (154 / 11,5 = 13,4, donc 14 jours)', '2026-12-08', $d['fin_projetee']);
egal('cartouche : moyenne à 0, pas de date de fin', null, decompte(200, 0, '2026-11-20', 14, 0, '2026-11-24', 0.0)['fin_projetee']);

section('R27 régularité');
$jr = array_merge(array_fill(0, 6, ['fumees' => 12, 'permises' => 14]), [['fumees' => 16, 'permises' => 14]]);
egal('6 bons jours, un dépassement : 6 sur 7', [6, 7], regularite($jr));
egal('et la série en cours vaut 0 (elle n\'est donc pas affichée)', 0, serie($jr));
egal('moins de 7 jours terminés : sur ce qui existe', [2, 2], regularite([['fumees' => 1, 'permises' => 14], ['fumees' => 14, 'permises' => 14]]));
egal('aucun jour : 0 sur 0', [0, 0], regularite([]));

section('R06 tendances');
$an = [];
for ($i = 0; $i < 365; $i++) $an[] = ['jour' => jour_ajoute('2026-01-01', $i), 'fumees' => $i % 17, 'permises' => 14];
$s365 = agreger_par_semaine($an, 1);
egal('365 jours : au plus 53 barres', true, count($s365) <= 53);
egal('somme des barres par semaine = somme des jours', array_sum(array_column($an, 'fumees')), array_sum(array_column($s365, 'fumees')));
egal('première et dernière semaines partielles', [true, true], [$s365[0]['partielle'], end($s365)['partielle']]);
egal('90 jours : 13 ou 14 barres', true, in_array(count(agreger_par_semaine(array_slice($an, 0, 90), 1)), [13, 14], true));
egal('moyenne mobile sur 7 : même longueur que la série', 30, count(moyenne_mobile(range(1, 30), 7)));

section('R07 bons coups');
$j21 = [];
foreach ([14, 10, 12] as $sx => $f) for ($d = 0; $d < 7; $d++) $j21[] = ['jour' => jour_ajoute('2026-11-02', $sx * 7 + $d), 'fumees' => $f + ($d === 6 ? -2 : 0), 'permises' => 14];
$ms = meilleures_semaines(agreger_par_semaine($j21, 1), 3);
egal('21 jours : semaines du plus bas au plus haut', [['2026-11-09', 68], ['2026-11-16', 82], ['2026-11-02', 96]], array_map(fn($s) => [$s['debut'], $s['fumees']], $ms));
egal('semaine partielle exclue des meilleures', 0, count(meilleures_semaines([['debut' => '2026-11-02', 'fumees' => 1, 'jours' => 3]])));
$pj = moyenne_par_jour_semaine($j21);
egal('lundi : (14 + 10 + 12) / 3 = 12', 12.0, (float)$pj[1]['moyenne']);
egal('dimanche, le plus léger : (12 + 8 + 10) / 3 = 10', 10.0, (float)$pj[0]['moyenne']);
$m7 = meilleure_moyenne_7($j21);
egal('meilleure moyenne sur 7 jours : 68 / 7, du 9 au 15 nov.', [round(68 / 7, 4), '2026-11-09', '2026-11-15'], [round($m7['moyenne'], 4), $m7['debut'], $m7['fin']]);
egal('moins de 7 jours : rien', null, meilleure_moyenne_7(array_slice($j21, 0, 6)));

section('R15 argent');
$j7 = array_fill(0, 7, ['depense' => argent_jour(14, 20, 12000, 200)['depense'], 'sauve' => argent_jour(14, 20, 12000, 200)['sauve']]);
egal('7 jours à 14, cartouche à 120,00 $ : 58,80 $ dépensés, 25,20 $ d\'économie', ['depense' => 5880, 'economie' => 2520], somme_argent($j7));
egal('aucune journée : 0 et 0', ['depense' => 0, 'economie' => 0], somme_argent([]));
egal('projection annuelle : rien avant 14 jours', null, projection_annuelle([840, 840], 7, 2));
egal('projection annuelle à 14 jours : 8,40 $ × 365 = 3 066,00 $', 306600, projection_annuelle(array_fill(0, 14, 840), 7, 14));
egal('aucune division par zéro sans achat ni prix', 0, montant(14, 0, 1));

section('R26 nouvelles étapes');
$jb2 = [['jour' => '2026-12-01', 'fumees' => 12, 'permises' => 14, 'sauve' => 0], ['jour' => '2026-12-02', 'fumees' => 15, 'permises' => 14, 'sauve' => 0], ['jour' => '2026-12-03', 'fumees' => 12, 'permises' => 13, 'sauve' => 0], ['jour' => '2026-12-04', 'fumees' => 12, 'permises' => 12, 'sauve' => 0]];
$defs2 = [['id' => 1, 'type' => 'serie', 'seuil' => 1], ['id' => 2, 'type' => 'baisse', 'seuil' => 10], ['id' => 3, 'type' => 'periode', 'seuil' => 0], ['id' => 4, 'type' => 'serie', 'seuil' => 30]];
$per2 = [['jour1' => '2026-11-01', 'duree' => 14, 'ferme_le' => '2026-11-12'], ['jour1' => '2026-11-12', 'duree' => 14, 'ferme_le' => '2026-11-27'], ['jour1' => '2026-11-27', 'duree' => 14, 'ferme_le' => null]];
egal('première journée dans l\'objectif dès le jour 1; baisse de 10 % (14 vers 12 : 1200 ≤ 1260); cartouche fermée après 15 jours', [1 => '2026-12-01', 2 => '2026-12-04', 3 => '2026-11-27'], badges_atteints($jb2, $defs2, 200, 14, $per2));
egal('13 n\'est pas une baisse de 10 % (1300 > 1260)', [], badges_atteints(array_slice($jb2, 0, 3), [['id' => 2, 'type' => 'baisse', 'seuil' => 10]], 200, 14));
egal('cartouche plus courte que la cible : pas d\'étape', [], badges_atteints([], [['id' => 3, 'type' => 'periode', 'seuil' => 0]], 200, 14, [$per2[0]]));
egal('objectif de départ à 0 : pas de division, pas d\'étape de baisse', [], badges_atteints($jb2, [['id' => 2, 'type' => 'baisse', 'seuil' => 10]], 200, 0));

section('R24 messages');
$base = ['fumees' => 9, 'permises' => 14, 'moy_heure' => 11.0, 'hier' => null, 'semaine' => null, 'regularite' => [0, 0], 'envies' => 0, 'minute' => 720];
egal('9 à midi contre une moyenne de 11 : règle 4', ['habitude', 'À cette heure-ci, t\'en as 2 de moins que d\'habitude.'], [messages_candidats($base)[0]['cle'], messages_candidats($base)[0]['texte']]);
$trop = messages_candidats(['fumees' => 16, 'permises' => 14, 'moy_heure' => 20.0] + $base);
egal('16 sur 14 : règle 1 en premier, chiffres seulement', ['depassement', 'Aujourd\'hui : 16 sur 14.', 'depassement'], [$trop[0]['cle'], $trop[0]['texte'], $trop[0]['phrase']]);
egal('16 sur 14 : jamais la règle 4', false, in_array('habitude', array_column($trop, 'cle'), true));
egal('pile sur l\'objectif : règle 2', 'pile', messages_candidats(['fumees' => 14] + $base)[0]['cle']);
egal('envies battues : règle 3, au singulier', '1 envie battue aujourd\'hui.', messages_candidats(['envies' => 1, 'moy_heure' => null] + $base)[0]['texte']);
egal('envies battues : au pluriel', '2 envies battues aujourd\'hui.', messages_candidats(['envies' => 2, 'moy_heure' => null] + $base)[0]['texte']);
egal('écart de moins de 1 avec l\'habitude : pas de règle 4', false, in_array('habitude', array_column(messages_candidats(['moy_heure' => 9.6] + $base), 'cle'), true));
egal('plus que d\'habitude : jamais dit', false, in_array('habitude', array_column(messages_candidats(['moy_heure' => 5.0] + $base), 'cle'), true));
egal('hier dans l\'objectif : règle 5', 'Hier : 12 sur 14, dans l\'objectif.', messages_candidats(['hier' => ['fumees' => 12, 'permises' => 14], 'moy_heure' => null] + $base)[0]['texte']);
egal('hier au-dessus : rien sur hier', false, in_array('hier', array_column(messages_candidats(['hier' => ['fumees' => 16, 'permises' => 14]] + $base), 'cle'), true));
$sem = ['consomme' => 41, 'limite' => 98, 'avance' => 4, 'jours_termines' => 3];
egal('avance sur la semaine : règle 6', 'Semaine : 41 sur 98, t\'as de l\'avance.', messages_candidats(['semaine' => $sem, 'moy_heure' => null] + $base)[0]['texte']);
egal('pas d\'avance : rien sur la semaine', false, in_array('semaine', array_column(messages_candidats(['semaine' => ['avance' => -2] + $sem] + $base), 'cle'), true));
egal('régularité : règle 7', '6 jours sur 7 dans l\'objectif.', messages_candidats(['regularite' => [6, 7], 'moy_heure' => null] + $base)[0]['texte']);
egal('régularité défavorable (2 sur 7) : rien', false, in_array('regularite', array_column(messages_candidats(['regularite' => [2, 7]] + $base), 'cle'), true));
egal('toujours une phrase de la table en dernier recours (matin)', 'phrase:matin', array_slice(messages_candidats(['fumees' => 0, 'minute' => 400, 'moy_heure' => null] + $base), -1)[0]['cle']);
$cands = messages_candidats(['hier' => ['fumees' => 12, 'permises' => 14]] + $base);
$j1 = choisir_message($cands, null)['cle'];
$j2 = choisir_message($cands, $j1)['cle'];
egal('même état deux jours de suite : deux messages différents', true, $j1 !== $j2);
$reproches = '~trop|encore|dommage|attention|devrais|faut|échec|raté|mauvais|pire|déçu|malheureusement~iu';
egal('aucun gabarit ne contient de reproche', [], array_keys(array_filter(GABARITS_MESSAGES, fn($t) => preg_match($reproches, $t))));
egal('resume_periode : avance sur les jours terminés', [4, 3], [resume_periode([$tj(12, 14, 1), $tj(13, 14, 1), $tj(13, 14, 1), $tj(3, 14, 0)], 3, 14, null)['avance'], resume_periode([$tj(12, 14, 1), $tj(13, 14, 1), $tj(13, 14, 1), $tj(3, 14, 0)], 3, 14, null)['jours_termines']]);

/* ======================= Partie 2 : scénarios sur base d'essai ======================= */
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
        reglages_oublier();
        fuseaux_oublier();
    };
    $a = fn(string $local) => $GLOBALS['PUDPUFF_NOW'] = t($local);
    $fumer = function (string $local, int $n) use ($a): void {
        $a($local);
        for ($i = 0; $i < $n; $i++) noter_cigarette(uuid_v4(), t($local) + $i);
    };
    $perm = fn(string $j) => (int)(ligne_plan($j)['permises'] ?? -1);

    try {
        /* ---------- Scénario H : tableau, rattrapage, doublon, achat en cours de journée ---------- */
        $refaire();
        section('16. H sur base');
        $a('2026-12-01 09:00');
        demarrer_suivi('2026-12-01');
        activer_methode('H', [], false, '2026-12-01');
        noter_achat(3, 1, 12000, '2026-12-01');
        assurer_plan();
        egal('jour 1 : 14', 14, $perm('2026-12-01'));
        $fumer('2026-12-01 10:00', 18);
        $a('2026-12-02 09:00'); assurer_plan();
        egal('jour 2 : reste 182, 14', 14, $perm('2026-12-02'));
        $fumer('2026-12-02 10:00', 20);
        $a('2026-12-03 09:00'); assurer_plan();
        egal('jour 3 : reste 162, 13', 13, $perm('2026-12-03'));
        $fumer('2026-12-03 10:00', 8);
        $a('2026-12-04 09:00'); assurer_plan();
        egal('jour 4 : reste 154, 14', 14, $perm('2026-12-04'));
        egal('aucun écart à décider sous H (décision « continuer » déjà posée, R28)', 0, (int)q('SELECT COUNT(*) FROM ecarts WHERE decision IS NULL')->fetchColumn());
        egal('sous H, l\'écart est noté pour la réflexion (jours 1 et 2)', 2, (int)q("SELECT COUNT(*) FROM ecarts WHERE decision = 'continuer'")->fetchColumn());
        egal('sous H, aucune prolongation', 0, (int)q('SELECT COUNT(*) FROM plan_jours WHERE prolongation = 1')->fetchColumn());

        section('14. rattrapage');
        $a('2026-12-07 09:00'); assurer_plan();
        egal('3 jours sans accès : lignes créées dans l\'ordre', ['2026-12-05', '2026-12-06', '2026-12-07'], array_column(q("SELECT jour FROM plan_jours WHERE jour > '2026-12-04' ORDER BY jour")->fetchAll(), 'jour'));
        egal('journées passées figées', 6, (int)q('SELECT COUNT(*) FROM plan_jours WHERE termine = 1')->fetchColumn());
        egal('jour 5 sans saisie : 154 / 10 = 15', 15, $perm('2026-12-05'));

        section('15. doublon');
        $u = uuid_v4();
        $r1 = noter_cigarette($u, t('2026-12-07 10:00'));
        $r2 = noter_cigarette($u, t('2026-12-07 10:00'));
        egal('même événement envoyé deux fois : une seule ligne', 1, (int)q('SELECT COUNT(*) FROM cigarettes WHERE uuid = ?', [$u])->fetchColumn());
        egal('le renvoi est reconnu', [true, false], [$r1['nouveau'], $r2['nouveau']]);
        $u2 = uuid_v4();
        noter_envie($u2, t('2026-12-07 10:05'), 'bouton', 'resistee');
        noter_envie($u2, t('2026-12-07 10:05'), 'bouton', 'resistee');
        egal('envie envoyée deux fois : une seule ligne', 1, (int)q('SELECT COUNT(*) FROM envies WHERE uuid = ?', [$u2])->fetchColumn());

        section('16. H sur base');
        $a('2026-12-07 11:00');
        $avant = $perm('2026-12-07');
        noter_achat(1, 1, 1625, '2026-12-07');
        egal('paquet simple : budget de la période inchangé', 200, (int)periode_pour('2026-12-07')['budget']);
        egal('paquet simple : permis du jour inchangé', $avant, $perm('2026-12-07'));
        egal('paquet simple : coût du jour suit le dernier achat', ['prix' => 1625, 'nb' => 25], cout_jour('2026-12-07'));
        noter_achat(3, 1, 12000, '2026-12-07');
        egal('nouvelle cartouche d\'avance : ancienne période fermée', 1, (int)q('SELECT COUNT(*) FROM periodes_cartouche WHERE ferme_le IS NOT NULL')->fetchColumn());
        egal('nouvelle cartouche : rien de reporté (budget 200)', 200, (int)periode_pour('2026-12-07')['budget']);
        egal('achat noté en cours de journée : permis recalculé (200 / 14)', 14, $perm('2026-12-07'));
        $dc = decompte_courant();
        egal('décompte : la cigarette de ce matin compte dans la nouvelle période (jour 1 au complet)', 199, $dc['reste']);
        demarrer_pause(2);
        $a('2026-12-09 09:00'); assurer_plan();
        egal('pause : jours 8 et 9 en pause', [1, 1], [(int)ligne_plan('2026-12-08')['pause'], (int)ligne_plan('2026-12-09')['pause']]);
        egal('pause : permis gelé au dernier jour actif', 14, $perm('2026-12-09'));
        egal('pause : date cible repoussée de 2 jours', '2026-12-23', decompte_courant()['cible']);
        $a('2026-12-10 09:00'); assurer_plan();
        egal('après la pause : 199 / 13 = 15', 15, $perm('2026-12-10'));
        $fumer('2026-12-10 10:00', 199);
        $a('2026-12-11 09:00'); assurer_plan();
        egal('reste à 0 avant la date cible : 0', 0, $perm('2026-12-11'));
        $a('2026-12-24 09:00'); assurer_plan();
        egal('date cible dépassée : permis du dernier jour, jamais plus que le reste (0)', 0, $perm('2026-12-24'));

        /* ---------- Scénario méthode 0 : décompte, changement de méthode, coûts, achat à date passée, écart ---------- */
        $refaire();
        section('17. décompte sous 0');
        $a('2026-11-01 09:00');
        demarrer_suivi('2026-11-01');
        assurer_plan();
        egal('méthode 0 au départ, 14 par jour (200 / 14)', ['0', 14], [ligne_plan('2026-11-01')['methode'], $perm('2026-11-01')]);
        egal('sans achat : prix de cartouche de l\'Administration', ['prix' => 12000, 'nb' => 200], cout_jour('2026-11-01'));
        egal('aucune période : pas de décompte', null, decompte_courant());
        noter_achat(3, 1, 12000, '2026-11-01');
        $fumer('2026-11-01 10:00', 3);
        $dc = decompte_courant();
        egal('décompte affiché : 197, cible le 15 nov., 14 par jour', [197, '2026-11-15', 14], [$dc['reste'], $dc['cible'], $dc['par_jour']]);
        egal('le décompte ne change pas le permis sous 0', 14, $perm('2026-11-01'));

        section('11. changement de méthode');
        activer_methode('A', ['depart' => 14, 'n' => 3, 'palier' => 10], false);
        egal('effet le lendemain : aujourd\'hui reste en méthode 0', ['0', 14], [ligne_plan('2026-11-01')['methode'], $perm('2026-11-01')]);
        $fumer('2026-11-02 10:00', 15);
        assurer_plan();
        egal('le lendemain : méthode A, k = 0', ['A', 0, 14], [ligne_plan('2026-11-02')['methode'], (int)ligne_plan('2026-11-02')['k'], $perm('2026-11-02')]);
        egal('le passé ne change pas', ['0', 14], [ligne_plan('2026-11-01')['methode'], $perm('2026-11-01')]);

        section('13. coût sur base');
        $a('2026-11-03 09:00');
        noter_achat(1, 1, 1625, '2026-11-03');
        $a('2026-11-04 09:00');
        noter_achat(3, 1, 12500, '2026-11-04');
        $a('2026-11-05 09:00'); assurer_plan();
        egal('jour du paquet figé à 16,25 $ / 25', [1625, 25], [(int)ligne_plan('2026-11-03')['prix_cents'], (int)ligne_plan('2026-11-03')['nb_cigs']]);
        egal('retour à la cartouche figé', [12500, 200], [(int)ligne_plan('2026-11-04')['prix_cents'], (int)ligne_plan('2026-11-04')['nb_cigs']]);
        $eff = effet_achat_passe('2026-11-02', 1700, 25);
        egal('achat à date passée : seule la journée du 2 nov. est touchée', ['2026-11-02'], array_column($eff, 'jour'));
        egal('achat à date passée : sauvé avant (5 × 0,60) et après (5 × 0,68)', [300, 340], [$eff[0]['avant'], $eff[0]['apres']]);
        noter_achat(1, 1, 1700, '2026-11-02');
        egal('après confirmation : journée recalculée', [1700, 25], [(int)ligne_plan('2026-11-02')['prix_cents'], (int)ligne_plan('2026-11-02')['nb_cigs']]);
        egal('les autres journées ne changent pas', [12000, 200], [(int)ligne_plan('2026-11-01')['prix_cents'], (int)ligne_plan('2026-11-01')['nb_cigs']]);

        section('4.10 écart');
        egal('15 fumées pour 14 : écart noté', 1, (int)q("SELECT COUNT(*) FROM ecarts WHERE jour = '2026-11-02'")->fetchColumn());
        decider_ecart('2026-11-02', 'rester');
        // décision prise le 3 : prolongation les 4, 5 et 6 (déjà créés jusqu'au 5 : pas de recalcul du passé)
        $a('2026-11-07 09:00'); assurer_plan();
        egal('prolongation : le 6 est un jour de prolongation', 1, (int)ligne_plan('2026-11-06')['prolongation']);
        egal('prolongation : k gelé', (int)ligne_plan('2026-11-05')['k'] + 1, (int)ligne_plan('2026-11-06')['k']);

        section('12. jour sans saisie');
        $jt = array_column(jours_termines(), null, 'jour');
        egal('jour sans saisie (4 nov.) : 0 fumée, sauvé complet', [0, 1250], [$jt['2026-11-04']['fumees'], $jt['2026-11-04']['sauve']]);
        egal('badge premier jour sans cigarette', 1, (int)q("SELECT COUNT(*) FROM badges_obtenus b JOIN badges d ON d.id = b.badge_id WHERE d.type = 'zero'")->fetchColumn());

        section('11. méthode C sur base');
        $a('2026-11-07 10:00');
        $t = t_methode_c(aujourdhui(), '2026-11-12');
        activer_methode('C', ['d0' => $perm('2026-11-07'), 'cible' => 10, 't' => $t], false);
        $a('2026-11-08 09:00'); assurer_plan();
        egal('C activée le lendemain, sans remontée', true, $perm('2026-11-08') <= $perm('2026-11-07'));
        /* ======================= Version 1.1 : scénarios sur base ======================= */
        $refaire();
        section('R10 transactions');
        $a('2026-11-10 09:00');
        demarrer_suivi('2026-11-10');
        assurer_plan();
        // Panne réelle au milieu de noter_achat() : la durée de cartouche dépasse la colonne (SMALLINT), l'achat est déjà inséré
        q("UPDATE reglages SET valeur = '70000' WHERE cle = 'h_duree'");
        reglages_oublier();
        $panne = false;
        try { noter_achat(3, 1, 12000, '2026-11-10'); } catch (Throwable $ex) { $panne = str_contains($ex->getMessage(), "duree"); }
        egal('noter_achat en panne : exception relancée', true, $panne);
        egal('noter_achat en panne : aucune ligne restée dans achats', 0, (int)q('SELECT COUNT(*) FROM achats')->fetchColumn());
        egal('noter_achat en panne : aucune période ouverte', 0, (int)q('SELECT COUNT(*) FROM periodes_cartouche')->fetchColumn());
        egal('noter_achat en panne : plus de transaction ouverte', false, db()->inTransaction());
        q("UPDATE reglages SET valeur = '14' WHERE cle = 'h_duree'");
        reglages_oublier();
        egal('noter_achat ensuite : achat et période', [1, 1], [(int)noter_achat(3, 1, 12000, '2026-11-10') > 0 ? 1 : 0, (int)q('SELECT COUNT(*) FROM periodes_cartouche')->fetchColumn()]);
        $r = transaction(fn() => transaction(fn() => 7));
        egal('transaction imbriquée : la valeur revient', 7, $r);
        try { transaction(function (): void { q("INSERT INTO ajustements_stock (jour, delta) VALUES ('2026-11-10', 5)"); throw new RuntimeException('x'); }); } catch (RuntimeException $ex) {}
        egal('transaction annulée : rien d\'écrit', 0, (int)q('SELECT COUNT(*) FROM ajustements_stock')->fetchColumn());

        section('R08 événements tardifs');
        $refaire();
        $a('2026-11-10 09:00');
        demarrer_suivi('2026-11-10');
        $fumer('2026-11-10 10:00', 14);
        $a('2026-11-11 09:00'); assurer_plan();
        egal('journée terminée à 14 sur 14 : aucun écart', 0, (int)q('SELECT COUNT(*) FROM ecarts')->fetchColumn());
        $tard = uuid_v4();
        noter_cigarette($tard, t('2026-11-10 22:00'));
        egal('cigarette tardive par la file : écart noté pour ce jour', 1, (int)q("SELECT COUNT(*) FROM ecarts WHERE jour = '2026-11-10'")->fetchColumn());
        annuler_cigarette($tard);
        egal('annulation tardive : l\'écart sans décision est retiré', 0, (int)q("SELECT COUNT(*) FROM ecarts WHERE jour = '2026-11-10'")->fetchColumn());
        noter_cigarette(uuid_v4(), t('2026-11-10 22:30'));
        decider_ecart('2026-11-10', 'continuer');
        annuler_cigarette(q("SELECT uuid FROM cigarettes WHERE jour = '2026-11-10' AND supprimee = 0 ORDER BY ts DESC LIMIT 1")->fetchColumn());
        egal('annulation tardive : un écart déjà décidé reste', 1, (int)q("SELECT COUNT(*) FROM ecarts WHERE jour = '2026-11-10'")->fetchColumn());

        section('R09 cartouche antidatée');
        $refaire();
        $a('2026-11-25 09:00');
        demarrer_suivi('2026-11-01');
        assurer_plan();
        noter_achat(3, 1, 12000, '2026-11-20');
        noter_achat(3, 1, 12000, '2026-11-05');
        $p20 = q("SELECT ferme_le FROM periodes_cartouche WHERE jour1 = '2026-11-20'")->fetch();
        $p05 = q("SELECT ferme_le FROM periodes_cartouche WHERE jour1 = '2026-11-05'")->fetch();
        egal('période du 20 nov. reste ouverte', null, $p20['ferme_le']);
        egal('période du 5 nov. fermée au 20 nov.', '2026-11-20', $p05['ferme_le']);
        egal('durée de 15 jours', 15, jours_entre('2026-11-05', (string)$p05['ferme_le']));
        egal('période en cours : celle du 20 nov.', '2026-11-20', (string)periode_pour('2026-11-25')['jour1']);
        noter_achat(3, 1, 12000, '2026-11-25');
        egal('nouvelle cartouche le même jour que la plus récente : ferme celle du 20', '2026-11-25', (string)q("SELECT ferme_le FROM periodes_cartouche WHERE jour1 = '2026-11-20'")->fetchColumn());
        egal('aucune durée négative', 0, (int)q('SELECT COUNT(*) FROM periodes_cartouche WHERE ferme_le < jour1')->fetchColumn());

        section('R03 rétablir');
        $refaire();
        $a('2026-12-01 09:00');
        demarrer_suivi('2026-12-01');
        activer_methode('H', [], false, '2026-12-01');
        noter_achat(3, 1, 12000, '2026-12-01');
        $fumer('2026-12-01 10:00', 3);
        $a('2026-12-02 09:00'); assurer_plan();
        $u = uuid_v4();
        noter_cigarette($u, t('2026-12-02 09:30'));
        $avant = [fumees_jour('2026-12-02'), decompte_courant()['reste'], $perm('2026-12-02')];
        annuler_cigarette($u);
        egal('annuler : une de moins', $avant[0] - 1, fumees_jour('2026-12-02'));
        egal('rétablir : retourne vrai', true, retablir_cigarette($u));
        egal('rétablir : compteur, reste de la cartouche et permis H reviennent au départ', $avant, [fumees_jour('2026-12-02'), decompte_courant()['reste'], $perm('2026-12-02')]);
        egal('rétablir deux fois : la deuxième ne change rien', [false, $avant[0]], [retablir_cigarette($u), fumees_jour('2026-12-02')]);
        egal('rétablir une cigarette inconnue : rien', false, retablir_cigarette(uuid_v4()));
        // Journée passée : annuler puis rétablir revoit l'écart
        $fumer('2026-12-02 11:00', 20);
        $a('2026-12-03 09:00'); assurer_plan();
        $der = (string)q("SELECT uuid FROM cigarettes WHERE jour = '2026-12-02' AND supprimee = 0 ORDER BY ts DESC LIMIT 1")->fetchColumn();
        $nb = fumees_jour('2026-12-02');
        annuler_cigarette($der);
        retablir_cigarette($der);
        egal('journée passée : annuler puis rétablir redonne le même total', $nb, fumees_jour('2026-12-02'));

        section('R01 semaine sur base');
        $refaire();
        $a('2026-12-03 09:00');
        demarrer_suivi('2026-11-30');
        $fumer('2026-11-30 10:00', 15);
        $fumer('2026-12-01 10:00', 15);
        $fumer('2026-12-02 10:00', 15);
        $a('2026-12-03 09:00'); assurer_plan();
        $sc = semaine_courante();
        egal('semaine du lundi 30 nov. : 98, 45, 53, 13, 105', [98, 45, 53, 13, 105, '2026-11-30'], [$sc['limite'], $sc['consomme'], $sc['reste'], $sc['par_jour'], $sc['projection'], $sc['debut']]);
        annuler_cigarette((string)q("SELECT uuid FROM cigarettes WHERE jour = '2026-12-01' LIMIT 1")->fetchColumn());
        egal('une cigarette retirée d\'un jour passé change le consommé', 44, semaine_courante()['consomme']);
        $refaire();
        $a('2026-12-03 09:00');
        demarrer_suivi('2026-12-03');
        assurer_plan();
        egal('jour 1 un jeudi : limite 56', 56, semaine_courante()['limite']);
        q("UPDATE reglages SET valeur = '0' WHERE cle = 'semaine_debut'"); reglages_oublier();
        egal('semaine qui commence le dimanche : fin le samedi 5 déc.', '2026-12-05', semaine_courante()['fin']);
        q("UPDATE reglages SET valeur = '1' WHERE cle = 'semaine_debut'"); reglages_oublier();
        $refaire();
        $a('2026-12-24 09:00');
        demarrer_suivi('2026-11-02');
        for ($i = 0; $i < 22; $i++) $fumer(jour_ajoute('2026-11-02', $i) . ' 10:00', 10 + $i % 3);
        $a('2026-12-24 09:00'); assurer_plan();
        $sp = semaines_passees(12);
        egal('semaines passées : la plus récente d\'abord, sans la semaine en cours', '2026-12-14', $sp[0]['debut']);
        egal('semaines passées : la semaine du 2 nov. a 7 jours et sa somme', [7, 76], [end($sp)['jours'], end($sp)['fumees']]);

        section('R13 corriger');
        $refaire();
        $a('2026-12-03 09:00');
        demarrer_suivi('2026-12-01');
        assurer_plan();
        $fumer('2026-12-03 08:00', 1);
        $cid = (int)q('SELECT id FROM cigarettes LIMIT 1')->fetchColumn();
        egal('heure dans le futur refusée', false, corriger_heure($cid, 15 * 60));
        egal('heure dans le futur : aucune écriture', t('2026-12-03 08:00'), ts_utc((string)q('SELECT ts FROM cigarettes WHERE id = ?', [$cid])->fetchColumn()));
        egal('heure passée acceptée', true, corriger_heure($cid, 7 * 60));
        $dcafe = (int)q("SELECT id FROM declencheurs WHERE nom = 'Café'")->fetchColumn();
        egal('déclencheur changé', [true, $dcafe], [corriger_declencheur($cid, $dcafe), (int)q('SELECT declencheur_id FROM cigarettes WHERE id = ?', [$cid])->fetchColumn()]);
        egal('déclencheur inconnu refusé', false, corriger_declencheur($cid, 99999));
        egal('remis à « Pas précisé »', [true, null], [corriger_declencheur($cid, null), q('SELECT declencheur_id FROM cigarettes WHERE id = ?', [$cid])->fetchColumn()]);

        section('R15 argent sur base');
        $refaire();
        $a('2026-12-06 09:00');
        demarrer_suivi('2026-11-30');
        for ($i = 0; $i < 7; $i++) $fumer(jour_ajoute('2026-11-30', $i) . ' 10:00', 14);
        $a('2026-12-06 11:00'); assurer_plan();
        $ra = resume_argent();
        egal('dimanche, 6 jours terminés à 14 et aujourd\'hui à 14 : semaine 58,80 $ dépensés (aujourd\'hui compris)', 5880, $ra['semaine']['depense']);
        egal('économie de la semaine : jours terminés seulement (6 × 3,60 $)', 2160, $ra['semaine']['economie']);
        egal('aujourd\'hui : économie possible 3,60 $', 360, $ra['aujourdhui']['possible']);
        $a('2026-12-07 09:00'); assurer_plan();
        $ra = resume_argent();
        egal('7 jours terminés à 14 : depuis le jour 1, 58,80 $ et 25,20 $', [5880, 2520], [$ra['depuis']['depense'], $ra['depuis']['economie']]);
        egal('somme des journées = total', array_sum(array_column(jours_termines(), 'depense')) + $ra['aujourdhui']['depense'], $ra['depuis']['depense']);
        egal('payé en achats sans achat : 0', 0, $ra['paye']);
        egal('pas de projection annuelle avant 14 jours', null, $ra['annee']['depense']);
        noter_achat(3, 1, 12000, '2026-12-07');
        egal('payé en achats : 120,00 $', 12000, resume_argent()['paye']);

        section('R19 fiches');
        $refaire();
        $fi = q('SELECT titre, texte, source_nom, source_url, actif FROM fiches_info ORDER BY ordre')->fetchAll();
        egal('5 fiches de départ', 5, count($fi));
        egal('toutes inactives (Marc les relit et les active)', [0], array_values(array_unique(array_map('intval', array_column($fi, 'actif')))));
        foreach ($fi as $x) {
            verifie('« ' . $x['titre'] . ' » : source en https', str_starts_with((string)$x['source_url'], 'https://') && $x['source_nom'] !== '');
            verifie('« ' . $x['titre'] . ' » : aucun dosage ni durée de traitement', !preg_match('~\\bmg\\b|milligramme|semaine|\\bjours?\\b|\\bmois\\b~iu', (string)$x['texte']));
            verifie('« ' . $x['titre'] . ' » : aucun « tu devrais »', !preg_match('~devrais|devriez|il faut~iu', (string)$x['texte']));
            verifie('« ' . $x['titre'] . ' » : finit par « Parles-en à ton pharmacien ou à ton médecin. »', str_ends_with((string)$x['texte'], 'Parles-en à ton pharmacien ou à ton médecin.'));
            verifie('« ' . $x['titre'] . ' » : 800 caractères au plus', mb_strlen((string)$x['texte']) <= 800);
        }
        verifie('fiche du coût : aucun chiffre de couverture', !preg_match('~\\d~u', (string)$fi[4]['texte']));
        q('UPDATE preparation_arret SET fait = 1');
        remise_a_zero();
        egal('remise à zéro : fiches et cases gardées, cases décochées', [5, 4, 0], [(int)q('SELECT COUNT(*) FROM fiches_info')->fetchColumn(), (int)q('SELECT COUNT(*) FROM preparation_arret')->fetchColumn(), (int)q('SELECT SUM(fait) FROM preparation_arret')->fetchColumn()]);
        egal('preparation_arret dans l\'export, pas dans TABLES_DONNEES', [true, false], [in_array('preparation_arret', TABLES_EXPORT, true), in_array('preparation_arret', TABLES_DONNEES, true)]);
        egal('fiches_info dans l\'export, pas dans la remise à zéro', [true, false], [in_array('fiches_info', TABLES_EXPORT, true), in_array('fiches_info', TABLES_DONNEES, true)]);

        section('R26 sur base');
        $refaire();
        $a('2026-12-02 09:00');
        demarrer_suivi('2026-12-01');
        $fumer('2026-12-01 10:00', 12);
        $a('2026-12-02 09:00'); assurer_plan();
        egal('dès la fin du jour 1 : « Première journée dans l\'objectif » obtenue', 1, (int)q("SELECT COUNT(*) FROM badges_obtenus o JOIN badges b ON b.id = o.badge_id WHERE b.type = 'serie' AND b.seuil = 1")->fetchColumn());
        q("UPDATE badges SET seuil = 99 WHERE type = 'serie' AND seuil = 1");
        verifier_badges();
        egal('une étape déjà obtenue reste obtenue', 1, (int)q("SELECT COUNT(*) FROM badges_obtenus o JOIN badges b ON b.id = o.badge_id WHERE b.type = 'serie' AND b.seuil = 99")->fetchColumn());

        section('R24 sur base');
        $refaire();
        $a('2026-12-01 09:00');
        demarrer_suivi('2026-11-24');
        for ($i = 0; $i < 7; $i++) { $fumer(jour_ajoute('2026-11-24', $i) . ' 08:00', 6); $fumer(jour_ajoute('2026-11-24', $i) . ' 14:00', 6); }
        $a('2026-12-01 12:00'); assurer_plan();
        $fumer('2026-12-01 08:30', 3);
        $a('2026-12-01 12:00');
        egal('moyenne à cette heure : 6 avant midi sur 7 jours', 6.0, moyenne_a_cette_heure());
        $m1 = message_du_jour();
        egal('3 à midi pour une habitude de 6 : « 3 de moins que d\'habitude »', ['habitude', 'À cette heure-ci, t\'en as 3 de moins que d\'habitude.', 3], [$m1['cle'], $m1['texte'], $m1['fumees']]);
        egal('même jour : même message', 'habitude', message_du_jour()['cle']);
        $a('2026-12-02 12:00'); assurer_plan();
        $fumer('2026-12-02 08:30', 3);
        $a('2026-12-02 12:00');
        verifie('lendemain, même état : un autre message', message_du_jour()['cle'] !== 'habitude', message_du_jour());
        $fumer('2026-12-02 12:00', 20);
        $a('2026-12-02 12:05');
        $m3 = message_du_jour();
        egal('dépassement : chiffres, puis une phrase du contexte', true, str_starts_with($m3['texte'], 'Aujourd\'hui : 23 sur 14.') && strlen($m3['texte']) > 30);

        /* ---------- fin des scénarios 1.1 ---------- */
        $GLOBALS['PUDPUFF_PDO'] = null;
        unset($GLOBALS['PUDPUFF_NOW']);
    } catch (Throwable $ex) {
        verifie('scénario sur base : ' . $ex->getMessage() . ' (' . basename($ex->getFile()) . ':' . $ex->getLine() . ')', false);
    } finally {
        $root->exec('DROP DATABASE IF EXISTS pudpuff_test');
    }
}

section('R46 : purge des exports');
$now46 = 1_800_000_000;
egal('seuls les fichiers de plus de 90 jours sont purgés', ['vieux.zip'], fichiers_a_purger(['vieux.zip' => $now46 - 91 * 86400, 'recent.zip' => $now46 - 89 * 86400], $now46, 90));
egal('rien à purger', [], fichiers_a_purger([], $now46, 90));

section('R45 : frein global');
egal('20 échecs, seuil 20 : pas de frein', 0, attente_globale(20, 1000, 20, 1010));
egal('21 échecs : 60 secondes après le dernier', 50, attente_globale(21, 1000, 20, 1010));
egal('21 échecs, une minute passée : on peut réessayer', 0, attente_globale(21, 1000, 20, 1060));
egal('aucun échec daté : pas de frein', 0, attente_globale(30, null, 20, 1010));

section('R40 : bornes des listes');
egal('70 000 cigarettes dans un format : refusé', 'de 0 à 65 535 au plus.', probleme_borne('int', '70000', 65535));
egal('65 535 : accepté', null, probleme_borne('int', '65535', 65535));
egal('nombre négatif : refusé', 'un nombre entier, sans signe.', probleme_borne('int', '-3', 32767));
egal('très long nombre : refusé sans débordement', 'de 0 à 32 767 au plus.', probleme_borne('int', '99999999999999999999999', 32767));
egal('texte trop long : refusé', '60 caractères au plus.', probleme_borne('texte', str_repeat('é', 61), 60));
egal('texte à la limite : accepté', null, probleme_borne('texte', str_repeat('é', 60), 60));
egal('montant mal écrit : refusé', 'un montant comme 12,50.', probleme_borne('prix', '12,5,0', null));
egal('« 100,00 » : accepté', null, probleme_borne('prix', '100,00', null));
egal('vide : accepté (le champ requis est vérifié à part)', null, probleme_borne('int', '', 5));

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
egal('le thème clair forcé et le clair automatique ont les mêmes couleurs', $auto, $force);
verifie('le bloc du thème clair n\'est pas vide', count($force) >= 15, count($force));

if ($echecs) { echo "$echecs échec(s) sur $cas essais.\n"; exit(1); }
echo "$cas essais, tous réussis.\n";
