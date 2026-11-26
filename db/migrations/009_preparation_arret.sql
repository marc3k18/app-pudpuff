-- R21 (version 1.1.0) : date d'arrêt facultative (réglage date_arret, vide par défaut) et cases de préparation.
-- Aucune notification liée à la date. Rejouable.
SET NAMES utf8mb4;
INSERT IGNORE INTO reglages (cle, valeur) VALUES ('date_arret', '');
CREATE TABLE IF NOT EXISTS preparation_arret (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    texte VARCHAR(200) NOT NULL,
    fait TINYINT(1) NOT NULL DEFAULT 0,
    ordre SMALLINT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO preparation_arret (texte, ordre)
SELECT * FROM (SELECT 'Prévenir quelqu''un de confiance' AS t, 1 AS o UNION ALL
               SELECT 'Appeler la ligne J''ARRÊTE', 2 UNION ALL
               SELECT 'Passer voir le pharmacien', 3 UNION ALL
               SELECT 'Choisir quoi faire à la place des 3 cigarettes les plus dures', 4) p
WHERE NOT EXISTS (SELECT 1 FROM preparation_arret);
