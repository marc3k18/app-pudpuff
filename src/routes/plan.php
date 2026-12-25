<?php
declare(strict_types=1);
// Quit path (R18): where I stand, choosing my approach, triggers, help, resources, when I am ready to quit.
// The /plan/* routes stay (method, preview, activation, pause, schedule, adjust). Only the /plan page became /parcours.

const METHOD_NAMES = [
    '0' => 'Objectif fixe',
    'A' => 'Moins une tous les N jours',
    'G' => 'Paliers hebdomadaires',
    'B' => 'Pourcentage par semaine',
    'C' => 'Date cible',
    'D' => 'Intervalle qui s\'allonge',
    'F' => 'Cigarettes à éliminer une par une',
    'H' => 'Budget de cartouche',
];

function method_summary(string $m, array $p): string
{
    return match ($m) {
        '0' => 'Maximum de ' . plural((int)$p['max'], 'cigarette', 'cigarettes') . ' par jour.',
        'A' => 'Départ à ' . (int)$p['depart'] . ', une de moins tous les ' . plural((int)$p['n'], 'jour', 'jours') . ', jusqu\'à ' . (int)$p['palier'] . '.',
        'G' => 'Départ à ' . (int)$p['depart'] . ', une de moins chaque semaine, jusqu\'à ' . (int)$p['palier'] . '.',
        'B' => 'Départ à ' . (int)$p['depart'] . ', moins ' . (float)$p['x'] . ' % par semaine (au moins une), jusqu\'à ' . (int)$p['palier'] . '.',
        'C' => 'De ' . (int)$p['d0'] . ' à ' . (int)$p['cible'] . ' en ' . plural((int)$p['t'], 'jour', 'jours') . '.',
        'D' => 'Intervalle de ' . (int)$p['depart'] . ' min, plus ' . (int)$p['ajout'] . ' min par jour (maximum ' . (int)$p['max_int'] . ' min), palier ' . (int)$p['palier'] . '.',
        'F' => 'Une cigarette retirée au moment le plus facile tous les ' . plural((int)$p['n'], 'jour', 'jours') . ', palier ' . (int)$p['palier'] . '.',
        'H' => 'Faire durer chaque cartouche ' . plural(setting_int('h_duree'), 'jour', 'jours') . ' (plafond de ' . setting_int('h_plafond') . ' par jour).',
        default => '',
    };
}

/** Read and validate the method parameters sent by the form. Returns [params, error]. */
function read_params(string $m, array $in, int $permisAuj): array
{
    $i = fn(string $k, int $min, int $max) => (isset($in[$k]) && is_numeric($in[$k]) && (int)$in[$k] >= $min && (int)$in[$k] <= $max) ? (int)$in[$k] : null;
    $p = [];
    switch ($m) {
        case '0':
            $p['max'] = $i('max', 0, 80);
            if ($p['max'] === null) return [null, 'Maximum entre 0 et 80.'];
            break;
        case 'A': case 'G': case 'B':
            $p['depart'] = $i('depart', 0, 80);
            $p['palier'] = $i('palier', 0, 80);
            if ($m === 'A') $p['n'] = $i('n', 1, 90);
            if ($m === 'B') $p['x'] = isset($in['x']) && is_numeric(str_replace(',', '.', (string)$in['x'])) ? (float)str_replace(',', '.', (string)$in['x']) : null;
            if (in_array(null, $p, true)) return [null, 'Vérifie les valeurs : nombres entiers, entre 0 et 80.'];
            if ($m === 'B' && ($p['x'] <= 0 || $p['x'] > 50)) return [null, 'Le pourcentage doit être entre 1 et 50.'];
            if ($p['palier'] > $p['depart']) return [null, 'Le palier final ne peut pas être plus haut que le départ.'];
            break;
        case 'C':
            $cible = $i('cible', 0, 80);
            $t = t_method_c(today(), (string)($in['date'] ?? ''));
            if ($cible === null) return [null, 'Palier cible entre 0 et 80.'];
            if ($t === null) return [null, 'La date cible doit être après aujourd\'hui.'];
            if ($cible > $permisAuj) return [null, 'Le palier cible ne peut pas être plus haut que ton objectif d\'aujourd\'hui (' . $permisAuj . ').'];
            // T counts from tomorrow, the activation day (k = 0)
            $p = ['d0' => $permisAuj, 'cible' => $cible, 't' => max(1, $t - 1), 'date' => (string)$in['date']];
            break;
        case 'D':
            $p = ['depart' => $i('depart', 5, 720), 'ajout' => $i('ajout', 0, 60), 'max_int' => $i('max_int', 5, 1440), 'palier' => $i('palier', 1, 80)];
            if (in_array(null, $p, true)) return [null, 'Vérifie les valeurs (intervalle entre 5 et 720 minutes, palier d\'au moins 1).'];
            if ($p['max_int'] < $p['depart']) return [null, 'L\'intervalle maximal doit être plus grand que celui de départ.'];
            break;
        case 'F':
            $p = ['n' => $i('n', 1, 90), 'palier' => $i('palier', 0, 80)];
            if (in_array(null, $p, true)) return [null, 'Vérifie les valeurs.'];
            if (!active_moments()) return [null, 'Ajoute d\'abord tes moments dans le menu en haut à droite, Administration, Moments.'];
            break;
        case 'H':
            break;
        default:
            return [null, 'Méthode inconnue.'];
    }
    return [$p, null];
}

function method_form(string $m, array $v, int $permisAuj): string
{
    $eveil = awake_minutes(setting_int('lever_min'), setting_int('coucher_min'));
    $pal = (string)($v['palier'] ?? setting('palier_final'));
    $f = '<input type="hidden" name="m" value="' . e($m) . '">';
    $f .= match ($m) {
        '0' => field('max', 'Maximum par jour', (string)($v['max'] ?? $permisAuj), 'number', ['min' => '0', 'max' => '80', 'required' => true]),
        'A' => field('depart', 'Départ', (string)($v['depart'] ?? $permisAuj), 'number', ['min' => '0', 'max' => '80']) . field('n', 'Une de moins tous les combien de jours', (string)($v['n'] ?? '3'), 'number', ['min' => '1', 'max' => '90']) . field('palier', 'Palier final', $pal, 'number', ['min' => '0', 'max' => '80']),
        'G' => field('depart', 'Départ', (string)($v['depart'] ?? $permisAuj), 'number', ['min' => '0', 'max' => '80']) . field('palier', 'Palier final', $pal, 'number', ['min' => '0', 'max' => '80']),
        'B' => field('depart', 'Départ', (string)($v['depart'] ?? $permisAuj), 'number', ['min' => '0', 'max' => '80']) . field('x', 'Baisse par semaine (%)', (string)($v['x'] ?? '10'), 'text', ['inputmode' => 'decimal']) . field('palier', 'Palier final', $pal, 'number', ['min' => '0', 'max' => '80']),
        'C' => field('cible', 'Palier cible', (string)($v['cible'] ?? $pal), 'number', ['min' => '0', 'max' => (string)$permisAuj]) . field('date', 'Date cible', (string)($v['date'] ?? add_days(today(), 30)), 'date', ['min' => add_days(today(), 2)]),
        'D' => field('depart', 'Intervalle de départ (minutes)', (string)($v['depart'] ?? start_interval_d($eveil, $permisAuj)), 'number', ['min' => '5', 'max' => '720']) . field('ajout', 'Ajout par jour (minutes)', (string)($v['ajout'] ?? '5'), 'number', ['min' => '0', 'max' => '60']) . field('max_int', 'Intervalle maximal (minutes)', (string)($v['max_int'] ?? '240'), 'number', ['min' => '5', 'max' => '1440']) . field('palier', 'Palier final (1 ou plus)', (string)max(1, (int)$pal), 'number', ['min' => '1', 'max' => '80']),
        'F' => field('n', 'Un retrait tous les combien de jours', (string)($v['n'] ?? '3'), 'number', ['min' => '1', 'max' => '90']) . field('palier', 'Palier final', $pal, 'number', ['min' => '0', 'max' => '80']),
        'H' => '<p>Durée cible par cartouche, ajout de jours et plafond : dans le menu en haut à droite, Administration.</p>',
        default => '',
    };
    if (!in_array($m, ['D', 'F'], true)) $f .= checkbox('horaire', 'Horaire planifié : répartir mes cigarettes dans la journée', !empty($v['horaire']));
    if ($m === 'H' && !period_for(today())) {
        $f .= '<p>Pour partir le budget, dis-moi où t\'en es dans ta cartouche actuelle :</p>'
            . field('h_jour1', 'Date d\'achat de la cartouche', (string)($v['h_jour1'] ?? today()), 'date', ['max' => today(), 'required' => true])
            . field('h_reste', 'Cigarettes qui restent dedans', (string)($v['h_reste'] ?? ''), 'number', ['min' => '0', 'max' => '2000', 'required' => true]);
    }
    return form('/plan/apercu', $f . button('Voir l\'aperçu', 'btn'), 'form');
}

if ($chemin === '/plan/methode') {
    $m = (string)($_GET['m'] ?? '');
    if (!isset(METHOD_NAMES[$m])) redirect('/parcours');
    $permisAuj = (int)(plan_row(today())['permises'] ?? 0);
    $aide = match ($m) {
        'D' => '<p class="petit">Cette méthode ne mène pas à zéro : pour la dernière étape, passe à une autre méthode.</p>',
        'H' => '<p class="petit">Si tu en prends plus une journée, t\'en as moins les jours suivants. Si tu en prends moins, t\'as du lousse.</p>',
        default => '',
    };
    $v = is_array($_SESSION['plan_val'] ?? null) ? $_SESSION['plan_val'] : [];
    unset($_SESSION['plan_val']);
    // R21: link from the quit date, target and date prefilled (nothing is activated without the preview)
    if ($m === 'C' && !$v && isset($_GET['cible'], $_GET['date']) && ctype_digit((string)$_GET['cible']) && is_valid_date((string)$_GET['date'])) {
        $v = ['cible' => (string)min(80, (int)$_GET['cible']), 'date' => (string)$_GET['date']];
    }
    page(METHOD_NAMES[$m], '<section class="bloc"><h1>' . e(METHOD_NAMES[$m]) . '</h1>' . $aide . '<p>La valeur de départ proposée est ton objectif d\'aujourd\'hui (' . $permisAuj . '). Le changement commence demain.</p>' . method_form($m, $v, $permisAuj) . '<p><a href="/parcours#methodes">Retour</a></p></section>', '/parcours');
}

if ($post && in_array($chemin, ['/plan/apercu', '/plan/activer'], true)) {
    $m = (string)($_POST['m'] ?? '');
    $permisAuj = (int)(plan_row(today())['permises'] ?? 0);
    [$p, $err] = read_params($m, $_POST, $permisAuj);
    $horaire = ($_POST['horaire'] ?? '0') === '1';
    $hJour1 = (string)($_POST['h_jour1'] ?? '');
    $hReste = isset($_POST['h_reste']) && is_numeric($_POST['h_reste']) ? (int)$_POST['h_reste'] : null;
    if (!$err && $m === 'H' && !period_for(today())) {
        if (!is_valid_date($hJour1) || $hJour1 > today()) $err = 'Date d\'achat invalide.';
        elseif ($hReste === null || $hReste < 0) $err = 'Indique combien il en reste.';
    }
    if ($err) {
        flash($err);
        $_SESSION['plan_val'] = $_POST;
        redirect('/plan/methode?m=' . rawurlencode($m));
    }
    if ($chemin === '/plan/activer') {
        if ($m === 'H' && !period_for(today())) manual_period($hJour1, (int)$hReste);
        if (isset($p['palier'])) setting_set('palier_final', (string)$p['palier']);
        if ($m === 'C') setting_set('palier_final', (string)$p['cible']);
        unset($p['date']);
        activate_method($m, $p, $horaire);
        flash('C\'est noté : « ' . METHOD_NAMES[$m] . ' » commence demain.');
        redirect('/parcours');
    }
    $demain = add_days(today(), 1);
    $ctx = ['eveil' => awake_minutes(setting_int('lever_min'), setting_int('coucher_min')), 'depart_f' => array_sum(array_map(fn($x) => (int)$x['quantite'], active_moments()))];
    if ($m === 'H') {
        $per = period_for(today());
        if ($per) {
            $hc = context_h($demain);
            $ctx['h'] = ['reste' => $hc['reste'] - max(0, $permisAuj - smoked_on_day(today())), 'jr' => $hc['jr'], 'plafond' => setting_int('h_plafond')];
        } else {
            $duree = max(1, setting_int('h_duree'));
            $ctx['h'] = ['reste' => (int)$hReste, 'jr' => max(1, days_between($demain, add_days($hJour1, $duree))), 'plafond' => setting_int('h_plafond')];
        }
    }
    $ap = preview($m, $p, $demain, $ctx);
    $rows = '';
    foreach ($ap as $x) $rows .= '<tr><td>' . e(date_fr($x['jour'])) . '</td><td>' . (int)$x['permises'] . '</td>' . ($m === 'D' ? '<td>' . (int)$x['intervalle'] . ' min</td>' : '') . '</tr>';
    $cache = '';
    foreach ($_POST as $k => $v) if (is_string($v) && preg_match('~^[a-z_0-9]{1,20}$~', (string)$k)) $cache .= '<input type="hidden" name="' . e($k) . '" value="' . e($v) . '">';
    $h = '<section class="bloc"><h1>Aperçu : ' . e(METHOD_NAMES[$m]) . '</h1><p>' . e(method_summary($m, $p)) . '</p>'
        . ($m === 'H' ? '<p class="petit">Si tu fumes exactement ton objectif chaque jour de la période en cours.</p>' : '')
        . ($m === 'D' ? '<p class="petit">Cette méthode ne mène pas à zéro : pour la dernière étape, choisis une autre méthode.</p>' : '')
        . '<table class="tableau"><thead><tr><th>Jour</th><th>Objectif</th>' . ($m === 'D' ? '<th>Intervalle</th>' : '') . '</tr></thead><tbody>' . $rows . '</tbody></table>'
        . (count($ap) >= 120 ? '<p class="petit">Aperçu limité à 120 jours.</p>' : '')
        . '<form method="post" action="/plan/activer" class="form">' . $cache . button('Activer à partir de demain', 'btn grand') . '</form>'
        . '<p><a href="/plan/methode?m=' . e(rawurlencode($m)) . '">Modifier</a></p></section>';
    page('Aperçu', $h, '/parcours');
}

/**
 * R05: go down or back up by one, under the fixed target only.
 * The new maximum starts from today's maximum. Takes effect tomorrow. Never automatic.
 */
function adjust_block(): string
{
    $act = activation_for(today());
    $prev = planned_activation();
    if ($prev) {
        $quoi = $prev['methode'] === '0' ? plural((int)$prev['params']['max'], 'par jour', 'par jour') : (METHOD_NAMES[$prev['methode']] ?? '');
        return '<div class="ajuster"><p>Prévu à partir de demain : ' . e($quoi) . '.</p>'
            . '<details><summary class="btn secondaire">Annuler ce changement</summary>'
            . form('/plan/annuler-changement', '<p>Demain, ton plan reste comme aujourd\'hui.</p>' . button('Oui, annuler le changement', 'btn secondaire'), 'form') . '</details></div>';
    }
    if (!$act || $act['methode'] !== '0') return '';
    $max = (int)$act['params']['max'];
    $h = '<div class="ajuster">';
    if ($max > 0) {
        $h .= '<details><summary class="btn">Je suis prêt à baisser d\'une</summary>'
            . form('/plan/ajuster', '<input type="hidden" name="delta" value="-1"><p>À partir de demain : ' . e(plural($max - 1, 'par jour', 'par jour')) . '. Aujourd\'hui reste à ' . $max . '.</p>' . button('Confirmer', 'btn'), 'form') . '</details>';
    }
    if ($max < 80) {
        $h .= '<details><summary class="btn secondaire">Je remonte d\'une</summary>'
            . form('/plan/ajuster', '<input type="hidden" name="delta" value="1"><p>À partir de demain : ' . e(plural($max + 1, 'par jour', 'par jour')) . '.</p>' . button('Confirmer', 'btn secondaire'), 'form') . '</details>';
    }
    return $h . '</div>';
}

if ($post && $chemin === '/plan/ajuster') {
    $delta = (string)($_POST['delta'] ?? '');
    $act = activation_for(today());
    if (!in_array($delta, ['-1', '1'], true) || !$act || $act['methode'] !== '0' || planned_activation()) {
        flash('Rien de changé.');
        redirect('/parcours');
    }
    $max = (int)$act['params']['max'];
    $n = max(0, min(80, $max + (int)$delta));
    if ($n !== $max) activate_method('0', ['max' => $n], (bool)(int)$act['horaire']);
    flash($n < $max ? 'À partir de demain : ' . $n . ' par jour. Tu peux revenir à ' . $max . ' quand tu veux.' : 'À partir de demain : ' . $n . ' par jour.');
    redirect('/parcours');
}

if ($post && $chemin === '/plan/annuler-changement') {
    q('DELETE FROM methodes_historique WHERE effet > ?', [today()]);
    flash('Changement annulé : demain, ton plan reste comme aujourd\'hui.');
    redirect('/parcours');
}

if ($post && $chemin === '/plan/pause') {
    $j = (string)($_POST['jours'] ?? '');
    start_pause($j === 'reprise' ? null : max(1, min(60, (int)$j)));
    flash('Pause prévue à partir de demain.');
    redirect('/parcours');
}

if ($post && $chemin === '/plan/reprendre') {
    resume();
    flash('Le plan reprend demain.');
    redirect('/');
}

if ($post && $chemin === '/plan/horaire') {
    $idx = (int)($_POST['idx'] ?? -1);
    $m = hm_to_minutes((string)($_POST['heure'] ?? ''));
    $l = plan_row(today());
    if ($l && $m !== null && $idx >= 0 && $idx < (int)$l['permises']) {
        q('INSERT INTO horaire_jour (jour, idx, minute) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE minute = VALUES(minute)', [today(), $idx, $m]);
        flash('Heure déplacée pour aujourd\'hui.');
    }
    redirect('/parcours');
}

/** R18: the 8 methods grouped in 4 families, with "this is for you if". */
const FAMILIES = [
    ['titre' => 'Je garde un maximum par jour', 'pour_toi' => 'Tu veux te stabiliser avant de baisser.', 'methodes' => ['0']],
    ['titre' => 'Je baisse par étapes', 'pour_toi' => 'Tu veux un calendrier qui avance sans y penser.', 'methodes' => ['G', 'A', 'B', 'C']],
    ['titre' => 'Je change mes habitudes', 'pour_toi' => 'Tes cigarettes sont liées à des moments précis.', 'methodes' => ['F', 'D']],
    ['titre' => 'Je fais durer ma cartouche', 'pour_toi' => 'Tu raisonnes en cartouches et en argent.', 'methodes' => ['H']],
];
const METHOD_DESCRIPTIONS = [
    '0' => 'Le même maximum chaque jour.',
    'A' => 'Une cigarette de moins à intervalle régulier.',
    'G' => 'Une de moins chaque semaine.',
    'B' => 'Une baisse en pourcentage, au moins une par semaine.',
    'C' => 'Tu choisis le palier et la date; la baisse se répartit.',
    'D' => 'Un délai minimum entre deux cigarettes, qui grandit chaque jour.',
    'F' => 'Tes moments de la journée, retirés du plus facile au plus dur.',
    'H' => 'Faire durer la cartouche jusqu\'au prochain achat.',
];

/**
 * R22: "What changes when you quit", collapsed. Milestones reached are only highlighted
 * if today's target is 0 (otherwise the time since the last cigarette means nothing here).
 */
function health_milestones_block(): string
{
    $et = q('SELECT delai_minutes, delai_texte, texte, source_url FROM etapes_sante ORDER BY delai_minutes, ordre')->fetchAll();
    $h = '<details class="element" id="etapes-sante"><summary>Ce qui change quand on arrête</summary>';
    if (!$et) return $h . '<p class="vide">Les étapes santé ne sont pas encore remplies. Elles s\'ajoutent dans l\'Administration, avec leur source.</p></details>';
    $zero = (int)(plan_row(today())['permises'] ?? -1) === 0;
    $der = $zero ? q('SELECT MAX(ts) FROM cigarettes WHERE supprimee = 0')->fetchColumn() : false;
    $depuisMin = $der ? intdiv(now() - ts_utc((string)$der), 60) : -1;
    $h .= '<p class="petit">Après la dernière cigarette, selon Santé Canada.</p><ul class="etapes">';
    foreach ($et as $x) {
        $h .= '<li class="' . ($der && $depuisMin >= (int)$x['delai_minutes'] ? 'atteinte' : '') . '"><strong>' . e($x['delai_texte']) . '</strong> ' . e($x['texte'])
            . ' <a class="source" href="' . e($x['source_url']) . '" rel="noopener noreferrer" target="_blank">Source</a></li>';
    }
    return $h . '</ul></details>';
}

/** R20: the most frequent triggers of the last $jours days, with their share and their plan. */
function frequent_triggers(int $n = 3, int $jours = 30): array
{
    $depuis = add_days(today(), -($jours - 1));
    $tot = (int)q('SELECT COUNT(*) FROM cigarettes WHERE supprimee = 0 AND jour >= ?', [$depuis])->fetchColumn();
    $r = q('SELECT d.id, d.nom, d.plan, COUNT(*) AS n FROM cigarettes c JOIN declencheurs d ON d.id = c.declencheur_id
            WHERE c.supprimee = 0 AND c.jour >= ? GROUP BY d.id, d.nom, d.plan ORDER BY n DESC, d.ordre, d.id LIMIT ' . max(1, min(10, $n)), [$depuis])->fetchAll();
    return array_map(fn($x) => $x + ['pct' => $tot > 0 ? round_div((int)$x['n'] * 100, $tot) : 0], $r);
}

if ($post && $chemin === '/parcours/plan-declencheur') {
    $id = (int)($_POST['id'] ?? 0);
    if ($id > 0 && q('SELECT 1 FROM declencheurs WHERE id = ?', [$id])->fetchColumn()) {
        q('UPDATE declencheurs SET plan = ? WHERE id = ?', [clip($_POST['plan'] ?? '', 200), $id]);
        flash('Plan enregistré.');
    }
    redirect('/parcours#declencheurs');
}

if ($post && $chemin === '/parcours/date-arret') {
    $d = (string)($_POST['date'] ?? '');
    if (($_POST['action'] ?? '') === 'effacer') { setting_set('date_arret', ''); flash('Date d\'arrêt effacée.'); }
    elseif (is_valid_date($d) && $d > today()) { setting_set('date_arret', $d); flash('Date d\'arrêt notée : ' . date_fr($d, true) . '.'); }
    else flash('Choisis une date après aujourd\'hui.');
    redirect('/parcours#arret');
}

if ($post && $chemin === '/parcours/preparation') {
    q('UPDATE preparation_arret SET fait = 1 - fait WHERE id = ?', [(int)($_POST['id'] ?? 0)]);
    redirect('/parcours#arret');
}

/** R21: "When I am ready to quit". Collapsed until a date is chosen; the date can be cleared in one action. */
function quit_block(): string
{
    $d = setting('date_arret');
    if (!is_valid_date($d)) {
        return '<details class="element"><summary>Choisir une date d\'arrêt</summary><p class="petit">Facultatif. Rien ne change dans l\'appli tant que tu ne choisis pas une méthode.</p>'
            . form('/parcours/date-arret', field('date', 'Ma date d\'arrêt', add_days(today(), 30), 'date', ['min' => add_days(today(), 1), 'required' => true]) . button('Noter cette date', 'btn secondaire'), 'form') . '</details>';
    }
    $n = days_between(today(), $d);
    $h = '<p class="gros">' . e(ucfirst(date_fr($d, true))) . ($n > 0 ? ', dans ' . e(plural($n, 'jour', 'jours')) : '') . '</p>'
        . form('/parcours/date-arret', '<input type="hidden" name="action" value="effacer">' . button('Effacer la date', 'lien'), 'form-ligne');
    $cases = q('SELECT id, texte, fait FROM preparation_arret ORDER BY ordre, id')->fetchAll();
    if ($cases) {
        $h .= '<ul class="preparation">';
        foreach ($cases as $c) {
            $h .= '<li>' . form('/parcours/preparation', '<input type="hidden" name="id" value="' . (int)$c['id'] . '"><button type="submit" class="case-bouton' . ((int)$c['fait'] ? ' fait' : '') . '" aria-pressed="' . ((int)$c['fait'] ? 'true' : 'false') . '">' . e($c['texte']) . '</button>', 'form-ligne') . '</li>';
        }
        $h .= '</ul>';
    }
    if ($n > 1) $h .= '<p><a href="/plan/methode?m=C&amp;cible=0&amp;date=' . e($d) . '">Voir l\'aperçu : baisser jusqu\'à 0 à cette date</a></p>';
    return $h;
}

if ($chemin === '/plan') redirect('/parcours');
if ($chemin === '/plus/aide') redirect('/parcours#aide');

if ($chemin === '/parcours') {
    $auj = today();
    $act = activation_for($auj);
    $prev = planned_activation();
    $l = plan_row($auj);
    $h = '<section class="bloc"><h1>Ton parcours</h1><h2 class="visuel-cache">Où j\'en suis</h2>';
    if ($act) {
        $nbC = setting_int('nb_cartouche');
        $permis = (int)($l['permises'] ?? 0);
        $h .= '<p class="gros">' . e(plural($permis, 'cigarette', 'cigarettes')) . ' par jour' . ($permis > 0 ? ', une cartouche aux ' . e(number_format((float)target_carton_duration($nbC, $permis), 0, ',', ' ')) . ' jours' : '') . '</p>'
            . '<p>' . e(METHOD_NAMES[$act['methode']] ?? '') . ', depuis le ' . e(date_fr(max((string)$act['effet'], start_date()), true)) . '. ' . e(method_summary((string)$act['methode'], $act['params'])) . '</p>';
        if ((int)$act['horaire']) $h .= '<p>Avec horaire planifié.</p>';
        if ($act['methode'] === 'C') {
            $inactifs = (int)q('SELECT COUNT(*) FROM plan_jours WHERE hist_id = ? AND (pause = 1 OR prolongation = 1)', [$act['id']])->fetchColumn();
            $h .= '<p>Date cible : ' . e(date_fr(target_date_c((string)$act['effet'], (int)$act['params']['t'], $inactifs), true)) . ($inactifs ? ' (repoussée de ' . plural($inactifs, 'jour', 'jours') . ')' : '') . '.</p>';
        }
        if ($act['methode'] === 'F') {
            $moments = active_moments();
            $dep = array_sum(array_map(fn($x) => (int)$x['quantite'], $moments));
            $rest = remaining_moments($moments, max(0, $dep - (int)($l['permises'] ?? $dep)));
            $h .= '<ul class="liste-simple">';
            foreach ($moments as $mo) {
                $r = $rest[(int)$mo['id']] ?? 0;
                $h .= '<li>' . e($mo['nom']) . ' : ' . $r . ' permise' . ($r > 1 ? 's' : '') . ((int)$mo['quantite'] > $r ? ', ' . ((int)$mo['quantite'] - $r) . ' éliminée' . ((int)$mo['quantite'] - $r > 1 ? 's' : '') : '') . '</li>';
            }
            $h .= '</ul>';
        }
    }
    if ($prev && $prev['methode'] !== '0') $h .= '<p class="carte">Prévu à partir du ' . e(date_fr((string)$prev['effet'])) . ' : ' . e(METHOD_NAMES[$prev['methode']] ?? '') . '. ' . e(method_summary((string)$prev['methode'], $prev['params'])) . '</p>';
    $h .= adjust_block() . '</section>';

    if ($l && (int)$l['horaire'] && !in_array($l['methode'], ['D', 'F'], true) && (int)$l['permises'] > 0) {
        $hs = schedule_of_day($auj, (int)$l['permises']);
        $f = smoked_on_day($auj);
        $h .= '<section class="bloc"><h2 class="t-ic">' . icon('horloge') . 'Ton horaire d\'aujourd\'hui</h2><p class="petit">Tu peux déplacer une heure pour aujourd\'hui seulement.</p><ul class="horaire">';
        foreach ($hs as $i => $m) {
            $h .= '<li class="' . ($i < $f ? 'pris' : '') . '">' . form('/plan/horaire', '<input type="hidden" name="idx" value="' . $i . '"><input type="time" name="heure" aria-label="Heure ' . ($i + 1) . '" value="' . sprintf('%02d:%02d', intdiv($m, 60), $m % 60) . '">' . button('Déplacer', 'lien'), 'form-ligne') . '</li>';
        }
        $h .= '</ul></section>';
    }


    // Choosing my approach: 4 collapsed families, each method two taps away
    $h .= '<section class="bloc" id="methodes"><h2 class="t-ic">' . icon('chemin') . 'Choisir ma façon de faire</h2>'
        . '<p class="petit">Une seule méthode à la fois. Les méthodes par étapes baissent toutes seules une fois choisies, selon le calendrier que tu vois dans l\'aperçu. Tu peux changer de méthode n\'importe quand : le changement commence le lendemain.</p>';
    foreach (FAMILIES as $fa) {
        $enCours = $act && in_array((string)$act['methode'], $fa['methodes'], true);
        $h .= '<details class="famille"' . ($enCours ? ' open' : '') . '><summary><strong>' . e($fa['titre']) . '</strong><small>C\'est pour toi si : ' . e(lcfirst($fa['pour_toi'])) . '</small></summary><ul class="methodes">';
        foreach ($fa['methodes'] as $k) {
            $cur = $act && (string)$act['methode'] === $k ? ' aria-current="true"' : '';
            $h .= '<li><a href="/plan/methode?m=' . e(rawurlencode($k)) . '"' . $cur . '>' . e(METHOD_NAMES[$k]) . '<small>' . e(METHOD_DESCRIPTIONS[$k]) . '</small></a></li>';
        }
        if ($fa['titre'] === 'Je change mes habitudes') $h .= '<li class="petit">Horaire planifié : une option à cocher dans les autres méthodes, qui répartit tes cigarettes dans la journée.</li>';
        $h .= '</ul></details>';
    }
    $h .= '</section>';

    // R20: my triggers, the 3 most frequent of the last 30 days, and a "when, then" plan for each
    $freq = frequent_triggers(3, 30);
    $h .= '<section class="bloc" id="declencheurs"><h2 class="t-ic">' . icon('eclair') . 'Mes déclencheurs</h2>';
    if (!$freq) $h .= '<p class="vide">Quand tu choisis ce qui a déclenché une cigarette, tes 3 déclencheurs les plus fréquents apparaissent ici.</p>';
    else {
        $h .= '<p class="petit">Les 30 derniers jours. Écris un plan d\'une ligne : il s\'affiche quand tu choisis ce déclencheur, et pendant le minuteur d\'envie.</p>';
        foreach ($freq as $d) {
            $h .= '<div class="declencheur"><p><strong>' . e($d['nom']) . '</strong> : ' . e(plural((int)$d['n'], 'cigarette', 'cigarettes')) . ' (' . (int)$d['pct'] . ' %)</p>'
                . form('/parcours/plan-declencheur', '<input type="hidden" name="id" value="' . (int)$d['id'] . '">'
                    . field('plan', 'Quand ' . mb_strtolower((string)$d['nom']) . ', alors...', (string)($d['plan'] ?? ''), 'text', ['maxlength' => '200', 'placeholder' => 'ex. je sors marcher 5 minutes d\'abord', 'id' => 'f-plan-' . (int)$d['id']])
                    . button('Enregistrer', 'btn secondaire'), 'form') . '</div>';
        }
    }
    $h .= '</section>';

    // R19: quit aids, active cards only (the user reviews and activates them in the admin)
    $fiches = q('SELECT titre, texte, source_nom, source_url FROM fiches_info WHERE actif = 1 ORDER BY ordre, id')->fetchAll();
    $h .= '<section class="bloc" id="aides"><h2 class="t-ic">' . icon('bouee') . 'Les aides pour arrêter</h2>';
    if (!$fiches) $h .= '<p class="vide">Les fiches sont en relecture. Elles s\'activent dans l\'Administration, Fiches « Les aides pour arrêter ».</p>';
    foreach ($fiches as $fi) {
        $h .= '<details class="element fiche"><summary>' . e($fi['titre']) . '</summary><p>' . e($fi['texte']) . '</p>'
            . '<p class="petit">Source : <a href="' . e($fi['source_url']) . '" rel="noopener noreferrer" target="_blank">' . e($fi['source_nom']) . '</a></p></details>';
    }
    $h .= '<p class="petit">Information seulement, sans conseil de traitement. Pour ce qui te convient : ton pharmacien, ton médecin ou la ligne J\'ARRÊTE.</p></section>';

    // People to help me (moved from Plus, Aide)
    $h .= '<section class="bloc" id="aide"><h2 class="t-ic">' . icon('personnes') . 'Du monde pour m\'aider</h2><p>Tu n\'es pas obligé de faire ça seul.</p><ul class="ressources">';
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
    $h .= '</ul></section>';

    // When I am ready to quit (R21 is added there). R22: health milestones always visible, collapsed.
    $h .= '<section class="bloc" id="arret"><h2 class="t-ic">' . icon('fusee') . 'Quand je serai prêt à arrêter</h2>' . quit_block() . health_milestones_block() . '</section>';

    $p = current_pause();
    $h .= '<section class="bloc"><h2 class="t-ic">' . icon('pause') . 'Pause</h2>';
    if ($p) {
        $h .= '<p>' . ((string)$p['debut'] > $auj ? 'Pause prévue à partir de demain' : 'Pause en cours') . ((string)($p['fin'] ?? '') !== '' ? ' jusqu\'au ' . e(date_fr((string)$p['fin'])) : ', jusqu\'à ce que tu reprennes') . '.</p>'
            . form('/plan/reprendre', button('Reprendre le plan', 'btn secondaire'));
    } else {
        $h .= '<p class="petit">Pendant une pause, ton objectif reste le même; l\'argent, les séries et les étapes continuent de compter.</p>'
            . form('/plan/pause', choice('jours', 'Durée', ['3' => '3 jours', '7' => '7 jours', '14' => '14 jours', 'reprise' => 'Jusqu\'à ce que je reprenne'], '7') . button('Prendre une pause à partir de demain', 'btn secondaire'));
    }
    $h .= '</section>';
    page('Parcours', $h, '/parcours');
}
