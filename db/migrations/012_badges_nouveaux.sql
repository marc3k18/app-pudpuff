-- R26 (version 1.1.0) : nouvelles petites victoires, dont une possible dès le premier jour.
-- Deux nouveaux types : « baisse » (seuil en %) et « periode » (une cartouche fermée qui atteint sa durée cible).
-- Les étapes déjà obtenues restent. Rejouable : l'ENUM est redéfini à l'identique, chaque étape n'est ajoutée qu'une fois.
SET NAMES utf8mb4;
ALTER TABLE badges MODIFY type ENUM('serie','cartouche','sauve','palier','zero','baisse','periode') NOT NULL;
INSERT INTO badges (type, nom, description, seuil, ordre)
SELECT 'serie', 'Première journée dans l''objectif', 'Une première journée à l''objectif ou en dessous.', 1, 0
WHERE NOT EXISTS (SELECT 1 FROM badges WHERE type = 'serie' AND seuil = 1);
INSERT INTO badges (type, nom, description, seuil, ordre)
SELECT 'serie', 'Un mois dans l''objectif', '30 jours de suite à l''objectif ou en dessous.', 30, 7
WHERE NOT EXISTS (SELECT 1 FROM badges WHERE type = 'serie' AND seuil = 30);
INSERT INTO badges (type, nom, description, seuil, ordre)
SELECT 'baisse', 'Première baisse de 10 %', 'Un premier jour avec un objectif au moins 10 % sous celui du départ.', 10, 8
WHERE NOT EXISTS (SELECT 1 FROM badges WHERE type = 'baisse');
INSERT INTO badges (type, nom, description, seuil, ordre)
SELECT 'periode', 'Une cartouche qui se rend', 'Une cartouche qui a duré au moins sa durée cible.', 0, 9
WHERE NOT EXISTS (SELECT 1 FROM badges WHERE type = 'periode');
