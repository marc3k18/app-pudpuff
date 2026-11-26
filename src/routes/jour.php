<?php
declare(strict_types=1);
// Écran principal (plan 5), état du jour pour le hors ligne (plan 11.4), file d'événements, jour 1, écart, bilan du soir.

/** État complet du jour, utilisé par l'écran et gardé en cache par le téléphone pour le hors ligne. */
function etat_jour(): array
{
    $auj = aujourdhui();
    $l = ligne_plan($auj);
    $permises = $l ? (int)$l['permises'] : 0;
    $cigs = q('SELECT uuid, ts, declencheur_id, moment_id FROM cigarettes WHERE jour = ? AND supprimee = 0 ORDER BY ts, id', [$auj])->fetchAll();
    $liste = array_map(fn($c) => ['uuid' => $c['uuid'], 'ts' => ts_utc((string)$c['ts']) * 1000,
        'declencheur_id' => $c['declencheur_id'] === null ? null : (int)$c['declencheur_id'], 'moment_id' => $c['moment_id'] === null ? null : (int)$c['moment_id']], $cigs);
    $fumees = count($liste);
    $f = fuseau_du_jour($auj, fuseaux_hist());
    $lever = reglage_int('lever_min');
    $coucher = reglage_int('coucher_min');
    $etat = [
        'jour' => $auj, 'jour_txt' => date_fr($auj, true),
        'fumees' => $fumees, 'permises' => $permises,
        'methode' => $l['methode'] ?? '0', 'pause' => (bool)($l['pause'] ?? false), 'prolongation' => (bool)($l['prolongation'] ?? false),
        'cigs' => $liste,
        'tz' => $f['tz'], 'coupure' => (int)$f['coupure'], 'lever' => $lever, 'coucher' => $coucher,
        'debut_ts' => debut_jour($auj, fuseaux_hist()) * 1000, 'fin_ts' => fin_jour($auj, fuseaux_hist()) * 1000,
        'lever_ts' => instant_du_jour($auj, $lever) * 1000,
        'double_tap_s' => max(1, reglage_int('double_tap_s')),
        'question' => reglage('question_declencheur') === '1',
        'question_s' => max(3, min(60, reglage_int('question_secondes') ?: 10)),
        'minuteur_min' => max(1, reglage_int('minuteur_min')),
        'serveur_ts' => maintenant() * 1000,
    ];
    $c = cout_jour($auj);
    // R33 : dépensé des jours terminés de la semaine; le téléphone y ajoute la journée en cours, en direct
    $etat['argent'] = ['prix' => $c['prix'], 'nb' => $c['nb'], 'reference' => (int)($l['reference'] ?? reglage_int('reference')), 'semaine_cents' => resume_argent()['semaine']['termines']];
    $etat['d'] = ($l && $l['methode'] === 'D') ? ['intervalle' => (int)$l['intervalle_min']] : null;
    $etat['horaire'] = ($l && (int)$l['horaire'] && !in_array($l['methode'], ['D', 'F'], true)) ? horaire_du_jour($auj, $permises) : null;
    $dc = decompte_courant();
    $etat['semaine'] = semaine_courante();
    $etat['cartouche'] = $dc ? ['pct' => $dc['pct'], 'fin_projetee' => $dc['fin_projetee'], 'fin_projetee_txt' => $dc['fin_projetee'] ? date_fr($dc['fin_projetee']) : null, 'jour1' => $dc['jour1'], 'jour1_txt' => date_fr($dc['jour1']), 'reste' => $dc['reste'], 'cible' => $dc['cible'], 'cible_txt' => date_fr($dc['cible']), 'jours' => $dc['jours'], 'par_jour' => $dc['par_jour'], 'depasse' => $dc['depasse'], 'budget' => $dc['budget']] : null;
    $etat['declencheurs'] = q("SELECT id, nom, COALESCE(plan, '') AS plan FROM declencheurs WHERE actif = 1 ORDER BY ordre, id")->fetchAll();
    // R02 : tous les noms, actifs ou non, pour l'historique du jour (un déclencheur désactivé depuis garde son nom)
    $etat['noms_declencheurs'] = array_column(q('SELECT id, nom FROM declencheurs')->fetchAll(), 'nom', 'id');
    $etat['noms_moments'] = array_column(q('SELECT id, nom FROM moments')->fetchAll(), 'nom', 'id');
    if (($l['methode'] ?? '') === 'F') {
        $moments = moments_actifs();
        $depart = array_sum(array_map(fn($m) => (int)$m['quantite'], $moments));
        $rest = moments_restants($moments, max(0, $depart - $permises));
        $utilises = [];
        foreach (q('SELECT moment_id, COUNT(*) AS n FROM cigarettes WHERE jour = ? AND supprimee = 0 AND moment_id IS NOT NULL GROUP BY moment_id', [$auj])->fetchAll() as $u) $utilises[(int)$u['moment_id']] = (int)$u['n'];
        $etat['moments'] = array_map(fn($m) => ['id' => (int)$m['id'], 'nom' => $m['nom'], 'permis' => $rest[(int)$m['id']] ?? 0, 'elimine' => (int)$m['quantite'] - ($rest[(int)$m['id']] ?? 0), 'fumees' => $utilises[(int)$m['id']] ?? 0], $moments);
    } else {
        $etat['moments'] = null;
    }
    $phr = [];
    foreach (q('SELECT contexte, texte FROM phrases WHERE actif = 1')->fetchAll() as $p) $phr[$p['contexte']][] = $p['texte'];
    // R24 : message calculé à partir des vrais résultats; les phrases ci-dessus servent de repli sur le téléphone
    $etat['message'] = message_du_jour();
    $etat['phrases'] = $phr;
    $etat['trucs'] = array_column(q('SELECT texte FROM trucs WHERE actif = 1 ORDER BY ordre, id')->fetchAll(), 'texte');
    return $etat;
}

/** Traite un événement de la file du téléphone. Retourne 'ok' ou un message de refus (l'événement est alors retiré de la file). */
function traiter_evenement(array $ev): string
{
    $type = (string)($ev['type'] ?? '');
    $uuid = strtolower((string)($ev['uuid'] ?? ''));
    if (!uuid_valide($uuid)) return 'identifiant invalide';
    $ts = (int)floor(((float)($ev['ts'] ?? 0)) / 1000);
    if ($ts <= 0) $ts = maintenant();
    // Un événement en retard est accepté, mais pas avant le jour 1 ni plus de 30 jours en arrière
    if (in_array($type, ['cigarette', 'envie'], true)) {
        $j = jour_de(min($ts, maintenant()));
        if ($j < date_depart() || jours_entre($j, aujourdhui()) > 30) return 'Heure trop ancienne : pas enregistrée.';
    }
    $id = fn(string $k) => isset($ev[$k]) && is_numeric($ev[$k]) ? (int)$ev[$k] : null;
    switch ($type) {
        case 'cigarette':
            $plusTot = !empty($ev['plus_tot']);
            if ($plusTot && jour_de(min($ts, maintenant())) !== aujourdhui()) return 'L\'heure choisie n\'est pas dans la journée en cours.';
            noter_cigarette($uuid, $ts, $id('declencheur_id'), $id('moment_id'), $plusTot);
            return 'ok';
        case 'preciser':
            preciser_cigarette($uuid, $id('declencheur_id'), $id('moment_id'));
            return 'ok';
        case 'annuler':
            $cible = strtolower((string)($ev['cible'] ?? ''));
            annuler_cigarette(uuid_valide($cible) ? $cible : null);
            return 'ok';
        case 'retablir':
            $cible = strtolower((string)($ev['cible'] ?? ''));
            if (!uuid_valide($cible)) return 'identifiant invalide';
            retablir_cigarette($cible);
            return 'ok';
        case 'envie':
            noter_envie($uuid, $ts, (string)($ev['origine'] ?? ''), (string)($ev['resultat'] ?? ''));
            return 'ok';
        case 'envie_fin':
            finir_envie($uuid, (string)($ev['resultat'] ?? ''));
            return 'ok';
    }
    return 'type inconnu';
}

if ($chemin === '/api/etat') json_out(etat_jour());

if ($post && $chemin === '/api/evenements') {
    $in = json_in();
    $evs = is_array($in['evenements'] ?? null) ? array_slice($in['evenements'], 0, 500) : [];
    $res = [];
    foreach ($evs as $ev) {
        if (!is_array($ev)) continue;
        try {
            $r = traiter_evenement($ev);
        } catch (PDOException $ex) {
            // Détail technique au journal seulement
            error_log('pudpuff événement : ' . $ex->getMessage());
            // 503 : le téléphone garde toute sa file et réessaiera; rien n'est perdu
            json_out(['erreur' => 'Erreur du serveur, réessaie plus tard.'], 503);
        } catch (RuntimeException $ex) {
            $r = $ex->getMessage();
        }
        $res[] = ['uuid' => (string)($ev['uuid'] ?? ''), 'resultat' => $r];
    }
    json_out(['ok' => true, 'resultats' => $res, 'etat' => etat_jour()]);
}

if ($chemin === '/premiere') {
    if (date_depart() !== '') redirect('/');
    $erreur = '';
    if ($post) {
        $j = (string)($_POST['jour'] ?? '');
        if (!date_valide($j)) $erreur = 'Choisis une date.';
        elseif ($j > aujourdhui()) $erreur = 'Le jour 1 ne peut pas être dans le futur.';
        elseif (jours_entre($j, aujourdhui()) > 60) $erreur = 'Le jour 1 doit être dans les 60 derniers jours.';
        else {
            demarrer_suivi($j);
            assurer_plan();
            flash('C\'est parti! Ton jour 1 : ' . date_fr($j, true) . '.');
            redirect('/');
        }
    }
    $max = arrondi_div(reglage_int('nb_cartouche'), max(1, reglage_int('h_duree')));
    $corps = '<section class="bloc accueil-connexion">' . logo(140, 'logo-grand') . '<h1>Ton jour 1</h1>'
        . '<p>À partir de quand on compte? Avant cette date, rien n\'entre dans les calculs.</p>'
        . '<p>Au départ, ton objectif est de ' . pluriel($max, 'cigarette', 'cigarettes') . ' par jour : une cartouche aux ' . reglage_int('h_duree') . ' jours. Tu pourras changer de méthode dans « Parcours ».</p>'
        . ($erreur ? '<p class="erreur" role="alert">' . e($erreur) . '</p>' : '')
        . form('/premiere', champ('jour', 'Jour 1', aujourdhui(), 'date', ['max' => aujourdhui(), 'required' => true]) . bouton('Commencer', 'btn grand'))
        . '</section>';
    page('Jour 1', $corps, '', ['sans_nav' => true, 'classe' => 'page-connexion']);
}

if ($post && $chemin === '/ecart') {
    $j = (string)($_POST['jour'] ?? '');
    $d = (string)($_POST['decision'] ?? '');
    $e = ecart_a_decider();
    if ($e && $e['jour'] === $j) {
        decider_ecart($j, $d);
        flash($d === 'rester' ? 'Correct : ton objectif reste le même pendant ' . pluriel($e['jours'], 'jour', 'jours') . ' à partir de demain.' : 'On continue le plan normal.');
    }
    redirect('/');
}

if ($post && $chemin === '/ecart/note') {
    $j = (string)($_POST['jour'] ?? '');
    $e = ecart_hier();
    if ($e && $e['jour'] === $j) {
        $d = (string)($_POST['declencheur_id'] ?? '');
        if (noter_reflexion($j, ctype_digit($d) && (int)$d > 0 ? (int)$d : null, clip($_POST['note'] ?? '', 200))) flash('Noté. Ça va t\'aider à voir venir.');
    }
    redirect('/');
}

if ($post && $chemin === '/bilan/zero') {
    $j = (string)($_POST['jour'] ?? '');
    if (date_valide($j) && $j <= aujourdhui() && fumees_jour($j) === 0) {
        q('UPDATE plan_jours SET zero_confirme = 1 WHERE jour = ?', [$j]);
        flash('Bravo! Journée à zéro confirmée.');
    }
    redirect('/');
}

if ($chemin === '/') {
    $etat = etat_jour();
    $cartes = '';
    // R28 : carte du lendemain d'un dépassement. Décision (pas sous H) et réflexion facultative, chacune tant qu'elle n'a pas de réponse.
    $e = ecart_hier();
    $decider = $e && $e['decision'] === null && $e['methode'] !== 'H';
    $reflechir = $e && $e['declencheur_id'] === null && $e['note'] === null;
    if ($decider || $reflechir) {
        $cartes .= '<section class="carte carte-ecart"><h2>Hier, ' . e(pluriel($e['fumees'], 'cigarette', 'cigarettes')) . ' pour un objectif de ' . e((string)$e['permises']) . '</h2>'
            . '<p>Ça arrive.' . ($decider ? ' Comment tu veux continuer?' : '') . '</p>';
        if ($decider) {
            $cartes .= form('/ecart', '<input type="hidden" name="jour" value="' . e($e['jour']) . '">'
                    . bouton('On continue le plan normal', 'btn', 'decision', 'continuer')
                    . bouton('Je reste au même palier encore ' . pluriel($e['jours'], 'jour', 'jours'), 'btn secondaire', 'decision', 'rester'), 'form rangee')
                . '<p class="petit">Sans réponse aujourd\'hui, le plan continue normalement.</p>';
        }
        if ($reflechir) {
            $puces = '';
            foreach (q('SELECT id, nom FROM declencheurs WHERE actif = 1 ORDER BY ordre, id')->fetchAll() as $d) $puces .= bouton($d['nom'], 'puce', 'declencheur_id', (string)$d['id']);
            $cartes .= '<details class="reflexion"><summary>Qu\'est-ce qui a pesé hier? <small>(facultatif)</small></summary>'
                . form('/ecart/note', '<input type="hidden" name="jour" value="' . e($e['jour']) . '"><div class="puces">' . $puces . '</div>'
                    . champ('note', 'Ou en quelques mots', '', 'text', ['maxlength' => '200']) . bouton('Noter', 'btn secondaire'), 'form')
                . '</details>';
        }
        $cartes .= '</section>';
    }
    $bilan = isset($_GET['bilan']) ? (string)$_GET['bilan'] : '';
    if ($bilan !== '' && date_valide($bilan) && $bilan <= aujourdhui()) $cartes .= carte_zero($bilan);
    // R04 : hier sans aucune saisie, sans dépendre des notifications (pas deux fois si ?bilan= vise le même jour)
    $hier = jour_ajoute(aujourdhui(), -1);
    if ($hier !== $bilan && $hier >= date_depart()) $cartes .= carte_zero($hier);
    $cartes .= cartes_etapes();
    $p = pause_en_cours();
    if ($p) {
        $cartes .= '<section class="carte carte-pause"><p>' . ((string)$p['debut'] > aujourdhui() ? 'Pause prévue à partir de demain' : 'Pause en cours')
            . ((string)($p['fin'] ?? '') !== '' ? ' jusqu\'au ' . e(date_fr((string)$p['fin'])) : ', jusqu\'à ce que tu reprennes') . '. Ton objectif reste le même pendant la pause.</p>'
            . form('/plan/reprendre', bouton('Reprendre le plan', 'btn secondaire'), 'form') . '</section>';
    }
    $corps = $cartes . '<div id="jour" class="jour" data-etat="' . e(json_encode($etat, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) . '">'
        . '<section class="compteur" aria-live="polite">'
        . '<p class="date" id="j-date">' . e($etat['jour_txt']) . '</p>'
        . '<p class="chiffres"><span class="fumees" id="j-fumees">' . $etat['fumees'] . '</span><span class="sur">/</span><span class="permises" id="j-permises">' . $etat['permises'] . '</span></p>'
        . '<p class="sous-titre" id="j-sous">cigarettes aujourd\'hui</p>'
        . '<div class="rangee-cigs" id="j-rangee" role="img" aria-label="Cigarettes du jour"></div>'
        . '<p class="phrase" id="j-phrase"></p>'
        . '</section>'
        . '<div class="quoi" id="j-quoi" hidden><p id="j-quoi-titre">C\'était quoi?</p><div class="puces" id="j-quoi-choix"></div></div>'
        // R33 : deux jauges compactes (semaine, cartouche), l'argent, puis « dernière il y a » et l'historique
        . '<section class="jauges" aria-label="Semaine et cartouche">'
        . '<div class="jauge" id="j-semaine"></div>'
        . '<details class="jauge" id="j-cartouche"></details>'
        . '</section>'
        . '<section class="argent" id="j-argent"></section>'
        . '<section class="infos">'
        . '<p id="j-derniere" class="info">' . icone('horloge', 18) . '<span></span></p>'
        . '<details class="historique" id="j-historique"><summary id="j-historique-titre">Aujourd\'hui</summary><ul id="j-historique-liste"></ul></details>'
        . '<p id="j-prochaine" class="info" hidden>' . icone('horloge', 18) . '<span></span></p>'
        . '<div id="j-moments" class="moments" hidden></div>'
        . '</section>'
        . '<section class="autres">'
        . '<button type="button" class="btn secondaire" id="b-resiste">' . icone('resiste') . ' J\'ai résisté à une envie</button>'
        . '<button type="button" class="lien" id="b-plus-tot">J\'en ai fumé une plus tôt</button>'
        . '</section>'
        // En fixe : les deux gestes fréquents, sur une même rangée (document 11)
        . '<div class="actions">'
        . '<div class="bandeau" id="j-bandeau" role="status"><span id="j-bandeau-txt"></span><button type="button" class="lien" id="j-bandeau-action" hidden></button></div>'
        . '<div class="actions-rangee">'
        . '<button type="button" class="btn-fume" id="b-fume">J\'en ai fumé une</button>'
        . '<button type="button" class="btn-envie" id="b-envie">' . icone('envie') . '<span>J\'ai une envie</span></button>'
        . '</div></div></div>'
        . dialogues();
    page(APP_NOM, $corps, '/');
}

/**
 * R25 : une carte par étape obtenue et pas encore vue, avec une phrase du contexte qui va avec, puis marquée vue.
 * Une page chargée en arrière-plan la marque vue aussi : la liste complète reste dans Suivi.
 */
function cartes_etapes(): string
{
    $nouv = q('SELECT b.id, b.type, b.nom, b.description, b.seuil FROM badges_obtenus o JOIN badges b ON b.id = o.badge_id WHERE o.vu = 0 ORDER BY o.jour, b.ordre, b.id')->fetchAll();
    if (!$nouv) return '';
    q('UPDATE badges_obtenus SET vu = 1 WHERE vu = 0');
    // Plusieurs étapes d'un coup : une seule carte courte, pour que le compteur reste dans le premier écran (essai à 360 x 640)
    if (count($nouv) > 1) {
        return '<section class="carte carte-etape"><h2>' . count($nouv) . ' nouvelles étapes</h2><ul class="liste-simple">'
            . implode('', array_map(fn($b) => '<li>' . e($b['nom']) . '</li>', $nouv)) . '</ul><p><a href="/suivi#etapes">Les voir dans Suivi</a></p></section>';
    }
    $b = $nouv[0];
    // Une phrase du même thème; pas de phrase de série pour une étape d'un seul jour (elle parlerait de « plusieurs jours »)
    $ctx = ['serie' => 'serie', 'cartouche' => 'cartouche', 'periode' => 'cartouche', 'palier' => 'palier', 'baisse' => 'palier'];
    $c = $ctx[$b['type']] ?? null;
    if ($c === 'serie' && (int)$b['seuil'] < 2) $c = null;
    $phr = $c ? q('SELECT texte FROM phrases WHERE contexte = ? AND actif = 1 ORDER BY id', [$c])->fetchAll() : [];
    $p = $phr ? (string)$phr[(int)$b['id'] % count($phr)]['texte'] : '';
    return '<section class="carte carte-etape"><h2>Nouvelle étape : ' . e($b['nom']) . '</h2><p>' . e($b['description']) . '</p>' . ($p !== '' ? '<p class="petit">' . e($p) . '</p>' : '') . '</section>';
}

/** Carte « rien de noté, c'est bien zéro? » pour un jour sans cigarette pas encore confirmé (plan 5.4, R04). Vide sinon. */
function carte_zero(string $jour): string
{
    if (fumees_jour($jour) !== 0) return '';
    $l = ligne_plan($jour);
    if (!$l || (int)$l['zero_confirme']) return '';
    $quand = $jour === aujourdhui() ? 'aujourd\'hui' : ($jour === jour_ajoute(aujourdhui(), -1) ? 'hier' : 'le ' . date_fr($jour));
    return '<section class="carte carte-bilan"><h2>' . e(ucfirst($quand)) . ', rien de noté. C\'est bien zéro?</h2>'
        . form('/bilan/zero', '<input type="hidden" name="jour" value="' . e($jour) . '">' . bouton('Oui, zéro', 'btn'), 'form rangee')
        . '<p><a class="btn secondaire" href="/plus/corriger?jour=' . e($jour) . '">Corriger la journée</a></p></section>';
}

/** Fenêtres de l'écran principal (double tap, minuteur, plus tôt). Remplies par app.js. Le déclencheur n'a plus de fenêtre (R31). */
function dialogues(): string
{
    return '<dialog id="d-double" class="feuille"><h2>Encore une?</h2><p>Tu viens d\'en noter une il y a quelques secondes.</p><div class="rangee"><button type="button" class="btn" id="d-double-oui">Oui, une autre</button><button type="button" class="btn secondaire" data-fermer>Non, erreur</button></div></dialog>'
        . '<dialog id="d-envie" class="feuille"><h2>Laisse passer la vague</h2><p class="minuteur" id="d-envie-temps">5:00</p><p class="truc" id="d-envie-truc"></p>'
        . '<div class="rangee" id="d-envie-fin" hidden><p>Tu l\'as battue?</p><button type="button" class="btn" id="d-envie-oui">Oui!</button><button type="button" class="btn secondaire" id="d-envie-non">Non</button></div>'
        . '<button type="button" class="lien" id="d-envie-abandon">Arrêter le minuteur</button></dialog>'
        . '<dialog id="d-plus-tot" class="feuille"><h2>À quelle heure?</h2><p class="petit">Dans la journée en cours seulement.</p><label class="champ" for="d-plus-tot-heure"><span>Heure</span><input type="time" id="d-plus-tot-heure" required></label><p class="erreur" id="d-plus-tot-err" hidden></p><div class="rangee"><button type="button" class="btn" id="d-plus-tot-ok">Noter</button><button type="button" class="btn secondaire" data-fermer>Annuler</button></div></dialog>';
}
