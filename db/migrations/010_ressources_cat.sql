-- R23 (version 1.1.0) : ressources ajoutées après vérification sur les sites officiels le 26 novembre 2026.
--  Centres d'abandon du tabagisme : https://www.quebecsanstabac.ca/jarrete/aide-personne (liste de Lanaudière lue ce jour-là :
--   CLSC Meilleur de Repentigny, 193, boulevard Lacombe, 450 271-7620; neuf autres CLSC de Lanaudière au 579 593-4815).
--  Cesser en toute confiance : https://www.canada.ca/fr/sante-canada/services/tabagisme-et-tabac/cesser-fumer.html (modifiée le 2026-11-05).
--  Revérifiés le même jour : ligne J'ARRÊTE 1 866 527-7383, lundi au jeudi 8 h à 21 h, vendredi 8 h à 20 h (inchangé);
--   SMAT : « Les inscriptions au SMAT sont mises en pause pour une durée indéterminée » (inchangé).
-- Rejouable : une ressource n'est ajoutée que si son adresse n'est pas déjà dans la table.
SET NAMES utf8mb4;
INSERT INTO ressources (nom, telephone, url, details, ordre)
SELECT 'Centres d''abandon du tabagisme (CAT)', '450 271-7620', 'https://www.quebecsanstabac.ca/jarrete/aide-personne',
       'Un spécialiste en personne, sur rendez-vous. Le plus proche de L''Assomption : CLSC Meilleur, 193, boulevard Lacombe, Repentigny. Ailleurs dans Lanaudière : 579 593-4815.', 2
WHERE NOT EXISTS (SELECT 1 FROM ressources WHERE url = 'https://www.quebecsanstabac.ca/jarrete/aide-personne');
INSERT INTO ressources (nom, telephone, url, details, ordre)
SELECT 'Cesser en toute confiance (Santé Canada)', NULL, 'https://www.canada.ca/fr/sante-canada/services/tabagisme-et-tabac/cesser-fumer.html',
       'Les raisons d''arrêter, des objectifs à ta mesure et l''aide offerte près de chez toi.', 5
WHERE NOT EXISTS (SELECT 1 FROM ressources WHERE url = 'https://www.canada.ca/fr/sante-canada/services/tabagisme-et-tabac/cesser-fumer.html');
