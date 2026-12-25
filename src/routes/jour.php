<?php
declare(strict_types=1);
// Main screen, day state for offline use, event queue, day 1, slip, evening summary.

/** Full state of the day, used by the screen and cached by the phone for offline use. */
function day_state(): array
{
    $auj = today();
    $l = plan_row($auj);
    $permises = $l ? (int)$l['permises'] : 0;
    $cigs = q('SELECT uuid, ts, declencheur_id, moment_id FROM cigarettes WHERE jour = ? AND supprimee = 0 ORDER BY ts, id', [$auj])->fetchAll();
    $liste = array_map(fn($c) => ['uuid' => $c['uuid'], 'ts' => ts_utc((string)$c['ts']) * 1000,
        'declencheur_id' => $c['declencheur_id'] === null ? null : (int)$c['declencheur_id'], 'moment_id' => $c['moment_id'] === null ? null : (int)$c['moment_id']], $cigs);
    $fumees = count($liste);
    $f = timezone_of_day($auj, timezone_history());
    $lever = setting_int('lever_min');
    $coucher = setting_int('coucher_min');
    $etat = [
        'jour' => $auj, 'jour_txt' => date_fr($auj, true),
        'fumees' => $fumees, 'permises' => $permises,
        'methode' => $l['methode'] ?? '0', 'pause' => (bool)($l['pause'] ?? false), 'prolongation' => (bool)($l['prolongation'] ?? false),
        'cigs' => $liste,
        'tz' => $f['tz'], 'coupure' => (int)$f['coupure'], 'lever' => $lever, 'coucher' => $coucher,
        'debut_ts' => day_start($auj, timezone_history()) * 1000, 'fin_ts' => day_end($auj, timezone_history()) * 1000,
        'lever_ts' => instant_of_day($auj, $lever) * 1000,
        'double_tap_s' => max(1, setting_int('double_tap_s')),
        'question' => setting('question_declencheur') === '1',
        'question_s' => max(3, min(60, setting_int('question_secondes') ?: 10)),
        'minuteur_min' => max(1, setting_int('minuteur_min')),
        'serveur_ts' => now() * 1000,
    ];
    $c = day_cost($auj);
    // R33: spent on the finished days of the week; the phone adds the current day live
    $etat['argent'] = ['prix' => $c['prix'], 'nb' => $c['nb'], 'reference' => (int)($l['reference'] ?? setting_int('reference')), 'semaine_cents' => money_summary()['semaine']['termines']];
    $etat['d'] = ($l && $l['methode'] === 'D') ? ['intervalle' => (int)$l['intervalle_min']] : null;
    $etat['horaire'] = ($l && (int)$l['horaire'] && !in_array($l['methode'], ['D', 'F'], true)) ? schedule_of_day($auj, $permises) : null;
    $dc = current_countdown();
    $etat['semaine'] = current_week();
    $etat['cartouche'] = $dc ? ['pct' => $dc['pct'], 'fin_projetee' => $dc['fin_projetee'], 'fin_projetee_txt' => $dc['fin_projetee'] ? date_fr($dc['fin_projetee']) : null, 'jour1' => $dc['jour1'], 'jour1_txt' => date_fr($dc['jour1']), 'reste' => $dc['reste'], 'cible' => $dc['cible'], 'cible_txt' => date_fr($dc['cible']), 'jours' => $dc['jours'], 'par_jour' => $dc['par_jour'], 'depasse' => $dc['depasse'], 'budget' => $dc['budget']] : null;
    $etat['declencheurs'] = q("SELECT id, nom, COALESCE(plan, '') AS plan FROM declencheurs WHERE actif = 1 ORDER BY ordre, id")->fetchAll();
    // R02: every name, active or not, for the day's history (a trigger disabled since then keeps its name)
    $etat['noms_declencheurs'] = array_column(q('SELECT id, nom FROM declencheurs')->fetchAll(), 'nom', 'id');
    $etat['noms_moments'] = array_column(q('SELECT id, nom FROM moments')->fetchAll(), 'nom', 'id');
    if (($l['methode'] ?? '') === 'F') {
        $moments = active_moments();
        $depart = array_sum(array_map(fn($m) => (int)$m['quantite'], $moments));
        $rest = remaining_moments($moments, max(0, $depart - $permises));
        $utilises = [];
        foreach (q('SELECT moment_id, COUNT(*) AS n FROM cigarettes WHERE jour = ? AND supprimee = 0 AND moment_id IS NOT NULL GROUP BY moment_id', [$auj])->fetchAll() as $u) $utilises[(int)$u['moment_id']] = (int)$u['n'];
        $etat['moments'] = array_map(fn($m) => ['id' => (int)$m['id'], 'nom' => $m['nom'], 'permis' => $rest[(int)$m['id']] ?? 0, 'elimine' => (int)$m['quantite'] - ($rest[(int)$m['id']] ?? 0), 'fumees' => $utilises[(int)$m['id']] ?? 0], $moments);
    } else {
        $etat['moments'] = null;
    }
    $phr = [];
    foreach (q('SELECT contexte, texte FROM phrases WHERE actif = 1')->fetchAll() as $p) $phr[$p['contexte']][] = $p['texte'];
    // R24: message computed from the real results; the sentences above are the phone's fallback
    $etat['message'] = message_of_day();
    $etat['phrases'] = $phr;
    $etat['trucs'] = array_column(q('SELECT texte FROM trucs WHERE actif = 1 ORDER BY ordre, id')->fetchAll(), 'texte');
    return $etat;
}

/** Handle an event from the phone's queue. Returns 'ok' or a refusal message (the event is then removed from the queue). */
function handle_event(array $ev): string
{
    $type = (string)($ev['type'] ?? '');
    $uuid = strtolower((string)($ev['uuid'] ?? ''));
    if (!is_valid_uuid($uuid)) return 'identifiant invalide';
    $ts = (int)floor(((float)($ev['ts'] ?? 0)) / 1000);
    if ($ts <= 0) $ts = now();
    // A late event is accepted, but not before day 1 nor more than 30 days back
    if (in_array($type, ['cigarette', 'envie'], true)) {
        $j = day_of(min($ts, now()));
        if ($j < start_date() || days_between($j, today()) > 30) return 'Heure trop ancienne : pas enregistrée.';
    }
    $id = fn(string $k) => isset($ev[$k]) && is_numeric($ev[$k]) ? (int)$ev[$k] : null;
    switch ($type) {
        case 'cigarette':
            $plusTot = !empty($ev['plus_tot']);
            if ($plusTot && day_of(min($ts, now())) !== today()) return 'L\'heure choisie n\'est pas dans la journée en cours.';
            record_cigarette($uuid, $ts, $id('declencheur_id'), $id('moment_id'), $plusTot);
            return 'ok';
        case 'preciser':
            detail_cigarette($uuid, $id('declencheur_id'), $id('moment_id'));
            return 'ok';
        case 'annuler':
            $cible = strtolower((string)($ev['cible'] ?? ''));
            cancel_cigarette(is_valid_uuid($cible) ? $cible : null);
            return 'ok';
        case 'retablir':
            $cible = strtolower((string)($ev['cible'] ?? ''));
            if (!is_valid_uuid($cible)) return 'identifiant invalide';
            restore_cigarette($cible);
            return 'ok';
        case 'envie':
            record_craving($uuid, $ts, (string)($ev['origine'] ?? ''), (string)($ev['resultat'] ?? ''));
            return 'ok';
        case 'envie_fin':
            finish_craving($uuid, (string)($ev['resultat'] ?? ''));
            return 'ok';
    }
    return 'type inconnu';
}

if ($chemin === '/api/etat') json_out(day_state());

if ($post && $chemin === '/api/evenements') {
    $in = json_in();
    $evs = is_array($in['evenements'] ?? null) ? array_slice($in['evenements'], 0, 500) : [];
    $res = [];
    foreach ($evs as $ev) {
        if (!is_array($ev)) continue;
        try {
            $r = handle_event($ev);
        } catch (PDOException $ex) {
            // Technical detail in the log only
            error_log('pudpuff événement : ' . $ex->getMessage());
            // 503: the phone keeps its whole queue and will retry; nothing is lost
            json_out(['erreur' => 'Erreur du serveur, réessaie plus tard.'], 503);
        } catch (RuntimeException $ex) {
            $r = $ex->getMessage();
        }
        $res[] = ['uuid' => (string)($ev['uuid'] ?? ''), 'resultat' => $r];
    }
    json_out(['ok' => true, 'resultats' => $res, 'etat' => day_state()]);
}

if ($chemin === '/premiere') {
    if (start_date() !== '') redirect('/');
    $erreur = '';
    if ($post) {
        $j = (string)($_POST['jour'] ?? '');
        if (!is_valid_date($j)) $erreur = 'Choisis une date.';
        elseif ($j > today()) $erreur = 'Le jour 1 ne peut pas être dans le futur.';
        elseif (days_between($j, today()) > 60) $erreur = 'Le jour 1 doit être dans les 60 derniers jours.';
        else {
            start_tracking($j);
            ensure_plan();
            flash('C\'est parti! Ton jour 1 : ' . date_fr($j, true) . '.');
            redirect('/');
        }
    }
    $max = round_div(setting_int('nb_cartouche'), max(1, setting_int('h_duree')));
    $corps = '<section class="bloc accueil-connexion">' . logo(140, 'logo-grand') . '<h1>Ton jour 1</h1>'
        . '<p>À partir de quand on compte? Avant cette date, rien n\'entre dans les calculs.</p>'
        . '<p>Au départ, ton objectif est de ' . plural($max, 'cigarette', 'cigarettes') . ' par jour : une cartouche aux ' . setting_int('h_duree') . ' jours. Tu pourras changer de méthode dans « Parcours ».</p>'
        . ($erreur ? '<p class="erreur" role="alert">' . e($erreur) . '</p>' : '')
        . form('/premiere', field('jour', 'Jour 1', today(), 'date', ['max' => today(), 'required' => true]) . button('Commencer', 'btn grand'))
        . '</section>';
    page('Jour 1', $corps, '', ['sans_nav' => true, 'classe' => 'page-connexion']);
}

if ($post && $chemin === '/ecart') {
    $j = (string)($_POST['jour'] ?? '');
    $d = (string)($_POST['decision'] ?? '');
    $e = slip_to_decide();
    if ($e && $e['jour'] === $j) {
        decide_slip($j, $d);
        flash($d === 'rester' ? 'Correct : ton objectif reste le même pendant ' . plural($e['jours'], 'jour', 'jours') . ' à partir de demain.' : 'On continue le plan normal.');
    }
    redirect('/');
}

if ($post && $chemin === '/ecart/note') {
    $j = (string)($_POST['jour'] ?? '');
    $e = yesterday_slip();
    if ($e && $e['jour'] === $j) {
        $d = (string)($_POST['declencheur_id'] ?? '');
        if (record_reflection($j, ctype_digit($d) && (int)$d > 0 ? (int)$d : null, clip($_POST['note'] ?? '', 200))) flash('Noté. Ça va t\'aider à voir venir.');
    }
    redirect('/');
}

if ($post && $chemin === '/bilan/zero') {
    $j = (string)($_POST['jour'] ?? '');
    if (is_valid_date($j) && $j <= today() && smoked_on_day($j) === 0) {
        q('UPDATE plan_jours SET zero_confirme = 1 WHERE jour = ?', [$j]);
        // A finished day that was unknown now counts
        check_badges();
        flash('Bravo! Journée à zéro confirmée.');
    }
    redirect('/');
}

if ($chemin === '/') {
    $etat = day_state();
    $cartes = '';
    // R28: card the day after going over. Decision (not under H) and optional reflection, each until it gets an answer.
    $e = yesterday_slip();
    $decider = $e && $e['decision'] === null && $e['methode'] !== 'H';
    $reflechir = $e && $e['declencheur_id'] === null && $e['note'] === null;
    if ($decider || $reflechir) {
        $cartes .= '<section class="carte carte-ecart"><h2>Hier, ' . e(plural($e['fumees'], 'cigarette', 'cigarettes')) . ' pour un objectif de ' . e((string)$e['permises']) . '</h2>'
            . '<p>Ça arrive.' . ($decider ? ' Comment tu veux continuer?' : '') . '</p>';
        if ($decider) {
            $cartes .= form('/ecart', '<input type="hidden" name="jour" value="' . e($e['jour']) . '">'
                    . button('On continue le plan normal', 'btn', 'decision', 'continuer')
                    . button('Je reste au même palier encore ' . plural($e['jours'], 'jour', 'jours'), 'btn secondaire', 'decision', 'rester'), 'form rangee')
                . '<p class="petit">Sans réponse aujourd\'hui, le plan continue normalement.</p>';
        }
        if ($reflechir) {
            $puces = '';
            foreach (q('SELECT id, nom FROM declencheurs WHERE actif = 1 ORDER BY ordre, id')->fetchAll() as $d) $puces .= button($d['nom'], 'puce', 'declencheur_id', (string)$d['id']);
            $cartes .= '<details class="reflexion"><summary>Qu\'est-ce qui a pesé hier? <small>(facultatif)</small></summary>'
                . form('/ecart/note', '<input type="hidden" name="jour" value="' . e($e['jour']) . '"><div class="puces">' . $puces . '</div>'
                    . field('note', 'Ou en quelques mots', '', 'text', ['maxlength' => '200']) . button('Noter', 'btn secondaire'), 'form')
                . '</details>';
        }
        $cartes .= '</section>';
    }
    $bilan = isset($_GET['bilan']) ? (string)$_GET['bilan'] : '';
    if ($bilan !== '' && is_valid_date($bilan) && $bilan <= today()) $cartes .= zero_card($bilan);
    // R04: yesterday had no entry at all, without relying on notifications (not twice if ?bilan= targets the same day)
    $hier = add_days(today(), -1);
    if ($hier !== $bilan && $hier >= start_date()) $cartes .= zero_card($hier);
    $cartes .= milestone_cards();
    $p = current_pause();
    if ($p) {
        $cartes .= '<section class="carte carte-pause"><p>' . ((string)$p['debut'] > today() ? 'Pause prévue à partir de demain' : 'Pause en cours')
            . ((string)($p['fin'] ?? '') !== '' ? ' jusqu\'au ' . e(rtrim(date_fr((string)$p['fin']), '.')) : ', jusqu\'à ce que tu reprennes') . '. Ton objectif reste le même pendant la pause.</p>'
            . form('/plan/reprendre', button('Reprendre le plan', 'btn secondaire'), 'form') . '</section>';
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
        // R33: two compact gauges (week, carton), money, then "last one ... ago" and the history
        . '<section class="jauges" aria-label="Semaine et cartouche">'
        . '<div class="jauge" id="j-semaine"></div>'
        . '<details class="jauge" id="j-cartouche"></details>'
        . '</section>'
        . '<section class="argent" id="j-argent"></section>'
        . '<section class="infos">'
        . '<p id="j-derniere" class="info">' . icon('horloge', 18) . '<span></span></p>'
        . '<details class="historique" id="j-historique"><summary id="j-historique-titre">Aujourd\'hui</summary><ul id="j-historique-liste"></ul></details>'
        . '<p id="j-prochaine" class="info" hidden>' . icon('horloge', 18) . '<span></span></p>'
        . '<div id="j-moments" class="moments" hidden></div>'
        . '</section>'
        . '<section class="autres">'
        . '<button type="button" class="btn secondaire" id="b-resiste">' . icon('resiste') . ' J\'ai résisté à une envie</button>'
        . '<button type="button" class="lien" id="b-plus-tot">J\'en ai fumé une plus tôt</button>'
        . '</section>'
        // Fixed: the two frequent actions, on the same row
        . '<div class="actions">'
        . '<div class="bandeau" id="j-bandeau" role="status"><span id="j-bandeau-txt"></span><button type="button" class="lien" id="j-bandeau-action" hidden></button></div>'
        . '<div class="actions-rangee">'
        . '<button type="button" class="btn-fume" id="b-fume">J\'en ai fumé une</button>'
        . '<button type="button" class="btn-envie" id="b-envie">' . icon('envie') . '<span>J\'ai une envie</span></button>'
        . '</div></div></div>'
        . dialogs();
    page(APP_NAME, $corps, '/');
}

/**
 * R25: one card per milestone earned and not seen yet, with a matching context sentence, then marked as seen.
 * A page loaded in the background marks it seen too: the full list stays in Suivi.
 */
function milestone_cards(): string
{
    $nouv = q('SELECT b.id, b.type, b.nom, b.description, b.seuil FROM badges_obtenus o JOIN badges b ON b.id = o.badge_id WHERE o.vu = 0 ORDER BY o.jour, b.ordre, b.id')->fetchAll();
    if (!$nouv) return '';
    q('UPDATE badges_obtenus SET vu = 1 WHERE vu = 0');
    // Several milestones at once: a single short card, so the counter stays on the first screen (tested at 360 x 640)
    if (count($nouv) > 1) {
        return '<section class="carte carte-etape"><h2>' . count($nouv) . ' nouvelles étapes</h2><p>Dont « ' . e($nouv[0]['nom']) . ' ». <a href="/suivi#etapes">Les voir dans Suivi</a></p></section>';
    }
    $b = $nouv[0];
    // A sentence on the same theme; no streak sentence for a one day milestone (it would talk about "several days")
    $ctx = ['serie' => 'serie', 'cartouche' => 'cartouche', 'periode' => 'cartouche', 'palier' => 'palier', 'baisse' => 'palier'];
    $c = $ctx[$b['type']] ?? null;
    if ($c === 'serie' && (int)$b['seuil'] < 2) $c = null;
    $phr = $c ? q('SELECT texte FROM phrases WHERE contexte = ? AND actif = 1 ORDER BY id', [$c])->fetchAll() : [];
    $p = $phr ? (string)$phr[(int)$b['id'] % count($phr)]['texte'] : '';
    return '<section class="carte carte-etape"><h2>Nouvelle étape : ' . e($b['nom']) . '</h2><p>' . e($b['description']) . '</p>' . ($p !== '' ? '<p class="petit">' . e($p) . '</p>' : '') . '</section>';
}

/** "Nothing recorded, is it really zero?" card for a day without cigarettes not confirmed yet (R04). Empty otherwise. */
function zero_card(string $jour): string
{
    if (smoked_on_day($jour) !== 0) return '';
    $l = plan_row($jour);
    if (!$l || (int)$l['zero_confirme']) return '';
    $quand = $jour === today() ? 'aujourd\'hui' : ($jour === add_days(today(), -1) ? 'hier' : 'le ' . date_fr($jour));
    return '<section class="carte carte-bilan"><h2>' . e(ucfirst($quand)) . ', rien de noté. C\'est bien zéro?</h2>'
        . form('/bilan/zero', '<input type="hidden" name="jour" value="' . e($jour) . '">' . button('Oui, zéro', 'btn'), 'form rangee')
        . '<p><a class="btn secondaire" href="/plus/corriger?jour=' . e($jour) . '">' . icon('annuler', 20) . 'Corriger la journée</a></p>'
        . unknown_days_note($jour) . '</section>';
}

/** Main screen dialogs (double tap, timer, earlier). Filled in by app.js. The trigger no longer has a dialog (R31). */
function dialogs(): string
{
    return '<dialog id="d-double" class="feuille"><h2>Encore une?</h2><p>Tu viens d\'en noter une il y a quelques secondes.</p><div class="rangee"><button type="button" class="btn" id="d-double-oui">Oui, une autre</button><button type="button" class="btn secondaire" data-fermer>Non, erreur</button></div></dialog>'
        . '<dialog id="d-envie" class="feuille"><h2>Laisse passer la vague</h2><p class="minuteur" id="d-envie-temps">5:00</p><p class="truc" id="d-envie-truc"></p>'
        . '<div class="rangee" id="d-envie-fin" hidden><p>Tu l\'as battue?</p><button type="button" class="btn" id="d-envie-oui">Oui!</button><button type="button" class="btn secondaire" id="d-envie-non">Non</button></div>'
        . '<button type="button" class="lien" id="d-envie-abandon">Arrêter le minuteur</button></dialog>'
        . '<dialog id="d-plus-tot" class="feuille"><h2>À quelle heure?</h2><p class="petit">Dans la journée en cours seulement.</p><label class="champ" for="d-plus-tot-heure"><span>Heure</span><input type="time" id="d-plus-tot-heure" required></label><p class="erreur" id="d-plus-tot-err" hidden></p><div class="rangee"><button type="button" class="btn" id="d-plus-tot-ok">Noter</button><button type="button" class="btn secondaire" data-fermer>Annuler</button></div></dialog>';
}
