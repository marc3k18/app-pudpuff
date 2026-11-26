-- R19 (version 1.1.0) : fiches « Les aides pour arrêter », information seulement, chacune avec sa source.
-- Insérées INACTIVES (actif = 0) : Marc les relit et les active lui-même dans l'Administration.
-- Aucun dosage, aucune durée de traitement, aucun chiffre de couverture d'assurance, aucun « tu devrais ».
-- Sources relues le 26 novembre 2026 :
--  1 et 2 : Santé Canada, « Quelle est la meilleure façon de cesser de fumer » (date de modification 2026-06-05)
--      et « Quelle est la meilleure façon d'arrêter de fumer ? (Vidéo description) » (2023-03-03) pour l'ordonnance;
--  3 : OMS, communiqué du 2 juillet 2024 sur la ligne directrice de traitement (repris par l'OPS);
--  4 : Cochrane, revue CD013183 (Lindson et collab., 30 septembre 2019);
--  5 : Québec.ca, « Avantages de l'abandon du tabagisme pour la santé » (mise à jour du 29 août 2018).
-- Rejouable : table créée si absente, fiches insérées seulement si la table est vide.
SET NAMES utf8mb4;
CREATE TABLE IF NOT EXISTS fiches_info (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    titre VARCHAR(100) NOT NULL,
    texte VARCHAR(800) NOT NULL,
    source_nom VARCHAR(100) NOT NULL,
    source_url VARCHAR(300) NOT NULL,
    ordre SMALLINT NOT NULL DEFAULT 0,
    actif TINYINT(1) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO fiches_info (titre, texte, source_nom, source_url, ordre, actif)
SELECT * FROM (
 SELECT 'Les produits qui remplacent la nicotine' AS ti,
  'Timbres, gommes, pastilles, inhalateurs et vaporisateurs donnent de petites quantités de nicotine, sans la fumée. Ils peuvent aider à contrôler les envies de fumer et les symptômes de sevrage. Le timbre agit longtemps; la gomme, la pastille, l''inhalateur et le vaporisateur agissent vite, au moment d''une envie. Selon Santé Canada, un timbre combiné à un produit à action brève donne près de 3 fois plus de chances de cesser de fumer. Parles-en à ton pharmacien ou à ton médecin.' AS tx,
  'Santé Canada' AS sn, 'https://www.canada.ca/fr/sante-canada/services/publications/vie-saine/meilleure-facon-cesser-fumer-infographie.html' AS su, 1 AS o, 0 AS a UNION ALL
 SELECT 'Les médicaments sur ordonnance',
  'Il existe des médicaments sans nicotine qui aident à arrêter, comme la varénicline et le bupropion. Ils peuvent aider à contrôler les envies de fumer et les symptômes de sevrage. Ils demandent une ordonnance : seul un professionnel peut dire s''ils te conviennent. Il existe aussi la cytisine, un produit de santé naturel vendu sans ordonnance, qui imite les effets de la nicotine dans le corps. Parles-en à ton pharmacien ou à ton médecin.',
  'Santé Canada', 'https://www.canada.ca/fr/sante-canada/services/publications/vie-saine/meilleure-facon-cesser-fumer-infographie.html', 2, 0 UNION ALL
 SELECT 'Pourquoi combiner',
  'Selon l''Organisation mondiale de la santé, combiner un traitement (produit de remplacement de la nicotine ou médicament) et du soutien (une personne qui t''accompagne, une ligne d''aide, des rencontres) augmente nettement les chances d''arrêter. Les textos, les applis et les programmes en ligne, comme Pu d''Puff!, servent de complément ou d''outil pour se prendre en main, pas de traitement principal. Parles-en à ton pharmacien ou à ton médecin.',
  'Organisation mondiale de la santé (2024)', 'https://www.paho.org/en/news/2-7-2024-who-releases-first-ever-clinical-treatment-guideline-tobacco-cessation-adults', 3, 0 UNION ALL
 SELECT 'Diminuer d''abord, est-ce que ça marche?',
  'Selon une revue Cochrane de 2019 qui regroupe 51 études, diminuer avant d''arrêter donne des chances semblables à un arrêt d''un coup, avec une certitude modérée. La diminution semble mieux réussir avec une aide à action rapide, comme la gomme ou la pastille de nicotine, ou avec la varénicline, et avec du soutien en personne plutôt qu''avec de la documentation seulement. Parles-en à ton pharmacien ou à ton médecin.',
  'Cochrane (2019)', 'https://www.cochrane.org/evidence/CD013183_can-people-stop-smoking-cutting-down-the-amount-they-smoke-first', 4, 0 UNION ALL
 SELECT 'Combien ça coûte?',
  'Certains produits qui peuvent aider à cesser de fumer sont couverts par le régime public d''assurance médicaments du Québec. Si t''as une assurance privée ou collective, vérifie avec ton assureur ce qu''elle couvre. Ton pharmacien peut t''aider à t''y retrouver. Parles-en à ton pharmacien ou à ton médecin.',
  'Gouvernement du Québec', 'https://www.quebec.ca/sante/conseils-et-prevention/saines-habitudes-de-vie/mode-de-vie-sans-tabac/avantages-de-l-abandon-du-tabagisme-pour-la-sante', 5, 0
) f WHERE NOT EXISTS (SELECT 1 FROM fiches_info);
