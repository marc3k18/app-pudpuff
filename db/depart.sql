-- Valeurs de départ de Pu d'Puff! (plan, sections 0, 6.3, 7, 8, 9, 10 et 13). Toutes modifiables dans l'Administration.
-- Appliqué une seule fois après db/schema.sql, en root : mariadb pudpuff < db/depart.sql
SET NAMES utf8mb4;

INSERT IGNORE INTO reglages (cle, valeur) VALUES
 ('marque', 'LD King size'),
 ('reference', '20'),
 ('nb_cartouche', '200'),
 ('palier_final', '14'),
 ('date_depart', ''),
 ('lever_min', '360'),
 ('coucher_min', '1320'),
 ('silence_debut_min', '1380'),
 ('silence_fin_min', '360'),
 ('jours_prolongation', '3'),
 ('question_declencheur', '1'),
 ('question_secondes', '10'),
 ('minuteur_min', '5'),
 ('fenetre_moyenne', '7'),
 ('semaine_debut', '1'),
 ('fenetre_graphique', '30'),
 ('double_tap_s', '3'),
 ('h_duree', '14'),
 ('h_ajout', '0'),
 ('h_plafond', '20'),
 ('notif_matin', '1'),
 ('notif_matin_min', '390'),
 ('notif_permise', '1'),
 ('notif_horaire', '1'),
 ('notif_soir', '1'),
 ('notif_soir_min', '1290'),
 ('notif_achat', '1'),
 ('notif_achat_seuil_jours', '1'),
 ('session_jours', '30'),
 ('max_tentatives', '8'),
 ('mdp_min', '10');

INSERT IGNORE INTO fuseaux (effet, tz, coupure_min) VALUES (NULL, 'America/Toronto', 240);
INSERT IGNORE INTO prix_cartouche (effet, prix_cents) VALUES ('2000-01-01', 12000);

INSERT INTO formats_achat (nom, nb_cigs, prix_cents, ouvre_decompte, ordre)
SELECT * FROM (SELECT 'Paquet simple' AS nom, 25 AS nb, NULL AS prix, 0 AS o, 1 AS ordre UNION ALL
               SELECT 'Duo pack', 50, NULL, 0, 2 UNION ALL
               SELECT 'Cartouche', 200, 12000, 1, 3) d
WHERE NOT EXISTS (SELECT 1 FROM formats_achat);

INSERT INTO declencheurs (nom, ordre)
SELECT * FROM (SELECT 'Café' AS nom, 1 AS ordre UNION ALL SELECT 'Char', 2 UNION ALL SELECT 'Stress', 3 UNION ALL
               SELECT 'Ennui', 4 UNION ALL SELECT 'Après repas', 5 UNION ALL SELECT 'Social', 6 UNION ALL
               SELECT 'Alcool', 7 UNION ALL SELECT 'Autre', 8) d
WHERE NOT EXISTS (SELECT 1 FROM declencheurs);

INSERT INTO trucs (texte, ordre)
SELECT * FROM (SELECT 'Bois un grand verre d''eau, lentement.' AS t, 1 AS o UNION ALL
               SELECT 'Respire lentement : 4 secondes en dedans, 6 secondes en dehors.', 2 UNION ALL
               SELECT 'Bouge un peu : marche, étire-toi, monte un escalier.', 3 UNION ALL
               SELECT 'Change de pièce ou sors prendre l''air sans cigarette.', 4 UNION ALL
               SELECT 'Attends : une envie dure rarement plus de quelques minutes.', 5) d
WHERE NOT EXISTS (SELECT 1 FROM trucs);

INSERT INTO badges (type, nom, description, seuil, ordre)
SELECT * FROM (SELECT 'serie' AS t, '7 jours dans l''objectif' AS n, '7 jours de suite à l''objectif ou en dessous.' AS d, 7 AS s, 1 AS o UNION ALL
               SELECT 'cartouche', 'Une cartouche qui dure', 'Sur 14 jours de suite, pas plus d''une cartouche fumée.', 14, 2 UNION ALL
               SELECT 'sauve', '100 $ d''économie', '100 $ d''économie par rapport à avant, depuis le début.', 10000, 3 UNION ALL
               SELECT 'sauve', '500 $ d''économie', '500 $ d''économie par rapport à avant, depuis le début.', 50000, 4 UNION ALL
               SELECT 'palier', 'Premier palier plus bas', 'Un premier jour avec un objectif sous celui du départ.', 0, 5 UNION ALL
               SELECT 'zero', 'Premier jour sans cigarette', 'Une journée complète sans cigarette.', 0, 6) d
WHERE NOT EXISTS (SELECT 1 FROM badges);

INSERT INTO ressources (nom, telephone, url, details, ordre)
SELECT * FROM (SELECT 'Ligne J''ARRÊTE' AS n, '1 866 527-7383' AS t, NULL AS u, 'Lundi au jeudi de 8 h à 21 h, vendredi de 8 h à 20 h. Gratuit et confidentiel.' AS d, 1 AS o UNION ALL
               SELECT 'SMAT, soutien par texto', NULL, 'https://smat.ca', 'Messages texte pour t''accompagner pendant l''arrêt. Selon le site, les inscriptions sont suspendues pour l''instant.', 2 UNION ALL
               SELECT 'Site J''ARRÊTE (Québec sans tabac)', NULL, 'https://quebecsanstabac.ca/jarrete', 'Conseils, outils et ressources pour arrêter.', 3 UNION ALL
               SELECT 'Ton pharmacien', NULL, NULL, 'Aides à l''arrêt (timbres, gommes, etc.). Vérifie ce que ton assurance couvre.', 4) d
WHERE NOT EXISTS (SELECT 1 FROM ressources);

INSERT INTO phrases (contexte, texte)
SELECT * FROM (
 SELECT 'sous' AS c, 'T''es en dessous de ton objectif. Lâche pas, ça paraît!' AS t UNION ALL
 SELECT 'sous', 'Belle journée jusqu''ici : t''as de la marge.' UNION ALL
 SELECT 'sous', 'Chaque cigarette pas fumée, c''est de l''argent qui reste dans tes poches.' UNION ALL
 SELECT 'pile', 'Pile sur l''objectif. C''est exactement ça, le plan.' UNION ALL
 SELECT 'pile', 'T''es rendu au bout de ton objectif du jour. Si une envie arrive, essaie le minuteur.' UNION ALL
 SELECT 'depassement', 'Ça arrive. Demain, on repart à neuf.' UNION ALL
 SELECT 'depassement', 'Une journée plus dure, c''est pas la fin de rien. Note-les quand même, ça aide à voir clair.' UNION ALL
 SELECT 'envie', 'Envie battue! Tu viens de prouver que c''est toi qui décides.' UNION ALL
 SELECT 'envie', 'Une de moins. Bien joué.' UNION ALL
 SELECT 'palier', 'Nouveau palier! Ton objectif baisse d''un cran : t''es prêt.' UNION ALL
 SELECT 'serie', 'Ça fait plusieurs jours de suite que tu respectes ton objectif. Fier de toi!' UNION ALL
 SELECT 'cartouche', 'Ta cartouche dure plus longtemps que prévu. Ça, c''est de l''argent qui reste dans tes poches.' UNION ALL
 SELECT 'matin', 'Bon matin! Une journée à la fois.' UNION ALL
 SELECT 'matin', 'Nouvelle journée, nouveau compteur.' UNION ALL
 SELECT 'soir', 'Fin de journée : regarde le chemin fait aujourd''hui.' UNION ALL
 SELECT 'soir', 'Repose-toi bien, demain on continue.') d
WHERE NOT EXISTS (SELECT 1 FROM phrases);
