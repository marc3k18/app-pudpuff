<?php
declare(strict_types=1);
// Account menu pages: security (passkeys, password), notifications, correcting a day, changelog.

// R60: the Plus page is replaced by the account menu at the top; the old URL leads back home.
if ($chemin === '/plus') redirect('/');

if ($chemin === '/plus/changements') {
    $h = '<section class="bloc"><h1>Nouveautés</h1>';
    foreach (CHANGELOG as [$v, $d, $txt]) $h .= '<h2>Version ' . e($v) . ' <small>' . e(date_fr($d, true)) . '</small></h2><ul class="liste-simple">' . implode('', array_map(fn($t) => '<li>' . e($t) . '</li>', $txt)) . '</ul>';
    page('Nouveautés', $h . '</section>', '/plus');
}

/* ---------- Security: passkeys and password ---------- */

// Adding a passkey gives lasting access: an open session is not enough, the user confirms who they are first
if ($post && $chemin === '/confirmer/options') json_out(wa_reauth_options((int)account()['id']));

if ($post && $chemin === '/confirmer/cle') {
    try {
        wa_login_verify(json_in(), 'reauth', (int)account()['id']);
        $_SESSION['auth_at'] = time();
        json_out(['ok' => true]);
    } catch (Throwable $ex) {
        json_out(['erreur' => wa_error_message($ex)], 400);
    }
}

if ($post && $chemin === '/confirmer/mdp') {
    if (($attente = login_delay()) > 0) json_out(['erreur' => too_many_attempts($attente)], 429);
    $mdp = json_in()['mdp'] ?? '';
    if (!account()['mdp_hash'] || !is_string($mdp) || !password_verify($mdp, (string)account()['mdp_hash'])) {
        record_attempt(false);
        json_out(['erreur' => 'Mot de passe actuel incorrect.'], 400);
    }
    record_attempt(true);
    $_SESSION['auth_at'] = time();
    json_out(['ok' => true]);
}

if ($post && str_starts_with($chemin, '/cle/ajout/') && !recently_confirmed()) json_out(['erreur' => 'Confirme d\'abord que c\'est bien toi.', 'confirmer' => true], 403);

if ($post && $chemin === '/cle/ajout/options') json_out(wa_register_options(account()));

if ($post && $chemin === '/cle/ajout/verifier') {
    try {
        $in = json_in();
        wa_register_verify(account(), $in, (string)($in['nom'] ?? ''));
        json_out(['ok' => true]);
    } catch (Throwable $ex) {
        json_out(['erreur' => wa_error_message($ex)], 400);
    }
}

if ($post && $chemin === '/plus/securite/retirer-cle') {
    $n = (int)q('SELECT COUNT(*) FROM cles_acces WHERE compte_id = ?', [account()['id']])->fetchColumn();
    if ($n <= 1 && !account()['mdp_hash']) flash('Garde au moins une façon d\'entrer.');
    else {
        q('DELETE FROM cles_acces WHERE id = ? AND compte_id = ?', [(int)($_POST['id'] ?? 0), account()['id']]);
        bump_sessions((int)account()['id']);
        flash('Clé d\'accès retirée.');
    }
    redirect('/plus/securite');
}

if ($post && $chemin === '/plus/securite/mdp') {
    $c = account();
    $ancien = (string)($_POST['ancien'] ?? '');
    $pw = (string)($_POST['mdp'] ?? '');
    if ($c['mdp_hash'] && ($attente = login_delay()) > 0) {
        flash(too_many_attempts($attente));
    } elseif ($c['mdp_hash'] && !password_verify($ancien, (string)$c['mdp_hash'])) {
        record_attempt(false);
        flash('Mot de passe actuel incorrect.');
    } elseif (($p = password_problem($pw)) !== null) {
        flash($p);
    } elseif ($pw !== (string)($_POST['mdp2'] ?? '')) {
        flash('Les deux mots de passe ne sont pas pareils.');
    } else {
        q('UPDATE comptes SET mdp_hash = ? WHERE id = ?', [hash_password($pw), $c['id']]);
        bump_sessions((int)$c['id']);
        record_attempt(true);
        flash('Mot de passe changé. Tes autres appareils devront se reconnecter.');
    }
    redirect('/plus/securite');
}

if ($post && $chemin === '/plus/securite/nom') {
    $nom = trim((string)($_POST['nom'] ?? ''));
    if (($pb = name_problem($nom)) !== null) flash($pb);
    elseif (q('SELECT 1 FROM comptes WHERE nom = ? AND id <> ?', [$nom, account()['id']])->fetchColumn()) flash('Ce nom est déjà pris.');
    else {
        q('UPDATE comptes SET nom = ? WHERE id = ?', [$nom, account()['id']]);
        flash('Nom d\'utilisateur changé : ' . $nom . '.');
    }
    redirect('/plus/securite');
}

if ($chemin === '/plus/securite') {
    $cles = q('SELECT id, nom, cree_le, utilise_le FROM cles_acces WHERE compte_id = ? ORDER BY id', [account()['id']])->fetchAll();
    $h = '<section class="bloc"><h1>Sécurité</h1><h2>Nom d\'utilisateur</h2>'
        . form('/plus/securite/nom', field('nom', 'Nom d\'utilisateur', (string)account()['nom'], 'text', ['autocomplete' => 'username', 'autocapitalize' => 'none', 'required' => true, 'maxlength' => '40']) . button('Changer le nom', 'btn secondaire'))
        . '<h2>Clés d\'accès</h2>';
    if (!$cles) $h .= '<p>Aucune clé d\'accès. Ajoute celle de ce téléphone : tu vas entrer avec ton empreinte ou ton NIP.</p>';
    else {
        $h .= '<ul class="liste-simple">';
        foreach ($cles as $k) $h .= '<li><strong>' . e($k['nom']) . '</strong> <small>' . ($k['utilise_le'] ? 'utilisée le ' . e(date_fr(substr((string)$k['utilise_le'], 0, 10))) : 'jamais utilisée') . '</small>'
            . form('/plus/securite/retirer-cle', '<input type="hidden" name="id" value="' . (int)$k['id'] . '">' . button('Retirer', 'lien danger'), 'form-ligne') . '</li>';
        $h .= '</ul>';
    }
    $h .= '<p class="erreur" id="cle-erreur" hidden role="alert"></p>'
        . '<label class="champ" for="cle-nom"><span>Nom de l\'appareil</span><input id="cle-nom" type="text" maxlength="80" value="Mon cellulaire"></label>'
        . '<button type="button" class="btn" id="cle-ajout">' . icon('cle') . ' Ajouter une clé d\'accès</button>'
        . '<div id="confirmer" class="carte" hidden><h3>Confirme que c\'est bien toi</h3><p>Avant de continuer, utilise ' . ($cles ? 'une clé que t\'as déjà ou ton mot de passe actuel' : 'ton mot de passe actuel') . '.</p>'
        . ($cles ? '<button type="button" class="btn" id="confirmer-cle">' . icon('cle') . ' Avec ma clé d\'accès</button>' : '')
        . (account()['mdp_hash'] ? '<form class="form" id="confirmer-mdp">' . field('mdp', 'Mot de passe actuel', '', 'password', ['id' => 'confirmer-champ', 'autocomplete' => 'current-password', 'required' => true]) . button('Avec mon mot de passe', 'btn secondaire') . '</form>' : '')
        . '</div></section>';
    $h .= '<section class="bloc"><h2>Mot de passe de secours</h2>'
        . form('/plus/securite/mdp', (account()['mdp_hash'] ? field('ancien', 'Mot de passe actuel', '', 'password', ['autocomplete' => 'current-password', 'required' => true]) : '')
            . field('mdp', 'Nouveau mot de passe', '', 'password', ['autocomplete' => 'new-password', 'required' => true])
            . field('mdp2', 'Encore une fois', '', 'password', ['autocomplete' => 'new-password', 'required' => true]) . button('Changer le mot de passe', 'btn secondaire'))
        . '<p class="petit">Accès perdu? Sur le serveur : <code>php ' . e(APP_ROOT) . '/bin/lien-acces.php</code> donne un nouveau lien, valide 24 heures.</p></section>';
    $relie = setting(WIDGET_KEY) !== '';
    $h .= '<section class="bloc" id="widget"><h2>Widget Android</h2>'
        . '<p>' . ($relie ? 'Un widget est relié. Il voit ton compte du jour et l\'heure de tes deux dernières cigarettes, et il peut en noter une.' : 'Aucun widget relié. Installe d\'abord l\'appli du widget sur ce téléphone.') . '</p>'
        . '<p class="erreur" id="widget-erreur" hidden role="alert"></p>'
        . '<div class="rangee"><button type="button" class="btn secondaire" id="widget-relier">' . ($relie ? 'Relier encore' : 'Relier le widget') . '</button>'
        . '<a class="btn" id="widget-ouvrir" hidden>Ouvrir dans le widget</a></div>'
        . ($relie ? '<p class="petit">Relier encore coupe l\'ancien accès.</p>' . form('/plus/securite/widget/couper', button('Couper l\'accès du widget', 'lien danger'), 'form-ligne') : '')
        . '</section>';
    page('Sécurité', $h, '/plus');
}

/* ---------- Android widget: its own key, shown once, only its hash is kept ---------- */

if ($post && $chemin === '/plus/securite/widget') {
    if (!recently_confirmed()) json_out(['erreur' => 'Confirme d\'abord que c\'est bien toi.', 'confirmer' => true], 403);
    json_out(['ok' => true, 'lien' => widget_link(widget_new_key())]);
}

if ($post && $chemin === '/plus/securite/widget/couper') {
    setting_set(WIDGET_KEY, '');
    flash('Le widget n\'a plus accès à tes données.');
    redirect('/plus/securite');
}

/* ---------- Notifications ---------- */

if ($post && $chemin === '/push/abonnement') json_out(['ok' => push_register(json_in())]);

if ($post && $chemin === '/push/essai') {
    $n = push_all(APP_NAME, 'Notification d\'essai : tout fonctionne.', '/');
    json_out(['envoyees' => $n]);
}

if ($chemin === '/plus/notifications') {
    $h = '<section class="bloc"><h1>Notifications</h1>'
        . '<div id="notif" data-cle="' . e((string)env('VAPID_PUBLIC', '')) . '"><p class="etat" id="notif-etat">Vérification...</p>'
        . '<div class="rangee"><button type="button" class="btn" id="notif-activer">' . icon('cloche', 20) . 'Activer sur cet appareil</button><button type="button" class="btn secondaire" id="notif-essai" hidden>Envoyer un essai</button></div></div>'
        . '<p class="petit">Quelles notifications et à quelle heure : dans Administration, Notifications. Rien n\'est envoyé pendant les heures silencieuses (' . e(minutes_to_hm(setting_int('silence_debut_min'))) . ' à ' . e(minutes_to_hm(setting_int('silence_fin_min'))) . ').</p></section>';
    page('Notifications', $h, '/plus');
}

/* ---------- Correct a past day ---------- */

if ($post && $chemin === '/plus/corriger') {
    $jour = (string)($_POST['jour'] ?? '');
    $act = (string)($_POST['action'] ?? '');
    if (!is_valid_date($jour) || $jour < start_date() || $jour > today()) redirect('/plus/corriger');
    if ($act === 'ajouter') {
        $n = max(1, min(60, (int)($_POST['n'] ?? 1)));
        correction_add($jour, $n, hm_to_minutes((string)($_POST['heure'] ?? '')));
        flash(plural($n, 'cigarette ajoutée', 'cigarettes ajoutées') . '.');
    } elseif ($act === 'retirer') {
        correction_remove((int)($_POST['id'] ?? 0));
        flash('Cigarette retirée.');
    } elseif ($act === 'heure') {
        $m = hm_to_minutes((string)($_POST['heure'] ?? ''));
        if ($m === null) flash('Heure invalide.');
        elseif (correction_time((int)($_POST['id'] ?? 0), $m)) flash('Heure corrigée.');
        else flash('Cette heure est dans le futur.');
    } elseif ($act === 'declencheur') {
        $d = (string)($_POST['declencheur_id'] ?? '');
        flash(correction_trigger((int)($_POST['id'] ?? 0), ctype_digit($d) && (int)$d > 0 ? (int)$d : null) ? 'Déclencheur changé.' : 'Rien de changé.');
    }
    redirect('/plus/corriger?jour=' . $jour);
}

if ($chemin === '/plus/corriger') {
    $jour = (string)($_GET['jour'] ?? add_days(today(), -1));
    if (!is_valid_date($jour) || $jour < start_date() || $jour > today()) $jour = max(start_date(), add_days(today(), -1));
    $l = plan_row($jour);
    $cigs = q('SELECT id, ts, declencheur_id FROM cigarettes WHERE jour = ? AND supprimee = 0 ORDER BY ts, id', [$jour])->fetchAll();
    // Active triggers, plus those already used that day even if they were disabled since
    $decs = ['' => 'Pas précisé'] + array_column(q('SELECT id, nom FROM declencheurs WHERE actif = 1 OR id IN (SELECT declencheur_id FROM cigarettes WHERE jour = ? AND declencheur_id IS NOT NULL) ORDER BY ordre, id', [$jour])->fetchAll(), 'nom', 'id');
    $h = '<section class="bloc"><h1>Corriger une journée</h1>'
        . '<form method="get" action="/plus/corriger" class="form rangee">' . field('jour', 'Jour', $jour, 'date', ['min' => start_date(), 'max' => today()]) . button('Afficher', 'btn secondaire') . '</form>'
        . '<p class="gros">' . e(date_fr($jour, true)) . ' : ' . count($cigs) . ' / ' . (int)($l['permises'] ?? 0) . '</p>'
        . '<p class="petit">L\'objectif de la journée ne change pas. Les totaux et les séries sont recalculés; une étape déjà obtenue reste obtenue.</p>'
        . form('/plus/corriger', '<input type="hidden" name="jour" value="' . e($jour) . '"><input type="hidden" name="action" value="ajouter">'
            . field('n', 'Combien en ajouter', '1', 'number', ['min' => '1', 'max' => '60']) . field('heure', 'Heure (facultatif)', '', 'time') . button('Ajouter', 'btn'), 'form rangee')
        . '<ul class="liste-simple cigs-jour">';
    foreach ($cigs as $c) {
        $hm = local_time(ts_utc((string)$c['ts']));
        $mi = local_minutes(ts_utc((string)$c['ts']));
        $h .= '<li><span>' . e($hm) . '</span>'
            . form('/plus/corriger', '<input type="hidden" name="jour" value="' . e($jour) . '"><input type="hidden" name="id" value="' . (int)$c['id'] . '"><input type="hidden" name="action" value="heure"><input type="time" name="heure" aria-label="Nouvelle heure" value="' . sprintf('%02d:%02d', intdiv($mi, 60), $mi % 60) . '">' . button('Changer', 'lien'), 'form-ligne')
            . form('/plus/corriger', '<input type="hidden" name="jour" value="' . e($jour) . '"><input type="hidden" name="id" value="' . (int)$c['id'] . '"><input type="hidden" name="action" value="declencheur">'
                . choice('declencheur_id', 'Déclencheur', $decs, (string)($c['declencheur_id'] ?? ''), '-' . (int)$c['id']) . button('Changer', 'lien'), 'form-ligne')
            . form('/plus/corriger', '<input type="hidden" name="jour" value="' . e($jour) . '"><input type="hidden" name="id" value="' . (int)$c['id'] . '"><input type="hidden" name="action" value="retirer">' . button('Retirer', 'lien danger'), 'form-ligne')
            . '</li>';
    }
    $h .= '</ul></section>';
    page('Corriger', $h, '/plus');
}
