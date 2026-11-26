<?php
declare(strict_types=1);
// Progrès (plan 6.4 et 8) : argent, graphiques, séries, badges, cartouches, étapes santé.

/** Vrai si un palier final à 0 est choisi (méthode en vigueur ou prévue, ou réglage). */
function palier_zero_choisi(): bool
{
    if (reglage('palier_final') === '0') return true;
    foreach ([activation_pour(aujourdhui()), activation_prevue()] as $a) {
        if ($a && palier_methode((string)$a['methode'], (array)$a['params']) === 0) return true;
    }
    return false;
}

if ($chemin === '/progres') {
    $jours = jours_termines();
    $fen = max(1, reglage_int('fenetre_moyenne'));
    $nbC = reglage_int('nb_cartouche');
    $totSauve = array_sum(array_column($jours, 'sauve'));
    $totDepense = array_sum(array_column($jours, 'depense'));
    $ref = reglage_int('reference');
    $reg = regularite($jours, 7);
    $serie = serie($jours);
    $evitees = array_sum(array_map(fn($j) => $j['reference'] - $j['fumees'], $jours));
    $moy = moyenne_fenetre(array_column($jours, 'fumees'), $fen);
    $duree = duree_cartouche($nbC, $moy);
    $proj = projection(array_column($jours, 'sauve'), $fen);
    $auj = ligne_plan(aujourdhui());
    $cible = cible_duree_cartouche($nbC, (int)($auj['permises'] ?? 0));

    $h = '<section class="bloc tete-progres"><h1>Tes progrès</h1>';
    if ($jours === []) $h .= '<p class="vide">Les chiffres apparaissent après ta première journée terminée.</p>';
    $h .= '<dl class="chiffres-cles">'
        . '<div><dt>Dépensé depuis le début</dt><dd>' . e(argent($totDepense)) . '</dd></div>'
        . '<div><dt>Économie par rapport à avant</dt><dd>' . e(argent($totSauve)) . '</dd><dd class="petit">par rapport à ' . e(pluriel($ref, 'cigarette', 'cigarettes')) . ' par jour</dd></div>'
        . '<div><dt>Cigarettes évitées</dt><dd>' . e((string)$evitees) . '</dd><dd class="petit">par rapport à ' . e((string)$ref) . ' par jour</dd></div>'
        . '<div><dt>Dans l\'objectif</dt><dd>' . e($reg[0] . ' sur ' . $reg[1]) . '</dd><dd class="petit">' . e($reg[1] <= 1 ? 'jour terminé' : 'derniers jours') . '</dd></div>'
        . ($serie >= 2 ? '<div><dt>Série en cours</dt><dd>' . e(pluriel($serie, 'jour', 'jours')) . '</dd></div>' : '')
        . (meilleure_serie($jours) >= 1 ? '<div><dt>Meilleure série</dt><dd>' . e(pluriel(meilleure_serie($jours), 'jour', 'jours')) . '</dd></div>' : '')
        . '</dl></section>';

    // R01 : la semaine en cours et les 12 dernières semaines
    $sc = semaine_courante();
    $h .= '<section class="bloc"><h2>Cette semaine</h2>'
        . '<p class="gros">' . e($sc['consomme'] . ' sur ' . $sc['limite']) . '</p>'
        . '<meter min="0" max="' . max(1, $sc['limite']) . '" value="' . min(max(1, $sc['limite']), $sc['consomme']) . '"></meter>'
        . '<p>' . ($sc['reste'] >= 0 ? 'Il en reste ' . e((string)$sc['reste']) . ' pour la semaine'
            . ($sc['jours_restants'] > 0 ? ', soit ' . e(pluriel($sc['par_jour'], 'par jour', 'par jour')) . ' en moyenne' : '') . '.'
            : e(pluriel(-$sc['reste'], 'de plus que la limite de la semaine', 'de plus que la limite de la semaine')) . '.')
        . ' Au rythme actuel, la semaine finirait autour de ' . e((string)$sc['projection']) . '.</p>'
        . '<p class="petit">Du ' . e(date_fr($sc['debut'])) . ' au ' . e(date_fr($sc['fin'])) . '. La limite est la somme de tes objectifs de chaque jour.</p>';
    $passees = semaines_passees(12);
    if ($passees) {
        $h .= '<details class="element"><summary>Les semaines d\'avant</summary><table class="tableau"><thead><tr><th>Semaine du</th><th>Fumées</th><th>Limite</th><th>Écart</th></tr></thead><tbody>';
        foreach ($passees as $s) {
            $h .= '<tr><td>' . e(date_fr($s['debut'])) . ($s['partielle'] ? ' <small>(partielle)</small>' : '') . '</td><td>' . $s['fumees'] . '</td><td>' . $s['permises'] . '</td><td>' . e(($s['ecart'] > 0 ? '+' : '') . $s['ecart']) . '</td></tr>';
        }
        $h .= '</tbody></table></details>';
    }
    $h .= '</section>';

    $h .= '<section class="bloc"><h2>Ta cartouche</h2><p>Au rythme des ' . e(pluriel(min($fen, max(1, count($jours))), 'derniers jours', 'derniers jours')) . ', ta cartouche dure '
        . ($duree === null ? '<strong>une durée indéfinie</strong>' : '<strong>' . e(number_format($duree, 1, ',', ' ')) . ' jours</strong>')
        . '. Ton objectif d\'aujourd\'hui la fait durer ' . ($cible === null ? 'indéfiniment' : e(number_format($cible, 1, ',', ' ')) . ' jours') . '.</p>';
    if ($proj) {
        $h .= '<p>Projection de l\'économie à ce rythme : ' . e(argent($proj['mois'])) . ' par mois, ' . e(argent($proj['annee'])) . ' par année.</p>';
    }
    $h .= '</section>';

    $obj = q('SELECT nom, montant_cents FROM objectif_epargne WHERE id = 1 AND actif = 1')->fetch();
    if ($obj && (int)$obj['montant_cents'] > 0) {
        $m = (int)$obj['montant_cents'];
        $h .= '<section class="bloc"><h2>' . e($obj['nom']) . '</h2><progress max="' . $m . '" value="' . max(0, min($m, $totSauve)) . '"></progress>'
            . '<p>Économie accumulée : ' . e(argent(max(0, $totSauve))) . ' sur ' . e(argent($m)) . '</p><p class="petit">Estimation : l\'argent ne se met pas de côté tout seul.</p></section>';
    }

    // R06 : tendances sur 30, 90 ou 365 jours. 30 jours : par jour, avec la moyenne mobile sur 7 jours. 90 et 365 : par semaine.
    $fenetres = [30, 90, 365];
    $g = (int)($_GET['fenetre'] ?? 0);
    if (!in_array($g, $fenetres, true)) $g = in_array(reglage_int('fenetre_graphique'), $fenetres, true) ? reglage_int('fenetre_graphique') : 30;
    $derniers = array_slice($jours, -$g);
    $choix = implode('', array_map(fn($f) => '<a href="/progres?fenetre=' . $f . '#tendances"' . ($f === $g ? ' aria-current="true"' : '') . '>' . $f . ' jours</a>', $fenetres));
    $h .= '<section class="bloc" id="tendances"><h2>Tendance</h2><nav class="onglets" aria-label="Période du graphique">' . $choix . '</nav>';
    if ($g === 30) {
        $h .= barres(array_column($derniers, 'fumees'), array_column($derniers, 'permises'), 'Fumées et objectif par jour, ' . count($derniers) . ' derniers jours', array_map(fn($j) => date_fr($j['jour']), $derniers), moyenne_mobile(array_column($derniers, 'fumees'), 7))
            . '<p class="legende"><span class="l-b">fumées</span><span class="l-lim">objectif</span><span class="l-moy">moyenne sur 7 jours</span><span class="l-trop">au-dessus</span></p>';
    } else {
        $sem = agreger_par_semaine($derniers, semaine_debut());
        $h .= barres(array_column($sem, 'fumees'), array_column($sem, 'permises'), 'Fumées et limite par semaine', array_map(fn($s) => 'sem. du ' . date_fr($s['debut']) . ($s['partielle'] ? ' (partielle)' : ''), $sem))
            . '<p class="legende"><span class="l-b">fumées de la semaine</span><span class="l-lim">limite de la semaine</span><span class="l-trop">au-dessus</span></p>'
            . '<p class="petit">' . e(pluriel(count($sem), 'semaine', 'semaines')) . '. Une semaine partielle (début ou fin de la période) a moins de 7 jours.</p>';
    }
    $h .= '</section>';

    // R07 : les bons coups, seulement après 14 jours terminés
    if (count($jours) >= 14) {
        $noms = ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'];
        $h .= '<section class="bloc"><h2>Tes bons coups</h2>';
        $ms = meilleures_semaines(agreger_par_semaine($jours, semaine_debut()), 3);
        if ($ms) {
            $h .= '<h3>Tes meilleures semaines</h3><ul class="liste-simple">';
            foreach ($ms as $s) $h .= '<li>Semaine du ' . e(date_fr($s['debut'])) . ' : ' . e(pluriel((int)$s['fumees'], 'cigarette', 'cigarettes')) . '</li>';
            $h .= '</ul>';
        }
        $m7 = meilleure_moyenne_7($jours);
        if ($m7) $h .= '<p>Ta meilleure moyenne sur 7 jours : <strong>' . e(number_format($m7['moyenne'], 1, ',', ' ')) . ' par jour</strong>, du ' . e(date_fr($m7['debut'])) . ' au ' . e(date_fr($m7['fin'])) . '.</p>';
        $pj = moyenne_par_jour_semaine($jours);
        $ordre = semaine_debut() === 1 ? [1, 2, 3, 4, 5, 6, 0] : [0, 1, 2, 3, 4, 5, 6];
        $min = $pj ? min(array_column($pj, 'moyenne')) : null;
        $h .= '<h3>Par jour de la semaine</h3><table class="tableau"><tbody>';
        foreach ($ordre as $w) {
            if (!isset($pj[$w])) continue;
            $h .= '<tr' . ($pj[$w]['moyenne'] == $min ? ' class="leger"' : '') . '><td>' . e(ucfirst($noms[$w])) . '</td><td>' . e(number_format($pj[$w]['moyenne'], 1, ',', ' ')) . ' en moyenne</td></tr>';
        }
        $h .= '</tbody></table><p class="petit">En gras : ta journée la plus légère.</p></section>';
    }

    $depuis = $derniers ? $derniers[0]['jour'] : aujourdhui();
    $heures = array_fill(0, 24, 0);
    foreach (q('SELECT ts FROM cigarettes WHERE supprimee = 0 AND jour >= ?', [$depuis])->fetchAll() as $c) {
        $heures[intdiv(minutes_locales(ts_utc((string)$c['ts'])), 60)]++;
    }
    $h .= '<section class="bloc"><h2>Les heures où tu fumes le plus</h2>' . barres($heures, null, 'Cigarettes par heure', array_map(fn($i) => $i . ' h', range(0, 23))) . '</section>';

    $dec = q('SELECT COALESCE(d.nom, \'Pas précisé\') AS nom, COUNT(*) AS n FROM cigarettes c LEFT JOIN declencheurs d ON d.id = c.declencheur_id WHERE c.supprimee = 0 AND c.jour >= ? GROUP BY nom ORDER BY n DESC', [$depuis])->fetchAll();
    $tot = max(1, array_sum(array_column($dec, 'n')));
    $h .= '<section class="bloc"><h2>Déclencheurs</h2>';
    if (!$dec) $h .= '<p class="vide">Rien de noté encore.</p>';
    else {
        $h .= '<ul class="repartition">';
        foreach ($dec as $d) $h .= '<li><span>' . e($d['nom']) . '</span><progress max="' . $tot . '" value="' . (int)$d['n'] . '"></progress><span>' . (int)$d['n'] . '</span></li>';
        $h .= '</ul>';
    }
    $h .= '</section>';

    $env = q("SELECT jour, SUM(resultat = 'resistee') AS ok, SUM(resultat = 'pas_resistee') AS non FROM envies WHERE jour >= ? GROUP BY jour ORDER BY jour DESC LIMIT 14", [$depuis])->fetchAll();
    $h .= '<section class="bloc"><h2>Envies</h2>';
    if (!$env) $h .= '<p class="vide">Aucune envie notée. Les boutons « J\'ai une envie » et « J\'ai résisté » les ajoutent ici.</p>';
    else {
        $h .= '<table class="tableau"><thead><tr><th>Jour</th><th>Résistées</th><th>Pas résistées</th></tr></thead><tbody>';
        foreach ($env as $x) $h .= '<tr><td>' . e(date_fr((string)$x['jour'])) . '</td><td>' . (int)$x['ok'] . '</td><td>' . (int)$x['non'] . '</td></tr>';
        $h .= '</tbody></table>';
    }
    $h .= '</section>';

    $zeroOk = array_filter($jours, fn($j) => $j['fumees'] === 0 && $j['zero_confirme']);
    $zeroNon = array_filter($jours, fn($j) => $j['fumees'] === 0 && !$j['zero_confirme']);
    $h .= '<section class="bloc"><h2>Journées à zéro</h2><p>' . e(pluriel(count($zeroOk), 'journée confirmée', 'journées confirmées')) . ', ' . e(pluriel(count($zeroNon), 'journée sans saisie', 'journées sans saisie')) . '.</p>';
    if ($zeroNon) {
        $h .= '<p class="petit">Une journée sans saisie compte comme zéro. Si c\'est un oubli, corrige-la :</p><ul class="liste-simple">';
        foreach (array_slice(array_reverse($zeroNon), 0, 10) as $j) $h .= '<li>' . e(date_fr($j['jour'], true)) . ' <a href="/plus/corriger?jour=' . e($j['jour']) . '">Corriger</a> <a href="/?bilan=' . e($j['jour']) . '">Confirmer zéro</a></li>';
        $h .= '</ul>';
    }
    $h .= '</section>';

    $per = q('SELECT jour1, duree, ferme_le, budget FROM periodes_cartouche ORDER BY jour1 DESC, id DESC LIMIT 12')->fetchAll();
    $h .= '<section class="bloc"><h2>Tes cartouches</h2>';
    if (!$per) $h .= '<p class="vide">Note ta prochaine cartouche dans « Achats » pour suivre sa durée.</p>';
    else {
        $h .= '<table class="tableau"><thead><tr><th>Achetée le</th><th>Durée réelle</th><th>Cible</th></tr></thead><tbody>';
        foreach ($per as $p) {
            $reel = $p['ferme_le'] ? pluriel(jours_entre((string)$p['jour1'], (string)$p['ferme_le']), 'jour', 'jours') : 'en cours (' . pluriel(jours_entre((string)$p['jour1'], aujourdhui()) + 1, 'jour', 'jours') . ')';
            $h .= '<tr><td>' . e(date_fr((string)$p['jour1'])) . '</td><td>' . e($reel) . '</td><td>' . e(pluriel((int)$p['duree'], 'jour', 'jours')) . '</td></tr>';
        }
        $h .= '</tbody></table>';
    }
    $h .= '</section>';

    $b = q('SELECT b.id, b.nom, b.description, o.jour FROM badges b LEFT JOIN badges_obtenus o ON o.badge_id = b.id WHERE b.actif = 1 OR o.badge_id IS NOT NULL ORDER BY b.ordre, b.id')->fetchAll();
    $h .= '<section class="bloc"><h2>Étapes</h2><ul class="badges">';
    foreach ($b as $x) {
        $h .= '<li class="' . ($x['jour'] ? 'obtenu' : '') . '"><strong>' . e($x['nom']) . '</strong><span>' . e($x['description']) . '</span>'
            . ($x['jour'] ? '<em>Obtenu le ' . e(date_fr((string)$x['jour'])) . '</em>' : '') . '</li>';
    }
    $h .= '</ul></section>';

    if (palier_zero_choisi()) {
        $et = q('SELECT delai_minutes, delai_texte, texte, source_url FROM etapes_sante ORDER BY delai_minutes, ordre')->fetchAll();
        $der = q('SELECT MAX(ts) FROM cigarettes WHERE supprimee = 0')->fetchColumn();
        $depuisMin = $der ? intdiv(maintenant() - ts_utc((string)$der), 60) : 0;
        $h .= '<section class="bloc"><h2>Le jour où tu arrêtes</h2>';
        if (!$et) $h .= '<p class="vide">Les étapes santé ne sont pas encore remplies. Elles s\'ajoutent dans l\'Administration, avec leur source.</p>';
        else {
            $h .= '<ul class="etapes">';
            foreach ($et as $x) {
                $h .= '<li class="' . ($der && $depuisMin >= (int)$x['delai_minutes'] ? 'atteinte' : '') . '"><strong>' . e($x['delai_texte']) . '</strong> ' . e($x['texte'])
                    . ' <a class="source" href="' . e($x['source_url']) . '" rel="noopener noreferrer" target="_blank">Source</a></li>';
            }
            $h .= '</ul>';
        }
        $h .= '</section>';
    }
    page('Progrès', $h, '/progres');
}
