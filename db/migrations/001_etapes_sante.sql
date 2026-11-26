-- Étapes santé « Le jour où tu arrêtes » (plan 8), tirées de la page de Santé Canada
-- « Cesser en toute confiance : La décision d'arrêter », section des bienfaits (page modifiée le 2026-11-05, lue le 2026-11-25) :
-- https://www.canada.ca/fr/sante-canada/services/tabagisme-et-tabac/cesser-fumer.html
-- Textes reformulés au tutoiement, sans rien ajouter. Appliqué en root : mariadb pudpuff < db/migrations/001_etapes_sante.sql
SET NAMES utf8mb4;
INSERT INTO etapes_sante (delai_minutes, delai_texte, texte, source_url, ordre)
SELECT * FROM (
 SELECT 20 AS d, '20 minutes' AS dt, 'Ta pression sanguine redescend à un niveau semblable à celui d''avant ta dernière cigarette.' AS t, 'https://www.canada.ca/fr/sante-canada/services/tabagisme-et-tabac/cesser-fumer.html' AS s, 1 AS o UNION ALL
 SELECT 480, '8 heures', 'Le taux de monoxyde de carbone dans ton sang revient à la normale.', 'https://www.canada.ca/fr/sante-canada/services/tabagisme-et-tabac/cesser-fumer.html', 2 UNION ALL
 SELECT 1440, '24 heures', 'Ton risque de crise cardiaque commence à baisser.', 'https://www.canada.ca/fr/sante-canada/services/tabagisme-et-tabac/cesser-fumer.html', 3 UNION ALL
 SELECT 20160, '2 semaines à 3 mois', 'Les voies respiratoires de tes poumons se détendent : tu respires plus facilement.', 'https://www.canada.ca/fr/sante-canada/services/tabagisme-et-tabac/cesser-fumer.html', 4 UNION ALL
 SELECT 43200, '1 à 9 mois', 'Tu tousses moins et tes poumons prennent de la force.', 'https://www.canada.ca/fr/sante-canada/services/tabagisme-et-tabac/cesser-fumer.html', 5 UNION ALL
 SELECT 525600, '1 an', 'Le risque additionnel de maladie coronarienne est réduit de moitié par rapport à une personne qui fume.', 'https://www.canada.ca/fr/sante-canada/services/tabagisme-et-tabac/cesser-fumer.html', 6 UNION ALL
 SELECT 2628000, '5 ans', 'Ton risque d''AVC est le même que celui d''une personne qui ne fume pas, et le risque de cancer de la bouche, de la gorge, de l''œsophage et de la vessie est réduit de moitié.', 'https://www.canada.ca/fr/sante-canada/services/tabagisme-et-tabac/cesser-fumer.html', 7 UNION ALL
 SELECT 5256000, '10 ans', 'Ton risque de cancer du poumon est réduit environ de moitié.', 'https://www.canada.ca/fr/sante-canada/services/tabagisme-et-tabac/cesser-fumer.html', 8 UNION ALL
 SELECT 7884000, '15 ans', 'Ton risque de maladie coronarienne est semblable à celui d''une personne qui ne fume pas.', 'https://www.canada.ca/fr/sante-canada/services/tabagisme-et-tabac/cesser-fumer.html', 9
) x WHERE NOT EXISTS (SELECT 1 FROM etapes_sante);
