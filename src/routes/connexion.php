<?php
declare(strict_types=1);
// Sign-in: passkey first, password as a fallback. One-time access link to create the account or recover access.

/** Valid access link (unused, not expired) for this token, or null. */
function is_valid_link(string $jeton): ?array
{
    if (!preg_match('~^[A-Za-z0-9_-]{40,64}$~', $jeton)) return null;
    return q('SELECT id FROM liens_acces WHERE hash = ? AND utilise_le IS NULL AND expire_le > UTC_TIMESTAMP()', [hash('sha256', $jeton)])->fetch() ?: null;
}

if ($chemin === '/connexion') {
    if (account()) redirect('/');
    $erreur = '';
    if ($post) {
        $attente = login_delay(true);
        if ($attente > 0) {
            $erreur = too_many_attempts($attente) . ' Ta clé d\'accès marche encore.';
        } else {
            $pw = (string)($_POST['mdp'] ?? '');
            $nom = trim((string)($_POST['nom'] ?? ''));
            // The name is compared case-insensitively (database collation)
            $c = $nom === '' ? null : (q('SELECT id, mdp_hash FROM comptes WHERE nom = ?', [mb_substr($nom, 0, 60)])->fetch() ?: null);
            // Same work whether the name exists or not: the response time does not reveal the name
            $hash = ($c && $c['mdp_hash']) ? (string)$c['mdp_hash'] : '$argon2id$v=19$m=65536,t=4,p=1$ci5pT2kzdEo5SHNPZHpPSQ$9m8oLt6S5leW38756qFi5d61gdmJzxN60unYYKTpT50';
            $bon = $pw !== '' && password_verify($pw, $hash);
            if ($c && $c['mdp_hash'] && $bon) {
                record_attempt(true);
                if (password_needs_rehash((string)$c['mdp_hash'], PASSWORD_ARGON2ID)) q('UPDATE comptes SET mdp_hash = ? WHERE id = ?', [hash_password($pw), $c['id']]);
                sign_in((int)$c['id']);
                redirect('/');
            }
            record_attempt(false);
            $erreur = 'Nom d\'utilisateur ou mot de passe incorrect.';
        }
    }
    $existe = (bool)q('SELECT 1 FROM comptes LIMIT 1')->fetchColumn();
    $corps = '<section class="accueil-connexion">' . logo(200, 'logo-grand')
        . '<h1 class="visuel-cache">' . e(APP_NAME) . '</h1>'
        . (($_GET['sortie'] ?? '') === '1' ? '<p class="flash" role="status">Tu es déconnecté. Les données de ce téléphone sont effacées. Les notifications de cet appareil sont arrêtées : après ta prochaine connexion, réactive-les dans le menu en haut à droite, Notifications.</p>' : '');
    if (!$existe) {
        $corps .= '<p>Le compte n\'est pas encore créé. Sur le serveur, lance <code>php ' . e(APP_ROOT) . '/bin/lien-acces.php</code> et ouvre le lien qu\'il donne.</p>';
    } else {
        $corps .= '<p class="erreur" id="cle-erreur"' . ($erreur === '' ? ' hidden' : '') . ' role="alert">' . e($erreur) . '</p>'
            . '<button type="button" class="btn grand" id="cle-connexion" hidden>' . icon('cle') . ' Entrer avec ma clé d\'accès</button>'
            . '<p class="ou" id="cle-ou" hidden>ou</p>'
            . form('/connexion', field('nom', 'Nom d\'utilisateur', (string)($_POST['nom'] ?? ''), 'text', ['autocomplete' => 'username', 'autocapitalize' => 'none', 'spellcheck' => 'false', 'required' => true, 'maxlength' => '40'])
                . field('mdp', 'Mot de passe', '', 'password', ['autocomplete' => 'current-password', 'required' => true]) . button('Entrer', 'btn secondaire'));
    }
    page('Connexion', $corps . '</section>', '', ['sans_nav' => true, 'classe' => 'page-connexion']);
}

// No brake here: a passkey cannot be guessed, and it is the way in when the password form is locked.
// A refused key is only logged: it must not lock the password form either.
if ($post && $chemin === '/cle/connexion/options') {
    json_out(wa_login_options());
}

if ($post && $chemin === '/cle/connexion/verifier') {
    try {
        $uid = wa_login_verify(json_in());
        record_attempt(true);
        sign_in($uid);
        json_out(['ok' => true]);
    } catch (Throwable $ex) {
        error_log('pudpuff : clé d\'accès refusée depuis ' . client_ip());
        json_out(['erreur' => wa_error_message($ex)], 400);
    }
}

if (preg_match('~^/acces/([A-Za-z0-9_-]+)$~', $chemin, $m)) {
    $jeton = $m[1];
    $lien = is_valid_link($jeton);
    if (!$lien) {
        page('Lien d\'accès', '<section class="accueil-connexion">' . logo(120, 'logo-grand') . '<h1>Ce lien ne marche plus</h1><p>Il a déjà servi ou il a plus de 24 heures. Sur le serveur, lance <code>php ' . e(APP_ROOT) . '/bin/lien-acces.php</code> pour en avoir un nouveau.</p></section>', '', ['sans_nav' => true, 'classe' => 'page-connexion']);
    }
    $erreur = '';
    if ($post) {
        $pw = (string)($_POST['mdp'] ?? '');
        $pw2 = (string)($_POST['mdp2'] ?? '');
        $existant = q('SELECT id, nom FROM comptes ORDER BY id LIMIT 1')->fetch();
        $nom = $existant ? (string)$existant['nom'] : trim((string)($_POST['nom'] ?? ''));
        $erreur = name_problem($nom) ?? password_problem($pw) ?? ($pw !== $pw2 ? 'Les deux mots de passe ne sont pas pareils.' : '');
        if ($erreur === '') {
            // One-time use: mark the link first, and only if it is still free
            if (q('UPDATE liens_acces SET utilise_le = UTC_TIMESTAMP() WHERE id = ? AND utilise_le IS NULL', [$lien['id']])->rowCount() !== 1) redirect('/connexion');
            $c = q('SELECT id FROM comptes ORDER BY id LIMIT 1')->fetch();
            if (!$c) {
                q('INSERT INTO comptes (nom, mdp_hash) VALUES (?, ?)', [$nom, hash_password($pw)]);
                $uid = (int)db()->lastInsertId();
            } else {
                $uid = (int)$c['id'];
                q('UPDATE comptes SET mdp_hash = ? WHERE id = ?', [hash_password($pw), $uid]);
                bump_sessions($uid);
            }
            sign_in($uid);
            flash('Mot de passe enregistré. Ajoute maintenant ta clé d\'accès : c\'est plus rapide à chaque ouverture.');
            redirect('/plus/securite');
        }
    }
    $corps = '<section class="accueil-connexion">' . logo(140, 'logo-grand') . '<h1>Bienvenue dans ' . e(APP_NAME) . '</h1>'
        . '<p>Choisis ton mot de passe de secours. Ensuite, tu vas enregistrer ta clé d\'accès (empreinte ou NIP du téléphone).</p>'
        . ($erreur !== '' ? '<p class="erreur" role="alert">' . e($erreur) . '</p>' : '')
        . form('/acces/' . $jeton,
            (($ex = q('SELECT nom FROM comptes ORDER BY id LIMIT 1')->fetchColumn()) !== false
                ? '<p>Nom d\'utilisateur : <strong>' . e($ex) . '</strong></p><input type="text" name="nom" value="' . e($ex) . '" autocomplete="username" hidden>'
                : field('nom', 'Nom d\'utilisateur', 'Marc', 'text', ['autocomplete' => 'username', 'autocapitalize' => 'none', 'required' => true, 'maxlength' => '40']))
            . field('mdp', 'Mot de passe (' . max(8, setting_int('mdp_min')) . ' caractères ou plus)', '', 'password', ['autocomplete' => 'new-password', 'required' => true, 'minlength' => (string)max(8, setting_int('mdp_min'))])
            . field('mdp2', 'Encore une fois', '', 'password', ['autocomplete' => 'new-password', 'required' => true])
            . button('Enregistrer et continuer', 'btn grand'))
        . '</section>';
    page('Lien d\'accès', $corps, '', ['sans_nav' => true, 'classe' => 'page-connexion']);
}

if ($post && $chemin === '/deconnexion') {
    $_SESSION = [];
    session_destroy();
    // R44: the phone erases its copy (cached day page, state, queue, service worker)
    header('Clear-Site-Data: "cache", "storage"');
    redirect('/connexion?sortie=1');
}
