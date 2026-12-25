<?php
declare(strict_types=1);
// Money (R15): spent and saved per period, cost of a cigarette, purchases, cartons, stock, savings goal.
// Old URL /achats: redirects to /argent (a form left in a cache is handled here).

function purchase_form(array $val = []): string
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
        . field('quantite', 'Quantité', (string)($val['quantite'] ?? '1'), 'number', ['min' => '1', 'max' => '50', 'required' => true, 'inputmode' => 'numeric'])
        . field('prix', 'Prix total payé ($)', (string)$prix, 'text', ['inputmode' => 'decimal', 'placeholder' => 'ex. 120,00', 'id' => 'f-prix'])
        . field('jour', 'Date', (string)($val['jour'] ?? today()), 'date', ['max' => today(), 'required' => true])
        . button('Noter l\'achat', 'btn grand'), 'form form-achat');
}

if ($chemin === '/achats') { if ($post) $chemin = '/argent'; else redirect('/argent'); }
if ($chemin === '/achats/stock') $chemin = '/argent/stock';

if ($chemin === '/argent' && $post) {
    $fid = (int)($_POST['format'] ?? 0);
    $qte = (int)($_POST['quantite'] ?? 1);
    $jour = (string)($_POST['jour'] ?? '');
    $prix = price_in_cents($_POST['prix'] ?? '');
    $f = q('SELECT id, nom, nb_cigs, prix_cents FROM formats_achat WHERE id = ? AND actif = 1', [$fid])->fetch();
    $err = null;
    if (!$f) $err = 'Choisis ce que t\'as acheté.';
    elseif ($qte < 1 || $qte > 50) $err = 'La quantité doit être entre 1 et 50.';
    elseif (!is_valid_date($jour) || $jour > today()) $err = 'La date ne peut pas être dans le futur.';
    elseif ($jour < start_date() && days_between($jour, start_date()) > 60) $err = 'Cette date est trop loin avant ton jour 1.';
    elseif ($prix === false) $err = 'Prix invalide. Écris-le comme 120,00.';
    elseif ($prix === null) $err = 'Entre le prix total payé.';
    if ($err) {
        flash($err);
        $_SESSION['achat_val'] = ['format' => $fid, 'quantite' => $qte, 'jour' => $jour, 'prix' => (string)($_POST['prix'] ?? '')];
        redirect('/argent');
    }
    // Backdated purchase: show the effect on the affected days and ask for confirmation
    if ($jour < today() && empty($_POST['confirmer'])) {
        $eff = past_purchase_effect($jour, (int)$prix, (int)$f['nb_cigs'] * $qte);
        $l = '';
        foreach ($eff as $x) $l .= '<tr><td>' . e(date_fr($x['jour'])) . '</td>' . ($x['avant'] === null ? '<td colspan="2"><small>sans saisie</small></td>' : '<td>' . e(money($x['avant'])) . '</td><td>' . e(money($x['apres'])) . '</td>') . '</tr>';
        $h = '<section class="bloc"><h1>Achat du ' . e(date_fr($jour, true)) . '</h1>'
            . '<p>' . e($qte . ' × ' . $f['nom']) . ' pour ' . e(money((int)$prix)) . '. Le coût par cigarette de ces journées déjà terminées va changer :</p>'
            . ($eff ? '<table class="tableau"><thead><tr><th>Jour</th><th>Économie avant</th><th>Économie après</th></tr></thead><tbody>' . $l . '</tbody></table>' : '<p>Aucune journée terminée n\'est touchée.</p>')
            . form('/argent', '<input type="hidden" name="format" value="' . $fid . '"><input type="hidden" name="quantite" value="' . $qte . '"><input type="hidden" name="jour" value="' . e($jour) . '"><input type="hidden" name="prix" value="' . e((string)$_POST['prix']) . '"><input type="hidden" name="confirmer" value="1">'
                . button('Confirmer et recalculer', 'btn'), 'form')
            . '<p><a href="/argent">Annuler</a></p></section>';
        page('Confirmer l\'achat', $h, '/argent');
    }
    record_purchase($fid, $qte, (int)$prix, $jour);
    unset($_SESSION['achat_val']);
    flash('Achat noté.');
    redirect('/argent');
}

if ($chemin === '/argent/stock' && $post) {
    $d = (int)($_POST['delta'] ?? 0);
    if ($d !== 0 && abs($d) <= 1000) {
        q('INSERT INTO ajustements_stock (jour, delta, note) VALUES (?, ?, ?)', [today(), $d, clip($_POST['note'] ?? '', 120)]);
        flash('Stock ajusté.');
    }
    redirect('/argent');
}

if ($chemin === '/argent') {
    $val = is_array($_SESSION['achat_val'] ?? null) ? $_SESSION['achat_val'] : [];
    unset($_SESSION['achat_val']);
    $ra = money_summary();
    $oc = cost_origin();
    $ref = $ra['reference'];
    $h = '<section class="bloc"><h1>Argent</h1>';
    $h .= '<p>Une cigarette te coûte <strong>' . e(money(amount(1, $oc['prix'], $oc['nb']))) . '</strong> aujourd\'hui, '
        . ($oc['achat'] ? 'selon ton dernier achat : ' . e($oc['achat']['quantite'] . ' × ' . $oc['achat']['nom_format']) . ' le ' . e(date_fr((string)$oc['achat']['jour'])) . ' à ' . e(money((int)$oc['achat']['prix_total_cents'])) . '.'
            : 'selon le prix de cartouche de l\'Administration (' . e(money($oc['prix'])) . ' pour ' . e((string)$oc['nb']) . ').') . '</p>';
    $ligne = fn(string $t, ?int $d, string $eco) => '<tr><th scope="row">' . $t . '</th><td>' . ($d === null ? '' : e(money($d))) . '</td><td>' . $eco . '</td></tr>';
    $eco = fn(?int $c) => $c === null ? '' : e(money($c));
    $h .= '<table class="tableau argent-tableau"><thead><tr><th>Période</th><th>Dépensé</th><th>Économie</th></tr></thead><tbody>'
        . $ligne('Aujourd\'hui', $ra['aujourdhui']['depense'], '<small>possible : ' . e(money($ra['aujourdhui']['possible'])) . '</small>')
        . $ligne('Cette semaine', $ra['semaine']['depense'], $eco($ra['semaine']['economie']))
        . $ligne('30 derniers jours', $ra['trente']['depense'], $eco($ra['trente']['economie']))
        . $ligne('Depuis le jour 1', $ra['depuis']['depense'], $eco($ra['depuis']['economie']))
        . ($ra['annee']['depense'] !== null
            ? $ligne('Sur un an, au rythme actuel', $ra['annee']['depense'], $eco($ra['annee']['economie']))
            : '<tr><th scope="row">Sur un an</th><td colspan="2"><small>après 14 jours terminés et notés (' . $ra['termines'] . ' pour l\'instant)</small></td></tr>')
        . '</tbody></table>'
        . '<p class="petit">Économie par rapport à ' . e(plural($ref, 'cigarette', 'cigarettes')) . ' par jour. La journée en cours compte dans « dépensé » seulement : son économie existe une fois la journée terminée.</p>'
        . unknown_days_note()
        . '<p>Payé en achats depuis le jour 1 : <strong>' . e(money($ra['paye'])) . '</strong></p>'
        . '<p class="petit">C\'est ce qui est sorti de tes poches. Le reste du tableau suit ce que t\'as fumé.</p>'
        . '</section>';
    // R16: two cumulative lines (spent, and what the baseline would have cost) and spent per week, after 7 finished days.
    // The current day is added to both lines for its spending only: the gap between the two stays the table's savings.
    $tj = finished_days();
    if (count($tj) >= 7) {
        $cumD = []; $cumR = []; $d = 0; $r = 0; $et = [];
        foreach ($tj as $j) { $d += $j['depense']; $r += $j['depense'] + $j['sauve']; $cumD[] = $d; $cumR[] = $r; $et[] = date_fr($j['jour']); }
        $cumD[] = $d + $ra['aujourdhui']['depense']; $cumR[] = $r + $ra['aujourdhui']['depense']; $et[] = 'aujourd\'hui';
        $sem = aggregate_by_week(array_map(fn($j) => ['jour' => $j['jour'], 'fumees' => $j['depense'], 'permises' => $j['depense'] + $j['sauve']], $tj), week_start());
        $h .= '<section class="bloc"><h2 class="t-ic">' . icon('tirelire') . 'Depuis le jour 1</h2>'
            . line_chart([['nom' => 'Ce que t\'as dépensé', 'classe' => 'c-dep', 'valeurs' => $cumD], ['nom' => 'À ' . $ref . ' par jour, ça aurait coûté', 'classe' => 'c-ref', 'valeurs' => $cumR]], $et, 'Argent cumulé depuis le jour 1')
            . '<p class="petit">L\'écart entre les deux courbes, c\'est l\'économie par rapport à avant : ' . e(money(end($cumR) - end($cumD))) . '.</p>'
            . '<h3>Dépensé par semaine</h3>'
            . bar_chart(array_map(fn($x) => intdiv((int)$x['fumees'], 100), $sem), array_map(fn($x) => intdiv((int)$x['permises'], 100), $sem), 'Dépensé par semaine, en dollars', array_map(fn($x) => 'sem. du ' . date_fr($x['debut']), $sem), null, [], 'À ' . $ref . ' par jour')
            . '<p class="legende"><span class="l-b">dépensé (en $)</span><span class="l-lim">à ' . $ref . ' par jour</span></p></section>';
    }

    $h .= '<section class="bloc" id="achat"><h2 class="t-ic">' . icon('ajouter') . 'Noter un achat</h2>' . purchase_form($val) . '</section>';

    // Your carton (moved from Progress): duration at the average pace and target
    $jours = finished_days();
    $fen = max(1, setting_int('fenetre_moyenne'));
    $nbC = setting_int('nb_cartouche');
    $duree = carton_duration($nbC, window_average(array_column($jours, 'fumees'), $fen));
    $cible = target_carton_duration($nbC, (int)(plan_row(today())['permises'] ?? 0));
    $h .= '<section class="bloc"><h2 class="t-ic">' . icon('cartouche') . 'Ta cartouche</h2><p>Au rythme des ' . e(plural(min($fen, max(1, count($jours))), 'derniers jours', 'derniers jours')) . ', une cartouche dure '
        . ($duree === null ? '<strong>une durée indéfinie</strong>' : '<strong>' . e(number_format($duree, 1, ',', ' ')) . ' jours</strong>')
        . '. Ton objectif d\'aujourd\'hui la fait durer ' . ($cible === null ? 'indéfiniment' : e(number_format($cible, 1, ',', ' ')) . ' jours') . '.</p>';
    $dc = current_countdown();
    if ($dc) $h .= '<p>Cartouche du ' . e(date_fr($dc['jour1'])) . ' : il en reste ' . e((string)max(0, $dc['reste'])) . ' (' . $dc['pct'] . ' % utilisée)'
        . ($dc['fin_projetee'] ? '. Au rythme des derniers jours, elle se termine le ' . e(date_fr($dc['fin_projetee'])) : '') . '.</p>';
    $der = q('SELECT jour1, duree, ferme_le FROM periodes_cartouche WHERE ferme_le IS NOT NULL ORDER BY jour1 DESC, id DESC LIMIT 1')->fetch();
    if ($der) $h .= '<p>Ta dernière cartouche a duré <strong>' . e(plural(days_between((string)$der['jour1'], (string)$der['ferme_le']), 'jour', 'jours')) . '</strong>, pour une cible de ' . e(plural((int)$der['duree'], 'jour', 'jours')) . '.</p>';
    $h .= '</section>';

    $per = q('SELECT jour1, duree, ferme_le, budget FROM periodes_cartouche ORDER BY jour1 DESC, id DESC LIMIT 12')->fetchAll();
    $h .= '<section class="bloc"><h2 class="t-ic">' . icon('progres') . 'Tes cartouches</h2>';
    if (!$per) $h .= '<p class="vide">Note ta prochaine cartouche ci-dessus pour suivre sa durée.</p>';
    else {
        $h .= '<table class="tableau"><thead><tr><th>Achetée le</th><th>Durée réelle</th><th>Cible</th></tr></thead><tbody>';
        foreach ($per as $p) {
            $reel = $p['ferme_le'] ? plural(days_between((string)$p['jour1'], (string)$p['ferme_le']), 'jour', 'jours') : 'en cours (' . plural(days_between((string)$p['jour1'], today()) + 1, 'jour', 'jours') . ')';
            $h .= '<tr><td>' . e(date_fr((string)$p['jour1'])) . '</td><td>' . e($reel) . '</td><td>' . e(plural((int)$p['duree'], 'jour', 'jours')) . '</td></tr>';
        }
        $h .= '</tbody></table>';
    }
    $h .= '</section>';


    // Estimated stock: a detail (R49). The home screen shows what is left of the carton.
    $stock = current_stock();
    $h .= '<section class="bloc"><details class="element"><summary>Ton stock estimé : ' . e(plural($stock, 'cigarette', 'cigarettes')) . '</summary>'
        . '<p class="petit">Achetées moins fumées depuis ton premier achat, tous formats. Si t\'en as donné ou reçu, ajuste.</p>'
        . form('/argent/stock', field('delta', 'Ajustement (négatif si données)', '', 'number', ['min' => '-1000', 'max' => '1000', 'required' => true]) . field('note', 'Note (facultatif)', '') . button('Ajuster le stock', 'btn secondaire'), 'form')
        . '</details></section>';

    $obj = q('SELECT nom, montant_cents FROM objectif_epargne WHERE id = 1 AND actif = 1')->fetch();
    if ($obj && (int)$obj['montant_cents'] > 0) {
        $m = (int)$obj['montant_cents'];
        $tot = (int)$ra['depuis']['economie'];
        $h .= '<section class="bloc"><h2 class="t-ic">' . icon('drapeau') . e($obj['nom']) . '</h2><progress max="' . $m . '" value="' . max(0, min($m, $tot)) . '"></progress>'
            . '<p>Économie accumulée : ' . e(money(max(0, $tot))) . ' sur ' . e(money($m)) . '</p><p class="petit">Estimation : l\'argent ne se met pas de côté tout seul.</p></section>';
    }

    $liste = q('SELECT jour, nom_format, quantite, prix_total_cents FROM achats ORDER BY jour DESC, id DESC LIMIT 20')->fetchAll();
    if ($liste) {
        $h .= '<section class="bloc"><h2 class="t-ic">' . icon('recu') . 'Derniers achats</h2><table class="tableau"><tbody>';
        foreach ($liste as $a) $h .= '<tr><td>' . e(date_fr((string)$a['jour'])) . '</td><td>' . e($a['quantite'] . ' × ' . $a['nom_format']) . '</td><td>' . e(money((int)$a['prix_total_cents'])) . '</td></tr>';
        $h .= '</tbody></table></section>';
    }
    page('Argent', $h, '/argent');
}
