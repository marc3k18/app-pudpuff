<?php
declare(strict_types=1);
// Scénarios de bout en bout, chargés par tests/e2e.php. Chaque section remet la base à neuf au besoin.

/* ---------- Connexion et jour 1 ---------- */
section('connexion');
$heure = t('2026-12-01 09:00');
connexion();
[$c] = get('/');
egal('après connexion, / redirige vers le jour 1', 302, $c);
jour1('2026-11-29');
[$c, , $h] = get('/');
egal('accueil', 200, $c);
egal('état du jour lisible', '2026-12-01', etat_page($h)['jour'] ?? null);

/* ---------- R04 : hier, rien de noté ---------- */
section('R04');
contient('journée d\'hier vide : la carte apparaît', 'Hier, rien de noté. C\'est bien zéro?', $h);
$r = post('/bilan/zero', ['jour' => '2026-11-30']);
egal('« Oui, zéro » : retour à l\'accueil', '/', lieu($r));
egal('zero_confirme = 1', 1, (int)val("SELECT zero_confirme FROM plan_jours WHERE jour = '2026-11-30'"));
[, , $h] = get('/');
absent('après « Oui, zéro » : la carte disparaît', 'Hier, rien de noté', $h);
$heure = t('2026-12-02 09:00');
[, , $h] = get('/');
contient('le lendemain, hier (1er déc.) vide : la carte', 'Hier, rien de noté', $h);
fumer(t('2026-12-01 20:00'));
[, , $h] = get('/');
absent('une cigarette ajoutée à hier : la carte disparaît', 'Hier, rien de noté', $h);
[, , $h] = get('/?bilan=2026-12-01');
absent('?bilan= d\'un jour avec une cigarette : pas de carte', 'rien de noté', $h);
[, , $h] = get('/?bilan=2026-12-02');
egal('?bilan= d\'aujourd\'hui vide : une seule carte', 1, substr_count($h, 'rien de noté'));

/* ---------- R03 : annuler puis rétablir par la file ---------- */
section('R03');
$u = uuid();
fumer(t('2026-12-02 10:00'));
$cible = (string)val("SELECT uuid FROM cigarettes WHERE jour = '2026-12-02' ORDER BY id DESC LIMIT 1");
$r = api('/api/evenements', ['evenements' => [['type' => 'annuler', 'uuid' => uuid(), 'ts' => $heure * 1000, 'cible' => $cible]]]);
egal('annuler : compteur à 0', 0, $r[3]['etat']['fumees'] ?? null);
$r = api('/api/evenements', ['evenements' => [['type' => 'retablir', 'uuid' => uuid(), 'ts' => $heure * 1000, 'cible' => $cible, 'cts' => t('2026-12-02 10:00') * 1000]]]);
egal('rétablir : compteur à 1', 1, $r[3]['etat']['fumees'] ?? null);
egal('rétablir : résultat ok', 'ok', $r[3]['resultats'][0]['resultat'] ?? null);
$r = api('/api/evenements', ['evenements' => [['type' => 'retablir', 'uuid' => uuid(), 'ts' => $heure * 1000, 'cible' => $cible]]]);
egal('rétablir deux fois : toujours 1', 1, $r[3]['etat']['fumees'] ?? null);
$r = api('/api/evenements', ['evenements' => [['type' => 'inconnu', 'uuid' => uuid(), 'ts' => $heure * 1000]]]);
egal('type inconnu : refusé proprement', 'type inconnu', $r[3]['resultats'][0]['resultat'] ?? null);
$r = api('/api/evenements', ['evenements' => [['type' => 'cigarette', 'uuid' => uuid(), 'ts' => t('2026-10-01 10:00') * 1000]]]);
egal('événement trop vieux : message du serveur', 'Heure trop ancienne : pas enregistrée.', $r[3]['resultats'][0]['resultat'] ?? null);
[, , $h] = get('/');
contient('bandeau d\'état présent (role=status)', 'id="j-bandeau" role="status"', $h);

/* ---------- R14 : vocabulaire ---------- */
section('R14');
$heure = t('2026-12-03 09:00');
foreach (['/suivi', '/argent'] as $pg) {
    [, , $h] = get($pg);
    verifie("$pg : le mot sauvé n'est plus là", !preg_match('~[Ss]auvé~u', $h));
}
contient('Argent : référence affichée', 'Économie par rapport à 20 cigarettes par jour', $h);
contient('Argent : colonne dépensé', '<th>Dépensé</th>', $h);

/* ---------- R31 : déclencheur sans fenêtre ---------- */
section('R31');
[, , $h] = get('/');
absent('plus de fenêtre « C\'était quoi? »', 'id="d-declencheur"', $h);
contient('rangée de puces sous le message, cachée au départ', 'id="j-quoi" hidden', $h);
egal('durée des puces dans l\'état (réglage question_secondes)', 10, etat_page($h)['question_s'] ?? null);
$u = uuid();
api('/api/evenements', ['evenements' => [['type' => 'cigarette', 'uuid' => $u, 'ts' => $heure * 1000]]]);
egal('sans toucher de puce : la cigarette reste « Pas précisé »', null, val('SELECT declencheur_id FROM cigarettes WHERE uuid = ?', [$u]));
$dec = (int)val("SELECT id FROM declencheurs WHERE nom = 'Café'");
$r = api('/api/evenements', ['evenements' => [['type' => 'preciser', 'uuid' => $u, 'ts' => $heure * 1000, 'declencheur_id' => $dec]]]);
egal('puce touchée (événement preciser, même hors ligne au retour du réseau) : déclencheur enregistré', $dec, (int)val('SELECT declencheur_id FROM cigarettes WHERE uuid = ?', [$u]));

/* ---------- R01 : semaine dans l'état et dans Progrès ---------- */
section('R01');
[, , $h] = get('/');
$e = etat_page($h);
verifie('état du jour : semaine présente avec sa limite', isset($e['semaine']['limite']) && $e['semaine']['limite'] > 0, $e['semaine'] ?? null);
[$c, , $h] = get('/suivi');
egal('Progrès répond', 200, $c);
contient('Progrès : bloc de la semaine', 'Cette semaine', $h);

/* ---------- R27 : régularité, pas de « 0 jour » ---------- */
section('R27');
$bd = refaire_base();
$heure = t('2026-12-08 09:00');
connexion();
jour1('2026-12-01');
for ($i = 0; $i < 6; $i++) fumer(t(sprintf('2026-12-%02d 10:00', 1 + $i)), 12);
fumer(t('2026-12-07 10:00'), 16);
[, , $h] = get('/suivi');
contient('« 6 sur 7 » dans l\'objectif', '6 sur 7', $h);
absent('pas de « 0 jour » à l\'écran', '0 jour<', $h);
absent('pas de série en cours affichée sous 2', 'Série en cours', $h);

/* ---------- R02 : historique du jour ---------- */
section('R02');
$dec = (int)val("SELECT id FROM declencheurs WHERE nom = 'Stress'");
api('/api/evenements', ['evenements' => [['type' => 'cigarette', 'uuid' => uuid(), 'ts' => $heure * 1000, 'declencheur_id' => $dec]]]);
sql("UPDATE declencheurs SET actif = 0 WHERE id = ?", [$dec]);
[, , $h] = get('/');
$e = etat_page($h);
contient('historique dépliable sur l\'accueil', 'id="j-historique"', $h);
egal('chaque cigarette du jour porte son déclencheur', $dec, end($e['cigs'])['declencheur_id'] ?? null);
egal('un déclencheur désactivé depuis garde son nom', 'Stress', $e['noms_declencheurs'][$dec] ?? null);
sql("UPDATE declencheurs SET actif = 1 WHERE id = ?", [$dec]);

/* ---------- R05 : baisser d'une, remonter, annuler ---------- */
section('R05');
[, , $h] = get('/parcours');
contient('« Je suis prêt à baisser d\'une » offert', 'Je suis prêt à baisser d', $h);
contient('« Je remonte d\'une » offert', 'Je remonte d', $h);
$r = post('/plan/ajuster', ['delta' => '-1']);
egal('baisser : retour au parcours', '/parcours', lieu($r));
[, , $h] = get('/parcours');
contient('message sans commentaire', 'À partir de demain : 13 par jour. Tu peux revenir à 14 quand tu veux.', $h);
absent('après « baisser » : plus de « baisser »', 'Je suis prêt à baisser', $h);
absent('après « baisser » : plus de « remonter »', 'Je remonte', $h);
contient('changement prévu affiché', 'Prévu à partir de demain : 13 par jour', $h);
egal('la journée en cours garde 14', 14, (int)val("SELECT permises FROM plan_jours WHERE jour = '2026-12-08'"));
post('/plan/ajuster', ['delta' => '-1']);
post('/plan/ajuster', ['delta' => '1']);
egal('aucune suite de touchers ne donne 12 ou 15 (une seule activation prévue, à 13)', ['{"max":13}'], array_column(sql("SELECT params FROM methodes_historique WHERE effet > '2026-12-08'"), 'params'));
post('/plan/annuler-changement');
egal('« Annuler ce changement » : plus rien de prévu, demain reste à 14', 0, (int)val("SELECT COUNT(*) FROM methodes_historique WHERE effet > '2026-12-08'"));
post('/plan/ajuster', ['delta' => '1']);
$heure = t('2026-12-09 09:00');
[, , $h] = get('/');
egal('remonter : demain à 15', 15, etat_page($h)['permises'] ?? null);
contient('les boutons reviennent le lendemain', 'Je suis prêt à baisser', get('/parcours')[2]);
post('/plan/ajuster', ['delta' => '7']);
egal('delta invalide refusé', 0, (int)val("SELECT COUNT(*) FROM methodes_historique WHERE effet > '2026-12-09'"));

/* ---------- R06 : tendances ---------- */
section('R06');
foreach ([30, 90, 365] as $f) { [$c, , $h] = get('/suivi?fenetre=' . $f); egal("Progrès, fenêtre $f : 200", 200, $c); }
contient('fenêtre 365 : par semaine', 'Fumées et limite par semaine', $h);
[, , $h] = get('/suivi?fenetre=30');
contient('fenêtre 30 : courbe de la moyenne mobile', 'class="moy"', $h);
[, , $h] = get('/suivi?fenetre=12345');
contient('fenêtre invalide : 30 jours', 'Fumées et objectif par jour', $h);

/* ---------- R07 : rien avant 14 jours terminés ---------- */
section('R07');
absent('moins de 14 jours terminés : pas de « bons coups »', 'Tes bons coups', get('/suivi')[2]);

/* ---------- R13 : corriger ---------- */
section('R13');
$cid = (int)val("SELECT id FROM cigarettes WHERE jour = '2026-12-09' AND supprimee = 0 ORDER BY id LIMIT 1");
if (!$cid) { fumer(t('2026-12-09 08:30')); $cid = (int)val("SELECT id FROM cigarettes WHERE jour = '2026-12-09' AND supprimee = 0 ORDER BY id LIMIT 1"); }
post('/plus/corriger', ['jour' => '2026-12-09', 'id' => $cid, 'action' => 'heure', 'heure' => '23:30']);
contient('heure future : message', 'Cette heure est dans le futur', get('/plus/corriger?jour=2026-12-09')[2]);
contient('liste de choix du déclencheur par cigarette', 'name="declencheur_id"', get('/plus/corriger?jour=2026-12-09')[2]);

/* ---------- R15 : onglet Argent ---------- */
section('R15');
$r = get('/achats');
egal('/achats redirige vers /argent', [302, '/argent'], [$r[0], lieu($r)]);
[$c, , $h] = get('/argent');
egal('/argent répond', 200, $c);
foreach (['Aujourd\'hui', 'Cette semaine', '30 derniers jours', 'Depuis le jour 1', 'Payé en achats depuis le jour 1', 'Une cigarette te coûte', 'prix de cartouche de l\'Administration', 'Noter un achat', 'Ton stock estimé'] as $t) contient("Argent : « $t »", $t, $h);
contient('sur un an : après 14 jours', 'après 14 jours terminés', $h);
$r = post('/argent', ['format' => (int)val("SELECT id FROM formats_achat WHERE nom = 'Cartouche'"), 'quantite' => 1, 'prix' => '120,00', 'jour' => '2026-12-09']);
egal('noter un achat : retour à /argent', '/argent', lieu($r));
contient('origine du coût : le dernier achat', 'selon ton dernier achat', get('/argent')[2]);
$r = post('/achats', ['format' => (int)val("SELECT id FROM formats_achat WHERE nom = 'Paquet simple'"), 'quantite' => 1, 'prix' => '16,25', 'jour' => '2026-12-09']);
egal('ancien formulaire /achats en cache : achat noté quand même', 2, (int)val('SELECT COUNT(*) FROM achats'));

/* ---------- R17 : prix de cartouche antidaté ---------- */
section('R17');
$bd = refaire_base();
$heure = t('2026-12-05 09:00');
connexion();
jour1('2026-12-01');
fumer(t('2026-12-01 10:00'), 10);
get('/');
$avant = sql('SELECT jour, prix_cents FROM plan_jours ORDER BY jour');
[$c, , $h] = post('/admin/prix', ['prix' => '130,00', 'effet' => '2026-12-02']);
egal('prix antidaté : page de confirmation', 200, $c);
contient('liste les journées touchées', '2 déc.', $h);
absent('le 1er déc. (avant la date) n\'est pas touché', '>1er déc.<', $h);
egal('prix antidaté : aucun changement avant la confirmation', [$avant, 1], [sql('SELECT jour, prix_cents FROM plan_jours ORDER BY jour'), (int)val('SELECT COUNT(*) FROM prix_cartouche')]);
post('/admin/prix', ['prix' => '130,00', 'effet' => '2026-12-02', 'confirmer' => '1']);
egal('après confirmation : journées du 2 au 4 recalculées', [12000, 13000, 13000, 13000], array_map('intval', array_column(sql("SELECT prix_cents FROM plan_jours WHERE termine = 1 ORDER BY jour"), 'prix_cents')));
contient('explication dans l\'Administration', 'Sert tant qu\'aucun achat n\'est noté', get('/admin')[2]);

/* ---------- R16 : courbes d'argent ---------- */
section('R16');
absent('moins de 7 jours terminés : pas de courbes', 'Argent cumulé depuis le jour 1', get('/argent')[2]);
$heure = t('2026-12-10 09:00');
fumer(t('2026-12-09 10:00'), 12);
[, , $h] = get('/argent');
contient('après 7 jours terminés : courbes', 'Argent cumulé depuis le jour 1', $h);
preg_match('~Depuis le jour 1</th><td>([^<]+)</td><td>([^<]+)</td>~u', $h, $m);
preg_match_all('~<text class="t fin c-(dep|ref)"[^>]*>([^<]+)</text>~u', $h, $fins);
egal('dernière valeur de la courbe du dépensé = total dépensé du tableau', $m[1] ?? 'absent', $fins[2][0] ?? 'absent');
$dec = fn(string $s) => (int)preg_replace('~\D~', '', $s);
egal('écart entre les courbes = économie du tableau', $dec($m[2] ?? '0'), $dec($fins[2][1] ?? '0') - $dec($fins[2][0] ?? '0'));

/* ---------- R18 : Parcours ---------- */
section('R18');
egal('/plan redirige vers /parcours', '/parcours', lieu(get('/plan')));
egal('/plus/aide redirige vers les ressources du parcours', '/parcours#aide', lieu(get('/plus/aide')));
[$c, , $h] = get('/parcours');
egal('/parcours répond', 200, $c);
foreach (['Je garde un maximum par jour', 'Je baisse par étapes', 'Je change mes habitudes', 'Je fais durer ma cartouche', 'Du monde pour m', 'Ligne J&#039;ARRÊTE', '1 866 527-7383', 'C\'est pour toi si'] as $t) contient("Parcours : « $t »", $t, $h);
foreach (['0', 'A', 'G', 'B', 'C', 'D', 'F', 'H'] as $m) {
    contient("méthode $m atteignable depuis le parcours", 'href="/plan/methode?m=' . $m . '"', $h);
    egal("page de la méthode $m", 200, get('/plan/methode?m=' . $m)[0]);
}
$r = post('/plan/apercu', ['m' => 'A', 'depart' => '14', 'n' => '3', 'palier' => '10']);
egal('aperçu : toujours là', 200, $r[0]);
contient('aperçu : bouton d\'activation', 'Activer à partir de demain', $r[2]);
absent('Plus : l\'aide n\'y est plus', 'Aide et ressources', get('/plus')[2]);

/* ---------- R22 : étapes santé ---------- */
section('R22');
exec('mariadb pudpuff_test < ' . escapeshellarg($racine . '/db/migrations/001_etapes_sante.sql'));
[, , $h] = get('/parcours');
contient('méthode 0 à 14 : la section apparaît, repliée', '<details class="element" id="etapes-sante"><summary>Ce qui change quand on arrête</summary>', $h);
contient('avec la source', 'cesser-fumer.html', $h);
absent('pas d\'étape mise en évidence sous un objectif de 14', 'class="atteinte"', $h);
absent('Progrès : la section n\'y est plus', 'Le jour où tu arrêtes', get('/suivi')[2]);

/* ---------- R19 : fiches des aides ---------- */
section('R19');
[, , $h] = get('/parcours');
contient('fiches inactives : en relecture', 'Les fiches sont en relecture', $h);
$f1 = (int)val("SELECT id FROM fiches_info ORDER BY ordre LIMIT 1");
$r1 = sql('SELECT titre, texte, source_nom, source_url, ordre FROM fiches_info WHERE id = ?', [$f1])[0];
post('/admin/liste/fiches_info', ['id' => $f1, 'titre' => $r1['titre'], 'texte' => $r1['texte'], 'source_nom' => $r1['source_nom'], 'source_url' => '', 'ordre' => $r1['ordre'], 'actif' => '1']);
egal('fiche sans source refusée', 0, (int)val('SELECT actif FROM fiches_info WHERE id = ?', [$f1]));
post('/admin/liste/fiches_info', ['id' => $f1, 'titre' => $r1['titre'], 'texte' => $r1['texte'], 'source_nom' => $r1['source_nom'], 'source_url' => $r1['source_url'], 'ordre' => $r1['ordre'], 'actif' => '1']);
egal('activée dans l\'Administration, texte complet gardé (plus de 400 caractères)', [1, $r1['texte']], [(int)val('SELECT actif FROM fiches_info WHERE id = ?', [$f1]), val('SELECT texte FROM fiches_info WHERE id = ?', [$f1])]);
[, , $h] = get('/parcours');
contient('fiche active : affichée dans Parcours', e_html($r1['titre']), $h);
contient('avec son lien « Source »', 'Source : <a href="' . $r1['source_url'], $h);

/* ---------- R20 : plans « quand, alors » ---------- */
section('R20');
exec('mariadb pudpuff_test < ' . escapeshellarg($racine . '/db/migrations/008_plan_declencheur.sql') . ' 2>&1', $o20, $rc20);
egal('migration 008 rejouable sur une base déjà à jour', 0, $rc20);
$cafe = (int)val("SELECT id FROM declencheurs WHERE nom = 'Café'");
api('/api/evenements', ['evenements' => [['type' => 'cigarette', 'uuid' => uuid(), 'ts' => $heure * 1000, 'declencheur_id' => $cafe]]]);
[, , $h] = get('/parcours');
contient('Parcours : le déclencheur fréquent et sa part', '<strong>Café</strong>', $h);
post('/parcours/plan-declencheur', ['id' => $cafe, 'plan' => 'je sors marcher 5 minutes d\'abord']);
$e = etat_page(get('/')[2]);
$pc = array_values(array_filter($e['declencheurs'], fn($d) => (int)$d['id'] === $cafe))[0] ?? [];
egal('le plan est dans l\'état du jour (donc hors ligne aussi)', 'je sors marcher 5 minutes d\'abord', $pc['plan'] ?? null);
$pv = array_values(array_filter($e['declencheurs'], fn($d) => $d['nom'] === 'Stress'))[0] ?? [];
egal('un plan vide reste vide', '', $pv['plan'] ?? null);

/* ---------- R21 : date d'arrêt ---------- */
section('R21');
exec('mariadb pudpuff_test < ' . escapeshellarg($racine . '/db/migrations/009_preparation_arret.sql') . ' 2>&1', $o21, $rc21);
egal('migration 009 rejouable', 0, $rc21);
[, , $h] = get('/parcours');
contient('sans date : section repliée', '<summary>Choisir une date d\'arrêt</summary>', $h);
absent('sans date : rien d\'autre', 'Voir l&#039;aperçu', $h);
post('/parcours/date-arret', ['date' => '2027-01-15']);
[, , $h] = get('/parcours');
contient('avec une date : le décompte', 'dans 36 jours', $h);
contient('les 4 cases de préparation', 'Passer voir le pharmacien', $h);
contient('lien vers la méthode C, cible 0 et date', '/plan/methode?m=C&amp;cible=0&amp;date=2027-01-15', $h);
[, , $hc] = get('/plan/methode?m=C&cible=0&date=2027-01-15');
contient('méthode C préremplie : la date', 'value="2027-01-15"', $hc);
contient('méthode C préremplie : la cible 0', 'name="cible" type="number" value="0"', $hc);
$p1 = (int)val('SELECT id FROM preparation_arret ORDER BY ordre LIMIT 1');
post('/parcours/preparation', ['id' => $p1]);
egal('case cochée', 1, (int)val('SELECT fait FROM preparation_arret WHERE id = ?', [$p1]));
absent('la date n\'apparaît nulle part ailleurs (accueil)', '2027', preg_replace('~data-etat="[^"]*"~', '', get('/')[2]));
post('/parcours/date-arret', ['action' => 'effacer']);
egal('effacée en un geste', '', (string)val("SELECT valeur FROM reglages WHERE cle = 'date_arret'"));
post('/parcours/date-arret', ['date' => '2020-01-01']);
egal('date passée refusée', '', (string)val("SELECT valeur FROM reglages WHERE cle = 'date_arret'"));

/* ---------- R32, R60 : navigation en 4 sections et menu du compte ---------- */
section('R32');
foreach (['/progres' => '/suivi', '/progres?fenetre=90' => '/suivi?fenetre=90', '/achats' => '/argent', '/plan' => '/parcours'] as $vieux => $neuf) egal("$vieux redirige (302) vers $neuf", [302, $neuf], [get($vieux)[0], lieu(get($vieux))]);
egal('/plus redirige (302) vers l\'accueil', [302, '/'], [get('/plus')[0], lieu(get('/plus'))]);
foreach (['/' => '/', '/suivi' => '/suivi', '/argent' => '/argent', '/parcours' => '/parcours', '/admin' => '/admin', '/plus/securite' => '/plus/securite'] as $pg => $actif) {
    [, , $h] = get($pg);
    preg_match_all('~<a href="([^"]+)" aria-current="page"~', $h, $m);
    egal("onglet actif sur $pg", [$actif], $m[1]);
}
[, , $h] = get('/');
verifie('[R61] onglets en haut : la barre vient juste après l\'en-tête, avant le contenu', (bool)preg_match('~</header><nav class="nav"[^>]*>.*?</nav><main~s', $h));
preg_match('~<nav class="nav"[^>]*>(.*?)</nav>~s', $h, $m);
egal('4 onglets dans l\'ordre', ['Aujourd\'hui', 'Suivi', 'Argent', 'Parcours'], array_map(fn($x) => html_entity_decode($x, ENT_QUOTES), (preg_match_all('~<span>([^<]+)</span>~', $m[1] ?? '', $mm) ? $mm[1] : [])));
preg_match('~<details class="menu-compte".*?</details>~s', $h, $m);
$menu = $m[0] ?? '';
egal('menu du compte : 5 liens dans l\'ordre', ['/plus/notifications', '/plus/corriger', '/plus/securite', '/admin', '/plus/changements'], preg_match_all('~<a href="([^"]+)"~', $menu, $mm) ? $mm[1] : []);
egal('menu du compte : une icône par lien et pour la déconnexion', 6, substr_count($menu, '<svg class="ic"'));
contient('menu du compte : initiale dans le rond', '<span class="avatar" aria-hidden="true">', $menu);
contient('menu du compte : déconnexion dans le menu', 'action="/deconnexion"', $menu);
contient('titres avec icône sur Suivi', 'class="t-ic"', get('/suivi')[2]);

/* ---------- R33 : accueil réorganisé ---------- */
section('R33');
[, , $h] = get('/');
$e = etat_page($h);
foreach (['id="j-semaine"', 'id="j-cartouche"', 'id="j-argent"', 'id="j-historique"', 'id="j-derniere"', 'class="actions-rangee"'] as $t) contient("accueil : $t", $t, $h);
absent('plus de « Annuler la dernière »', 'b-annuler', $h);
absent('plus de dessin caché dans le bouton principal', 'ic-fume', $h);
preg_match('~<div class="actions">(.*?)</div></div></div>~s', $h, $m);
contient('en fixe : « J\'en ai fumé une »', 'id="b-fume"', $m[1] ?? '');
contient('en fixe : « J\'ai une envie »', 'id="b-envie"', $m[1] ?? '');
absent('« J\'ai résisté » et « plus tôt » sont dans la page, pas en fixe', 'b-resiste', $m[1] ?? '');
verifie('argent de la semaine dans l\'état (jours terminés)', isset($e['argent']['semaine_cents']) && is_int($e['argent']['semaine_cents']), $e['argent'] ?? null);

/* ---------- R25 : célébrer une étape ---------- */
section('R25');
$b1 = (int)val("SELECT id FROM badges WHERE type = 'zero' LIMIT 1");
sql('DELETE FROM badges_obtenus WHERE badge_id = ?', [$b1]);
sql('UPDATE badges_obtenus SET vu = 1');
sql("INSERT INTO badges_obtenus (badge_id, jour) VALUES (?, '2026-12-09')", [$b1]);
[, , $h] = get('/');
contient('étape forcée dans la base d\'essai : la carte s\'affiche', 'Nouvelle étape : Premier jour sans cigarette', $h);
absent('une seule fois', 'Nouvelle étape : Premier jour sans cigarette', get('/')[2]);
egal('marquée vue', 1, (int)val('SELECT vu FROM badges_obtenus WHERE badge_id = ?', [$b1]));

/* ---------- R28 : réflexion après un dépassement ---------- */
section('R28');
$bd = refaire_base();
$heure = t('2026-12-03 09:00');
connexion();
jour1('2026-12-01');
fumer(t('2026-12-02 10:00'), 16);
[, , $h] = get('/');
contient('carte du lendemain : la question facultative', 'Qu&#039;est-ce qui a pesé hier?', str_replace("Qu'est-ce", 'Qu&#039;est-ce', $h));
contient('et les boutons de décision (méthode 0)', 'On continue le plan normal', $h);
post('/ecart', ['jour' => '2026-12-02', 'decision' => 'continuer']);
[, , $h] = get('/');
absent('après la décision : plus de boutons', 'value="continuer"', $h);
contient('la question reste tant qu\'il n\'y a pas de réponse', 'pesé hier', $h);
$stress = (int)val("SELECT id FROM declencheurs WHERE nom = 'Stress'");
post('/ecart/note', ['jour' => '2026-12-02', 'declencheur_id' => $stress, 'note' => '']);
egal('réponse notée', [$stress, null], [(int)val("SELECT declencheur_id FROM ecarts WHERE jour = '2026-12-02'"), val("SELECT note FROM ecarts WHERE jour = '2026-12-02'")]);
absent('après une réponse : la carte disparaît', 'pesé hier', get('/')[2]);
contient('les réflexions se relisent dans Suivi', 'Tes réflexions', get('/suivi')[2]);
// Sans réponse : rien n'est enregistré et rien n'est redemandé le lendemain
fumer(t('2026-12-03 10:00'), 16);
$heure = t('2026-12-05 09:00');
egal('sans réponse : rien d\'enregistré', [null, null], [val("SELECT declencheur_id FROM ecarts WHERE jour = '2026-12-03'"), val("SELECT note FROM ecarts WHERE jour = '2026-12-03'")]);
absent('le surlendemain : rien de redemandé', 'pesé hier', get('/')[2]);
// Sous H : la carte de réflexion sans décision
sql("INSERT INTO methodes_historique (effet, methode, params, horaire) VALUES ('2026-12-05', 'H', '{}', 0)");
sql("UPDATE plan_jours SET methode = 'H' WHERE jour >= '2026-12-05'");
post('/argent', ['format' => (int)val("SELECT id FROM formats_achat WHERE nom = 'Cartouche'"), 'quantite' => 1, 'prix' => '120,00', 'jour' => '2026-12-05']);
fumer(t('2026-12-05 10:00'), 30);
$heure = t('2026-12-06 09:00');
[, , $h] = get('/');
contient('sous H : la question', 'pesé hier', $h);
absent('sous H : aucune décision proposée', 'On continue le plan normal', $h);
egal('sous H : aucune prolongation possible', 'continuer', val("SELECT decision FROM ecarts WHERE jour = '2026-12-05'"));

/* ---------- R24 : message dans l'état du jour ---------- */
section('R24');
$e = etat_page(get('/')[2]);
verifie('l\'état du jour porte un message calculé, avec le compteur au moment du calcul', isset($e['message']['texte'], $e['message']['fumees']) && $e['message']['fumees'] === $e['fumees'], $e['message'] ?? null);

/* ---------- R35 : graphiques lisibles au doigt ---------- */
section('R35');
[, , $h] = get('/suivi?fenetre=30');
contient('valeur maximale écrite sur l\'axe', '<text class="t" x="0" y="-2">', $h);
contient('chaque barre porte sa valeur pour le toucher', 'data-v="', $h);
contient('zone qui affiche la valeur touchée', 'class="graph-valeur petit" aria-live="polite"', $h);
contient('repères 6 h, 12 h, 18 h sur le graphique des heures', 'text-anchor="middle">12 h</text>', $h);

/* ---------- R37 : thème au choix ---------- */
section('R37');
[, , $h] = get('/');
absent('automatique : aucun attribut de thème', 'data-theme=', $h);
contient('automatique : couleur de barre selon le téléphone', 'media="(prefers-color-scheme: light)"', $h);
post('/admin/reglages', ['groupe' => 'Affichage', 'theme' => 'clair']);
egal('le choix « clair » est enregistré', 'clair', val("SELECT valeur FROM reglages WHERE cle = 'theme'"));
[, , $h] = get('/');
contient('clair : attribut sur la page', '<html lang="fr-CA" data-theme="clair">', $h);
contient('clair : couleur de barre claire', '<meta name="theme-color" content="#f4f0e2">', $h);
post('/admin/reglages', ['groupe' => 'Affichage', 'theme' => 'sombre']);
[, , $h] = get('/admin');
contient('sombre : attribut sur la page', 'data-theme="sombre"', $h);
contient('le choix du thème est dans l\'Administration', '<option value="sombre" selected>Sombre</option>', $h);
post('/admin/reglages', ['groupe' => 'Affichage', 'theme' => 'rose']);
egal('une valeur inconnue est refusée', 'sombre', val("SELECT valeur FROM reglages WHERE cle = 'theme'"));
post('/admin/reglages', ['groupe' => 'Affichage', 'theme' => 'auto']);

/* ---------- R38 : raccourci et repli hors ligne ---------- */
section('R38');
[, , $m] = get('/manifest.webmanifest');
$man = json_decode($m, true);
egal('raccourci « J\'en ai fumé une » vers /?noter=1', '/?noter=1', $man['shortcuts'][0]['url'] ?? null);
$avant = (int)val('SELECT COUNT(*) FROM cigarettes');
[$code] = get('/?noter=1');
egal('le raccourci ouvre l\'accueil', 200, $code);
egal('ouvrir le raccourci ne note rien', $avant, (int)val('SELECT COUNT(*) FROM cigarettes'));
$sw = (string)file_get_contents(__DIR__ . '/../../public/sw.js');
contient('le service worker retombe sur la coquille pour toute navigation', "if (r.mode === 'navigate') {", $sw);

/* ---------- R36 : police allégée ---------- */
section('R36');
[, , $h] = get('/');
contient('la page précharge la police WOFF2', 'href="/bricolage.woff2" as="font" type="font/woff2"', $h);
$taille = filesize(__DIR__ . '/../../public/bricolage.woff2');
verifie('police de moins de 150 Ko', $taille !== false && $taille < 150 * 1024, $taille);

/* ---------- R50 : réglages avancés repliés ---------- */
section('R50');
[, , $h] = get('/admin');
contient('bloc « Réglages avancés » replié', '<details class="avances"><summary>Réglages avancés', $h);
$pos = strpos($h, '<details class="avances"');
verifie('Sécurité est dans le bloc avancé', $pos !== false && strpos($h, 'id="g-securite"') > $pos);
verifie('Notifications reste visible', strpos($h, 'id="g-notifications"') < $pos);
contient('les fiches restent accessibles dans le groupe Plan', 'href="/admin/liste/fiches_info"', substr($h, 0, $pos));
$r = post('/admin/reglages', ['groupe' => 'Sécurité', 'max_tentatives' => '6']);
egal('retour sur le groupe Sécurité', '/admin#g-securite', lieu($r));
[, , $h] = get('/admin');
contient('le bloc avancé est ouvert au retour', '<details class="avances" open>', $h);
[, , $h] = get('/admin');
contient('puis refermé à la visite suivante', '<details class="avances"><summary>', $h);

/* ---------- R40 : bornes et unités dans l'Administration ---------- */
section('R40');
$n = (int)val('SELECT COUNT(*) FROM formats_achat');
[$code] = post('/admin/liste/formats_achat', ['nom' => 'Caisse géante', 'nb_cigs' => '70000', 'prix_cents' => '10,00', 'ordre' => '1', 'actif' => '1']);
egal('70 000 cigarettes : pas d\'erreur 500 (redirection)', 302, $code);
egal('rien d\'enregistré', $n, (int)val('SELECT COUNT(*) FROM formats_achat'));
[, , $h] = get('/admin/liste/formats_achat');
contient('message clair', '« Cigarettes » : de 0 à 65 535 au plus.', $h);
post('/admin/liste/badges', ['type' => 'sauve', 'nom' => 'Cent piasses', 'description' => 'Essai', 'seuil' => '100,00', 'ordre' => '99', 'actif' => '1']);
egal('un badge d\'économie à « 100,00 » s\'enregistre à 10 000 cents', 10000, (int)val("SELECT seuil FROM badges WHERE nom = 'Cent piasses'"));
[, , $h] = get('/admin/liste/badges');
contient('et s\'affiche en dollars', 'value="100,00"', $h);
$idb = (int)val("SELECT id FROM badges WHERE nom = 'Cent piasses'");
post('/admin/liste/badges', ['id' => (string)$idb, 'type' => 'serie', 'nom' => 'Cent piasses', 'description' => 'Essai', 'seuil' => '7', 'ordre' => '99', 'actif' => '1']);
egal('un badge de série garde son seuil en jours', 7, (int)val('SELECT seuil FROM badges WHERE id = ?', [$idb]));

sql('DELETE FROM badges WHERE id = ?', [$idb]);

/* ---------- R39 : ne pas supprimer un élément déjà utilisé ---------- */
section('R39');
sql("INSERT INTO declencheurs (nom, ordre, actif) VALUES ('Essai R39 utilisé', 90, 1), ('Essai R39 libre', 91, 1)");
$du = (int)val("SELECT id FROM declencheurs WHERE nom = 'Essai R39 utilisé'");
$dl = (int)val("SELECT id FROM declencheurs WHERE nom = 'Essai R39 libre'");
$cig = (int)val('SELECT id FROM cigarettes ORDER BY id DESC LIMIT 1');
$ancien = val('SELECT declencheur_id FROM cigarettes WHERE id = ?', [$cig]);
sql('UPDATE cigarettes SET declencheur_id = ? WHERE id = ?', [$du, $cig]);
post('/admin/liste/declencheurs', ['id' => (string)$du, 'action' => 'supprimer']);
egal('un déclencheur utilisé n\'est pas supprimé', 1, (int)val('SELECT COUNT(*) FROM declencheurs WHERE id = ?', [$du]));
[, , $h] = get('/admin/liste/declencheurs');
contient('message : désactive-le plutôt', 'Déjà utilisé : désactive-le plutôt.', $h);
contient('supprimer demande un deuxième geste', '<details class="supprimer"><summary>Supprimer…</summary>', $h);
post('/admin/liste/declencheurs', ['id' => (string)$dl, 'action' => 'supprimer']);
egal('un déclencheur jamais utilisé est supprimé', 0, (int)val('SELECT COUNT(*) FROM declencheurs WHERE id = ?', [$dl]));
post('/admin/liste/declencheurs', ['id' => (string)$du, 'nom' => 'Essai R39 utilisé', 'ordre' => '90', 'plan' => '']);
egal('désactivé (case décochée), il reste en base', '0', (string)val('SELECT actif FROM declencheurs WHERE id = ?', [$du]));
[, , $j] = get('/api/etat');
$noms = array_column(json_decode($j, true)['declencheurs'] ?? [], 'nom');
verifie('désactivé, il sort des puces', !in_array('Essai R39 utilisé', $noms, true) && count($noms) > 0, $noms);
sql('UPDATE cigarettes SET declencheur_id = ? WHERE id = ?', [$ancien, $cig]);
sql('DELETE FROM declencheurs WHERE id = ?', [$du]);

/* ---------- R42 : clés étrangères ---------- */
section('R42');
egal('7 clés étrangères dans la base d\'essai', 7, (int)val("SELECT COUNT(*) FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE()"));
sql("INSERT INTO declencheurs (nom, ordre, actif) VALUES ('Essai R42', 92, 1)");
$d42 = (int)val("SELECT id FROM declencheurs WHERE nom = 'Essai R42'");
$c42 = (int)val('SELECT id FROM cigarettes ORDER BY id DESC LIMIT 1');
$anc42 = val('SELECT declencheur_id FROM cigarettes WHERE id = ?', [$c42]);
sql('UPDATE cigarettes SET declencheur_id = ? WHERE id = ?', [$d42, $c42]);
$refus = false;
try { sql('DELETE FROM declencheurs WHERE id = ?', [$d42]); } catch (PDOException $ex) { $refus = str_contains($ex->getMessage(), 'fk_cigarettes_declencheur'); }
verifie('une suppression interdite est refusée par la base', $refus);
sql('UPDATE cigarettes SET declencheur_id = ? WHERE id = ?', [$anc42, $c42]);
sql('DELETE FROM declencheurs WHERE id = ?', [$d42]);

/* ---------- R44 : déconnexion qui efface le téléphone ---------- */
section('R44');
[, , $h] = get('/');
contient('formulaire de déconnexion avec l\'avertissement de file', 'id="deco-reste" role="alert" hidden', $h);
contient('le menu dit que le téléphone est effacé', 'Efface les données de ce téléphone', $h);
$r = post('/deconnexion');
egal('l\'en-tête efface le cache et le stockage du téléphone', '"cache", "storage"', $r[1]['clear-site-data'][0] ?? null);
egal('retour à la connexion', '/connexion?sortie=1', lieu($r));
[, , $h] = get('/connexion?sortie=1');
contient('message de confirmation avec les notifications', 'Les notifications de cet appareil sont arrêtées', $h);
[$code] = get('/');
egal('déconnecté : l\'accueil redirige', 302, $code);
connexion();

/* ---------- R45 : frein global de la connexion par mot de passe ---------- */
section('R45');
post('/deconnexion');
for ($i = 1; $i <= 21; $i++) sql('INSERT INTO tentatives (ip, ok, ts) VALUES (?, 0, UTC_TIMESTAMP())', ['203.0.113.' . $i]);
$r = post('/connexion', ['nom' => 'essai', 'mdp' => 'mot-de-passe-essai']);
contient('21 échecs d\'adresses différentes : « Trop d\'essais » même avec le bon mot de passe', e_html('Trop d\'essais.'), $r[2]);
egal('aucune connexion ouverte', 200, $r[0]);
$r = req('POST', '/cle/connexion/options', '{}', ['Content-Type: application/json', 'Accept: application/json']);
egal('la connexion par clé d\'accès n\'est pas freinée', 200, $r[0]);
sql('DELETE FROM tentatives');
connexion();

/* ---------- R47 : en-têtes COOP et CORP ---------- */
section('R47');
$r = get('/');
egal('Cross-Origin-Opener-Policy', 'same-origin', $r[1]['cross-origin-opener-policy'][0] ?? null);
egal('Cross-Origin-Resource-Policy', 'same-origin', $r[1]['cross-origin-resource-policy'][0] ?? null);

/* ---------- R41 : export factorisé, mêmes fichiers qu'avant ---------- */
section('R41');
[$code, $ent, $zipbin] = get('/admin/export');
egal('export : 200', 200, $code);
$fz = tempnam(sys_get_temp_dir(), 'pp41');
file_put_contents($fz, $zipbin);
$z = new ZipArchive();
$z->open($fz);
// Ancienne façon d'écrire l'export (copie du code de la version 1.0.1), sur la même base d'essai
preg_match("~const TABLES_EXPORT = \\[([^\\]]+)\\]~", (string)file_get_contents(__DIR__ . '/../../src/donnees.php'), $mt);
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
    if ($z->getFromName($t . '.csv') !== $attendu) { $pareil = false; verifie('export identique : ' . $t, false); }
}
verifie('chaque CSV est identique à l\'ancienne façon (' . $vus . ' tables)', $pareil && $vus === $z->numFiles, $z->numFiles);
$z->close();
unlink($fz);

/* ---------- R25 (correction après l'essai dans Chrome) : plusieurs étapes d'un coup, une seule carte ---------- */
section('R25 bis');
$deux = array_map('intval', array_column(sql("SELECT id FROM badges WHERE type IN ('zero', 'serie') ORDER BY id LIMIT 2"), 'id'));
sql('DELETE FROM badges_obtenus WHERE badge_id IN (' . implode(',', $deux) . ')');
foreach ($deux as $bx) sql("INSERT INTO badges_obtenus (badge_id, jour) VALUES (?, '2026-12-09')", [$bx]);
[, , $h] = get('/');
contient('deux étapes : une seule carte qui les nomme', '2 nouvelles étapes</h2>', $h);
absent('pas de carte par étape', 'Nouvelle étape :', $h);
contient('lien vers les étapes dans Suivi', 'href="/suivi#etapes"', $h);
egal('toutes marquées vues', 0, (int)val('SELECT COUNT(*) FROM badges_obtenus WHERE vu = 0'));
