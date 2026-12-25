<?php
declare(strict_types=1);
// Admin: every setting, the lists, corrections, export and reset.

/** Simple settings: key => [label, group, type, min, max]. Values live in the reglages table. */
// R60: icon of each settings group (same style as the titles in the rest of the app)
const ICON_GROUPS = ['Cigarettes' => 'cartouche', 'Plan' => 'plan', 'Saisie' => 'crayon', 'Notifications' => 'cloche', 'Affichage' => 'contraste', 'Journée' => 'horloge', 'Statistiques' => 'progres', 'Sécurité' => 'cle'];

const SETTING_DEFS = [
    'marque' => ['Marque', 'Cigarettes', 'texte', 0, 60],
    'reference' => ['Consommation de référence (par jour)', 'Cigarettes', 'int', 1, 80],
    'nb_cartouche' => ['Nombre par cartouche', 'Cigarettes', 'int', 1, 1000],
    'palier_final' => ['Palier final proposé', 'Plan', 'int', 0, 80],
    'jours_prolongation' => ['Jours de prolongation après un écart', 'Plan', 'int', 1, 14],
    'h_duree' => ['Méthode H : durée de la prochaine cartouche (jours)', 'Plan', 'int', 1, 120],
    'h_ajout' => ['Méthode H : jours ajoutés à chaque nouvelle cartouche', 'Plan', 'int', 0, 14],
    'h_plafond' => ['Méthode H : plafond du permis par jour', 'Plan', 'int', 0, 80],
    'lever_min' => ['Lever', 'Journée', 'heure', 0, 1439],
    'coucher_min' => ['Coucher', 'Journée', 'heure', 0, 1439],
    'silence_debut_min' => ['Heures silencieuses : début', 'Notifications', 'heure', 0, 1439],
    'silence_fin_min' => ['Heures silencieuses : fin', 'Notifications', 'heure', 0, 1439],
    'notif_matin' => ['Rappel du matin', 'Notifications', 'bool', 0, 1],
    'notif_matin_min' => ['Heure du rappel du matin', 'Notifications', 'heure', 0, 1439],
    'notif_permise' => ['Méthode D : « c\'est permis »', 'Notifications', 'bool', 0, 1],
    'notif_horaire' => ['Horaire planifié : heure prévue', 'Notifications', 'bool', 0, 1],
    'notif_soir' => ['Bilan du soir', 'Notifications', 'bool', 0, 1],
    'notif_soir_min' => ['Heure du bilan du soir', 'Notifications', 'heure', 0, 1439],
    'notif_achat' => ['Achat attendu bientôt', 'Notifications', 'bool', 0, 1],
    'notif_achat_seuil_jours' => ['Achat attendu : seuil (jours de consommation)', 'Notifications', 'int', 1, 14],
    'notif_discret' => ['Notifications discrètes (aucun chiffre sur l\'écran verrouillé)', 'Notifications', 'bool', 0, 1],
    'question_declencheur' => ['Demander le déclencheur après chaque cigarette', 'Saisie', 'bool', 0, 1],
    'question_secondes' => ['Temps pour choisir le déclencheur (secondes)', 'Saisie', 'int', 3, 60],
    'double_tap_s' => ['Protection contre le double tap (secondes)', 'Saisie', 'int', 1, 30],
    'minuteur_min' => ['Durée du minuteur d\'envie (minutes)', 'Saisie', 'int', 1, 30],
    'fenetre_moyenne' => ['Fenêtre des moyennes (jours)', 'Statistiques', 'int', 1, 90],
    'semaine_debut' => ['Premier jour de la semaine (1 : lundi, 0 : dimanche)', 'Statistiques', 'int', 0, 1],
    'fenetre_graphique' => ['Fenêtre du graphique (jours)', 'Statistiques', 'int', 7, 365],
    'session_jours' => ['Durée de la connexion (jours, 30 au plus)', 'Sécurité', 'int', 1, 30],
    'max_tentatives' => ['Échecs de connexion avant blocage d\'une heure', 'Sécurité', 'int', 3, 50],
    'mdp_min' => ['Longueur minimale du mot de passe', 'Sécurité', 'int', 8, 64],
    'max_tentatives_global' => ['Échecs par mot de passe en 15 minutes, toutes adresses, avant une pause d\'une minute', 'Sécurité', 'int', 5, 1000],
    'theme' => ['Thème', 'Affichage', 'theme', 0, 0],
];

/** R37: theme choice. auto follows the phone. */
const THEMES = ['auto' => 'Automatique (comme le téléphone)', 'sombre' => 'Sombre', 'clair' => 'Clair'];

/**
 * Editable lists: table => [title, columns [name => [label, type, maximum]]].
 * Types: texte, int, bool, url, contexte, typebadge, prix, declencheur, seuil.
 * R40: the maximum follows the database column (VARCHAR length, 65 535 for SMALLINT UNSIGNED, 32 767 for ordre,
 * 5 for difficulty). An out of bounds value gives a clear message instead of a 500 error.
 */
const LISTS = [
    'declencheurs' => ['Déclencheurs', ['nom' => ['Nom', 'texte', 60], 'ordre' => ['Ordre', 'int', 32767], 'actif' => ['Actif', 'bool'], 'plan' => ['Plan « quand, alors »', 'texte', 200]]],
    'moments' => ['Moments (méthode F)', ['nom' => ['Nom', 'texte', 60], 'quantite' => ['Quantité par jour', 'int', 65535], 'difficulte' => ['Difficulté (1 à 5)', 'int', 5], 'ordre' => ['Ordre', 'int', 32767], 'declencheur_id' => ['Déclencheur lié', 'declencheur'], 'actif' => ['Actif', 'bool']]],
    'formats_achat' => ['Formats d\'achat', ['nom' => ['Nom', 'texte', 60], 'nb_cigs' => ['Cigarettes', 'int', 65535], 'prix_cents' => ['Prix habituel ($)', 'prix'], 'ouvre_decompte' => ['Ouvre un décompte', 'bool'], 'ordre' => ['Ordre', 'int', 32767], 'actif' => ['Actif', 'bool']]],
    'phrases' => ['Phrases d\'encouragement', ['contexte' => ['Contexte', 'contexte'], 'texte' => ['Texte', 'texte', 300], 'actif' => ['Active', 'bool']]],
    'trucs' => ['Trucs du minuteur', ['texte' => ['Texte', 'texte', 200], 'ordre' => ['Ordre', 'int', 32767], 'actif' => ['Actif', 'bool']]],
    'badges' => ['Étapes et badges', ['type' => ['Type', 'typebadge'], 'nom' => ['Nom', 'texte', 80], 'description' => ['Description', 'texte', 200], 'seuil' => ['Seuil (jours, pourcentage, ou dollars pour l\'économie)', 'seuil', 1000000], 'ordre' => ['Ordre', 'int', 32767], 'actif' => ['Actif', 'bool']]],
    'etapes_sante' => ['Étapes santé (Le jour où tu arrêtes)', ['delai_minutes' => ['Délai (minutes)', 'int', 10000000], 'delai_texte' => ['Délai affiché', 'texte', 60], 'texte' => ['Texte', 'texte', 400], 'source_url' => ['Source (adresse)', 'url'], 'ordre' => ['Ordre', 'int', 32767]]],
    'fiches_info' => ['Fiches « Les aides pour arrêter »', ['titre' => ['Titre', 'texte', 100], 'texte' => ['Texte', 'texte', 800], 'source_nom' => ['Source (nom)', 'texte', 100], 'source_url' => ['Source (adresse)', 'url'], 'ordre' => ['Ordre', 'int', 32767], 'actif' => ['Active (relue et approuvée)', 'bool']]],
    'preparation_arret' => ['Préparation à l\'arrêt', ['texte' => ['Texte', 'texte', 200], 'fait' => ['Fait', 'bool'], 'ordre' => ['Ordre', 'int', 32767]]],
    'ressources' => ['Ressources d\'aide', ['nom' => ['Nom', 'texte', 100], 'telephone' => ['Téléphone', 'texte', 30], 'url' => ['Site', 'url'], 'details' => ['Détails', 'texte', 400], 'ordre' => ['Ordre', 'int', 32767]]],
];

const SENTENCE_CONTEXTS = ['sous' => 'Sous l\'objectif', 'pile' => 'Pile sur l\'objectif', 'depassement' => 'Dépassement', 'envie' => 'Envie résistée', 'palier' => 'Nouveau palier', 'serie' => 'Série de jours réussis', 'cartouche' => 'Cartouche qui dépasse la cible', 'matin' => 'Matin', 'soir' => 'Soir'];
const BADGE_TYPES = ['serie' => 'Jours de suite dans l\'objectif', 'cartouche' => 'Cartouche qui dure', 'sauve' => 'Économie par rapport à avant', 'palier' => 'Premier palier plus bas', 'zero' => 'Premier jour sans cigarette', 'baisse' => 'Première baisse (seuil en %)', 'periode' => 'Cartouche qui se rend à la cible'];

function list_value(string $type, mixed $v, ?int $max = null, string $typebadge = ''): mixed
{
    $v = is_string($v) ? trim($v) : $v;
    return match ($type) {
        'int' => is_numeric($v) ? max(0, min($max ?? 1000000, (int)$v)) : 0,
        // R40: threshold of a savings badge typed in dollars (converted once, here)
        'seuil' => $typebadge === 'sauve' ? (is_int($c = price_in_cents($v)) ? $c : 0) : (is_numeric($v) ? max(0, min($max ?? 1000000, (int)$v)) : 0),
        'bool' => $v === '1' ? 1 : 0,
        'prix' => ($c = price_in_cents($v)) === false ? null : $c,
        'url' => ($v !== '' && preg_match('~^https://[^\s<>"]{3,290}$~', (string)$v)) ? (string)$v : null,
        'contexte' => isset(SENTENCE_CONTEXTS[$v]) ? $v : 'sous',
        'typebadge' => isset(BADGE_TYPES[$v]) ? $v : 'serie',
        'declencheur' => is_numeric($v) && (int)$v > 0 ? (int)$v : null,
        default => mb_substr((string)$v, 0, $max ?? 400),
    };
}

function list_field(string $nom, string $type, mixed $val, string $libelle, ?int $max = null, string $typebadge = ''): string
{
    $v = (string)($val ?? '');
    return match ($type) {
        'seuil' => $typebadge === 'sauve'
            ? field($nom, 'Seuil ($)', $v === '' ? '' : number_format((int)$v / 100, 2, ',', ''), 'text', ['inputmode' => 'decimal'])
            : field($nom, $libelle, $v, 'text', ['inputmode' => 'decimal']),
        'bool' => checkbox($nom, $libelle, $v === '1'),
        'int' => field($nom, $libelle, $v, 'number', ['min' => '0'] + ($max !== null ? ['max' => (string)$max] : [])),
        'prix' => field($nom, $libelle, $v === '' ? '' : number_format((int)$v / 100, 2, ',', ''), 'text', ['inputmode' => 'decimal']),
        'url' => field($nom, $libelle, $v, 'url'),
        'contexte' => choice($nom, $libelle, SENTENCE_CONTEXTS, $v),
        'typebadge' => choice($nom, $libelle, BADGE_TYPES, $v),
        'declencheur' => choice($nom, $libelle, ['' => 'Aucun'] + array_column(q('SELECT id, nom FROM declencheurs ORDER BY ordre, id')->fetchAll(), 'nom', 'id'), $v),
        default => field($nom, $libelle, $v, 'text', $max !== null ? ['maxlength' => (string)$max] : []),
    };
}

/* ---------- R39: an item already in use cannot be deleted ---------- */

/** Where a list item is referenced: table => [[table, column], ...]. */
const LIST_REFERENCES = [
    'declencheurs' => [['cigarettes', 'declencheur_id'], ['moments', 'declencheur_id'], ['ecarts', 'declencheur_id']],
    'moments' => [['cigarettes', 'moment_id']],
];

function item_in_use(string $table, int $id): bool
{
    foreach (LIST_REFERENCES[$table] ?? [] as [$t, $c]) {
        if (q('SELECT EXISTS (SELECT 1 FROM ' . $t . ' WHERE ' . $c . ' = ?)', [$id])->fetchColumn()) return true;
    }
    return false;
}

/* ---------- R50: advanced settings collapsed ---------- */

/** Anchor of a settings group ("Sécurité" gives "g-securite"). */
function group_anchor(string $g): string
{
    return 'g-' . strtolower(strtr($g, ['é' => 'e', 'è' => 'e', ' ' => '-']));
}

/** Groups collapsed under "Réglages avancés" (advanced settings). */
const ADVANCED_GROUPS = ['g-journee', 'g-statistiques', 'g-securite', 'g-logo', 'g-donnees'];

/** Back to an admin group after saving; the advanced block opens if it contains it. */
function back_to_admin(string $ancre): never
{
    if (in_array($ancre, ADVANCED_GROUPS, true)) $_SESSION['admin_ouvert'] = 1;
    redirect('/admin#' . $ancre);
}

/* ---------- Actions ---------- */

if ($post && $chemin === '/admin/reglages') {
    $groupe = (string)($_POST['groupe'] ?? '');
    $err = [];
    $nouv = [];
    foreach (SETTING_DEFS as $k => [$lib, $g, $type, $min, $max]) {
        if ($g !== $groupe || !array_key_exists($k, $_POST)) continue;
        $v = (string)$_POST[$k];
        if ($type === 'bool') $v = $v === '1' ? '1' : '0';
        elseif ($type === 'heure') { $m = hm_to_minutes($v); if ($m === null) { $err[] = $lib; continue; } $v = (string)$m; }
        elseif ($type === 'int') { if (!is_numeric($v) || (int)$v < $min || (int)$v > $max) { $err[] = $lib . " ($min à $max)"; continue; } $v = (string)(int)$v; }
        elseif ($type === 'theme') { if (!isset(THEMES[$v])) { $err[] = $lib; continue; } }
        else $v = mb_substr(trim($v), 0, $max);
        $nouv[$k] = $v;
    }
    if (isset($nouv['lever_min']) || isset($nouv['coucher_min'])) {
        $cp = (int)current_timezone()['courant']['coupure'];
        $pb = schedule_problem((int)($nouv['lever_min'] ?? setting('lever_min')), (int)($nouv['coucher_min'] ?? setting('coucher_min')), $cp);
        if ($pb) $err[] = $pb;
    }
    if ($err) flash('Pas enregistré : ' . implode(', ', $err) . '.');
    else {
        foreach ($nouv as $k => $v) setting_set($k, $v);
        flash('Réglages enregistrés.');
    }
    back_to_admin(group_anchor($groupe));
}

if ($post && $chemin === '/admin/fuseau') {
    $tz = (string)($_POST['tz'] ?? '');
    $c = hm_to_minutes((string)($_POST['coupure'] ?? ''));
    if (!in_array($tz, DateTimeZone::listIdentifiers(), true) || $c === null) flash('Fuseau ou heure invalide.');
    elseif (($pb = schedule_problem(setting_int('lever_min'), setting_int('coucher_min'), $c)) !== null) flash($pb);
    else { change_timezone($tz, $c); flash('Changement prévu pour demain (prochain jour logique).'); }
    back_to_admin('g-journee');
}

if ($post && $chemin === '/admin/prix') {
    $p = price_in_cents($_POST['prix'] ?? '');
    $d = (string)($_POST['effet'] ?? '');
    if (!is_int($p) || $p <= 0 || !is_valid_date($d)) { flash('Prix ou date invalide.'); back_to_admin('g-cigarettes'); }
    // R17: a past date rewrites finished days: preview and confirmation first, nothing changes before that
    if ($d < today() && empty($_POST['confirmer'])) {
        $eff = past_price_effect($d, $p);
        $l = '';
        foreach ($eff as $x) $l .= '<tr><td>' . e(date_fr($x['jour'])) . '</td>' . ($x['avant'] === null ? '<td colspan="2"><small>sans saisie</small></td>' : '<td>' . e(money($x['avant'])) . '</td><td>' . e(money($x['apres'])) . '</td>') . '</tr>';
        $h = '<section class="bloc"><h1>Prix de cartouche à partir du ' . e(date_fr($d, true)) . '</h1>'
            . '<p>' . e(money($p)) . ' la cartouche. ' . ($eff ? 'Le coût de ces journées déjà terminées va changer :' : 'Aucune journée terminée n\'est touchée : un achat noté fixe déjà leur coût.') . '</p>'
            . ($eff ? '<table class="tableau"><thead><tr><th>Jour</th><th>Économie avant</th><th>Économie après</th></tr></thead><tbody>' . $l . '</tbody></table>' : '')
            . form('/admin/prix', '<input type="hidden" name="prix" value="' . e((string)$_POST['prix']) . '"><input type="hidden" name="effet" value="' . e($d) . '"><input type="hidden" name="confirmer" value="1">' . button('Confirmer et recalculer', 'btn'), 'form')
            . '<p><a href="/admin#g-cigarettes">Annuler</a></p></section>';
        page('Confirmer le prix', $h, '/plus');
    }
    transaction(function () use ($d, $p): void {
        q('INSERT INTO prix_cartouche (effet, prix_cents) VALUES (?, ?) ON DUPLICATE KEY UPDATE prix_cents = VALUES(prix_cents)', [$d, $p]);
        if ($d < today()) refreeze_costs($d);
    });
    flash('Prix de cartouche enregistré à partir du ' . rtrim(date_fr($d), '.') . '.');
    back_to_admin('g-cigarettes');
}

if ($post && $chemin === '/admin/periode') {
    $per = period_for(today());
    $j1 = (string)($_POST['jour1'] ?? '');
    $reste = $_POST['reste'] ?? '';
    if ($per && is_valid_date($j1) && $j1 <= today() && is_numeric($reste) && (int)$reste >= 0) {
        transaction(function () use ($j1, $reste, $per): void {
            $budget = (int)$reste + smoked_between($j1, today());
            q('UPDATE periodes_cartouche SET jour1 = ?, budget = ?, date_cible = DATE_ADD(?, INTERVAL duree DAY) WHERE id = ?', [$j1, $budget, $j1, $per['id']]);
            after_period_change();
        });
        flash('Période corrigée.');
    } else flash('Valeurs invalides.');
    back_to_admin('g-plan');
}

if ($post && $chemin === '/admin/epargne') {
    $m = price_in_cents($_POST['montant'] ?? '');
    $nom = clip($_POST['nom'] ?? '', 100);
    if ($nom && is_int($m) && $m > 0) {
        q('INSERT INTO objectif_epargne (id, nom, montant_cents, actif) VALUES (1, ?, ?, ?) ON DUPLICATE KEY UPDATE nom = VALUES(nom), montant_cents = VALUES(montant_cents), actif = VALUES(actif)', [$nom, $m, ($_POST['actif'] ?? '1') === '1' ? 1 : 0]);
        flash('Objectif d\'épargne enregistré.');
    } else flash('Nom et montant requis.');
    back_to_admin('g-epargne');
}

if ($post && preg_match('~^/admin/liste/([a-z_]+)$~', $chemin, $mm) && isset(LISTS[$mm[1]])) {
    $table = $mm[1];
    [, $cols] = LISTS[$table];
    $id = (int)($_POST['id'] ?? 0);
    if (($_POST['action'] ?? '') === 'supprimer' && $id > 0) {
        if (item_in_use($table, $id)) {
            flash('Déjà utilisé : désactive-le plutôt. Il sortira des choix et restera dans tes statistiques.');
        } else {
            transaction(function () use ($table, $id) {
                if ($table === 'badges') q('DELETE FROM badges_obtenus WHERE badge_id = ?', [$id]);
                q('DELETE FROM ' . $table . ' WHERE id = ?', [$id]);
            });
            flash('Supprimé.');
        }
    } else {
        // R40: bounds checked first (pure function in calc.php), clear message and nothing saved if a value is out of bounds
        $typebadge = $table === 'badges' ? (string)list_value('typebadge', $_POST['type'] ?? '') : '';
        $err = [];
        foreach ($cols as $c => $def) {
            $t = $def[1] === 'seuil' ? ($typebadge === 'sauve' ? 'prix' : 'int') : $def[1];
            $pb = bound_problem($t, (string)($_POST[$c] ?? ''), $def[2] ?? null);
            if ($pb !== null) $err[] = '« ' . ($def[1] === 'seuil' && $typebadge === 'sauve' ? 'Seuil ($)' : $def[0]) . ' » : ' . $pb;
        }
        if ($err) { flash('Pas enregistré. ' . implode(' ', $err)); redirect('/admin/liste/' . $table); }
        $vals = [];
        foreach ($cols as $c => $def) $vals[$c] = list_value($def[1], $_POST[$c] ?? ($def[1] === 'bool' ? '0' : ''), $def[2] ?? null, $typebadge);
        $requis = array_key_first($cols);
        if ($vals[$requis] === '' || $vals[$requis] === null) { flash('Remplis le premier champ.'); redirect('/admin/liste/' . $table); }
        if ($table === 'etapes_sante' && $vals['source_url'] === null) { flash('Une étape santé doit avoir sa source (adresse https).'); redirect('/admin/liste/' . $table); }
        if ($table === 'fiches_info' && ($vals['source_url'] === null || $vals['source_nom'] === '')) { flash('Une fiche doit avoir sa source : nom et adresse https.'); redirect('/admin/liste/' . $table); }
        if ($table === 'moments') $vals['difficulte'] = max(1, min(5, (int)$vals['difficulte']));
        $noms = array_keys($vals);
        if ($id > 0) {
            q('UPDATE ' . $table . ' SET ' . implode(', ', array_map(fn($c) => $c . ' = ?', $noms)) . ' WHERE id = ?', [...array_values($vals), $id]);
        } else {
            q('INSERT INTO ' . $table . ' (' . implode(', ', $noms) . ') VALUES (' . implode(', ', array_fill(0, count($noms), '?')) . ')', array_values($vals));
        }
        flash('Enregistré.');
    }
    redirect('/admin/liste/' . $table);
}

if (preg_match('~^/admin/liste/([a-z_]+)$~', $chemin, $mm) && isset(LISTS[$mm[1]])) {
    $table = $mm[1];
    [$titre, $cols] = LISTS[$table];
    $rows = q('SELECT id, ' . implode(', ', array_keys($cols)) . ' FROM ' . $table . ' ORDER BY ' . (isset($cols['ordre']) ? 'ordre, ' : '') . 'id')->fetchAll();
    $h = '<section class="bloc"><p><a href="/admin">Administration</a></p><h1>' . e($titre) . '</h1>';
    if ($table === 'etapes_sante') $h .= '<p class="petit">Chaque étape affiche sa source. N\'ajoute que des affirmations tirées d\'une source fiable (Santé Canada).</p>';
    foreach ($rows as $r) {
        $f = '<input type="hidden" name="id" value="' . (int)$r['id'] . '">';
        foreach ($cols as $c => $def) $f .= list_field($c, $def[1], $r[$c], $def[0], $def[2] ?? null, (string)($r['type'] ?? ''));
        $h .= '<details class="element"><summary>' . e(mb_strimwidth((string)($r[array_key_first($cols)] ?? ''), 0, 70, '...')) . '</summary>'
            . form('/admin/liste/' . $table, $f . button('Enregistrer', 'btn'))
            // R39: deleting needs a second action
            . form('/admin/liste/' . $table, '<input type="hidden" name="id" value="' . (int)$r['id'] . '"><details class="supprimer"><summary>Supprimer…</summary><p class="petit">' . (isset(LIST_REFERENCES[$table]) ? 'Un élément déjà utilisé ne peut pas être supprimé : désactive-le plutôt.' : 'C\'est définitif.') . '</p>' . button('Oui, supprimer', 'btn secondaire danger', 'action', 'supprimer') . '</details>') . '</details>';
    }
    $f = '';
    foreach ($cols as $c => $def) $f .= list_field($c, $def[1], $def[1] === 'bool' && $table !== 'fiches_info' ? '1' : '', $def[0], $def[2] ?? null);
    $h .= '<h2>Ajouter</h2>' . form('/admin/liste/' . $table, $f . button('Ajouter', 'btn')) . '</section>';
    page($titre, $h, '/plus');
}

if ($post && $chemin === '/admin/logo') {
    $f = $_FILES['logo'] ?? null;
    if (!is_array($f) || ($f['error'] ?? 1) !== UPLOAD_ERR_OK || !is_uploaded_file((string)$f['tmp_name'])) flash('Aucun fichier reçu.');
    elseif (($pb = logo_problem((string)$f['tmp_name'], (int)$f['size'])) !== null) flash($pb);
    else {
        $dest = STORAGE . '/logo-source-' . time() . '.img';
        if (!move_uploaded_file((string)$f['tmp_name'], $dest)) flash('Enregistrement impossible.');
        else { generate_icons($dest); keep_one_logo_source($dest); flash('Logo et icônes remplacés.'); }
    }
    back_to_admin('g-logo');
}

if ($chemin === '/admin/export') {
    $tmp = tempnam(sys_get_temp_dir(), 'pudpuff');
    write_export_zip($tmp, true);
    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="pudpuff-export-' . today() . '.zip"');
    header('Cache-Control: no-store');
    header('Content-Length: ' . filesize($tmp));
    readfile($tmp);
    unlink($tmp);
    exit;
}

if ($post && $chemin === '/admin/remise-a-zero') {
    if (trim((string)($_POST['confirmation'] ?? '')) !== 'EFFACER') {
        flash('Remise à zéro annulée : écris EFFACER pour confirmer.');
        back_to_admin('g-donnees');
    }
    // An export is written just before, in storage (readable by the app only)
    $dir = STORAGE . '/exports';
    if (!is_dir($dir)) mkdir($dir, 0750, true);
    write_export_zip($dir . '/avant-remise-a-zero-' . gmdate('Ymd-His') . '.zip', false);
    // R46: the export stays readable by the app only, and old exports are purged
    foreach (glob($dir . '/avant-remise-a-zero-*.zip') ?: [] as $fz) @chmod($fz, 0640);
    purge_exports();
    reset_all();
    flash('Données effacées. Un export a été gardé dans storage/exports. Choisis ton nouveau jour 1.');
    redirect('/premiere');
}

/* ---------- Main page ---------- */

if ($chemin === '/admin') {
    $groupes = [];
    foreach (SETTING_DEFS as $k => [$lib, $g, $type, $min, $max]) {
        $v = setting($k);
        $groupes[$g][] = match ($type) {
            'bool' => checkbox($k, $lib, $v === '1'),
            'heure' => field($k, $lib, sprintf('%02d:%02d', intdiv((int)$v, 60), (int)$v % 60), 'time'),
            'int' => field($k, $lib, $v, 'number', ['min' => (string)$min, 'max' => (string)$max]),
            'theme' => choice($k, $lib, THEMES, isset(THEMES[$v]) ? $v : 'auto'),
            default => field($k, $lib, $v, 'text', ['maxlength' => (string)$max]),
        };
    }
    $ancre = 'group_anchor';
    $avance = '';
    $h = '<section class="bloc"><h1>Administration</h1><p class="petit">Tous les chiffres de l\'appli se changent ici. Un changement de méthode, de fuseau ou d\'heure de coupure commence au prochain jour logique.</p></section>';
    foreach ($groupes as $g => $champs) {
        $extra = '';
        if ($g === 'Cigarettes') {
            $px = q('SELECT effet, prix_cents FROM prix_cartouche ORDER BY effet DESC LIMIT 5')->fetchAll();
            $extra = '<h3>Prix de la cartouche</h3><p class="petit">Sert tant qu\'aucun achat n\'est noté. Ensuite, le coût suit ton dernier achat.</p><ul class="liste-simple">' . implode('', array_map(fn($p) => '<li>' . e(money((int)$p['prix_cents'])) . ' depuis le ' . e(date_fr((string)$p['effet'])) . '</li>', $px)) . '</ul>'
                . form('/admin/prix', field('prix', 'Nouveau prix ($)', '', 'text', ['inputmode' => 'decimal', 'required' => true]) . field('effet', 'À partir du', today(), 'date', ['required' => true]) . button('Enregistrer le prix', 'btn secondaire'), 'form')
                . '<p><a href="/admin/liste/formats_achat">Formats d\'achat</a></p>';
        }
        if ($g === 'Journée') {
            $fc = current_timezone();
            $c = $fc['courant'];
            $extra = '<h3>Fuseau et changement de journée</h3><p>En vigueur : ' . e($c['tz']) . ', nouvelle journée à ' . e(minutes_to_hm((int)$c['coupure'])) . '.'
                . ($fc['prevu'] ? ' Prévu le ' . e(date_fr($fc['prevu']['effet'])) . ' : ' . e($fc['prevu']['tz']) . ', ' . e(minutes_to_hm((int)$fc['prevu']['coupure'])) . '.' : '') . '</p>'
                . form('/admin/fuseau', field('tz', 'Fuseau', (string)$c['tz'], 'text', ['required' => true]) . field('coupure', 'Heure de changement de journée', sprintf('%02d:%02d', intdiv((int)$c['coupure'], 60), (int)$c['coupure'] % 60), 'time', ['required' => true]) . button('Changer à partir de demain', 'btn secondaire'), 'form');
        }
        if ($g === 'Plan') {
            $per = period_for(today());
            $extra = '<p><a href="/admin/liste/moments">Moments de la méthode F</a> <a href="/admin/liste/fiches_info">Fiches « Les aides pour arrêter »</a> <a href="/admin/liste/ressources">Ressources d\'aide</a> <a href="/admin/liste/preparation_arret">Préparation à l\'arrêt</a> <a href="/admin/liste/etapes_sante">Étapes santé</a></p>';
            if ($per) {
                $reste = (int)$per['budget'] - smoked_between((string)$per['jour1'], today());
                $extra .= '<h3>Cartouche en cours</h3>' . form('/admin/periode', field('jour1', 'Date d\'achat', (string)$per['jour1'], 'date', ['max' => today()]) . field('reste', 'Cigarettes qui restent', (string)max(0, $reste), 'number', ['min' => '0']) . button('Corriger la période', 'btn secondaire'), 'form');
            }
        }
        if ($g === 'Saisie') $extra = '<p><a href="/admin/liste/declencheurs">Déclencheurs</a> <a href="/admin/liste/phrases">Phrases d\'encouragement</a> <a href="/admin/liste/trucs">Trucs du minuteur</a></p>';
        if ($g === 'Statistiques') $extra = '<p><a href="/admin/liste/badges">Étapes et badges</a></p>';
        $bloc = '<section class="bloc" id="' . e($ancre($g)) . '"><h2 class="t-ic">' . icon(ICON_GROUPS[$g] ?? 'reglages') . e($g) . '</h2>'
            . form('/admin/reglages', '<input type="hidden" name="groupe" value="' . e($g) . '">' . implode('', $champs) . button('Enregistrer', 'btn'))
            . $extra . '</section>';
        if (in_array($ancre($g), ADVANCED_GROUPS, true)) $avance .= $bloc; else $h .= $bloc;
    }
    $obj = q('SELECT nom, montant_cents, actif FROM objectif_epargne WHERE id = 1')->fetch() ?: ['nom' => '', 'montant_cents' => 0, 'actif' => 1];
    $h .= '<section class="bloc" id="g-epargne"><h2 class="t-ic">' . icon('tirelire') . 'Objectif d\'épargne</h2>'
        . form('/admin/epargne', field('nom', 'Pour quoi?', (string)$obj['nom'], 'text', ['maxlength' => '100', 'placeholder' => 'ex. Un voyage']) . field('montant', 'Montant ($)', $obj['montant_cents'] ? number_format((int)$obj['montant_cents'] / 100, 2, ',', '') : '', 'text', ['inputmode' => 'decimal']) . checkbox('actif', 'Afficher dans Argent', (bool)$obj['actif']) . button('Enregistrer', 'btn')) . '</section>';
    $avance .= '<section class="bloc" id="g-logo"><h2 class="t-ic">' . icon('image') . 'Logo et icônes</h2><p>' . logo(96) . '</p><p class="petit">PNG, JPEG ou WebP, carré de préférence, 512 pixels ou plus, 4 Mo au plus. Les icônes de l\'appli sont refaites à partir de ce fichier.</p>'
        . '<form method="post" action="/admin/logo" enctype="multipart/form-data" class="form"><label class="champ" for="f-logo"><span>Nouveau logo</span><input id="f-logo" type="file" name="logo" accept="image/png,image/jpeg,image/webp" required></label>' . button('Remplacer', 'btn secondaire') . '</form></section>';
    $avance .= '<section class="bloc" id="g-donnees"><h2 class="t-ic">' . icon('telecharger') . 'Données</h2><p><a class="btn secondaire" href="/admin/export">' . icon('telecharger', 20) . 'Exporter (un CSV par table, sans les secrets)</a></p>'
        . '<h3>Remise à zéro</h3><p class="petit">Efface les cigarettes, les envies, les achats, les cartouches, le plan des jours, les étapes obtenues et les envois. Garde les réglages, les phrases et le compte. Un export est fait juste avant.</p>'
        . form('/admin/remise-a-zero', field('confirmation', 'Écris EFFACER pour confirmer', '', 'text', ['autocomplete' => 'off', 'required' => true]) . button('Tout remettre à zéro', 'btn danger'), 'form') . '</section>';
    // R50: open when coming back from saving in an advanced group
    $ouvert = !empty($_SESSION['admin_ouvert']);
    unset($_SESSION['admin_ouvert']);
    $h .= '<details class="avances"' . ($ouvert ? ' open' : '') . '><summary>Réglages avancés (journée, statistiques, sécurité, logo, données)</summary>' . $avance . '</details>';
    page('Administration', $h, '/plus');
}
