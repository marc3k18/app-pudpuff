<?php
declare(strict_types=1);
// Achats (plan 6.2, 6.3) : noter un achat, achat à date passée avec confirmation, stock estimé.

function formulaire_achat(array $val = []): string
{
    $formats = q('SELECT id, nom, nb_cigs, prix_cents, ouvre_decompte FROM formats_achat WHERE actif = 1 ORDER BY ordre, id')->fetchAll();
    $choix = '';
    $sel = (int)($val['format'] ?? 0);
    if ($sel === 0) foreach ($formats as $f) if ((int)$f['ouvre_decompte']) $sel = (int)$f['id'];
    foreach ($formats as $f) {
        $choix .= '<label class="puce-radio"><input type="radio" name="format" value="' . (int)$f['id'] . '" data-prix="' . e($f['prix_cents'] === null ? '' : number_format((int)$f['prix_cents'] / 100, 2, ',', '')) . '"'
            . ((int)$f['id'] === $sel ? ' checked' : '') . ' required><span>' . e($f['nom']) . '<small>' . (int)$f['nb_cigs'] . ' cigarettes</small></span></label>';
    }
    $prix = $val['prix'] ?? '';
    if ($prix === '') foreach ($formats as $f) if ((int)$f['id'] === $sel && $f['prix_cents'] !== null) $prix = number_format((int)$f['prix_cents'] * max(1, (int)($val['quantite'] ?? 1)) / 100, 2, ',', '');
    return form('/achats',
        '<fieldset class="formats"><legend>Qu\'est-ce que t\'as acheté?</legend>' . $choix . '</fieldset>'
        . champ('quantite', 'Quantité', (string)($val['quantite'] ?? '1'), 'number', ['min' => '1', 'max' => '50', 'required' => true, 'inputmode' => 'numeric'])
        . champ('prix', 'Prix total payé ($)', (string)$prix, 'text', ['inputmode' => 'decimal', 'placeholder' => 'ex. 120,00', 'id' => 'f-prix'])
        . champ('jour', 'Date', (string)($val['jour'] ?? aujourdhui()), 'date', ['max' => aujourdhui(), 'required' => true])
        . bouton('Noter l\'achat', 'btn grand'), 'form form-achat');
}

if ($chemin === '/achats' && $post) {
    $fid = (int)($_POST['format'] ?? 0);
    $qte = (int)($_POST['quantite'] ?? 1);
    $jour = (string)($_POST['jour'] ?? '');
    $prix = prix_en_cents($_POST['prix'] ?? '');
    $f = q('SELECT id, nom, nb_cigs, prix_cents FROM formats_achat WHERE id = ? AND actif = 1', [$fid])->fetch();
    $err = null;
    if (!$f) $err = 'Choisis ce que t\'as acheté.';
    elseif ($qte < 1 || $qte > 50) $err = 'La quantité doit être entre 1 et 50.';
    elseif (!date_valide($jour) || $jour > aujourdhui()) $err = 'La date ne peut pas être dans le futur.';
    elseif ($jour < date_depart() && jours_entre($jour, date_depart()) > 60) $err = 'Cette date est trop loin avant ton jour 1.';
    elseif ($prix === false) $err = 'Prix invalide. Écris-le comme 120,00.';
    elseif ($prix === null) $err = 'Entre le prix total payé.';
    if ($err) {
        flash($err);
        $_SESSION['achat_val'] = ['format' => $fid, 'quantite' => $qte, 'jour' => $jour, 'prix' => (string)($_POST['prix'] ?? '')];
        redirect('/achats');
    }
    // Achat à date passée : on montre l'effet sur les journées touchées et on demande une confirmation
    if ($jour < aujourdhui() && empty($_POST['confirmer'])) {
        $eff = effet_achat_passe($jour, (int)$prix, (int)$f['nb_cigs'] * $qte);
        $l = '';
        foreach ($eff as $x) $l .= '<tr><td>' . e(date_fr($x['jour'])) . '</td><td>' . e(argent($x['avant'])) . '</td><td>' . e(argent($x['apres'])) . '</td></tr>';
        $h = '<section class="bloc"><h1>Achat du ' . e(date_fr($jour, true)) . '</h1>'
            . '<p>' . e($qte . ' × ' . $f['nom']) . ' pour ' . e(argent((int)$prix)) . '. Le coût par cigarette de ces journées déjà terminées va changer :</p>'
            . ($eff ? '<table class="tableau"><thead><tr><th>Jour</th><th>Économie avant</th><th>Économie après</th></tr></thead><tbody>' . $l . '</tbody></table>' : '<p>Aucune journée terminée n\'est touchée.</p>')
            . form('/achats', '<input type="hidden" name="format" value="' . $fid . '"><input type="hidden" name="quantite" value="' . $qte . '"><input type="hidden" name="jour" value="' . e($jour) . '"><input type="hidden" name="prix" value="' . e((string)$_POST['prix']) . '"><input type="hidden" name="confirmer" value="1">'
                . bouton('Confirmer et recalculer', 'btn'), 'form')
            . '<p><a href="/achats">Annuler</a></p></section>';
        page('Confirmer l\'achat', $h, '/achats');
    }
    noter_achat($fid, $qte, (int)$prix, $jour);
    unset($_SESSION['achat_val']);
    flash('Achat noté.');
    redirect('/achats');
}

if ($chemin === '/achats/stock' && $post) {
    $d = (int)($_POST['delta'] ?? 0);
    if ($d !== 0 && abs($d) <= 1000) {
        q('INSERT INTO ajustements_stock (jour, delta, note) VALUES (?, ?, ?)', [aujourdhui(), $d, clip($_POST['note'] ?? '', 120)]);
        flash('Stock ajusté.');
    }
    redirect('/achats');
}

if ($chemin === '/achats') {
    $val = is_array($_SESSION['achat_val'] ?? null) ? $_SESSION['achat_val'] : [];
    unset($_SESSION['achat_val']);
    $h = '<section class="bloc"><h1>Achats</h1>' . formulaire_achat($val) . '</section>';
    $stock = stock_courant();
    $h .= '<section class="bloc"><h2>Ton stock</h2><p class="gros">' . e(pluriel($stock, 'cigarette', 'cigarettes')) . ' estimées</p>'
        . '<p class="petit">Achetées moins fumées depuis ton premier achat. Si t\'en as donné ou reçu, ajuste.</p>'
        . form('/achats/stock', champ('delta', 'Ajustement (négatif si données)', '', 'number', ['min' => '-1000', 'max' => '1000', 'required' => true]) . champ('note', 'Note (facultatif)', '') . bouton('Ajuster le stock', 'btn secondaire'), 'form')
        . '</section>';
    $der = q('SELECT jour1, duree, ferme_le FROM periodes_cartouche WHERE ferme_le IS NOT NULL ORDER BY jour1 DESC, id DESC LIMIT 1')->fetch();
    if ($der) {
        $reel = jours_entre((string)$der['jour1'], (string)$der['ferme_le']);
        $h .= '<section class="bloc"><p>Ta dernière cartouche a duré <strong>' . e(pluriel($reel, 'jour', 'jours')) . '</strong>, pour une cible de ' . e(pluriel((int)$der['duree'], 'jour', 'jours')) . '.</p></section>';
    }
    $liste = q('SELECT jour, nom_format, quantite, prix_total_cents FROM achats ORDER BY jour DESC, id DESC LIMIT 20')->fetchAll();
    if ($liste) {
        $h .= '<section class="bloc"><h2>Derniers achats</h2><table class="tableau"><tbody>';
        foreach ($liste as $a) $h .= '<tr><td>' . e(date_fr((string)$a['jour'])) . '</td><td>' . e($a['quantite'] . ' × ' . $a['nom_format']) . '</td><td>' . e(argent((int)$a['prix_total_cents'])) . '</td></tr>';
        $h .= '</tbody></table></section>';
    }
    page('Achats', $h, '/achats');
}
