<?php
declare(strict_types=1);
// End-to-end scenarios, loaded by tests/e2e.php. Each section resets the database when needed.

/* ---------- Sign-in and day 1 ---------- */
section('connexion');
$heure = t('2026-12-01 09:00');
db_connection();
[$c] = get('/');
assert_equal('après connexion, / redirige vers le jour 1', 302, $c);
day1('2026-11-29');
[$c, , $h] = get('/');
assert_equal('accueil', 200, $c);
assert_equal('état du jour lisible', '2026-12-01', page_state($h)['jour'] ?? null);

/* ---------- R04: yesterday, nothing recorded ---------- */
section('R04');
contains('journée d\'hier vide : la carte apparaît', 'Hier, rien de noté. C\'est bien zéro?', $h);
$r = post('/bilan/zero', ['jour' => '2026-11-30']);
assert_equal('« Oui, zéro » : retour à l\'accueil', '/', place($r));
assert_equal('zero_confirme = 1', 1, (int)val("SELECT zero_confirme FROM plan_jours WHERE jour = '2026-11-30'"));
[, , $h] = get('/');
missing('après « Oui, zéro » : la carte disparaît', 'Hier, rien de noté', $h);
$heure = t('2026-12-02 09:00');
[, , $h] = get('/');
contains('le lendemain, hier (1er déc.) vide : la carte', 'Hier, rien de noté', $h);
smoke(t('2026-12-01 20:00'));
[, , $h] = get('/');
missing('une cigarette ajoutée à hier : la carte disparaît', 'Hier, rien de noté', $h);
[, , $h] = get('/?bilan=2026-12-01');
missing('?bilan= d\'un jour avec une cigarette : pas de carte', 'rien de noté', $h);
[, , $h] = get('/?bilan=2026-12-02');
assert_equal('?bilan= d\'aujourd\'hui vide : une seule carte', 1, substr_count($h, 'rien de noté'));

/* ---------- R03: cancel then restore through the queue ---------- */
section('R03');
$u = uuid();
smoke(t('2026-12-02 10:00'));
$cible = (string)val("SELECT uuid FROM cigarettes WHERE jour = '2026-12-02' ORDER BY id DESC LIMIT 1");
$r = api('/api/evenements', ['evenements' => [['type' => 'annuler', 'uuid' => uuid(), 'ts' => $heure * 1000, 'cible' => $cible]]]);
assert_equal('annuler : compteur à 0', 0, $r[3]['etat']['fumees'] ?? null);
$r = api('/api/evenements', ['evenements' => [['type' => 'retablir', 'uuid' => uuid(), 'ts' => $heure * 1000, 'cible' => $cible, 'cts' => t('2026-12-02 10:00') * 1000]]]);
assert_equal('rétablir : compteur à 1', 1, $r[3]['etat']['fumees'] ?? null);
assert_equal('rétablir : résultat ok', 'ok', $r[3]['resultats'][0]['resultat'] ?? null);
$r = api('/api/evenements', ['evenements' => [['type' => 'retablir', 'uuid' => uuid(), 'ts' => $heure * 1000, 'cible' => $cible]]]);
assert_equal('rétablir deux fois : toujours 1', 1, $r[3]['etat']['fumees'] ?? null);
$r = api('/api/evenements', ['evenements' => [['type' => 'inconnu', 'uuid' => uuid(), 'ts' => $heure * 1000]]]);
assert_equal('type inconnu : refusé proprement', 'type inconnu', $r[3]['resultats'][0]['resultat'] ?? null);
$r = api('/api/evenements', ['evenements' => [['type' => 'cigarette', 'uuid' => uuid(), 'ts' => t('2026-10-01 10:00') * 1000]]]);
assert_equal('événement trop vieux : message du serveur', 'Heure trop ancienne : pas enregistrée.', $r[3]['resultats'][0]['resultat'] ?? null);
[, , $h] = get('/');
contains('bandeau d\'état présent (role=status)', 'id="j-bandeau" role="status"', $h);

/* ---------- R14: wording ---------- */
section('R14');
$heure = t('2026-12-03 09:00');
foreach (['/suivi', '/argent'] as $pg) {
    [, , $h] = get($pg);
    check("$pg : le mot sauvé n'est plus là", !preg_match('~[Ss]auvé~u', $h));
}
contains('Argent : référence affichée', 'Économie par rapport à 20 cigarettes par jour', $h);
contains('Argent : colonne dépensé', '<th>Dépensé</th>', $h);

/* ---------- R31: trigger without a dialog ---------- */
section('R31');
[, , $h] = get('/');
missing('plus de fenêtre « C\'était quoi? »', 'id="d-declencheur"', $h);
contains('rangée de puces sous le message, cachée au départ', 'id="j-quoi" hidden', $h);
assert_equal('durée des puces dans l\'état (réglage question_secondes)', 10, page_state($h)['question_s'] ?? null);
$u = uuid();
api('/api/evenements', ['evenements' => [['type' => 'cigarette', 'uuid' => $u, 'ts' => $heure * 1000]]]);
assert_equal('sans toucher de puce : la cigarette reste « Pas précisé »', null, val('SELECT declencheur_id FROM cigarettes WHERE uuid = ?', [$u]));
$dec = (int)val("SELECT id FROM declencheurs WHERE nom = 'Café'");
$r = api('/api/evenements', ['evenements' => [['type' => 'preciser', 'uuid' => $u, 'ts' => $heure * 1000, 'declencheur_id' => $dec]]]);
assert_equal('puce touchée (événement preciser, même hors ligne au retour du réseau) : déclencheur enregistré', $dec, (int)val('SELECT declencheur_id FROM cigarettes WHERE uuid = ?', [$u]));

/* ---------- R01: week in the state and in Progress ---------- */
section('R01');
[, , $h] = get('/');
$e = page_state($h);
check('état du jour : semaine présente avec sa limite', isset($e['semaine']['limite']) && $e['semaine']['limite'] > 0, $e['semaine'] ?? null);
[$c, , $h] = get('/suivi');
assert_equal('Progrès répond', 200, $c);
contains('Progrès : bloc de la semaine', 'Cette semaine', $h);

/* ---------- R27: regularity, no "0 days" ---------- */
section('R27');
$bd = rebuild_database();
$heure = t('2026-12-08 09:00');
db_connection();
day1('2026-12-01');
for ($i = 0; $i < 6; $i++) smoke(t(sprintf('2026-12-%02d 10:00', 1 + $i)), 12);
smoke(t('2026-12-07 10:00'), 16);
[, , $h] = get('/suivi');
contains('« 6 sur 7 » dans l\'objectif', '6 sur 7', $h);
missing('pas de « 0 jour » à l\'écran', '0 jour<', $h);
missing('pas de série en cours affichée sous 2', 'Série en cours', $h);

/* ---------- R02: history of the day ---------- */
section('R02');
$dec = (int)val("SELECT id FROM declencheurs WHERE nom = 'Stress'");
api('/api/evenements', ['evenements' => [['type' => 'cigarette', 'uuid' => uuid(), 'ts' => $heure * 1000, 'declencheur_id' => $dec]]]);
sql("UPDATE declencheurs SET actif = 0 WHERE id = ?", [$dec]);
[, , $h] = get('/');
$e = page_state($h);
contains('historique dépliable sur l\'accueil', 'id="j-historique"', $h);
assert_equal('chaque cigarette du jour porte son déclencheur', $dec, end($e['cigs'])['declencheur_id'] ?? null);
assert_equal('un déclencheur désactivé depuis garde son nom', 'Stress', $e['noms_declencheurs'][$dec] ?? null);
sql("UPDATE declencheurs SET actif = 1 WHERE id = ?", [$dec]);

/* ---------- R05: go down by one, back up, cancel ---------- */
section('R05');
[, , $h] = get('/parcours');
contains('« Je suis prêt à baisser d\'une » offert', 'Je suis prêt à baisser d', $h);
contains('« Je remonte d\'une » offert', 'Je remonte d', $h);
$r = post('/plan/ajuster', ['delta' => '-1']);
assert_equal('baisser : retour au parcours', '/parcours', place($r));
[, , $h] = get('/parcours');
contains('message sans commentaire', 'À partir de demain : 13 par jour. Tu peux revenir à 14 quand tu veux.', $h);
missing('après « baisser » : plus de « baisser »', 'Je suis prêt à baisser', $h);
missing('après « baisser » : plus de « remonter »', 'Je remonte', $h);
contains('changement prévu affiché', 'Prévu à partir de demain : 13 par jour', $h);
assert_equal('la journée en cours garde 14', 14, (int)val("SELECT permises FROM plan_jours WHERE jour = '2026-12-08'"));
post('/plan/ajuster', ['delta' => '-1']);
post('/plan/ajuster', ['delta' => '1']);
assert_equal('aucune suite de touchers ne donne 12 ou 15 (une seule activation prévue, à 13)', ['{"max":13}'], array_column(sql("SELECT params FROM methodes_historique WHERE effet > '2026-12-08'"), 'params'));
post('/plan/annuler-changement');
assert_equal('« Annuler ce changement » : plus rien de prévu, demain reste à 14', 0, (int)val("SELECT COUNT(*) FROM methodes_historique WHERE effet > '2026-12-08'"));
post('/plan/ajuster', ['delta' => '1']);
$heure = t('2026-12-09 09:00');
[, , $h] = get('/');
assert_equal('remonter : demain à 15', 15, page_state($h)['permises'] ?? null);
contains('les boutons reviennent le lendemain', 'Je suis prêt à baisser', get('/parcours')[2]);
post('/plan/ajuster', ['delta' => '7']);
assert_equal('delta invalide refusé', 0, (int)val("SELECT COUNT(*) FROM methodes_historique WHERE effet > '2026-12-09'"));

/* ---------- R06: trends ---------- */
section('R06');
foreach ([30, 90, 365] as $f) { [$c, , $h] = get('/suivi?fenetre=' . $f); assert_equal("Progrès, fenêtre $f : 200", 200, $c); }
contains('fenêtre 365 : par semaine', 'Fumées et limite par semaine', $h);
[, , $h] = get('/suivi?fenetre=30');
contains('fenêtre 30 : courbe de la moyenne mobile', 'class="moy"', $h);
[, , $h] = get('/suivi?fenetre=12345');
contains('fenêtre invalide : 30 jours', 'Fumées et objectif par jour', $h);

/* ---------- R07: nothing before 14 finished days ---------- */
section('R07');
missing('moins de 14 jours terminés : pas de « bons coups »', 'Tes bons coups', get('/suivi')[2]);

/* ---------- R13: correct ---------- */
section('R13');
$cid = (int)val("SELECT id FROM cigarettes WHERE jour = '2026-12-09' AND supprimee = 0 ORDER BY id LIMIT 1");
if (!$cid) { smoke(t('2026-12-09 08:30')); $cid = (int)val("SELECT id FROM cigarettes WHERE jour = '2026-12-09' AND supprimee = 0 ORDER BY id LIMIT 1"); }
post('/plus/corriger', ['jour' => '2026-12-09', 'id' => $cid, 'action' => 'heure', 'heure' => '23:30']);
contains('heure future : message', 'Cette heure est dans le futur', get('/plus/corriger?jour=2026-12-09')[2]);
contains('liste de choix du déclencheur par cigarette', 'name="declencheur_id"', get('/plus/corriger?jour=2026-12-09')[2]);

/* ---------- R15: Money tab ---------- */
section('R15');
$r = get('/achats');
assert_equal('/achats redirige vers /argent', [302, '/argent'], [$r[0], place($r)]);
[$c, , $h] = get('/argent');
assert_equal('/argent répond', 200, $c);
foreach (['Aujourd\'hui', 'Cette semaine', '30 derniers jours', 'Depuis le jour 1', 'Payé en achats depuis le jour 1', 'Une cigarette te coûte', 'prix de cartouche de l\'Administration', 'Noter un achat', 'Ton stock estimé'] as $t) contains("Argent : « $t »", $t, $h);
contains('sur un an : après 14 jours', 'après 14 jours terminés', $h);
$r = post('/argent', ['format' => (int)val("SELECT id FROM formats_achat WHERE nom = 'Cartouche'"), 'quantite' => 1, 'prix' => '120,00', 'jour' => '2026-12-09']);
assert_equal('noter un achat : retour à /argent', '/argent', place($r));
contains('origine du coût : le dernier achat', 'selon ton dernier achat', get('/argent')[2]);
$r = post('/achats', ['format' => (int)val("SELECT id FROM formats_achat WHERE nom = 'Paquet simple'"), 'quantite' => 1, 'prix' => '16,25', 'jour' => '2026-12-09']);
assert_equal('ancien formulaire /achats en cache : achat noté quand même', 2, (int)val('SELECT COUNT(*) FROM achats'));

/* ---------- R17: backdated carton price ---------- */
section('R17');
$bd = rebuild_database();
$heure = t('2026-12-05 09:00');
db_connection();
day1('2026-12-01');
smoke(t('2026-12-01 10:00'), 10);
get('/');
$avant = sql('SELECT jour, prix_cents FROM plan_jours ORDER BY jour');
[$c, , $h] = post('/admin/prix', ['prix' => '130,00', 'effet' => '2026-12-02']);
assert_equal('prix antidaté : page de confirmation', 200, $c);
contains('liste les journées touchées', '2 déc.', $h);
missing('le 1er déc. (avant la date) n\'est pas touché', '>1er déc.<', $h);
assert_equal('prix antidaté : aucun changement avant la confirmation', [$avant, 1], [sql('SELECT jour, prix_cents FROM plan_jours ORDER BY jour'), (int)val('SELECT COUNT(*) FROM prix_cartouche')]);
post('/admin/prix', ['prix' => '130,00', 'effet' => '2026-12-02', 'confirmer' => '1']);
assert_equal('après confirmation : journées du 2 au 4 recalculées', [12000, 13000, 13000, 13000], array_map('intval', array_column(sql("SELECT prix_cents FROM plan_jours WHERE termine = 1 ORDER BY jour"), 'prix_cents')));
contains('explication dans l\'Administration', 'Sert tant qu\'aucun achat n\'est noté', get('/admin')[2]);

/* ---------- R16: money charts ---------- */
section('R16');
missing('moins de 7 jours terminés : pas de courbes', 'Argent cumulé depuis le jour 1', get('/argent')[2]);
$heure = t('2026-12-10 09:00');
smoke(t('2026-12-09 10:00'), 12);
get('/');
sql('UPDATE plan_jours SET zero_confirme = 1 WHERE termine = 1');
[, , $h] = get('/argent');
contains('après 7 jours terminés : courbes', 'Argent cumulé depuis le jour 1', $h);
preg_match('~Depuis le jour 1</th><td>([^<]+)</td><td>([^<]+)</td>~u', $h, $m);
preg_match_all('~<text class="t fin c-(dep|ref)"[^>]*>([^<]+)</text>~u', $h, $fins);
assert_equal('dernière valeur de la courbe du dépensé = total dépensé du tableau', $m[1] ?? 'absent', $fins[2][0] ?? 'absent');
$dec = fn(string $s) => (int)preg_replace('~\D~', '', $s);
assert_equal('écart entre les courbes = économie du tableau', $dec($m[2] ?? '0'), $dec($fins[2][1] ?? '0') - $dec($fins[2][0] ?? '0'));

/* ---------- R18: Quit path ---------- */
section('R18');
assert_equal('/plan redirige vers /parcours', '/parcours', place(get('/plan')));
assert_equal('/plus/aide redirige vers les ressources du parcours', '/parcours#aide', place(get('/plus/aide')));
[$c, , $h] = get('/parcours');
assert_equal('/parcours répond', 200, $c);
foreach (['Je garde un maximum par jour', 'Je baisse par étapes', 'Je change mes habitudes', 'Je fais durer ma cartouche', 'Du monde pour m', 'Ligne J&#039;ARRÊTE', '1 866 527-7383', 'C\'est pour toi si'] as $t) contains("Parcours : « $t »", $t, $h);
foreach (['0', 'A', 'G', 'B', 'C', 'D', 'F', 'H'] as $m) {
    contains("méthode $m atteignable depuis le parcours", 'href="/plan/methode?m=' . $m . '"', $h);
    assert_equal("page de la méthode $m", 200, get('/plan/methode?m=' . $m)[0]);
}
$r = post('/plan/apercu', ['m' => 'A', 'depart' => '14', 'n' => '3', 'palier' => '10']);
assert_equal('aperçu : toujours là', 200, $r[0]);
contains('aperçu : bouton d\'activation', 'Activer à partir de demain', $r[2]);
missing('Plus : l\'aide n\'y est plus', 'Aide et ressources', get('/plus')[2]);

/* ---------- R22: health milestones ---------- */
section('R22');
exec('mariadb pudpuff_test < ' . escapeshellarg($racine . '/db/migrations/001_etapes_sante.sql'));
[, , $h] = get('/parcours');
contains('méthode 0 à 14 : la section apparaît, repliée', '<details class="element" id="etapes-sante"><summary>Ce qui change quand on arrête</summary>', $h);
contains('avec la source', 'cesser-fumer.html', $h);
missing('pas d\'étape mise en évidence sous un objectif de 14', 'class="atteinte"', $h);
missing('Progrès : la section n\'y est plus', 'Le jour où tu arrêtes', get('/suivi')[2]);

/* ---------- R19: quit aid cards ---------- */
section('R19');
[, , $h] = get('/parcours');
contains('fiches inactives : en relecture', 'Les fiches sont en relecture', $h);
$f1 = (int)val("SELECT id FROM fiches_info ORDER BY ordre LIMIT 1");
$r1 = sql('SELECT titre, texte, source_nom, source_url, ordre FROM fiches_info WHERE id = ?', [$f1])[0];
post('/admin/liste/fiches_info', ['id' => $f1, 'titre' => $r1['titre'], 'texte' => $r1['texte'], 'source_nom' => $r1['source_nom'], 'source_url' => '', 'ordre' => $r1['ordre'], 'actif' => '1']);
assert_equal('fiche sans source refusée', 0, (int)val('SELECT actif FROM fiches_info WHERE id = ?', [$f1]));
post('/admin/liste/fiches_info', ['id' => $f1, 'titre' => $r1['titre'], 'texte' => $r1['texte'], 'source_nom' => $r1['source_nom'], 'source_url' => $r1['source_url'], 'ordre' => $r1['ordre'], 'actif' => '1']);
assert_equal('activée dans l\'Administration, texte complet gardé (plus de 400 caractères)', [1, $r1['texte']], [(int)val('SELECT actif FROM fiches_info WHERE id = ?', [$f1]), val('SELECT texte FROM fiches_info WHERE id = ?', [$f1])]);
[, , $h] = get('/parcours');
contains('fiche active : affichée dans Parcours', e_html($r1['titre']), $h);
contains('avec son lien « Source »', 'Source : <a href="' . $r1['source_url'], $h);

/* ---------- R20: "when, then" plans ---------- */
section('R20');
exec('mariadb pudpuff_test < ' . escapeshellarg($racine . '/db/migrations/008_plan_declencheur.sql') . ' 2>&1', $o20, $rc20);
assert_equal('migration 008 rejouable sur une base déjà à jour', 0, $rc20);
$cafe = (int)val("SELECT id FROM declencheurs WHERE nom = 'Café'");
api('/api/evenements', ['evenements' => [['type' => 'cigarette', 'uuid' => uuid(), 'ts' => $heure * 1000, 'declencheur_id' => $cafe]]]);
[, , $h] = get('/parcours');
contains('Parcours : le déclencheur fréquent et sa part', '<strong>Café</strong>', $h);
post('/parcours/plan-declencheur', ['id' => $cafe, 'plan' => 'je sors marcher 5 minutes d\'abord']);
$e = page_state(get('/')[2]);
$pc = array_values(array_filter($e['declencheurs'], fn($d) => (int)$d['id'] === $cafe))[0] ?? [];
assert_equal('le plan est dans l\'état du jour (donc hors ligne aussi)', 'je sors marcher 5 minutes d\'abord', $pc['plan'] ?? null);
$pv = array_values(array_filter($e['declencheurs'], fn($d) => $d['nom'] === 'Stress'))[0] ?? [];
assert_equal('un plan vide reste vide', '', $pv['plan'] ?? null);

/* ---------- R21: quit date ---------- */
section('R21');
exec('mariadb pudpuff_test < ' . escapeshellarg($racine . '/db/migrations/009_preparation_arret.sql') . ' 2>&1', $o21, $rc21);
assert_equal('migration 009 rejouable', 0, $rc21);
[, , $h] = get('/parcours');
contains('sans date : section repliée', '<summary>Choisir une date d\'arrêt</summary>', $h);
missing('sans date : rien d\'autre', 'Voir l&#039;aperçu', $h);
post('/parcours/date-arret', ['date' => '2027-01-15']);
[, , $h] = get('/parcours');
contains('avec une date : le décompte', 'dans 36 jours', $h);
contains('les 4 cases de préparation', 'Passer voir le pharmacien', $h);
contains('lien vers la méthode C, cible 0 et date', '/plan/methode?m=C&amp;cible=0&amp;date=2027-01-15', $h);
[, , $hc] = get('/plan/methode?m=C&cible=0&date=2027-01-15');
contains('méthode C préremplie : la date', 'value="2027-01-15"', $hc);
contains('méthode C préremplie : la cible 0', 'name="cible" type="number" value="0"', $hc);
$p1 = (int)val('SELECT id FROM preparation_arret ORDER BY ordre LIMIT 1');
post('/parcours/preparation', ['id' => $p1]);
assert_equal('case cochée', 1, (int)val('SELECT fait FROM preparation_arret WHERE id = ?', [$p1]));
missing('la date n\'apparaît nulle part ailleurs (accueil)', '2027', preg_replace('~data-etat="[^"]*"~', '', get('/')[2]));
post('/parcours/date-arret', ['action' => 'effacer']);
assert_equal('effacée en un geste', '', (string)val("SELECT valeur FROM reglages WHERE cle = 'date_arret'"));
post('/parcours/date-arret', ['date' => '2020-01-01']);
assert_equal('date passée refusée', '', (string)val("SELECT valeur FROM reglages WHERE cle = 'date_arret'"));

/* ---------- R32, R60: 4 section navigation and account menu ---------- */
section('R32');
foreach (['/progres' => '/suivi', '/progres?fenetre=90' => '/suivi?fenetre=90', '/achats' => '/argent', '/plan' => '/parcours'] as $vieux => $neuf) assert_equal("$vieux redirige (302) vers $neuf", [302, $neuf], [get($vieux)[0], place(get($vieux))]);
assert_equal('/plus redirige (302) vers l\'accueil', [302, '/'], [get('/plus')[0], place(get('/plus'))]);
foreach (['/' => '/', '/suivi' => '/suivi', '/argent' => '/argent', '/parcours' => '/parcours', '/admin' => '/admin', '/plus/securite' => '/plus/securite'] as $pg => $actif) {
    [, , $h] = get($pg);
    preg_match_all('~<a href="([^"]+)" aria-current="page"~', $h, $m);
    assert_equal("onglet actif sur $pg", [$actif], $m[1]);
}
[, , $h] = get('/');
check('[R61] onglets en haut : la barre vient juste après l\'en-tête, avant le contenu', (bool)preg_match('~</header><nav class="nav"[^>]*>.*?</nav><main~s', $h));
preg_match('~<nav class="nav"[^>]*>(.*?)</nav>~s', $h, $m);
assert_equal('4 onglets dans l\'ordre', ['Aujourd\'hui', 'Suivi', 'Argent', 'Parcours'], array_map(fn($x) => html_entity_decode($x, ENT_QUOTES), (preg_match_all('~<span>([^<]+)</span>~', $m[1] ?? '', $mm) ? $mm[1] : [])));
preg_match('~<details class="menu-compte".*?</details>~s', $h, $m);
$menu = $m[0] ?? '';
assert_equal('menu du compte : 5 liens dans l\'ordre', ['/plus/notifications', '/plus/corriger', '/plus/securite', '/admin', '/plus/changements'], preg_match_all('~<a href="([^"]+)"~', $menu, $mm) ? $mm[1] : []);
assert_equal('menu du compte : une icône par lien et pour la déconnexion', 6, substr_count($menu, '<svg class="ic"'));
contains('menu du compte : initiale dans le rond', '<span class="avatar" aria-hidden="true">', $menu);
contains('menu du compte : déconnexion dans le menu', 'action="/deconnexion"', $menu);
contains('titres avec icône sur Suivi', 'class="t-ic"', get('/suivi')[2]);

/* ---------- R33: reorganized home screen ---------- */
section('R33');
[, , $h] = get('/');
$e = page_state($h);
foreach (['id="j-semaine"', 'id="j-cartouche"', 'id="j-argent"', 'id="j-historique"', 'id="j-derniere"', 'class="actions-rangee"'] as $t) contains("accueil : $t", $t, $h);
missing('plus de « Annuler la dernière »', 'b-annuler', $h);
missing('plus de dessin caché dans le bouton principal', 'ic-fume', $h);
preg_match('~<div class="actions">(.*?)</div></div></div>~s', $h, $m);
contains('en fixe : « J\'en ai fumé une »', 'id="b-fume"', $m[1] ?? '');
contains('en fixe : « J\'ai une envie »', 'id="b-envie"', $m[1] ?? '');
missing('« J\'ai résisté » et « plus tôt » sont dans la page, pas en fixe', 'b-resiste', $m[1] ?? '');
check('argent de la semaine dans l\'état (jours terminés)', isset($e['argent']['semaine_cents']) && is_int($e['argent']['semaine_cents']), $e['argent'] ?? null);

/* ---------- R25: celebrate a milestone ---------- */
section('R25');
$b1 = (int)val("SELECT id FROM badges WHERE type = 'zero' LIMIT 1");
sql('DELETE FROM badges_obtenus WHERE badge_id = ?', [$b1]);
sql('UPDATE badges_obtenus SET vu = 1');
sql("INSERT INTO badges_obtenus (badge_id, jour) VALUES (?, '2026-12-09')", [$b1]);
[, , $h] = get('/');
contains('étape forcée dans la base d\'essai : la carte s\'affiche', 'Nouvelle étape : Premier jour sans cigarette', $h);
missing('une seule fois', 'Nouvelle étape : Premier jour sans cigarette', get('/')[2]);
assert_equal('marquée vue', 1, (int)val('SELECT vu FROM badges_obtenus WHERE badge_id = ?', [$b1]));

/* ---------- R28: reflection after going over ---------- */
section('R28');
$bd = rebuild_database();
$heure = t('2026-12-03 09:00');
db_connection();
day1('2026-12-01');
smoke(t('2026-12-02 10:00'), 16);
[, , $h] = get('/');
contains('carte du lendemain : la question facultative', 'Qu&#039;est-ce qui a pesé hier?', str_replace("Qu'est-ce", 'Qu&#039;est-ce', $h));
contains('et les boutons de décision (méthode 0)', 'On continue le plan normal', $h);
post('/ecart', ['jour' => '2026-12-02', 'decision' => 'continuer']);
[, , $h] = get('/');
missing('après la décision : plus de boutons', 'value="continuer"', $h);
contains('la question reste tant qu\'il n\'y a pas de réponse', 'pesé hier', $h);
$stress = (int)val("SELECT id FROM declencheurs WHERE nom = 'Stress'");
post('/ecart/note', ['jour' => '2026-12-02', 'declencheur_id' => $stress, 'note' => '']);
assert_equal('réponse notée', [$stress, null], [(int)val("SELECT declencheur_id FROM ecarts WHERE jour = '2026-12-02'"), val("SELECT note FROM ecarts WHERE jour = '2026-12-02'")]);
missing('après une réponse : la carte disparaît', 'pesé hier', get('/')[2]);
contains('les réflexions se relisent dans Suivi', 'Tes réflexions', get('/suivi')[2]);
// No answer: nothing is saved and nothing is asked again the next day
smoke(t('2026-12-03 10:00'), 16);
$heure = t('2026-12-05 09:00');
assert_equal('sans réponse : rien d\'enregistré', [null, null], [val("SELECT declencheur_id FROM ecarts WHERE jour = '2026-12-03'"), val("SELECT note FROM ecarts WHERE jour = '2026-12-03'")]);
missing('le surlendemain : rien de redemandé', 'pesé hier', get('/')[2]);
// Under H: the reflection card without a decision
sql("INSERT INTO methodes_historique (effet, methode, params, horaire) VALUES ('2026-12-05', 'H', '{}', 0)");
sql("UPDATE plan_jours SET methode = 'H' WHERE jour >= '2026-12-05'");
post('/argent', ['format' => (int)val("SELECT id FROM formats_achat WHERE nom = 'Cartouche'"), 'quantite' => 1, 'prix' => '120,00', 'jour' => '2026-12-05']);
smoke(t('2026-12-05 10:00'), 30);
$heure = t('2026-12-06 09:00');
[, , $h] = get('/');
contains('sous H : la question', 'pesé hier', $h);
missing('sous H : aucune décision proposée', 'On continue le plan normal', $h);
assert_equal('sous H : aucune prolongation possible', 'continuer', val("SELECT decision FROM ecarts WHERE jour = '2026-12-05'"));

/* ---------- R24: message in the day state ---------- */
section('R24');
$e = page_state(get('/')[2]);
check('l\'état du jour porte un message calculé, avec le compteur au moment du calcul', isset($e['message']['texte'], $e['message']['fumees']) && $e['message']['fumees'] === $e['fumees'], $e['message'] ?? null);

/* ---------- R35: finger friendly charts ---------- */
section('R35');
[, , $h] = get('/suivi?fenetre=30');
contains('valeur maximale écrite sur l\'axe', '<text class="t" x="0" y="-2">', $h);
contains('chaque barre porte sa valeur pour le toucher', 'data-v="', $h);
contains('zone qui affiche la valeur touchée', 'class="graph-valeur petit" aria-live="polite"', $h);
contains('repères 6 h, 12 h, 18 h sur le graphique des heures', 'text-anchor="middle">12 h</text>', $h);

/* ---------- R37: theme choice ---------- */
section('R37');
[, , $h] = get('/');
missing('automatique : aucun attribut de thème', 'data-theme=', $h);
contains('automatique : couleur de barre selon le téléphone', 'media="(prefers-color-scheme: light)"', $h);
post('/admin/reglages', ['groupe' => 'Affichage', 'theme' => 'clair']);
assert_equal('le choix « clair » est enregistré', 'clair', val("SELECT valeur FROM reglages WHERE cle = 'theme'"));
[, , $h] = get('/');
contains('clair : attribut sur la page', '<html lang="fr-CA" data-theme="clair">', $h);
contains('clair : couleur de barre claire', '<meta name="theme-color" content="#f4f0e2">', $h);
post('/admin/reglages', ['groupe' => 'Affichage', 'theme' => 'sombre']);
[, , $h] = get('/admin');
contains('sombre : attribut sur la page', 'data-theme="sombre"', $h);
contains('le choix du thème est dans l\'Administration', '<option value="sombre" selected>Sombre</option>', $h);
post('/admin/reglages', ['groupe' => 'Affichage', 'theme' => 'rose']);
assert_equal('une valeur inconnue est refusée', 'sombre', val("SELECT valeur FROM reglages WHERE cle = 'theme'"));
post('/admin/reglages', ['groupe' => 'Affichage', 'theme' => 'auto']);

/* ---------- R38: shortcut and offline fallback ---------- */
section('R38');
[, , $m] = get('/manifest.webmanifest');
$man = json_decode($m, true);
assert_equal('raccourci « J\'en ai fumé une » vers /?noter=1', '/?noter=1', $man['shortcuts'][0]['url'] ?? null);
$avant = (int)val('SELECT COUNT(*) FROM cigarettes');
[$code] = get('/?noter=1');
assert_equal('le raccourci ouvre l\'accueil', 200, $code);
assert_equal('ouvrir le raccourci ne note rien', $avant, (int)val('SELECT COUNT(*) FROM cigarettes'));
$sw = (string)file_get_contents(__DIR__ . '/../../public/sw.js');
contains('le service worker retombe sur la coquille pour toute navigation', "if (r.mode === 'navigate') {", $sw);

/* ---------- R36: lighter font ---------- */
section('R36');
[, , $h] = get('/');
contains('la page précharge la police WOFF2', 'href="/bricolage.woff2" as="font" type="font/woff2"', $h);
$taille = filesize(__DIR__ . '/../../public/bricolage.woff2');
check('police de moins de 150 Ko', $taille !== false && $taille < 150 * 1024, $taille);

/* ---------- R50: advanced settings collapsed ---------- */
section('R50');
[, , $h] = get('/admin');
contains('bloc « Réglages avancés » replié', '<details class="avances"><summary>Réglages avancés', $h);
$pos = strpos($h, '<details class="avances"');
check('Sécurité est dans le bloc avancé', $pos !== false && strpos($h, 'id="g-securite"') > $pos);
check('Notifications reste visible', strpos($h, 'id="g-notifications"') < $pos);
contains('les fiches restent accessibles dans le groupe Plan', 'href="/admin/liste/fiches_info"', substr($h, 0, $pos));
$r = post('/admin/reglages', ['groupe' => 'Sécurité', 'max_tentatives' => '6']);
assert_equal('retour sur le groupe Sécurité', '/admin#g-securite', place($r));
[, , $h] = get('/admin');
contains('le bloc avancé est ouvert au retour', '<details class="avances" open>', $h);
[, , $h] = get('/admin');
contains('puis refermé à la visite suivante', '<details class="avances"><summary>', $h);

/* ---------- R40: bounds and units in the admin ---------- */
section('R40');
$n = (int)val('SELECT COUNT(*) FROM formats_achat');
[$code] = post('/admin/liste/formats_achat', ['nom' => 'Caisse géante', 'nb_cigs' => '70000', 'prix_cents' => '10,00', 'ordre' => '1', 'actif' => '1']);
assert_equal('70 000 cigarettes : pas d\'erreur 500 (redirection)', 302, $code);
assert_equal('rien d\'enregistré', $n, (int)val('SELECT COUNT(*) FROM formats_achat'));
[, , $h] = get('/admin/liste/formats_achat');
contains('message clair', '« Cigarettes » : de 0 à 65 535 au plus.', $h);
post('/admin/liste/badges', ['type' => 'sauve', 'nom' => 'Cent piasses', 'description' => 'Essai', 'seuil' => '100,00', 'ordre' => '99', 'actif' => '1']);
assert_equal('un badge d\'économie à « 100,00 » s\'enregistre à 10 000 cents', 10000, (int)val("SELECT seuil FROM badges WHERE nom = 'Cent piasses'"));
[, , $h] = get('/admin/liste/badges');
contains('et s\'affiche en dollars', 'value="100,00"', $h);
$idb = (int)val("SELECT id FROM badges WHERE nom = 'Cent piasses'");
post('/admin/liste/badges', ['id' => (string)$idb, 'type' => 'serie', 'nom' => 'Cent piasses', 'description' => 'Essai', 'seuil' => '7', 'ordre' => '99', 'actif' => '1']);
assert_equal('un badge de série garde son seuil en jours', 7, (int)val('SELECT seuil FROM badges WHERE id = ?', [$idb]));

sql('DELETE FROM badges WHERE id = ?', [$idb]);

/* ---------- R39: do not delete an item already in use ---------- */
section('R39');
sql("INSERT INTO declencheurs (nom, ordre, actif) VALUES ('Essai R39 utilisé', 90, 1), ('Essai R39 libre', 91, 1)");
$du = (int)val("SELECT id FROM declencheurs WHERE nom = 'Essai R39 utilisé'");
$dl = (int)val("SELECT id FROM declencheurs WHERE nom = 'Essai R39 libre'");
$cig = (int)val('SELECT id FROM cigarettes ORDER BY id DESC LIMIT 1');
$ancien = val('SELECT declencheur_id FROM cigarettes WHERE id = ?', [$cig]);
sql('UPDATE cigarettes SET declencheur_id = ? WHERE id = ?', [$du, $cig]);
post('/admin/liste/declencheurs', ['id' => (string)$du, 'action' => 'supprimer']);
assert_equal('un déclencheur utilisé n\'est pas supprimé', 1, (int)val('SELECT COUNT(*) FROM declencheurs WHERE id = ?', [$du]));
[, , $h] = get('/admin/liste/declencheurs');
contains('message : désactive-le plutôt', 'Déjà utilisé : désactive-le plutôt.', $h);
contains('supprimer demande un deuxième geste', '<details class="supprimer"><summary>Supprimer…</summary>', $h);
post('/admin/liste/declencheurs', ['id' => (string)$dl, 'action' => 'supprimer']);
assert_equal('un déclencheur jamais utilisé est supprimé', 0, (int)val('SELECT COUNT(*) FROM declencheurs WHERE id = ?', [$dl]));
post('/admin/liste/declencheurs', ['id' => (string)$du, 'nom' => 'Essai R39 utilisé', 'ordre' => '90', 'plan' => '']);
assert_equal('désactivé (case décochée), il reste en base', '0', (string)val('SELECT actif FROM declencheurs WHERE id = ?', [$du]));
[, , $j] = get('/api/etat');
$noms = array_column(json_decode($j, true)['declencheurs'] ?? [], 'nom');
check('désactivé, il sort des puces', !in_array('Essai R39 utilisé', $noms, true) && count($noms) > 0, $noms);
sql('UPDATE cigarettes SET declencheur_id = ? WHERE id = ?', [$ancien, $cig]);
sql('DELETE FROM declencheurs WHERE id = ?', [$du]);

/* ---------- R42: foreign keys ---------- */
section('R42');
assert_equal('7 clés étrangères dans la base d\'essai', 7, (int)val("SELECT COUNT(*) FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE()"));
sql("INSERT INTO declencheurs (nom, ordre, actif) VALUES ('Essai R42', 92, 1)");
$d42 = (int)val("SELECT id FROM declencheurs WHERE nom = 'Essai R42'");
$c42 = (int)val('SELECT id FROM cigarettes ORDER BY id DESC LIMIT 1');
$anc42 = val('SELECT declencheur_id FROM cigarettes WHERE id = ?', [$c42]);
sql('UPDATE cigarettes SET declencheur_id = ? WHERE id = ?', [$d42, $c42]);
$refus = false;
try { sql('DELETE FROM declencheurs WHERE id = ?', [$d42]); } catch (PDOException $ex) { $refus = str_contains($ex->getMessage(), 'fk_cigarettes_declencheur'); }
check('une suppression interdite est refusée par la base', $refus);
sql('UPDATE cigarettes SET declencheur_id = ? WHERE id = ?', [$anc42, $c42]);
sql('DELETE FROM declencheurs WHERE id = ?', [$d42]);

/* ---------- R44: sign out clears the phone ---------- */
section('R44');
[, , $h] = get('/');
contains('formulaire de déconnexion avec l\'avertissement de file', 'id="deco-reste" role="alert" hidden', $h);
contains('le menu dit que le téléphone est effacé', 'Efface les données de ce téléphone', $h);
$r = post('/deconnexion');
assert_equal('l\'en-tête efface le cache et le stockage du téléphone', '"cache", "storage"', $r[1]['clear-site-data'][0] ?? null);
assert_equal('retour à la connexion', '/connexion?sortie=1', place($r));
[, , $h] = get('/connexion?sortie=1');
contains('message de confirmation avec les notifications', 'Les notifications de cet appareil sont arrêtées', $h);
[$code] = get('/');
assert_equal('déconnecté : l\'accueil redirige', 302, $code);
db_connection();

/* ---------- R45: global brake on password sign-in ---------- */
section('R45');
post('/deconnexion');
for ($i = 1; $i <= 21; $i++) sql('INSERT INTO tentatives (ip, ok, ts) VALUES (?, 0, UTC_TIMESTAMP())', ['203.0.113.' . $i]);
$r = post('/connexion', ['nom' => 'essai', 'mdp' => 'mot-de-passe-essai']);
contains('21 échecs d\'adresses différentes : « Trop d\'essais » même avec le bon mot de passe', e_html('Trop d\'essais.'), $r[2]);
assert_equal('aucune connexion ouverte', 200, $r[0]);
$r = req('POST', '/cle/connexion/options', '{}', ['Content-Type: application/json', 'Accept: application/json']);
assert_equal('la connexion par clé d\'accès n\'est pas freinée', 200, $r[0]);
sql('DELETE FROM tentatives');
for ($i = 1; $i <= 4; $i++) sql('INSERT INTO tentatives (ip, ok, ts) VALUES (?, 0, UTC_TIMESTAMP())', ['127.0.0.1']);
contains('4 échecs de la même adresse : le mot de passe attend', 'Ta clé d&#039;accès marche encore.', post('/connexion', ['nom' => 'essai', 'mdp' => 'x'])[2]);
$r = req('POST', '/cle/connexion/options', '{}', ['Content-Type: application/json', 'Accept: application/json']);
assert_equal('et la clé d\'accès marche vraiment', 200, $r[0]);
$r = api('/cle/connexion/verifier', ['id' => 'inconnue']);
assert_equal('clé inconnue : refusée, sans compter comme un essai de mot de passe', [400, 4], [$r[0], (int)val('SELECT COUNT(*) FROM tentatives WHERE ok = 0')]);
sql('DELETE FROM tentatives');
db_connection();

/* ---------- Confirm before adding a passkey ---------- */
section('confirmer');
assert_equal('connexion récente : pas de confirmation demandée', 200, api('/cle/ajout/options', [])[0]);
$fs = (session_save_path() ?: sys_get_temp_dir()) . '/sess_' . $cookie;
$vieillir = function () use ($fs): void { file_put_contents($fs, preg_replace_callback('~auth_at\|i:(\d+)~', fn($m) => 'auth_at|i:' . ((int)$m[1] - 3600), (string)file_get_contents($fs))); };
$vieillir();
$r = api('/cle/ajout/options', []);
assert_equal('session ouverte depuis une heure : confirmation demandée', [403, true], [$r[0], $r[3]['confirmer'] ?? null]);
assert_equal('verifier est protégé aussi', 403, api('/cle/ajout/verifier', [])[0]);
$r = api('/confirmer/options', []);
check('défi pour confirmer avec une clé', $r[0] === 200 && strlen((string)($r[3]['challenge'] ?? '')) > 20);
assert_equal('clé inventée refusée', 400, api('/confirmer/cle', ['id' => 'x'])[0]);
assert_equal('mauvais mot de passe', 400, api('/confirmer/mdp', ['mdp' => 'non'])[0]);
assert_equal('mot de passe d\'un autre type', 400, api('/confirmer/mdp', ['mdp' => ['a']])[0]);
assert_equal('toujours pas confirmé', 403, api('/cle/ajout/options', [])[0]);
assert_equal('bon mot de passe', 200, api('/confirmer/mdp', ['mdp' => 'mot-de-passe-essai'])[0]);
assert_equal('ajout permis ensuite', 200, api('/cle/ajout/options', [])[0]);
for ($i = 1; $i <= 4; $i++) sql('INSERT INTO tentatives (ip, ok, ts) VALUES (?, 0, UTC_TIMESTAMP())', ['127.0.0.1']);
assert_equal('trop d\'essais : confirmation par mot de passe freinée', 429, api('/confirmer/mdp', ['mdp' => 'mot-de-passe-essai'])[0]);
$hash = val('SELECT mdp_hash FROM comptes LIMIT 1');
post('/plus/securite/mdp', ['ancien' => 'mot-de-passe-essai', 'mdp' => 'un-autre-mot-de-passe', 'mdp2' => 'un-autre-mot-de-passe']);
assert_equal('trop d\'essais : le mot de passe ne change pas', $hash, val('SELECT mdp_hash FROM comptes LIMIT 1'));
contains('et le message le dit', 'Trop d&#039;essais.', get('/plus/securite')[2]);
sql('DELETE FROM tentatives');

/* ---------- Unknown days ---------- */
section('jours inconnus');
$bd = rebuild_database();
$heure = t('2026-12-05 09:00');
db_connection();
day1('2026-12-01');
[, , $h] = get('/suivi');
contains('Suivi : 4 journées sans saisie', '4 journées sans saisie ne comptent nulle part', $h);
contains('une case par journée', 'name="n[2026-12-02]"', $h);
contains('accueil : hier, et les autres', '3 autres journées sont sans saisie', get('/')[2]);
contains('Argent : la note', '4 journées sans saisie ne comptent pas encore', get('/argent')[2]);
$r = post('/suivi/journees', ['n[2026-12-01]' => '12', 'n[2026-12-02]' => '0', 'n[2026-12-03]' => '', 'n[2026-12-04]' => '-3']);
assert_equal('il en reste : retour à la liste', '/suivi#journees', place($r));
[, , $h] = get('/suivi');
contains('deux complétées', '2 journées complétées.', $h);
contains('deux restent', '2 journées sans saisie ne comptent nulle part', $h);
contains('une confirmée à zéro', '1 journée confirmée.', $h);
contains('le graphique a son tableau', 'Voir les valeurs en tableau', $h);
$r = post('/suivi/journees', ['n' => 'x']);
assert_equal('formulaire mal formé : rien ne casse', 302, $r[0]);
post('/suivi/journees', ['n[2026-12-03]' => '0', 'n[2026-12-04]' => '9']);
missing('tout complété : la section disparaît', 'id="journees"', get('/suivi')[2]);

/* ---------- R47: COOP and CORP headers ---------- */
section('R47');
$r = get('/');
assert_equal('Cross-Origin-Opener-Policy', 'same-origin', $r[1]['cross-origin-opener-policy'][0] ?? null);
assert_equal('Cross-Origin-Resource-Policy', 'same-origin', $r[1]['cross-origin-resource-policy'][0] ?? null);

/* ---------- R41: factored export, same files as before ---------- */
section('R41');
[$code, $ent, $zipbin] = get('/admin/export');
assert_equal('export : 200', 200, $code);
$fz = tempnam(sys_get_temp_dir(), 'pp41');
file_put_contents($fz, $zipbin);
$z = new ZipArchive();
$z->open($fz);
// Old way of writing the export (copy of the version 1.0.1 code), on the same test database
preg_match("~const EXPORT_TABLES = \\[([^\\]]+)\\]~", (string)file_get_contents(__DIR__ . '/../../src/donnees.php'), $mt);
$tables41 = array_map(fn($x) => trim($x, " '"), explode(',', $mt[1]));
$pareil = true; $vus = 0;
foreach ($tables41 as $t) {
    $rows = sql('SELECT * FROM ' . $t);
    $fh = fopen('php://temp', 'w+');
    fwrite($fh, "\xEF\xBB\xBF");
    if ($rows) fputcsv($fh, array_keys($rows[0]), ',', '"', '');
    foreach ($rows as $r) fputcsv($fh, array_values($r), ',', '"', '');
    rewind($fh);
    $attendu = (string)stream_get_contents($fh);
    fclose($fh);
    $vus++;
    if ($z->getFromName($t . '.csv') !== $attendu) { $pareil = false; check('export identique : ' . $t, false); }
}
check('chaque CSV est identique à l\'ancienne façon (' . $vus . ' tables)', $pareil && $vus === $z->numFiles, $z->numFiles);
$z->close();
unlink($fz);

/* ---------- R25 (fix after testing in Chrome): several milestones at once, a single card ---------- */
section('R25 bis');
$deux = array_map('intval', array_column(sql("SELECT id FROM badges WHERE type IN ('zero', 'serie') ORDER BY id LIMIT 2"), 'id'));
sql('DELETE FROM badges_obtenus WHERE badge_id IN (' . implode(',', $deux) . ')');
foreach ($deux as $bx) sql("INSERT INTO badges_obtenus (badge_id, jour) VALUES (?, '2026-12-09')", [$bx]);
[, , $h] = get('/');
contains('deux étapes : une seule carte qui les nomme', '2 nouvelles étapes</h2>', $h);
missing('pas de carte par étape', 'Nouvelle étape :', $h);
contains('lien vers les étapes dans Suivi', 'href="/suivi#etapes"', $h);
assert_equal('toutes marquées vues', 0, (int)val('SELECT COUNT(*) FROM badges_obtenus WHERE vu = 0'));

/* ---------- Android widget ---------- */
section('widget');
$bd = rebuild_database();
$heure = t('2026-12-08 09:00');
db_connection();
day1('2026-12-07');
$widget = function (?string $cle, ?array $d = null): array {
    global $cookie;
    $garde = $cookie;
    $cookie = '';
    $h = ['Accept: application/json', 'Content-Type: application/json'];
    if ($cle !== null) $h[] = 'X-Widget-Cle: ' . $cle;
    $r = req($d === null ? 'GET' : 'POST', '/api/widget', $d === null ? null : json_encode($d), $h);
    $r[3] = json_decode($r[2], true);
    $r[4] = $cookie;
    $cookie = $garde;
    return $r;
};
assert_equal('aucun widget relié : refusé', 401, $widget(str_repeat('a', 43))[0]);
assert_equal('sans clé : refusé', 401, $widget(null)[0]);
$fs = (session_save_path() ?: sys_get_temp_dir()) . '/sess_' . $cookie;
file_put_contents($fs, preg_replace_callback('~auth_at\|i:(\d+)~', fn($m) => 'auth_at|i:' . ((int)$m[1] - 3600), (string)file_get_contents($fs)));
$r = api('/plus/securite/widget', []);
assert_equal('relier demande de confirmer', [403, true], [$r[0], $r[3]['confirmer'] ?? null]);
api('/confirmer/mdp', ['mdp' => 'mot-de-passe-essai']);
$cle = preg_match('~^intent://relier\?cle=([A-Za-z0-9_-]{43})#Intent;scheme=pudpuff;package=ca\.kaifi\.pudpuff\.widget;~', api('/plus/securite/widget', [])[3]['lien'] ?? '', $m) ? $m[1] : '';
check('lien vers l\'appli du widget', $cle !== '');
missing('la clé n\'est pas gardée en clair', $cle, (string)val("SELECT valeur FROM reglages WHERE cle = 'widget_cle'"));
$r = $widget($cle);
assert_equal('compte du jour, rien de noté', [200, 0, []], [$r[0], $r[3]['fumees'] ?? null, $r[3]['dernieres'] ?? null]);
assert_equal('objectif du jour', (int)val("SELECT permises FROM plan_jours WHERE jour = '2026-12-08'"), $r[3]['permises'] ?? null);
check('la journée a ses bornes', $r[3]['debut_ts'] <= $heure * 1000 && $r[3]['fin_ts'] > $heure * 1000);
assert_equal('aucune session ouverte', '', $r[4]);
$u1 = uuid(); $u2 = uuid();
$widget($cle, ['type' => 'cigarette', 'uuid' => $u1, 'ts' => ($heure - 3600) * 1000]);
$r = $widget($cle, ['type' => 'cigarette', 'uuid' => $u2, 'ts' => $heure * 1000]);
assert_equal('deux notées, la plus récente en premier', [2, [$u2, $u1]], [$r[3]['fumees'], array_column($r[3]['dernieres'], 'uuid')]);
assert_equal('le renvoi du même événement ne double rien', 2, $widget($cle, ['type' => 'cigarette', 'uuid' => $u2, 'ts' => $heure * 1000])[3]['fumees']);
assert_equal('l\'appli voit la même chose', 2, page_state(get('/')[2])['fumees'] ?? null);
$r = $widget($cle, ['type' => 'annuler', 'uuid' => $u2]);
assert_equal('annuler : la précédente revient', [1, $u1], [$r[3]['fumees'], $r[3]['dernieres'][0]['uuid']]);
assert_equal('avant le jour 1 : refusée', 422, $widget($cle, ['type' => 'cigarette', 'uuid' => uuid(), 'ts' => t('2026-12-01 10:00') * 1000])[0]);
assert_equal('identifiant invalide', 422, $widget($cle, ['type' => 'cigarette', 'uuid' => 'x', 'ts' => $heure * 1000])[0]);
assert_equal('type inconnu', 422, $widget($cle, ['type' => 'effacer', 'uuid' => uuid()])[0]);
$garde = $cookie;
$cookie = '';
assert_equal('la clé du widget n\'ouvre rien d\'autre', 401, req('GET', '/api/etat', null, ['X-Widget-Cle: ' . $cle])[0]);
$cookie = $garde;
api('/plus/securite/widget', []);
assert_equal('relier encore : l\'ancienne clé ne marche plus', 401, $widget($cle)[0]);
contains('la page Sécurité dit que le widget est relié', 'Un widget est relié.', get('/plus/securite')[2]);
post('/plus/securite/widget/couper');
assert_equal('couper vide la clé', '', val("SELECT valeur FROM reglages WHERE cle = 'widget_cle'"));
