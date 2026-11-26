<?php
declare(strict_types=1);

/*
 * Fonctions de calcul de Pu d'Puff! : pures (aucune base de données, aucun HTML, aucune heure système).
 * Testées par tests/run.php (plan, section 11.8). Toute règle de chiffres vit ici.
 *
 * Conventions :
 *  - jour logique : chaîne 'Y-m-d';
 *  - heures du jour : minutes depuis minuit (360 = 6 h);
 *  - argent : cents entiers. Le coût d'une cigarette n'est jamais stocké arrondi : on garde (prix en cents, nombre).
 */

/* ===================== Arrondis ===================== */

/** Division entière arrondie au plus proche, demi en s'éloignant de zéro (25 / 2 = 13, -25 / 2 = -13). Exacte, sans virgule flottante. */
function arrondi_div(int $num, int $den): int
{
    if ($den <= 0) throw new InvalidArgumentException('Dénominateur nul ou négatif.');
    $signe = $num < 0 ? -1 : 1;
    return $signe * intdiv(2 * abs($num) + $den, 2 * $den);
}

/** Arrondi au plus proche d'un nombre à virgule, demi vers le haut (12,5 donne 13). */
function arrondi(float $x): int
{
    return (int)round($x, 0, PHP_ROUND_HALF_UP);
}

/* ===================== Dates et jour logique (plan 3.1) ===================== */

function utc(): DateTimeZone
{
    static $z = null;
    return $z ??= new DateTimeZone('UTC');
}

/** Ajoute $n jours à une date 'Y-m-d' (calcul en UTC à midi : aucun effet des changements d'heure). */
function jour_ajoute(string $jour, int $n): string
{
    return (new DateTimeImmutable($jour . ' 12:00:00', utc()))->modify(($n >= 0 ? '+' : '') . $n . ' day')->format('Y-m-d');
}

/** Nombre de jours de $a à $b (positif si $b est après $a). */
function jours_entre(string $a, string $b): int
{
    $da = new DateTimeImmutable($a . ' 12:00:00', utc());
    $db = new DateTimeImmutable($b . ' 12:00:00', utc());
    return (int)round(($db->getTimestamp() - $da->getTimestamp()) / 86400);
}

/** Vrai si la chaîne est une date valide 'Y-m-d'. */
function date_valide(string $j): bool
{
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $j, utc());
    return $d !== false && $d->format('Y-m-d') === $j;
}

/**
 * Jour logique d'un instant : date locale de (heure locale moins l'heure de changement de journée).
 * Calcul sur l'heure affichée au mur : 3 h 59 compte dans la veille, 4 h 00 dans le jour même, même un jour de changement d'heure.
 */
function jour_logique(int $ts, string $tz, int $coupure): string
{
    $d = (new DateTimeImmutable('@' . $ts))->setTimezone(new DateTimeZone($tz));
    $min = (int)$d->format('G') * 60 + (int)$d->format('i');
    $date = $d->format('Y-m-d');
    return $min < $coupure ? jour_ajoute($date, -1) : $date;
}

/**
 * Jour logique avec l'historique des réglages (fuseau, coupure). Un changement vaut à partir de sa date d'effet.
 * $hist : liste triée par effet croissant de ['effet' => 'Y-m-d' ou '' (depuis toujours), 'tz' => ..., 'coupure' => minutes].
 */
function jour_logique_hist(int $ts, array $hist): string
{
    if ($hist === []) throw new InvalidArgumentException('Historique des fuseaux vide.');
    for ($i = count($hist) - 1; $i >= 0; $i--) {
        $h = $hist[$i];
        $j = jour_logique($ts, (string)$h['tz'], (int)$h['coupure']);
        if ($i === 0 || $h['effet'] === '' || $j >= $h['effet']) return $j;
    }
    return jour_logique($ts, (string)$hist[0]['tz'], (int)$hist[0]['coupure']);
}

/** Réglages (fuseau, coupure) en vigueur pour un jour logique donné. */
function fuseau_du_jour(string $jour, array $hist): array
{
    $r = $hist[0];
    foreach ($hist as $h) if ($h['effet'] === '' || $h['effet'] <= $jour) $r = $h;
    return $r;
}

/** Instant (UTC, secondes) d'une heure locale d'un jour logique. Les minutes peuvent dépasser 1440 (le lendemain). */
function instant_local(string $jour, int $minutes, string $tz): int
{
    $j = jour_ajoute($jour, intdiv($minutes, 1440));
    $m = $minutes % 1440;
    return (new DateTimeImmutable($j . ' 00:00:00', new DateTimeZone($tz)))->setTime(intdiv($m, 60), $m % 60)->getTimestamp();
}

/** Début (UTC) d'un jour logique : la date à l'heure de coupure, avec les réglages de ce jour-là. */
function debut_jour(string $jour, array $hist): int
{
    $f = fuseau_du_jour($jour, $hist);
    return instant_local($jour, (int)$f['coupure'], (string)$f['tz']);
}

/** Fin (UTC, exclue) d'un jour logique : le début du suivant. */
function fin_jour(string $jour, array $hist): int
{
    return debut_jour(jour_ajoute($jour, 1), $hist);
}

/** Durée réelle d'un jour logique en heures (23 ou 25 aux changements d'heure). */
function duree_jour_heures(string $jour, array $hist): float
{
    return (fin_jour($jour, $hist) - debut_jour($jour, $hist)) / 3600;
}

/** Durée d'éveil en minutes. Un coucher avant le lever (1 h) est le lendemain. */
function eveil_minutes(int $lever, int $coucher): int
{
    $d = $coucher - $lever;
    return $d <= 0 ? $d + 1440 : $d;
}

/** Contraintes de l'Administration (plan 3.1). Retourne un message d'erreur ou null. */
function probleme_horaire(int $lever, int $coucher, int $coupure): ?string
{
    if ($lever < 0 || $lever >= 1440 || $coucher < 0 || $coucher >= 1440 || $coupure < 0 || $coupure >= 1440) return 'Heure invalide.';
    if ($lever < $coupure) return 'L\'heure de lever doit être égale ou après l\'heure de changement de journée.';
    // Coucher dans la même journée logique : entre le lever et la coupure du lendemain
    $c = $coucher <= $lever ? $coucher + 1440 : $coucher;
    if ($c >= $coupure + 1440) return 'L\'heure de coucher doit être avant le changement de journée suivant.';
    return null;
}

/* ===================== Méthodes de réduction (plan 4) ===================== */

const METHODES = ['0', 'A', 'B', 'C', 'D', 'F', 'G', 'H'];

/** Méthode 0 : objectif fixe. */
function permis_0(array $p, int $k): int
{
    return max(0, (int)$p['max']);
}

/** Méthode A (et G, son préréglage avec N = 7) : moins une tous les N jours. */
function permis_a(array $p, int $k): int
{
    $n = max(1, (int)$p['n']);
    return max((int)$p['palier'], (int)$p['depart'] - intdiv($k, $n));
}

/** Méthode B : pourcentage par semaine, à partir de la valeur de départ non arrondie, baisse d'au moins 1. */
function permis_b(array $p, int $k): int
{
    $depart = (int)$p['depart'];
    $palier = (int)$p['palier'];
    $x = (float)$p['x'];
    $v = $depart;
    $s = intdiv($k, 7);
    for ($i = 1; $i <= $s && $v > $palier; $i++) {
        $v = max($palier, min($v - 1, arrondi($depart * ((1 - $x / 100) ** $i))));
    }
    return max($palier, $v);
}

/** Méthode C : date cible. $p : d0 (permis du jour d'activation), cible, t (jours jusqu'à la date cible, 1 ou plus). */
function permis_c(array $p, int $k): int
{
    $d0 = (int)$p['d0'];
    $cible = (int)$p['cible'];
    $t = max(1, (int)$p['t']);
    if ($k >= $t) return $cible;
    return max($cible, arrondi_div($d0 * $t - ($d0 - $cible) * $k, $t));
}

/** Méthode C : la date cible doit être après aujourd'hui. Retourne T ou null si refusée. */
function t_methode_c(string $aujourdhui, string $dateCible): ?int
{
    if (!date_valide($dateCible)) return null;
    $t = jours_entre($aujourdhui, $dateCible);
    return $t >= 1 ? $t : null;
}

/** Méthode D : intervalle de départ proposé = plancher(éveil / (permis moins 1)). */
function intervalle_depart_d(int $eveil, int $permis): int
{
    return $permis <= 1 ? $eveil : intdiv($eveil, $permis - 1);
}

/** Méthode D : intervalle du jour. Il arrête de grandir quand le palier est atteint. */
function intervalle_d(array $p, int $k, int $eveil): int
{
    $i = min((int)$p['max_int'], (int)$p['depart'] + (int)$p['ajout'] * $k);
    $palier = max(1, (int)$p['palier']);
    if ($palier > 1) $i = min($i, intdiv($eveil, $palier - 1));
    return max(1, $i);
}

/** Méthode D : permis = max(palier, plancher(éveil / intervalle) + 1). */
function permis_d(array $p, int $k, int $eveil): int
{
    return max(max(1, (int)$p['palier']), intdiv($eveil, intervalle_d($p, $k, $eveil)) + 1);
}

/** Méthode D : heure (UTC) de la prochaine permise. La première de la journée est permise au lever. */
function prochaine_permise_d(?int $derniereAujourdhui, int $intervalleMin, int $leverTs): int
{
    if ($derniereAujourdhui === null) return $leverTs;
    return max($leverTs, $derniereAujourdhui + $intervalleMin * 60);
}

/** Méthode F : permis = max(palier, départ moins plancher(k / N)), départ = somme des quantités des moments. */
function permis_f(array $p, int $k, int $depart): int
{
    $n = max(1, (int)$p['n']);
    return max((int)$p['palier'], $depart - intdiv($k, $n));
}

/**
 * Méthode F : ce qui reste permis par moment. On retire une cigarette à la fois au moment le plus facile
 * qui en a encore (difficulté croissante, puis ordre d'affichage). $moments : [['id','quantite','difficulte','ordre']].
 * Retourne [id => restant].
 */
function moments_restants(array $moments, int $retires): array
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
 * Méthode H : budget de cartouche. $reste : reste au matin. $jr : jours restants (date cible moins le jour).
 * $dernier : permis du dernier jour de la période, utilisé quand la date cible est dépassée.
 */
function permis_h(int $reste, int $jr, int $plafond, ?int $dernier = null): int
{
    if ($reste <= 0) return 0;
    if ($jr <= 0) return max(0, min($dernier ?? $plafond, $reste, $plafond));
    return max(0, min($plafond, intdiv($reste, $jr)));
}

/** Permis d'un jour actif selon la méthode. $ctx : eveil, depart_f, h (reste, jr, plafond, dernier) selon le cas. */
function permis_methode(string $m, array $p, int $k, array $ctx): int
{
    return match ($m) {
        '0' => permis_0($p, $k),
        'A' => permis_a($p, $k),
        'G' => permis_a(['n' => 7] + $p, $k),
        'B' => permis_b($p, $k),
        'C' => permis_c($p, $k),
        'D' => permis_d($p, $k, (int)$ctx['eveil']),
        'F' => permis_f($p, $k, (int)$ctx['depart_f']),
        'H' => isset($ctx['h']) && is_array($ctx['h'])
            ? permis_h((int)$ctx['h']['reste'], (int)$ctx['h']['jr'], (int)$ctx['h']['plafond'], isset($ctx['h']['dernier']) ? (int)$ctx['h']['dernier'] : null)
            : (int)($ctx['h_defaut'] ?? 0),
        default => throw new InvalidArgumentException('Méthode inconnue : ' . $m),
    };
}

/** Palier sous lequel la méthode ne descend pas (null pour H et 0). */
function palier_methode(string $m, array $p): ?int
{
    return match ($m) {
        'A', 'G', 'B', 'F' => (int)$p['palier'],
        'C' => (int)$p['cible'],
        'D' => max(1, (int)$p['palier']),
        default => null,
    };
}

/**
 * Ligne d'un jour du plan (plan 3.2 à 3.5 et 4.10).
 * $act : activation en vigueur ['id', 'methode', 'params'].
 * $prec : ligne de la veille ['permises', 'k', 'hist_id', 'pause', 'prolongation'] ou null.
 * $pause, $prolong : ce jour est un jour de pause ou de prolongation (k n'avance pas, le permis reste celui du dernier jour actif).
 * Retourne ['permises', 'k'].
 */
function ligne_jour(array $act, ?array $prec, bool $pause, bool $prolong, array $ctx): array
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
    $perm = permis_methode((string)$act['methode'], (array)$act['params'], $k, $ctx);
    // Le permis ne remonte jamais d'un jour à l'autre dans une même méthode, sauf sous H (le lousse est voulu)
    if ($meme && $act['methode'] !== 'H') $perm = min($perm, (int)$prec['permises']);
    return ['permises' => max(0, $perm), 'k' => $k];
}

/**
 * Aperçu du calendrier avant activation (plan 3.5) : jusqu'au palier final ou 120 jours, le plus court des deux.
 * Pour H : la période en cours si on fume exactement le permis chaque jour ($ctx['h'] : reste, jr, plafond).
 * Retourne [['jour', 'permises', 'intervalle' (D seulement)]].
 */
function apercu(string $methode, array $p, string $debut, array $ctx, int $max = 120): array
{
    $out = [];
    if ($methode === 'H') {
        $h = $ctx['h'];
        $reste = (int)$h['reste'];
        $jr = (int)$h['jr'];
        for ($i = 0; $i < $max && $jr - $i > 0; $i++) {
            $perm = permis_h($reste, $jr - $i, (int)$h['plafond']);
            $out[] = ['jour' => jour_ajoute($debut, $i), 'permises' => $perm];
            $reste -= $perm;
        }
        return $out;
    }
    $palier = palier_methode($methode, $p);
    $prec = null;
    for ($k = 0; $k < $max; $k++) {
        $perm = permis_methode($methode, $p, $k, $ctx);
        if ($prec !== null) $perm = min($perm, $prec);
        $ligne = ['jour' => jour_ajoute($debut, $k), 'permises' => $perm];
        if ($methode === 'D') $ligne['intervalle'] = intervalle_d($p, $k, (int)$ctx['eveil']);
        $out[] = $ligne;
        $prec = $perm;
        if ($methode === '0' || ($palier !== null && $perm <= $palier)) break;
    }
    return $out;
}

/** Date cible affichée de la méthode C : activation + T + jours de pause ou de prolongation. */
function date_cible_c(string $activation, int $t, int $joursInactifs): string
{
    return jour_ajoute($activation, $t + $joursInactifs);
}

/* ===================== Horaire planifié (plan 4.6) ===================== */

/** Heures prévues (minutes depuis minuit, modulo 24 h) pour n cigarettes entre le lever et le coucher. */
function horaire_planifie(int $n, int $lever, int $coucher): array
{
    if ($n <= 0) return [];
    if ($n === 1) return [$lever];
    $e = eveil_minutes($lever, $coucher);
    $h = [];
    for ($i = 0; $i < $n; $i++) $h[] = ($lever + arrondi_div($i * $e, $n - 1)) % 1440;
    return $h;
}

/** Prochaine heure libre : chaque cigarette notée consomme la plus ancienne heure encore libre. Null s'il n'en reste pas. */
function prochaine_heure(array $heures, int $fumees): ?int
{
    return $heures[$fumees] ?? null;
}

/* ===================== Cartouche et méthode H (plan 4.9, 6.5) ===================== */

/** Date cible d'une période : jour 1 + durée + jours de pause. */
function date_cible_periode(string $jour1, int $duree, int $joursPause): string
{
    return jour_ajoute($jour1, $duree + $joursPause);
}

/**
 * Décompte de cartouche pour l'écran. $fumees : toutes les cigarettes de la période jusqu'à maintenant.
 * Retourne reste, date cible, jours restants et N par jour (null si la date est atteinte).
 */
function decompte(int $budget, int $fumees, string $jour1, int $duree, int $joursPause, string $aujourdhui, ?float $moyenne = null): array
{
    $cible = date_cible_periode($jour1, $duree, $joursPause);
    $reste = $budget - $fumees;
    $jr = jours_entre($aujourdhui, $cible);
    return [
        'reste' => $reste,
        'cible' => $cible,
        'jours' => $jr,
        'par_jour' => $jr > 0 ? max(0, intdiv(max(0, $reste), $jr)) : null,
        'depasse' => $jr <= 0 ? -$jr : 0,
        // R01 : pourcentage utilisé, et date de fin au rythme moyen (null : moyenne à 0 ou inconnue)
        'pct' => $budget > 0 ? arrondi_div(max(0, $fumees) * 100, $budget) : 0,
        'fin_projetee' => fin_cartouche_projetee($reste, $aujourdhui, $moyenne),
    ];
}

/** Au rythme moyen, jour où la cartouche est vide : aujourd'hui + plafond(reste / moyenne). Null si la moyenne est nulle ou inconnue. */
function fin_cartouche_projetee(int $reste, string $aujourdhui, ?float $moyenne): ?string
{
    if ($moyenne === null || $moyenne <= 0) return null;
    return jour_ajoute($aujourdhui, (int)ceil(max(0, $reste) / $moyenne));
}

/** Budget et durée d'une nouvelle période : quantité × format. */
function nouvelle_periode(int $nbParFormat, int $quantite, int $dureeBase): array
{
    $q = max(1, $quantite);
    return ['budget' => $nbParFormat * $q, 'duree' => $dureeBase * $q];
}

/* ===================== Argent (plan 6) ===================== */

/** Montant de n cigarettes au coût (prix en cents / nombre de cigarettes de l'achat), arrondi au cent. */
function montant(int $n, int $prixCents, int $nbCigs): int
{
    return $nbCigs <= 0 ? 0 : arrondi_div($n * $prixCents, $nbCigs);
}

/**
 * Coût par cigarette d'un jour : le dernier achat fait ce jour-là ou avant, sinon le prix de cartouche en vigueur.
 * $achats : [['jour', 'id', 'prix_cents' (total payé), 'nb' (cigarettes de l'achat)]]. $prix : [['effet', 'prix_cents']] croissant.
 * Retourne ['prix' => cents, 'nb' => cigarettes].
 */
function cout_du_jour(string $jour, array $achats, array $prix, int $nbCartouche): array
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

/** Dépensé et économie d'une journée par rapport à la référence (clé interne « sauve », peut être négative). */
function argent_jour(int $fumees, int $reference, int $prix, int $nb): array
{
    return ['depense' => montant($fumees, $prix, $nb), 'sauve' => montant($reference - $fumees, $prix, $nb)];
}

/** R15 : dépensé et économie (par rapport à la référence) d'une liste de journées terminées. Sommes de montants déjà arrondis. */
function somme_argent(array $jours): array
{
    return ['depense' => array_sum(array_map(fn($j) => (int)$j['depense'], $jours)), 'economie' => array_sum(array_map(fn($j) => (int)$j['sauve'], $jours))];
}

/** R15 : projection sur un an d'une moyenne par jour (cents), null avant $minJours jours terminés. */
function projection_annuelle(array $montants, int $fenetre, int $nbTermines, int $minJours = 14): ?int
{
    if ($nbTermines < $minJours) return null;
    $m = moyenne_fenetre($montants, $fenetre);
    return $m === null ? null : (int)round($m * 365);
}

/** Format d'un montant en cents : « 1 314,00 $ », « moins 1,20 $ ». */
function argent(int $cents): string
{
    $s = number_format(abs($cents) / 100, 2, ',', "\u{202F}") . "\u{00A0}$";
    return $cents < 0 ? 'moins ' . $s : $s;
}

/** Moyenne des $fenetre dernières valeurs (moins s'il n'y en a pas assez, au moins 1). Null si aucune. */
function moyenne_fenetre(array $vals, int $fenetre): ?float
{
    $vals = array_values($vals);
    if ($vals === []) return null;
    $f = array_slice($vals, -max(1, $fenetre));
    return array_sum($f) / count($f);
}

/** Durée d'une cartouche au rythme moyen, une décimale. Null : durée indéfinie (moyenne à 0 ou aucune donnée). */
function duree_cartouche(int $nbCartouche, ?float $moyenne): ?float
{
    if ($moyenne === null || $moyenne <= 0) return null;
    return round($nbCartouche / $moyenne, 1);
}

/** Cible de durée d'une cartouche = nombre par cartouche / permis (null si permis à 0). */
function cible_duree_cartouche(int $nbCartouche, int $permis): ?float
{
    return $permis <= 0 ? null : round($nbCartouche / $permis, 1);
}

/** Projection : moyenne de l'économie par jour × 365 pour l'année, année / 12 pour le mois (cents). */
function projection(array $sauves, int $fenetre): ?array
{
    $m = moyenne_fenetre($sauves, $fenetre);
    if ($m === null) return null;
    $jour = (int)round($m);
    $annee = (int)round($m * 365);
    return ['jour' => $jour, 'annee' => $annee, 'mois' => arrondi_div($annee, 12)];
}

/** Stock estimé : achetées moins fumées depuis le premier achat, plus les ajustements, jamais sous 0. */
function stock_estime(int $achetees, int $fumeesDepuis, int $ajustements): int
{
    return max(0, $achetees - $fumeesDepuis + $ajustements);
}

/* ===================== Semaine et périodes (R01, R06, R07) ===================== */

/**
 * Premier jour de la semaine qui contient $jour. $debut : 1 = lundi, 0 = dimanche (réglage semaine_debut).
 * Les dates sont des jours logiques : la semaine va donc de lundi 4 h à lundi suivant 4 h.
 */
function lundi_de(string $jour, int $debut): string
{
    $w = (int)(new DateTimeImmutable($jour . ' 12:00:00', utc()))->format('w');
    return jour_ajoute($jour, -((($w - $debut) % 7 + 7) % 7));
}

/**
 * Résumé d'une période (semaine ou cartouche), même calcul pour les deux.
 * $jours : lignes ['fumees', 'permises', 'termine'] de la période jusqu'à aujourd'hui (aujourd'hui non terminé).
 * $joursAVenir : jours de la période après aujourd'hui, estimés à $objectifAVenir (l'objectif d'aujourd'hui).
 * $moyenneSecours : moyenne habituelle, utilisée pour la projection s'il n'y a encore aucun jour terminé.
 * Retourne limite, consomme, reste, pct (0 si limite à 0), par_jour (plancher, jamais sous 0), jours_restants, projection.
 * La projection ne descend jamais sous ce qui est déjà fumé.
 */
function resume_periode(array $jours, int $joursAVenir, int $objectifAVenir, ?float $moyenneSecours): array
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
    $proj = $consTermines + arrondi($moy * $nonTermines);
    return [
        'limite' => $limite,
        'consomme' => $consomme,
        'reste' => $reste,
        'pct' => $limite > 0 ? arrondi_div($consomme * 100, $limite) : 0,
        'par_jour' => $nonTermines > 0 ? intdiv(max(0, $reste), $nonTermines) : 0,
        'jours_restants' => $nonTermines,
        'projection' => max($consomme, $proj),
        // R24 : avance sur les jours terminés de la période (objectifs moins fumées), et leur nombre
        'avance' => $permTermines - $consTermines,
        'jours_termines' => $nTermines,
    ];
}

/* ===================== Messages calculés (R24) ===================== */

/**
 * Gabarits des messages calculés. Chacun ne sert que si son chiffre est vrai et favorable ou neutre.
 * Aucune comparaison défavorable n'existe (« plus que d'habitude » n'existe pas).
 */
const GABARITS_MESSAGES = [
    'depassement' => 'Aujourd\'hui : {f} sur {p}.',
    'pile' => 'Pile sur ton objectif : {p} sur {p}.',
    'envies' => '{n} battue{s} aujourd\'hui.',
    'habitude' => 'À cette heure-ci, t\'en as {n} de moins que d\'habitude.',
    'hier' => 'Hier : {hf} sur {hp}, dans l\'objectif.',
    'semaine' => 'Semaine : {c} sur {l}, t\'as de l\'avance.',
    'regularite' => '{ok} jours sur {n} dans l\'objectif.',
];

/**
 * R24 : messages candidats, du plus prioritaire au moins prioritaire. Chaque élément : ['cle', 'texte', 'phrase' (contexte de la
 * table de phrases à ajouter, ou null)]. $c : fumees, permises, moy_heure (moyenne des 7 derniers jours à cette heure, ou null),
 * hier (['fumees', 'permises'] ou null), semaine (résumé de la semaine ou null), regularite ([dans, comptés]), envies (battues
 * aujourd'hui), minute (heure locale en minutes).
 */
function messages_candidats(array $c): array
{
    $f = (int)$c['fumees']; $p = (int)$c['permises'];
    $trop = $f > $p;
    $g = fn(string $k, array $v) => strtr(GABARITS_MESSAGES[$k], $v);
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

/** R24 : le premier candidat dont la clé diffère de celle d'hier (pas deux jours de suite le même message). */
function choisir_message(array $candidats, ?string $cleHier): ?array
{
    foreach ($candidats as $m) if ($m['cle'] !== $cleHier) return $m;
    return $candidats[0] ?? null;
}

/**
 * Regroupe des journées par semaine. $jours : lignes chronologiques ['jour', 'fumees', 'permises', ...].
 * Retourne, dans l'ordre, ['debut', 'fumees', 'permises', 'jours', 'partielle' (moins de 7 jours)].
 * La somme des semaines égale toujours la somme des jours.
 */
function agreger_par_semaine(array $jours, int $debut): array
{
    $out = [];
    foreach ($jours as $j) {
        $l = lundi_de((string)$j['jour'], $debut);
        $out[$l] ??= ['debut' => $l, 'fumees' => 0, 'permises' => 0, 'jours' => 0, 'partielle' => true];
        $out[$l]['fumees'] += (int)$j['fumees'];
        $out[$l]['permises'] += (int)$j['permises'];
        $out[$l]['jours']++;
    }
    foreach ($out as &$s) $s['partielle'] = $s['jours'] < 7;
    unset($s);
    return array_values($out);
}

/** Moyenne mobile : pour chaque position, moyenne des $n dernières valeurs (moins au début de la série). */
function moyenne_mobile(array $vals, int $n): array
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

/** R07 : les $n semaines complètes (7 jours) au total le plus bas. En cas d'égalité, la plus ancienne d'abord. */
function meilleures_semaines(array $semaines, int $n = 3): array
{
    $c = array_values(array_filter($semaines, fn($s) => (int)$s['jours'] === 7));
    usort($c, fn($a, $b) => [(int)$a['fumees'], $a['debut']] <=> [(int)$b['fumees'], $b['debut']]);
    return array_slice($c, 0, $n);
}

/** R07 : moyenne par jour de la semaine. Retourne [w => ['moyenne', 'n']] avec w de 0 (dimanche) à 6 (samedi), jours présents seulement. */
function moyenne_par_jour_semaine(array $jours): array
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

/** R07 : meilleure moyenne sur 7 jours de suite (jours terminés chronologiques). Null s'il y en a moins de 7. */
function meilleure_moyenne_7(array $jours): ?array
{
    $j = array_values($jours);
    if (count($j) < 7) return null;
    $somme = 0; $best = null;
    foreach ($j as $i => $x) {
        $somme += (int)$x['fumees'];
        if ($i >= 7) $somme -= (int)$j[$i - 7]['fumees'];
        if ($i >= 6 && ($best === null || $somme < $best['somme'])) $best = ['somme' => $somme, 'fin' => $x['jour']];
    }
    return ['moyenne' => $best['somme'] / 7, 'fin' => $best['fin'], 'debut' => jour_ajoute($best['fin'], -6)];
}

/* ===================== Séries et badges (plan 8) ===================== */

/** Série : jours terminés de suite (en partant du plus récent) où fumées ≤ permises. $jours chronologiques. */
function serie(array $jours): int
{
    $n = 0;
    for ($i = count($jours) - 1; $i >= 0; $i--) {
        if ((int)$jours[$i]['fumees'] > (int)$jours[$i]['permises']) break;
        $n++;
    }
    return $n;
}

/** Régularité (R27) : [jours dans l'objectif, jours comptés] sur les $n derniers jours terminés. Une mauvaise journée n'efface rien. */
function regularite(array $jours, int $n = 7): array
{
    $f = array_slice(array_values($jours), -max(1, $n));
    $ok = 0;
    foreach ($f as $j) if ((int)$j['fumees'] <= (int)$j['permises']) $ok++;
    return [$ok, count($f)];
}

/** Plus longue série. */
function meilleure_serie(array $jours): int
{
    $best = 0; $cur = 0;
    foreach ($jours as $j) {
        $cur = (int)$j['fumees'] <= (int)$j['permises'] ? $cur + 1 : 0;
        $best = max($best, $cur);
    }
    return $best;
}

/**
 * Badges atteints. $jours : jours terminés chronologiques ['jour', 'fumees', 'permises', 'sauve'].
 * $defs : [['id', 'type', 'seuil']] ; types : serie, cartouche, sauve, palier, zero, baisse (R26), periode (R26).
 * $periodes : cartouches fermées ['jour1', 'duree', 'ferme_le'] (type periode).
 * Retourne [id => jour où il est atteint].
 */
function badges_atteints(array $jours, array $defs, int $nbCartouche, ?int $permisDepart, array $periodes = []): array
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
                // Premier jour où l'objectif est à (100 moins seuil) % de celui du départ ou moins. Calcul en entiers.
                foreach ($jours as $j) {
                    if ($permisDepart !== null && $permisDepart > 0 && $seuil > 0 && (int)$j['permises'] * 100 <= $permisDepart * (100 - $seuil)) { $quand = $j['jour']; break; }
                }
                break;
            case 'periode':
                // Une cartouche fermée dont la durée réelle atteint sa durée cible : obtenue le jour de sa fermeture
                $ok = array_filter($periodes, fn($p) => $p['ferme_le'] !== null && jours_entre((string)$p['jour1'], (string)$p['ferme_le']) >= (int)$p['duree']);
                usort($ok, fn($a, $b) => strcmp((string)$a['ferme_le'], (string)$b['ferme_le']));
                if ($ok) $quand = (string)$ok[0]['ferme_le'];
                break;
        }
        if ($quand !== null) $out[$id] = $quand;
    }
    return $out;
}

/** Écart : jour terminé où fumées > permises. */
function est_ecart(int $fumees, int $permises): bool
{
    return $fumees > $permises;
}

/* ===================== Saisie ===================== */

/** Identifiant d'événement créé sur le téléphone (UUID). */
function uuid_valide(string $u): bool
{
    return (bool)preg_match('~^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$~', $u);
}

/** Heure retenue pour un événement : celle du téléphone, ramenée à celle du serveur si elle est dans le futur. */
function heure_evenement(int $tsTelephone, int $tsServeur): int
{
    return min($tsTelephone, $tsServeur);
}

/** Prix tapé (« 16,25 », « 120 $ », « 1 024,95 ») en cents. Null si vide, false si invalide. */
function prix_en_cents(mixed $s): int|false|null
{
    $t = trim((string)$s);
    if ($t === '') return null;
    $t = str_replace(['$', ' ', "\u{00A0}", "\u{202F}"], '', $t);
    $t = str_replace(',', '.', $t);
    if (!preg_match('~^(\d{1,6})(?:\.(\d{1,2}))?$~', $t, $m)) return false;
    return (int)$m[1] * 100 + (int)str_pad($m[2] ?? '0', 2, '0');
}

/**
 * R46 : fichiers à purger. $mtimes : [nom => date de modification]. Garde ceux de moins de $jours jours.
 * @return list<string>
 */
function fichiers_a_purger(array $mtimes, int $maintenant, int $jours): array
{
    $limite = $maintenant - $jours * 86400;
    $out = [];
    foreach ($mtimes as $nom => $t) if ((int)$t < $limite) $out[] = (string)$nom;
    sort($out);
    return $out;
}

/**
 * R45 : frein global de la connexion par mot de passe. $echecs : échecs des 15 dernières minutes, toutes adresses;
 * $dernier : horodatage du dernier échec. Au-delà du seuil, 60 secondes d'attente après le dernier échec.
 * Retourne les secondes à attendre (0 : on peut essayer).
 */
function attente_globale(int $echecs, ?int $dernier, int $seuil, int $maintenant): int
{
    if ($echecs <= $seuil || $dernier === null) return 0;
    return max(0, $dernier + 60 - $maintenant);
}

/**
 * R40 : problème de borne d'une valeur saisie dans une liste de l'Administration, null si la valeur est acceptable.
 * $type : int, prix, texte (les autres types sont bornés par leur liste de choix). Une valeur vide est acceptée
 * (le premier champ requis est vérifié à part).
 */
function probleme_borne(string $type, string $brut, ?int $max): ?string
{
    $v = trim($brut);
    if ($v === '') return null;
    if ($type === 'int') {
        if (!preg_match('~^\d+$~', $v)) return 'un nombre entier, sans signe.';
        if ($max !== null && (strlen(ltrim($v, '0')) > 12 || (int)$v > $max)) return 'de 0 à ' . number_format($max, 0, ',', ' ') . ' au plus.';
        return null;
    }
    if ($type === 'prix') return prix_en_cents($v) === false ? 'un montant comme 12,50.' : null;
    if ($type === 'texte' && $max !== null && mb_strlen($v) > $max) return $max . ' caractères au plus.';
    return null;
}

/** « 06:30 » en minutes depuis minuit, null si invalide. */
function hm_en_minutes(string $s): ?int
{
    if (!preg_match('~^([01]?\d|2[0-3])[:h]([0-5]\d)$~', trim($s), $m)) return null;
    return (int)$m[1] * 60 + (int)$m[2];
}

/** Minutes depuis minuit en « 6 h 30 ». */
function minutes_hm(int $m): string
{
    $m = (($m % 1440) + 1440) % 1440;
    return intdiv($m, 60) . ' h ' . str_pad((string)($m % 60), 2, '0', STR_PAD_LEFT);
}
