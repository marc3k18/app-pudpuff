<?php
declare(strict_types=1);
// Connexion (plan 11.3) : clé d'accès d'abord, mot de passe en secours. Lien d'accès à usage unique pour créer le compte ou dépanner.

/** Lien d'accès valide (non utilisé, non expiré) pour ce jeton, ou null. */
function lien_valide(string $jeton): ?array
{
    if (!preg_match('~^[A-Za-z0-9_-]{40,64}$~', $jeton)) return null;
    return q('SELECT id FROM liens_acces WHERE hash = ? AND utilise_le IS NULL AND expire_le > UTC_TIMESTAMP()', [hash('sha256', $jeton)])->fetch() ?: null;
}

if ($chemin === '/connexion') {
    if (compte()) redirect('/');
    $erreur = '';
    if ($post) {
        $attente = attente_connexion(true);
        if ($attente > 0) {
            $erreur = 'Trop d\'essais. Réessaie dans ' . pluriel((int)ceil($attente / 60), 'minute', 'minutes') . '. Ta clé d\'accès marche encore.';
        } else {
            $pw = (string)($_POST['mdp'] ?? '');
            $nom = trim((string)($_POST['nom'] ?? ''));
            // Le nom est comparé sans tenir compte des majuscules (collation de la base)
            $c = $nom === '' ? null : (q('SELECT id, mdp_hash FROM comptes WHERE nom = ?', [mb_substr($nom, 0, 60)])->fetch() ?: null);
            // Même travail que le nom existe ou non : le temps de réponse ne révèle pas le nom
            $hash = ($c && $c['mdp_hash']) ? (string)$c['mdp_hash'] : '$argon2id$v=19$m=65536,t=4,p=1$ci5pT2kzdEo5SHNPZHpPSQ$9m8oLt6S5leW38756qFi5d61gdmJzxN60unYYKTpT50';
            $bon = $pw !== '' && password_verify($pw, $hash);
            if ($c && $c['mdp_hash'] && $bon) {
                noter_tentative(true);
                if (password_needs_rehash((string)$c['mdp_hash'], PASSWORD_ARGON2ID)) q('UPDATE comptes SET mdp_hash = ? WHERE id = ?', [hacher_mdp($pw), $c['id']]);
                connecter((int)$c['id']);
                redirect('/');
            }
            noter_tentative(false);
            $erreur = 'Nom d\'utilisateur ou mot de passe incorrect.';
        }
    }
    $existe = (bool)q('SELECT 1 FROM comptes LIMIT 1')->fetchColumn();
    $corps = '<section class="accueil-connexion">' . logo(200, 'logo-grand')
        . '<h1 class="visuel-cache">' . e(APP_NOM) . '</h1>'
        . (($_GET['sortie'] ?? '') === '1' ? '<p class="flash" role="status">Tu es déconnecté. Les données de ce téléphone sont effacées. Les notifications de cet appareil sont arrêtées : réactive-les dans Plus après ta prochaine connexion.</p>' : '');
    if (!$existe) {
        $corps .= '<p>Le compte n\'est pas encore créé. Sur le serveur, lance <code>php /var/www/pudpuff/bin/lien-acces.php</code> et ouvre le lien qu\'il donne.</p>';
    } else {
        $corps .= '<p class="erreur" id="cle-erreur"' . ($erreur === '' ? ' hidden' : '') . ' role="alert">' . e($erreur) . '</p>'
            . '<button type="button" class="btn grand" id="cle-connexion" hidden>' . icone('cle') . ' Entrer avec ma clé d\'accès</button>'
            . '<p class="ou" id="cle-ou" hidden>ou</p>'
            . form('/connexion', champ('nom', 'Nom d\'utilisateur', (string)($_POST['nom'] ?? ''), 'text', ['autocomplete' => 'username', 'autocapitalize' => 'none', 'spellcheck' => 'false', 'required' => true, 'maxlength' => '40'])
                . champ('mdp', 'Mot de passe', '', 'password', ['autocomplete' => 'current-password', 'required' => true]) . bouton('Entrer', 'btn secondaire'));
    }
    page('Connexion', $corps . '</section>', '', ['sans_nav' => true, 'classe' => 'page-connexion']);
}

if ($post && $chemin === '/cle/connexion/options') {
    if (attente_connexion() > 0) json_out(['erreur' => 'Trop d\'essais. Réessaie plus tard.'], 429);
    json_out(wa_login_options());
}

if ($post && $chemin === '/cle/connexion/verifier') {
    if (attente_connexion() > 0) json_out(['erreur' => 'Trop d\'essais. Réessaie plus tard.'], 429);
    try {
        $uid = wa_login_verify(json_in());
        noter_tentative(true);
        connecter($uid);
        json_out(['ok' => true]);
    } catch (Throwable $ex) {
        noter_tentative(false);
        json_out(['erreur' => wa_error_message($ex)], 400);
    }
}

if (preg_match('~^/acces/([A-Za-z0-9_-]+)$~', $chemin, $m)) {
    $jeton = $m[1];
    $lien = lien_valide($jeton);
    if (!$lien) {
        page('Lien d\'accès', '<section class="accueil-connexion">' . logo(120, 'logo-grand') . '<h1>Ce lien ne marche plus</h1><p>Il a déjà servi ou il a plus de 24 heures. Sur le serveur, lance <code>php /var/www/pudpuff/bin/lien-acces.php</code> pour en avoir un nouveau.</p></section>', '', ['sans_nav' => true, 'classe' => 'page-connexion']);
    }
    $erreur = '';
    if ($post) {
        $pw = (string)($_POST['mdp'] ?? '');
        $pw2 = (string)($_POST['mdp2'] ?? '');
        $existant = q('SELECT id, nom FROM comptes ORDER BY id LIMIT 1')->fetch();
        $nom = $existant ? (string)$existant['nom'] : trim((string)($_POST['nom'] ?? ''));
        $erreur = probleme_nom($nom) ?? probleme_mdp($pw) ?? ($pw !== $pw2 ? 'Les deux mots de passe ne sont pas pareils.' : '');
        if ($erreur === '') {
            // Usage unique : on marque le lien d'abord, et seulement s'il est encore libre
            if (q('UPDATE liens_acces SET utilise_le = UTC_TIMESTAMP() WHERE id = ? AND utilise_le IS NULL', [$lien['id']])->rowCount() !== 1) redirect('/connexion');
            $c = q('SELECT id FROM comptes ORDER BY id LIMIT 1')->fetch();
            if (!$c) {
                q('INSERT INTO comptes (nom, mdp_hash) VALUES (?, ?)', [$nom, hacher_mdp($pw)]);
                $uid = (int)db()->lastInsertId();
            } else {
                $uid = (int)$c['id'];
                q('UPDATE comptes SET mdp_hash = ? WHERE id = ?', [hacher_mdp($pw), $uid]);
                bump_sessions($uid);
            }
            connecter($uid);
            flash('Mot de passe enregistré. Ajoute maintenant ta clé d\'accès : c\'est plus rapide à chaque ouverture.');
            redirect('/plus/securite');
        }
    }
    $corps = '<section class="accueil-connexion">' . logo(140, 'logo-grand') . '<h1>Bienvenue dans ' . e(APP_NOM) . '</h1>'
        . '<p>Choisis ton mot de passe de secours. Ensuite, tu vas enregistrer ta clé d\'accès (empreinte ou NIP du téléphone).</p>'
        . ($erreur !== '' ? '<p class="erreur" role="alert">' . e($erreur) . '</p>' : '')
        . form('/acces/' . $jeton,
            (($ex = q('SELECT nom FROM comptes ORDER BY id LIMIT 1')->fetchColumn()) !== false
                ? '<p>Nom d\'utilisateur : <strong>' . e($ex) . '</strong></p><input type="text" name="nom" value="' . e($ex) . '" autocomplete="username" hidden>'
                : champ('nom', 'Nom d\'utilisateur', 'Marc', 'text', ['autocomplete' => 'username', 'autocapitalize' => 'none', 'required' => true, 'maxlength' => '40']))
            . champ('mdp', 'Mot de passe (' . max(8, reglage_int('mdp_min')) . ' caractères ou plus)', '', 'password', ['autocomplete' => 'new-password', 'required' => true, 'minlength' => (string)max(8, reglage_int('mdp_min'))])
            . champ('mdp2', 'Encore une fois', '', 'password', ['autocomplete' => 'new-password', 'required' => true])
            . bouton('Enregistrer et continuer', 'btn grand'))
        . '</section>';
    page('Lien d\'accès', $corps, '', ['sans_nav' => true, 'classe' => 'page-connexion']);
}

if ($post && $chemin === '/deconnexion') {
    $_SESSION = [];
    session_destroy();
    // R44 : le téléphone efface sa copie (page du jour en cache, état, file d'attente, service worker)
    header('Clear-Site-Data: "cache", "storage"');
    redirect('/connexion?sortie=1');
}
