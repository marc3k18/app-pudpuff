<?php
declare(strict_types=1);
// Argent (R15, plan 6) : dépensé et économie par période, coût d'une cigarette, achats, cartouches, stock, objectif d'épargne.
// Ancienne adresse /achats : redirection vers /argent (un formulaire resté en cache est traité ici).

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
    return form('/argent',
        '<fieldset class="formats"><legend>Qu\'est-ce que t\'as acheté?</legend>' . $choix . '</fieldset>'
        . champ('quantite', 'Quantité', (string)($val['quantite'] ?? '1'), 'number', ['min' => '1', 'max' => '50', 'required' => true, 'inputmode' => 'numeric'])
        . champ('prix', 'Prix total payé ($)', (string)$prix, 'text', ['inputmode' => 'decimal', 'placeholder' => 'ex. 120,00', 'id' => 'f-prix'])
        . champ('jour', 'Date', (string)($val['jour'] ?? aujourdhui()), 'date', ['max' => aujourdhui(), 'required' => true])
        . bouton('Noter l\'achat', 'btn grand'), 'form form-achat');
}

if ($chemin === '/achats') { if ($post) $chemin = '/argent'; else redirect('/argent'); }
if ($chemin === '/achats/stock') $chemin = '/argent/stock';

if ($chemin === '/argent' && $post) {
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
        redirect('/argent');
    }
    // Achat à date passée : on montre l'effet sur les journées touchées et on demande une confirmation
    if ($jour < aujourdhui() && empty($_POST['confirmer'])) {
        $eff = effet_achat_passe($jour, (int)$prix, (int)$f['nb_cigs'] * $qte);
        $l = '';
        foreach ($eff as $x) $l .= '<tr><td>' . e(date_fr($x['jour'])) . '</td><td>' . e(argent($x['avant'])) . '</td><td>' . e(argent($x['apres'])) . '</td></tr>';
        $h = '<section class="bloc"><h1>Achat du ' . e(date_fr($jour, true)) . '</h1>'
            . '<p>' . e($qte . ' × ' . $f['nom']) . ' pour ' . e(argent((int)$prix)) . '. Le coût par cigarette de ces journées déjà terminées va changer :</p>'
            . ($eff ? '<table class="tableau"><thead><tr><th>Jour</th><th>Économie avant</th><th>Économie après</th></tr></thead><tbody>' . $l . '</tbody></table>' : '<p>Aucune journée terminée n\'est touchée.</p>')
            . form('/argent', '<input type="hidden" name="format" value="' . $fid . '"><input type="hidden" name="quantite" value="' . $qte . '"><input type="hidden" name="jour" value="' . e($jour) . '"><input type="hidden" name="prix" value="' . e((string)$_POST['prix']) . '"><input type="hidden" name="confirmer" value="1">'
                . bouton('Confirmer et recalculer', 'btn'), 'form')
            . '<p><a href="/argent">Annuler</a></p></section>';
        page('Confirmer l\'achat', $h, '/argent');
    }
    noter_achat($fid, $qte, (int)$prix, $jour);
    unset($_SESSION['achat_val']);
    flash('Achat noté.');
    redirect('/argent');
}

if ($chemin === '/argent/stock' && $post) {
    $d = (int)($_POST['delta'] ?? 0);
    if ($d !== 0 && abs($d) <= 1000) {
        q('INSERT INTO ajustements_stock (jour, delta, note) VALUES (?, ?, ?)', [aujourdhui(), $d, clip($_POST['note'] ?? '', 120)]);
        flash('Stock ajusté.');
    }
    redirect('/argent');
}

if ($chemin === '/argent') {
    $val = is_array($_SESSION['achat_val'] ?? null) ? $_SESSION['achat_val'] : [];
    unset($_SESSION['achat_val']);
    $ra = resume_argent();
    $oc = origine_cout();
    $ref = $ra['reference'];
    $h = '<section class="bloc"><h1>Argent</h1>';
    $h .= '<p>Une cigarette te coûte <strong>' . e(argent(montant(1, $oc['prix'], $oc['nb']))) . '</strong> aujourd\'hui, '
        . ($oc['achat'] ? 'selon ton dernier achat : ' . e($oc['achat']['quantite'] . ' × ' . $oc['achat']['nom_format']) . ' le ' . e(date_fr((string)$oc['achat']['jour'])) . ' à ' . e(argent((int)$oc['achat']['prix_total_cents'])) . '.'
            : 'selon le prix de cartouche de l\'Administration (' . e(argent($oc['prix'])) . ' pour ' . e((string)$oc['nb']) . ').') . '</p>';
    $ligne = fn(string $t, ?int $d, string $eco) => '<tr><th scope="row">' . $t . '</th><td>' . ($d === null ? '' : e(argent($d))) . '</td><td>' . $eco . '</td></tr>';
    $eco = fn(?int $c) => $c === null ? '' : e(argent($c));
    $h .= '<table class="tableau argent-tableau"><thead><tr><th>Période</th><th>Dépensé</th><th>Économie</th></tr></thead><tbody>'
        . $ligne('Aujourd\'hui', $ra['aujourdhui']['depense'], '<small>possible : ' . e(argent($ra['aujourdhui']['possible'])) . '</small>')
        . $ligne('Cette semaine', $ra['semaine']['depense'], $eco($ra['semaine']['economie']))
        . $ligne('30 derniers jours', $ra['trente']['depense'], $eco($ra['trente']['economie']))
        . $ligne('Depuis le jour 1', $ra['depuis']['depense'], $eco($ra['depuis']['economie']))
        . ($ra['annee']['depense'] !== null
            ? $ligne('Sur un an, au rythme actuel', $ra['annee']['depense'], $eco($ra['annee']['economie']))
            : '<tr><th scope="row">Sur un an</th><td colspan="2"><small>après 14 jours terminés (' . $ra['termines'] . ' pour l\'instant)</small></td></tr>')
        . '</tbody></table>'
        . '<p class="petit">Économie par rapport à ' . e(pluriel($ref, 'cigarette', 'cigarettes')) . ' par jour. La journée en cours compte dans « dépensé » seulement : son économie existe une fois la journée terminée.</p>'
        . '<p>Payé en achats depuis le jour 1 : <strong>' . e(argent($ra['paye'])) . '</strong></p>'
        . '<p class="petit">C\'est ce qui est sorti de tes poches. Le reste du tableau suit ce que t\'as fumé.</p>'
        . '</section>';
    // R16 : deux courbes cumulées (dépensé, et ce que la référence aurait coûté) et le dépensé par semaine, après 7 jours terminés.
    // La journée en cours s'ajoute aux deux courbes pour son dépensé seulement : l'écart entre les deux reste l'économie du tableau.
    $tj = jours_termines();
    if (count($tj) >= 7) {
        $cumD = []; $cumR = []; $d = 0; $r = 0; $et = [];
        foreach ($tj as $j) { $d += $j['depense']; $r += $j['depense'] + $j['sauve']; $cumD[] = $d; $cumR[] = $r; $et[] = date_fr($j['jour']); }
        $cumD[] = $d + $ra['aujourdhui']['depense']; $cumR[] = $r + $ra['aujourdhui']['depense']; $et[] = 'aujourd\'hui';
        $sem = agreger_par_semaine(array_map(fn($j) => ['jour' => $j['jour'], 'fumees' => $j['depense'], 'permises' => $j['depense'] + $j['sauve']], $tj), semaine_debut());
        $h .= '<section class="bloc"><h2 class="t-ic">' . icone('tirelire') . 'Depuis le jour 1</h2>'
            . courbes([['nom' => 'Ce que t\'as dépensé', 'classe' => 'c-dep', 'valeurs' => $cumD], ['nom' => 'À ' . $ref . ' par jour, ça aurait coûté', 'classe' => 'c-ref', 'valeurs' => $cumR]], $et, 'Argent cumulé depuis le jour 1')
            . '<p class="petit">L\'écart entre les deux courbes, c\'est l\'économie par rapport à avant : ' . e(argent(end($cumR) - end($cumD))) . '.</p>'
            . '<h3>Dépensé par semaine</h3>'
            . barres(array_map(fn($x) => intdiv((int)$x['fumees'], 100), $sem), array_map(fn($x) => intdiv((int)$x['permises'], 100), $sem), 'Dépensé par semaine, en dollars', array_map(fn($x) => 'sem. du ' . date_fr($x['debut']), $sem))
            . '<p class="legende"><span class="l-b">dépensé (en $)</span><span class="l-lim">à ' . $ref . ' par jour</span></p></section>';
    }

    $h .= '<section class="bloc" id="achat"><h2 class="t-ic">' . icone('ajouter') . 'Noter un achat</h2>' . formulaire_achat($val) . '</section>';

    // Ta cartouche (vient de Progrès) : durée au rythme moyen et cible
    $jours = jours_termines();
    $fen = max(1, reglage_int('fenetre_moyenne'));
    $nbC = reglage_int('nb_cartouche');
    $duree = duree_cartouche($nbC, moyenne_fenetre(array_column($jours, 'fumees'), $fen));
    $cible = cible_duree_cartouche($nbC, (int)(ligne_plan(aujourdhui())['permises'] ?? 0));
    $h .= '<section class="bloc"><h2 class="t-ic">' . icone('cartouche') . 'Ta cartouche</h2><p>Au rythme des ' . e(pluriel(min($fen, max(1, count($jours))), 'derniers jours', 'derniers jours')) . ', une cartouche dure '
        . ($duree === null ? '<strong>une durée indéfinie</strong>' : '<strong>' . e(number_format($duree, 1, ',', ' ')) . ' jours</strong>')
        . '. Ton objectif d\'aujourd\'hui la fait durer ' . ($cible === null ? 'indéfiniment' : e(number_format($cible, 1, ',', ' ')) . ' jours') . '.</p>';
    $dc = decompte_courant();
    if ($dc) $h .= '<p>Cartouche du ' . e(date_fr($dc['jour1'])) . ' : il en reste ' . e((string)max(0, $dc['reste'])) . ' (' . $dc['pct'] . ' % utilisée)'
        . ($dc['fin_projetee'] ? '. Au rythme des derniers jours, elle se termine le ' . e(date_fr($dc['fin_projetee'])) : '') . '.</p>';
    $der = q('SELECT jour1, duree, ferme_le FROM periodes_cartouche WHERE ferme_le IS NOT NULL ORDER BY jour1 DESC, id DESC LIMIT 1')->fetch();
    if ($der) $h .= '<p>Ta dernière cartouche a duré <strong>' . e(pluriel(jours_entre((string)$der['jour1'], (string)$der['ferme_le']), 'jour', 'jours')) . '</strong>, pour une cible de ' . e(pluriel((int)$der['duree'], 'jour', 'jours')) . '.</p>';
    $h .= '</section>';

    $per = q('SELECT jour1, duree, ferme_le, budget FROM periodes_cartouche ORDER BY jour1 DESC, id DESC LIMIT 12')->fetchAll();
    $h .= '<section class="bloc"><h2 class="t-ic">' . icone('progres') . 'Tes cartouches</h2>';
    if (!$per) $h .= '<p class="vide">Note ta prochaine cartouche ci-dessus pour suivre sa durée.</p>';
    else {
        $h .= '<table class="tableau"><thead><tr><th>Achetée le</th><th>Durée réelle</th><th>Cible</th></tr></thead><tbody>';
        foreach ($per as $p) {
            $reel = $p['ferme_le'] ? pluriel(jours_entre((string)$p['jour1'], (string)$p['ferme_le']), 'jour', 'jours') : 'en cours (' . pluriel(jours_entre((string)$p['jour1'], aujourdhui()) + 1, 'jour', 'jours') . ')';
            $h .= '<tr><td>' . e(date_fr((string)$p['jour1'])) . '</td><td>' . e($reel) . '</td><td>' . e(pluriel((int)$p['duree'], 'jour', 'jours')) . '</td></tr>';
        }
        $h .= '</tbody></table>';
    }
    $h .= '</section>';


    // Stock estimé : un détail (R49). L'accueil montre le reste de la cartouche.
    $stock = stock_courant();
    $h .= '<section class="bloc"><details class="element"><summary>Ton stock estimé : ' . e(pluriel($stock, 'cigarette', 'cigarettes')) . '</summary>'
        . '<p class="petit">Achetées moins fumées depuis ton premier achat, tous formats. Si t\'en as donné ou reçu, ajuste.</p>'
        . form('/argent/stock', champ('delta', 'Ajustement (négatif si données)', '', 'number', ['min' => '-1000', 'max' => '1000', 'required' => true]) . champ('note', 'Note (facultatif)', '') . bouton('Ajuster le stock', 'btn secondaire'), 'form')
        . '</details></section>';

    $obj = q('SELECT nom, montant_cents FROM objectif_epargne WHERE id = 1 AND actif = 1')->fetch();
    if ($obj && (int)$obj['montant_cents'] > 0) {
        $m = (int)$obj['montant_cents'];
        $tot = (int)$ra['depuis']['economie'];
        $h .= '<section class="bloc"><h2 class="t-ic">' . icone('drapeau') . e($obj['nom']) . '</h2><progress max="' . $m . '" value="' . max(0, min($m, $tot)) . '"></progress>'
            . '<p>Économie accumulée : ' . e(argent(max(0, $tot))) . ' sur ' . e(argent($m)) . '</p><p class="petit">Estimation : l\'argent ne se met pas de côté tout seul.</p></section>';
    }

    $liste = q('SELECT jour, nom_format, quantite, prix_total_cents FROM achats ORDER BY jour DESC, id DESC LIMIT 20')->fetchAll();
    if ($liste) {
        $h .= '<section class="bloc"><h2 class="t-ic">' . icone('recu') . 'Derniers achats</h2><table class="tableau"><tbody>';
        foreach ($liste as $a) $h .= '<tr><td>' . e(date_fr((string)$a['jour'])) . '</td><td>' . e($a['quantite'] . ' × ' . $a['nom_format']) . '</td><td>' . e(argent((int)$a['prix_total_cents'])) . '</td></tr>';
        $h .= '</tbody></table></section>';
    }
    page('Argent', $h, '/argent');
}
