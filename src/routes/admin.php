<?php
declare(strict_types=1);
// Administration (plan 10) : tous les réglages, les listes, les corrections, l'export et la remise à zéro.

/** Définition des réglages simples : clé => [libellé, groupe, type, min, max]. Les valeurs sont dans la table reglages. */
const REGLAGES_DEFS = [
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

/** R37 : choix du thème. auto suit le téléphone. */
const THEMES = ['auto' => 'Automatique (comme le téléphone)', 'sombre' => 'Sombre', 'clair' => 'Clair'];

/**
 * Listes modifiables : table => [titre, colonnes [nom => [libellé, type, maximum]]].
 * Types : texte, int, bool, url, contexte, typebadge, prix, declencheur, seuil.
 * R40 : le maximum suit la colonne de la base (longueur du VARCHAR, 65 535 pour SMALLINT UNSIGNED, 32 767 pour ordre,
 * 5 pour la difficulté). Une valeur hors borne donne un message clair au lieu d'une erreur 500.
 */
const LISTES = [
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

const CONTEXTES_PHRASES = ['sous' => 'Sous l\'objectif', 'pile' => 'Pile sur l\'objectif', 'depassement' => 'Dépassement', 'envie' => 'Envie résistée', 'palier' => 'Nouveau palier', 'serie' => 'Série de jours réussis', 'cartouche' => 'Cartouche qui dépasse la cible', 'matin' => 'Matin', 'soir' => 'Soir'];
const TYPES_BADGES = ['serie' => 'Jours de suite dans l\'objectif', 'cartouche' => 'Cartouche qui dure', 'sauve' => 'Économie par rapport à avant', 'palier' => 'Premier palier plus bas', 'zero' => 'Premier jour sans cigarette', 'baisse' => 'Première baisse (seuil en %)', 'periode' => 'Cartouche qui se rend à la cible'];

function valeur_liste(string $type, mixed $v, ?int $max = null, string $typebadge = ''): mixed
{
    $v = is_string($v) ? trim($v) : $v;
    return match ($type) {
        'int' => is_numeric($v) ? max(0, min($max ?? 1000000, (int)$v)) : 0,
        // R40 : seuil d'un badge d'économie lu en dollars (converti une seule fois, ici)
        'seuil' => $typebadge === 'sauve' ? (is_int($c = prix_en_cents($v)) ? $c : 0) : (is_numeric($v) ? max(0, min($max ?? 1000000, (int)$v)) : 0),
        'bool' => $v === '1' ? 1 : 0,
        'prix' => ($c = prix_en_cents($v)) === false ? null : $c,
        'url' => ($v !== '' && preg_match('~^https://[^\s<>"]{3,290}$~', (string)$v)) ? (string)$v : null,
        'contexte' => isset(CONTEXTES_PHRASES[$v]) ? $v : 'sous',
        'typebadge' => isset(TYPES_BADGES[$v]) ? $v : 'serie',
        'declencheur' => is_numeric($v) && (int)$v > 0 ? (int)$v : null,
        default => mb_substr((string)$v, 0, $max ?? 400),
    };
}

function champ_liste(string $nom, string $type, mixed $val, string $libelle, ?int $max = null, string $typebadge = ''): string
{
    $v = (string)($val ?? '');
    return match ($type) {
        'seuil' => $typebadge === 'sauve'
            ? champ($nom, 'Seuil ($)', $v === '' ? '' : number_format((int)$v / 100, 2, ',', ''), 'text', ['inputmode' => 'decimal'])
            : champ($nom, $libelle, $v, 'text', ['inputmode' => 'decimal']),
        'bool' => case_a_cocher($nom, $libelle, $v === '1'),
        'int' => champ($nom, $libelle, $v, 'number', ['min' => '0'] + ($max !== null ? ['max' => (string)$max] : [])),
        'prix' => champ($nom, $libelle, $v === '' ? '' : number_format((int)$v / 100, 2, ',', ''), 'text', ['inputmode' => 'decimal']),
        'url' => champ($nom, $libelle, $v, 'url'),
        'contexte' => choix($nom, $libelle, CONTEXTES_PHRASES, $v),
        'typebadge' => choix($nom, $libelle, TYPES_BADGES, $v),
        'declencheur' => choix($nom, $libelle, ['' => 'Aucun'] + array_column(q('SELECT id, nom FROM declencheurs ORDER BY ordre, id')->fetchAll(), 'nom', 'id'), $v),
        default => champ($nom, $libelle, $v, 'text', $max !== null ? ['maxlength' => (string)$max] : []),
    };
}

/* ---------- R39 : un élément déjà utilisé ne se supprime pas ---------- */

/** Endroits où un élément de liste est référencé : table => [[table, colonne], ...]. */
const REFERENCES_LISTES = [
    'declencheurs' => [['cigarettes', 'declencheur_id'], ['moments', 'declencheur_id'], ['ecarts', 'declencheur_id']],
    'moments' => [['cigarettes', 'moment_id']],
];

function element_utilise(string $table, int $id): bool
{
    foreach (REFERENCES_LISTES[$table] ?? [] as [$t, $c]) {
        if (q('SELECT EXISTS (SELECT 1 FROM ' . $t . ' WHERE ' . $c . ' = ?)', [$id])->fetchColumn()) return true;
    }
    return false;
}

/* ---------- R50 : réglages avancés repliés ---------- */

/** Ancre d'un groupe de réglages (« Sécurité » donne « g-securite »). */
function ancre_groupe(string $g): string
{
    return 'g-' . strtolower(strtr($g, ['é' => 'e', 'è' => 'e', ' ' => '-']));
}

/** Groupes repliés sous « Réglages avancés ». */
const GROUPES_AVANCES = ['g-journee', 'g-statistiques', 'g-securite', 'g-logo', 'g-donnees'];

/** Retour à un groupe de l'Administration après un enregistrement; le bloc avancé s'ouvre s'il le contient. */
function retour_admin(string $ancre): never
{
    if (in_array($ancre, GROUPES_AVANCES, true)) $_SESSION['admin_ouvert'] = 1;
    redirect('/admin#' . $ancre);
}

/* ---------- Actions ---------- */

if ($post && $chemin === '/admin/reglages') {
    $groupe = (string)($_POST['groupe'] ?? '');
    $err = [];
    $nouv = [];
    foreach (REGLAGES_DEFS as $k => [$lib, $g, $type, $min, $max]) {
        if ($g !== $groupe || !array_key_exists($k, $_POST)) continue;
        $v = (string)$_POST[$k];
        if ($type === 'bool') $v = $v === '1' ? '1' : '0';
        elseif ($type === 'heure') { $m = hm_en_minutes($v); if ($m === null) { $err[] = $lib; continue; } $v = (string)$m; }
        elseif ($type === 'int') { if (!is_numeric($v) || (int)$v < $min || (int)$v > $max) { $err[] = $lib . " ($min à $max)"; continue; } $v = (string)(int)$v; }
        elseif ($type === 'theme') { if (!isset(THEMES[$v])) { $err[] = $lib; continue; } }
        else $v = mb_substr(trim($v), 0, $max);
        $nouv[$k] = $v;
    }
    if (isset($nouv['lever_min']) || isset($nouv['coucher_min'])) {
        $cp = (int)fuseau_courant()['courant']['coupure'];
        $pb = probleme_horaire((int)($nouv['lever_min'] ?? reglage('lever_min')), (int)($nouv['coucher_min'] ?? reglage('coucher_min')), $cp);
        if ($pb) $err[] = $pb;
    }
    if ($err) flash('Pas enregistré : ' . implode(', ', $err) . '.');
    else {
        foreach ($nouv as $k => $v) reglage_set($k, $v);
        flash('Réglages enregistrés.');
    }
    retour_admin(ancre_groupe($groupe));
}

if ($post && $chemin === '/admin/fuseau') {
    $tz = (string)($_POST['tz'] ?? '');
    $c = hm_en_minutes((string)($_POST['coupure'] ?? ''));
    if (!in_array($tz, DateTimeZone::listIdentifiers(), true) || $c === null) flash('Fuseau ou heure invalide.');
    elseif (($pb = probleme_horaire(reglage_int('lever_min'), reglage_int('coucher_min'), $c)) !== null) flash($pb);
    else { changer_fuseau($tz, $c); flash('Changement prévu pour demain (prochain jour logique).'); }
    retour_admin('g-journee');
}

if ($post && $chemin === '/admin/prix') {
    $p = prix_en_cents($_POST['prix'] ?? '');
    $d = (string)($_POST['effet'] ?? '');
    if (!is_int($p) || $p <= 0 || !date_valide($d)) { flash('Prix ou date invalide.'); retour_admin('g-cigarettes'); }
    // R17 : une date passée réécrit des journées terminées : aperçu et confirmation d'abord, rien n'est changé avant
    if ($d < aujourdhui() && empty($_POST['confirmer'])) {
        $eff = effet_prix_passe($d, $p);
        $l = '';
        foreach ($eff as $x) $l .= '<tr><td>' . e(date_fr($x['jour'])) . '</td><td>' . e(argent($x['avant'])) . '</td><td>' . e(argent($x['apres'])) . '</td></tr>';
        $h = '<section class="bloc"><h1>Prix de cartouche à partir du ' . e(date_fr($d, true)) . '</h1>'
            . '<p>' . e(argent($p)) . ' la cartouche. ' . ($eff ? 'Le coût de ces journées déjà terminées va changer :' : 'Aucune journée terminée n\'est touchée : un achat noté fixe déjà leur coût.') . '</p>'
            . ($eff ? '<table class="tableau"><thead><tr><th>Jour</th><th>Économie avant</th><th>Économie après</th></tr></thead><tbody>' . $l . '</tbody></table>' : '')
            . form('/admin/prix', '<input type="hidden" name="prix" value="' . e((string)$_POST['prix']) . '"><input type="hidden" name="effet" value="' . e($d) . '"><input type="hidden" name="confirmer" value="1">' . bouton('Confirmer et recalculer', 'btn'), 'form')
            . '<p><a href="/admin#g-cigarettes">Annuler</a></p></section>';
        page('Confirmer le prix', $h, '/plus');
    }
    transaction(function () use ($d, $p): void {
        q('INSERT INTO prix_cartouche (effet, prix_cents) VALUES (?, ?) ON DUPLICATE KEY UPDATE prix_cents = VALUES(prix_cents)', [$d, $p]);
        if ($d < aujourdhui()) refiger_couts($d);
    });
    flash('Prix de cartouche enregistré à partir du ' . date_fr($d) . '.');
    retour_admin('g-cigarettes');
}

if ($post && $chemin === '/admin/periode') {
    $per = periode_pour(aujourdhui());
    $j1 = (string)($_POST['jour1'] ?? '');
    $reste = $_POST['reste'] ?? '';
    if ($per && date_valide($j1) && $j1 <= aujourdhui() && is_numeric($reste) && (int)$reste >= 0) {
        transaction(function () use ($j1, $reste, $per): void {
            $budget = (int)$reste + fumees_entre($j1, aujourdhui());
            q('UPDATE periodes_cartouche SET jour1 = ?, budget = ?, date_cible = DATE_ADD(?, INTERVAL duree DAY) WHERE id = ?', [$j1, $budget, $j1, $per['id']]);
            apres_changement_periode();
        });
        flash('Période corrigée.');
    } else flash('Valeurs invalides.');
    retour_admin('g-plan');
}

if ($post && $chemin === '/admin/epargne') {
    $m = prix_en_cents($_POST['montant'] ?? '');
    $nom = clip($_POST['nom'] ?? '', 100);
    if ($nom && is_int($m) && $m > 0) {
        q('INSERT INTO objectif_epargne (id, nom, montant_cents, actif) VALUES (1, ?, ?, ?) ON DUPLICATE KEY UPDATE nom = VALUES(nom), montant_cents = VALUES(montant_cents), actif = VALUES(actif)', [$nom, $m, ($_POST['actif'] ?? '1') === '1' ? 1 : 0]);
        flash('Objectif d\'épargne enregistré.');
    } else flash('Nom et montant requis.');
    retour_admin('g-epargne');
}

if ($post && preg_match('~^/admin/liste/([a-z_]+)$~', $chemin, $mm) && isset(LISTES[$mm[1]])) {
    $table = $mm[1];
    [, $cols] = LISTES[$table];
    $id = (int)($_POST['id'] ?? 0);
    if (($_POST['action'] ?? '') === 'supprimer' && $id > 0) {
        if (element_utilise($table, $id)) {
            flash('Déjà utilisé : désactive-le plutôt. Il sortira des choix et restera dans tes statistiques.');
        } else {
            transaction(function () use ($table, $id) {
                if ($table === 'badges') q('DELETE FROM badges_obtenus WHERE badge_id = ?', [$id]);
                q('DELETE FROM ' . $table . ' WHERE id = ?', [$id]);
            });
            flash('Supprimé.');
        }
    } else {
        // R40 : bornes vérifiées d'abord (fonction pure de calc.php), message clair et rien d'enregistré si une valeur dépasse
        $typebadge = $table === 'badges' ? (string)valeur_liste('typebadge', $_POST['type'] ?? '') : '';
        $err = [];
        foreach ($cols as $c => $def) {
            $t = $def[1] === 'seuil' ? ($typebadge === 'sauve' ? 'prix' : 'int') : $def[1];
            $pb = probleme_borne($t, (string)($_POST[$c] ?? ''), $def[2] ?? null);
            if ($pb !== null) $err[] = '« ' . ($def[1] === 'seuil' && $typebadge === 'sauve' ? 'Seuil ($)' : $def[0]) . ' » : ' . $pb;
        }
        if ($err) { flash('Pas enregistré. ' . implode(' ', $err)); redirect('/admin/liste/' . $table); }
        $vals = [];
        foreach ($cols as $c => $def) $vals[$c] = valeur_liste($def[1], $_POST[$c] ?? ($def[1] === 'bool' ? '0' : ''), $def[2] ?? null, $typebadge);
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

if (preg_match('~^/admin/liste/([a-z_]+)$~', $chemin, $mm) && isset(LISTES[$mm[1]])) {
    $table = $mm[1];
    [$titre, $cols] = LISTES[$table];
    $rows = q('SELECT id, ' . implode(', ', array_keys($cols)) . ' FROM ' . $table . ' ORDER BY ' . (isset($cols['ordre']) ? 'ordre, ' : '') . 'id')->fetchAll();
    $h = '<section class="bloc"><p><a href="/admin">Administration</a></p><h1>' . e($titre) . '</h1>';
    if ($table === 'etapes_sante') $h .= '<p class="petit">Chaque étape affiche sa source. N\'ajoute que des affirmations tirées d\'une source fiable (Santé Canada).</p>';
    foreach ($rows as $r) {
        $f = '<input type="hidden" name="id" value="' . (int)$r['id'] . '">';
        foreach ($cols as $c => $def) $f .= champ_liste($c, $def[1], $r[$c], $def[0], $def[2] ?? null, (string)($r['type'] ?? ''));
        $h .= '<details class="element"><summary>' . e(mb_strimwidth((string)($r[array_key_first($cols)] ?? ''), 0, 70, '...')) . '</summary>'
            . form('/admin/liste/' . $table, $f . bouton('Enregistrer', 'btn'))
            // R39 : supprimer demande un deuxième geste
            . form('/admin/liste/' . $table, '<input type="hidden" name="id" value="' . (int)$r['id'] . '"><details class="supprimer"><summary>Supprimer…</summary><p class="petit">' . (isset(REFERENCES_LISTES[$table]) ? 'Un élément déjà utilisé ne peut pas être supprimé : désactive-le plutôt.' : 'C\'est définitif.') . '</p>' . bouton('Oui, supprimer', 'btn secondaire danger', 'action', 'supprimer') . '</details>') . '</details>';
    }
    $f = '';
    foreach ($cols as $c => $def) $f .= champ_liste($c, $def[1], $def[1] === 'bool' && $table !== 'fiches_info' ? '1' : '', $def[0], $def[2] ?? null);
    $h .= '<h2>Ajouter</h2>' . form('/admin/liste/' . $table, $f . bouton('Ajouter', 'btn')) . '</section>';
    page($titre, $h, '/plus');
}

if ($post && $chemin === '/admin/logo') {
    $f = $_FILES['logo'] ?? null;
    if (!is_array($f) || ($f['error'] ?? 1) !== UPLOAD_ERR_OK || !is_uploaded_file((string)$f['tmp_name'])) flash('Aucun fichier reçu.');
    elseif (($pb = probleme_logo((string)$f['tmp_name'], (int)$f['size'])) !== null) flash($pb);
    else {
        $dest = STORAGE . '/logo-source-' . time() . '.img';
        if (!move_uploaded_file((string)$f['tmp_name'], $dest)) flash('Enregistrement impossible.');
        else { icones_generer($dest); garder_une_source_logo($dest); flash('Logo et icônes remplacés.'); }
    }
    retour_admin('g-logo');
}

if ($chemin === '/admin/export') {
    $tmp = tempnam(sys_get_temp_dir(), 'pudpuff');
    $zip = new ZipArchive();
    $zip->open($tmp, ZipArchive::OVERWRITE);
    foreach (TABLES_EXPORT as $t) {
        $rows = q('SELECT * FROM ' . $t)->fetchAll();
        $fh = fopen('php://temp', 'w+');
        fwrite($fh, "\xEF\xBB\xBF");
        if ($rows) fputcsv($fh, array_keys($rows[0]), ',', '"', '');
        foreach ($rows as $r) fputcsv($fh, array_values($r), ',', '"', '');
        rewind($fh);
        $zip->addFromString($t . '.csv', (string)stream_get_contents($fh));
        fclose($fh);
    }
    $zip->close();
    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="pudpuff-export-' . aujourdhui() . '.zip"');
    header('Cache-Control: no-store');
    header('Content-Length: ' . filesize($tmp));
    readfile($tmp);
    unlink($tmp);
    exit;
}

if ($post && $chemin === '/admin/remise-a-zero') {
    if (trim((string)($_POST['confirmation'] ?? '')) !== 'EFFACER') {
        flash('Remise à zéro annulée : écris EFFACER pour confirmer.');
        retour_admin('g-donnees');
    }
    // Un export est produit juste avant, dans storage (lisible par l'appli seulement)
    $dir = STORAGE . '/exports';
    if (!is_dir($dir)) mkdir($dir, 0750, true);
    $zip = new ZipArchive();
    $zip->open($dir . '/avant-remise-a-zero-' . gmdate('Ymd-His') . '.zip', ZipArchive::CREATE);
    foreach (TABLES_EXPORT as $t) {
        $rows = q('SELECT * FROM ' . $t)->fetchAll();
        $fh = fopen('php://temp', 'w+');
        if ($rows) fputcsv($fh, array_keys($rows[0]), ',', '"', '');
        foreach ($rows as $r) fputcsv($fh, array_values($r), ',', '"', '');
        rewind($fh);
        $zip->addFromString($t . '.csv', (string)stream_get_contents($fh));
        fclose($fh);
    }
    $zip->close();
    // R46 : l'export reste lisible par l'appli seulement, et les vieux exports sont purgés
    foreach (glob($dir . '/avant-remise-a-zero-*.zip') ?: [] as $fz) @chmod($fz, 0640);
    purger_exports();
    remise_a_zero();
    flash('Données effacées. Un export a été gardé dans storage/exports. Choisis ton nouveau jour 1.');
    redirect('/premiere');
}

/* ---------- Page principale ---------- */

if ($chemin === '/admin') {
    $groupes = [];
    foreach (REGLAGES_DEFS as $k => [$lib, $g, $type, $min, $max]) {
        $v = reglage($k);
        $groupes[$g][] = match ($type) {
            'bool' => case_a_cocher($k, $lib, $v === '1'),
            'heure' => champ($k, $lib, sprintf('%02d:%02d', intdiv((int)$v, 60), (int)$v % 60), 'time'),
            'int' => champ($k, $lib, $v, 'number', ['min' => (string)$min, 'max' => (string)$max]),
            'theme' => choix($k, $lib, THEMES, isset(THEMES[$v]) ? $v : 'auto'),
            default => champ($k, $lib, $v, 'text', ['maxlength' => (string)$max]),
        };
    }
    $ancre = 'ancre_groupe';
    $avance = '';
    $h = '<section class="bloc"><h1>Administration</h1><p class="petit">Tous les chiffres de l\'appli se changent ici. Un changement de méthode, de fuseau ou d\'heure de coupure commence au prochain jour logique.</p></section>';
    foreach ($groupes as $g => $champs) {
        $extra = '';
        if ($g === 'Cigarettes') {
            $px = q('SELECT effet, prix_cents FROM prix_cartouche ORDER BY effet DESC LIMIT 5')->fetchAll();
            $extra = '<h3>Prix de la cartouche</h3><p class="petit">Sert tant qu\'aucun achat n\'est noté. Ensuite, le coût suit ton dernier achat.</p><ul class="liste-simple">' . implode('', array_map(fn($p) => '<li>' . e(argent((int)$p['prix_cents'])) . ' depuis le ' . e(date_fr((string)$p['effet'])) . '</li>', $px)) . '</ul>'
                . form('/admin/prix', champ('prix', 'Nouveau prix ($)', '', 'text', ['inputmode' => 'decimal', 'required' => true]) . champ('effet', 'À partir du', aujourdhui(), 'date', ['required' => true]) . bouton('Enregistrer le prix', 'btn secondaire'), 'form')
                . '<p><a href="/admin/liste/formats_achat">Formats d\'achat</a></p>';
        }
        if ($g === 'Journée') {
            $fc = fuseau_courant();
            $c = $fc['courant'];
            $extra = '<h3>Fuseau et changement de journée</h3><p>En vigueur : ' . e($c['tz']) . ', nouvelle journée à ' . e(minutes_hm((int)$c['coupure'])) . '.'
                . ($fc['prevu'] ? ' Prévu le ' . e(date_fr($fc['prevu']['effet'])) . ' : ' . e($fc['prevu']['tz']) . ', ' . e(minutes_hm((int)$fc['prevu']['coupure'])) . '.' : '') . '</p>'
                . form('/admin/fuseau', champ('tz', 'Fuseau', (string)$c['tz'], 'text', ['required' => true]) . champ('coupure', 'Heure de changement de journée', sprintf('%02d:%02d', intdiv((int)$c['coupure'], 60), (int)$c['coupure'] % 60), 'time', ['required' => true]) . bouton('Changer à partir de demain', 'btn secondaire'), 'form');
        }
        if ($g === 'Plan') {
            $per = periode_pour(aujourdhui());
            $extra = '<p><a href="/admin/liste/moments">Moments de la méthode F</a> <a href="/admin/liste/fiches_info">Fiches « Les aides pour arrêter »</a> <a href="/admin/liste/ressources">Ressources d\'aide</a> <a href="/admin/liste/preparation_arret">Préparation à l\'arrêt</a> <a href="/admin/liste/etapes_sante">Étapes santé</a></p>';
            if ($per) {
                $reste = (int)$per['budget'] - fumees_entre((string)$per['jour1'], aujourdhui());
                $extra .= '<h3>Cartouche en cours</h3>' . form('/admin/periode', champ('jour1', 'Date d\'achat', (string)$per['jour1'], 'date', ['max' => aujourdhui()]) . champ('reste', 'Cigarettes qui restent', (string)max(0, $reste), 'number', ['min' => '0']) . bouton('Corriger la période', 'btn secondaire'), 'form');
            }
        }
        if ($g === 'Saisie') $extra = '<p><a href="/admin/liste/declencheurs">Déclencheurs</a> <a href="/admin/liste/phrases">Phrases d\'encouragement</a> <a href="/admin/liste/trucs">Trucs du minuteur</a></p>';
        if ($g === 'Statistiques') $extra = '<p><a href="/admin/liste/badges">Étapes et badges</a></p>';
        $bloc = '<section class="bloc" id="' . e($ancre($g)) . '"><h2>' . e($g) . '</h2>'
            . form('/admin/reglages', '<input type="hidden" name="groupe" value="' . e($g) . '">' . implode('', $champs) . bouton('Enregistrer', 'btn'))
            . $extra . '</section>';
        if (in_array($ancre($g), GROUPES_AVANCES, true)) $avance .= $bloc; else $h .= $bloc;
    }
    $obj = q('SELECT nom, montant_cents, actif FROM objectif_epargne WHERE id = 1')->fetch() ?: ['nom' => '', 'montant_cents' => 0, 'actif' => 1];
    $h .= '<section class="bloc" id="g-epargne"><h2>Objectif d\'épargne</h2>'
        . form('/admin/epargne', champ('nom', 'Pour quoi?', (string)$obj['nom'], 'text', ['maxlength' => '100', 'placeholder' => 'ex. Un voyage']) . champ('montant', 'Montant ($)', $obj['montant_cents'] ? number_format((int)$obj['montant_cents'] / 100, 2, ',', '') : '', 'text', ['inputmode' => 'decimal']) . case_a_cocher('actif', 'Afficher dans Argent', (bool)$obj['actif']) . bouton('Enregistrer', 'btn')) . '</section>';
    $avance .= '<section class="bloc" id="g-logo"><h2>Logo et icônes</h2><p>' . logo(96) . '</p><p class="petit">PNG, JPEG ou WebP, carré de préférence, 512 pixels ou plus, 4 Mo au plus. Les icônes de l\'appli sont refaites à partir de ce fichier.</p>'
        . '<form method="post" action="/admin/logo" enctype="multipart/form-data" class="form"><label class="champ" for="f-logo"><span>Nouveau logo</span><input id="f-logo" type="file" name="logo" accept="image/png,image/jpeg,image/webp" required></label>' . bouton('Remplacer', 'btn secondaire') . '</form></section>';
    $avance .= '<section class="bloc" id="g-donnees"><h2>Données</h2><p><a class="btn secondaire" href="/admin/export">Exporter (un CSV par table, sans les secrets)</a></p>'
        . '<h3>Remise à zéro</h3><p class="petit">Efface les cigarettes, les envies, les achats, les cartouches, le plan des jours, les étapes obtenues et les envois. Garde les réglages, les phrases et le compte. Un export est fait juste avant.</p>'
        . form('/admin/remise-a-zero', champ('confirmation', 'Écris EFFACER pour confirmer', '', 'text', ['autocomplete' => 'off', 'required' => true]) . bouton('Tout remettre à zéro', 'btn danger'), 'form') . '</section>';
    // R50 : ouvert si on revient d'un enregistrement dans un groupe avancé
    $ouvert = !empty($_SESSION['admin_ouvert']);
    unset($_SESSION['admin_ouvert']);
    $h .= '<details class="avances"' . ($ouvert ? ' open' : '') . '><summary>Réglages avancés (journée, statistiques, sécurité, logo, données)</summary>' . $avance . '</details>';
    page('Administration', $h, '/plus');
}
