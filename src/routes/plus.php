<?php
declare(strict_types=1);
// Plus : aide, sécurité (clés d'accès, mot de passe), notifications, correction d'une journée, journal des changements.

if ($chemin === '/plus') {
    $liens = [
        ['/plus/aide', 'aide', 'Aide et ressources', 'Ligne J\'ARRÊTE, SMAT, trucs contre les envies'],
        ['/plus/notifications', 'cloche', 'Notifications', 'Rappel du matin, bilan du soir, achat attendu'],
        ['/plus/corriger', 'annuler', 'Corriger une journée', 'Ajouter ou retirer des cigarettes, changer une heure'],
        ['/admin', 'reglages', 'Administration', 'Tous les réglages et les listes'],
        ['/plus/securite', 'cle', 'Sécurité', 'Clés d\'accès et mot de passe'],
        ['/plus/changements', 'progres', 'Nouveautés', 'Version ' . APP_VERSION],
    ];
    $h = '<section class="bloc"><h1>Plus</h1><ul class="menu">';
    foreach ($liens as [$href, $ic, $t, $s]) $h .= '<li><a href="' . $href . '">' . icone($ic) . '<span><strong>' . e($t) . '</strong><small>' . e($s) . '</small></span></a></li>';
    $h .= '</ul>' . form('/deconnexion', '<button type="submit" class="lien">' . icone('sortir', 18) . ' Me déconnecter</button>') . '</section>';
    page('Plus', $h, '/plus');
}

if ($chemin === '/plus/aide') {
    $h = '<section class="bloc"><h1>Aide</h1><p>Tu n\'es pas obligé de faire ça seul. Ces ressources sont gratuites.</p><ul class="ressources">';
    foreach (q('SELECT nom, telephone, url, details FROM ressources ORDER BY ordre, id')->fetchAll() as $r) {
        $h .= '<li><strong>' . e($r['nom']) . '</strong>';
        if ($r['telephone']) {
            $tel = preg_replace('~[^0-9+]~', '', (string)$r['telephone']);
            $h .= '<a class="tel" href="tel:' . e($tel) . '">' . e($r['telephone']) . '</a>';
        }
        if ($r['url']) $h .= '<a href="' . e($r['url']) . '" rel="noopener noreferrer" target="_blank">' . e(preg_replace('~^https?://~', '', (string)$r['url'])) . '</a>';
        if ($r['details']) $h .= '<span>' . e($r['details']) . '</span>';
        $h .= '</li>';
    }
    $h .= '</ul></section><section class="bloc"><h2>Pendant une envie</h2><ul class="liste-simple">';
    foreach (q('SELECT texte FROM trucs WHERE actif = 1 ORDER BY ordre, id')->fetchAll() as $t) $h .= '<li>' . e($t['texte']) . '</li>';
    $h .= '</ul><p class="petit">Le bouton « J\'ai une envie » part un minuteur de ' . pluriel(reglage_int('minuteur_min'), 'minute', 'minutes') . '.</p></section>';
    page('Aide', $h, '/plus');
}

if ($chemin === '/plus/changements') {
    $h = '<section class="bloc"><h1>Nouveautés</h1>';
    foreach (CHANGEMENTS as [$v, $d, $txt]) $h .= '<h2>Version ' . e($v) . ' <small>' . e(date_fr($d, true)) . '</small></h2><ul class="liste-simple">' . implode('', array_map(fn($t) => '<li>' . e($t) . '</li>', $txt)) . '</ul>';
    page('Nouveautés', $h . '</section>', '/plus');
}

/* ---------- Sécurité : clés d'accès et mot de passe ---------- */

if ($post && $chemin === '/cle/ajout/options') json_out(wa_register_options(compte()));

if ($post && $chemin === '/cle/ajout/verifier') {
    try {
        $in = json_in();
        wa_register_verify(compte(), $in, (string)($in['nom'] ?? ''));
        json_out(['ok' => true]);
    } catch (Throwable $ex) {
        json_out(['erreur' => wa_error_message($ex)], 400);
    }
}

if ($post && $chemin === '/plus/securite/retirer-cle') {
    $n = (int)q('SELECT COUNT(*) FROM cles_acces WHERE compte_id = ?', [compte()['id']])->fetchColumn();
    if ($n <= 1 && !compte()['mdp_hash']) flash('Garde au moins une façon d\'entrer.');
    else {
        q('DELETE FROM cles_acces WHERE id = ? AND compte_id = ?', [(int)($_POST['id'] ?? 0), compte()['id']]);
        bump_sessions((int)compte()['id']);
        flash('Clé d\'accès retirée.');
    }
    redirect('/plus/securite');
}

if ($post && $chemin === '/plus/securite/mdp') {
    $c = compte();
    $ancien = (string)($_POST['ancien'] ?? '');
    $pw = (string)($_POST['mdp'] ?? '');
    if ($c['mdp_hash'] && !password_verify($ancien, (string)$c['mdp_hash'])) {
        noter_tentative(false);
        flash('Mot de passe actuel incorrect.');
    } elseif (($p = probleme_mdp($pw)) !== null) {
        flash($p);
    } elseif ($pw !== (string)($_POST['mdp2'] ?? '')) {
        flash('Les deux mots de passe ne sont pas pareils.');
    } else {
        q('UPDATE comptes SET mdp_hash = ? WHERE id = ?', [hacher_mdp($pw), $c['id']]);
        bump_sessions((int)$c['id']);
        flash('Mot de passe changé. Tes autres appareils devront se reconnecter.');
    }
    redirect('/plus/securite');
}

if ($post && $chemin === '/plus/securite/nom') {
    $nom = trim((string)($_POST['nom'] ?? ''));
    if (($pb = probleme_nom($nom)) !== null) flash($pb);
    elseif (q('SELECT 1 FROM comptes WHERE nom = ? AND id <> ?', [$nom, compte()['id']])->fetchColumn()) flash('Ce nom est déjà pris.');
    else {
        q('UPDATE comptes SET nom = ? WHERE id = ?', [$nom, compte()['id']]);
        flash('Nom d\'utilisateur changé : ' . $nom . '.');
    }
    redirect('/plus/securite');
}

if ($chemin === '/plus/securite') {
    $cles = q('SELECT id, nom, cree_le, utilise_le FROM cles_acces WHERE compte_id = ? ORDER BY id', [compte()['id']])->fetchAll();
    $h = '<section class="bloc"><h1>Sécurité</h1><h2>Nom d\'utilisateur</h2>'
        . form('/plus/securite/nom', champ('nom', 'Nom d\'utilisateur', (string)compte()['nom'], 'text', ['autocomplete' => 'username', 'autocapitalize' => 'none', 'required' => true, 'maxlength' => '40']) . bouton('Changer le nom', 'btn secondaire'))
        . '<h2>Clés d\'accès</h2>';
    if (!$cles) $h .= '<p>Aucune clé d\'accès. Ajoute celle de ce téléphone : tu vas entrer avec ton empreinte ou ton NIP.</p>';
    else {
        $h .= '<ul class="liste-simple">';
        foreach ($cles as $k) $h .= '<li><strong>' . e($k['nom']) . '</strong> <small>' . ($k['utilise_le'] ? 'utilisée le ' . e(date_fr(substr((string)$k['utilise_le'], 0, 10))) : 'jamais utilisée') . '</small>'
            . form('/plus/securite/retirer-cle', '<input type="hidden" name="id" value="' . (int)$k['id'] . '">' . bouton('Retirer', 'lien danger'), 'form-ligne') . '</li>';
        $h .= '</ul>';
    }
    $h .= '<p class="erreur" id="cle-erreur" hidden role="alert"></p>'
        . '<label class="champ" for="cle-nom"><span>Nom de l\'appareil</span><input id="cle-nom" type="text" maxlength="80" value="Mon cellulaire"></label>'
        . '<button type="button" class="btn" id="cle-ajout">' . icone('cle') . ' Ajouter une clé d\'accès</button></section>';
    $h .= '<section class="bloc"><h2>Mot de passe de secours</h2>'
        . form('/plus/securite/mdp', (compte()['mdp_hash'] ? champ('ancien', 'Mot de passe actuel', '', 'password', ['autocomplete' => 'current-password', 'required' => true]) : '')
            . champ('mdp', 'Nouveau mot de passe', '', 'password', ['autocomplete' => 'new-password', 'required' => true])
            . champ('mdp2', 'Encore une fois', '', 'password', ['autocomplete' => 'new-password', 'required' => true]) . bouton('Changer le mot de passe', 'btn secondaire'))
        . '<p class="petit">Accès perdu? Sur le serveur : <code>php /var/www/pudpuff/bin/lien-acces.php</code> donne un nouveau lien, valide 24 heures.</p></section>';
    page('Sécurité', $h, '/plus');
}

/* ---------- Notifications ---------- */

if ($post && $chemin === '/push/abonnement') json_out(['ok' => push_enregistrer(json_in())]);

if ($post && $chemin === '/push/essai') {
    $n = push_tous(APP_NOM, 'Notification d\'essai : tout fonctionne.', '/');
    json_out(['envoyees' => $n]);
}

if ($chemin === '/plus/notifications') {
    $h = '<section class="bloc"><h1>Notifications</h1>'
        . '<div id="notif" data-cle="' . e((string)env('VAPID_PUBLIC', '')) . '"><p class="etat" id="notif-etat">Vérification...</p>'
        . '<div class="rangee"><button type="button" class="btn" id="notif-activer">Activer sur cet appareil</button><button type="button" class="btn secondaire" id="notif-essai" hidden>Envoyer un essai</button></div></div>'
        . '<p class="petit">Quelles notifications et à quelle heure : dans Administration, Notifications. Rien n\'est envoyé pendant les heures silencieuses (' . e(minutes_hm(reglage_int('silence_debut_min'))) . ' à ' . e(minutes_hm(reglage_int('silence_fin_min'))) . ').</p></section>';
    page('Notifications', $h, '/plus');
}

/* ---------- Corriger une journée passée (plan 10) ---------- */

if ($post && $chemin === '/plus/corriger') {
    $jour = (string)($_POST['jour'] ?? '');
    $act = (string)($_POST['action'] ?? '');
    if (!date_valide($jour) || $jour < date_depart() || $jour > aujourdhui()) redirect('/plus/corriger');
    if ($act === 'ajouter') {
        $n = max(1, min(60, (int)($_POST['n'] ?? 1)));
        corriger_ajouter($jour, $n, hm_en_minutes((string)($_POST['heure'] ?? '')));
        flash(pluriel($n, 'cigarette ajoutée', 'cigarettes ajoutées') . '.');
    } elseif ($act === 'retirer') {
        corriger_retirer((int)($_POST['id'] ?? 0));
        flash('Cigarette retirée.');
    } elseif ($act === 'heure') {
        $m = hm_en_minutes((string)($_POST['heure'] ?? ''));
        if ($m === null) flash('Heure invalide.');
        elseif (corriger_heure((int)($_POST['id'] ?? 0), $m)) flash('Heure corrigée.');
        else flash('Cette heure est dans le futur.');
    } elseif ($act === 'declencheur') {
        $d = (string)($_POST['declencheur_id'] ?? '');
        flash(corriger_declencheur((int)($_POST['id'] ?? 0), ctype_digit($d) && (int)$d > 0 ? (int)$d : null) ? 'Déclencheur changé.' : 'Rien de changé.');
    }
    redirect('/plus/corriger?jour=' . $jour);
}

if ($chemin === '/plus/corriger') {
    $jour = (string)($_GET['jour'] ?? jour_ajoute(aujourdhui(), -1));
    if (!date_valide($jour) || $jour < date_depart() || $jour > aujourdhui()) $jour = max(date_depart(), jour_ajoute(aujourdhui(), -1));
    $l = ligne_plan($jour);
    $cigs = q('SELECT id, ts, declencheur_id FROM cigarettes WHERE jour = ? AND supprimee = 0 ORDER BY ts, id', [$jour])->fetchAll();
    // Déclencheurs actifs, plus ceux déjà utilisés ce jour-là même s'ils sont désactivés depuis
    $decs = ['' => 'Pas précisé'] + array_column(q('SELECT id, nom FROM declencheurs WHERE actif = 1 OR id IN (SELECT declencheur_id FROM cigarettes WHERE jour = ? AND declencheur_id IS NOT NULL) ORDER BY ordre, id', [$jour])->fetchAll(), 'nom', 'id');
    $h = '<section class="bloc"><h1>Corriger une journée</h1>'
        . '<form method="get" action="/plus/corriger" class="form rangee">' . champ('jour', 'Jour', $jour, 'date', ['min' => date_depart(), 'max' => aujourdhui()]) . bouton('Afficher', 'btn secondaire') . '</form>'
        . '<p class="gros">' . e(date_fr($jour, true)) . ' : ' . count($cigs) . ' / ' . (int)($l['permises'] ?? 0) . '</p>'
        . '<p class="petit">L\'objectif de la journée ne change pas. Les totaux et les séries sont recalculés; une étape déjà obtenue reste obtenue.</p>'
        . form('/plus/corriger', '<input type="hidden" name="jour" value="' . e($jour) . '"><input type="hidden" name="action" value="ajouter">'
            . champ('n', 'Combien en ajouter', '1', 'number', ['min' => '1', 'max' => '60']) . champ('heure', 'Heure (facultatif)', '', 'time') . bouton('Ajouter', 'btn'), 'form rangee')
        . '<ul class="liste-simple cigs-jour">';
    foreach ($cigs as $c) {
        $hm = heure_locale(ts_utc((string)$c['ts']));
        $mi = minutes_locales(ts_utc((string)$c['ts']));
        $h .= '<li><span>' . e($hm) . '</span>'
            . form('/plus/corriger', '<input type="hidden" name="jour" value="' . e($jour) . '"><input type="hidden" name="id" value="' . (int)$c['id'] . '"><input type="hidden" name="action" value="heure"><input type="time" name="heure" aria-label="Nouvelle heure" value="' . sprintf('%02d:%02d', intdiv($mi, 60), $mi % 60) . '">' . bouton('Changer', 'lien'), 'form-ligne')
            . form('/plus/corriger', '<input type="hidden" name="jour" value="' . e($jour) . '"><input type="hidden" name="id" value="' . (int)$c['id'] . '"><input type="hidden" name="action" value="declencheur">'
                . choix('declencheur_id', 'Déclencheur', $decs, (string)($c['declencheur_id'] ?? ''), '-' . (int)$c['id']) . bouton('Changer', 'lien'), 'form-ligne')
            . form('/plus/corriger', '<input type="hidden" name="jour" value="' . e($jour) . '"><input type="hidden" name="id" value="' . (int)$c['id'] . '"><input type="hidden" name="action" value="retirer">' . bouton('Retirer', 'lien danger'), 'form-ligne')
            . '</li>';
    }
    $h .= '</ul></section>';
    page('Corriger', $h, '/plus');
}
