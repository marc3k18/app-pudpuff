-- R25 (version 1.1.0) : une étape obtenue est célébrée sur l'accueil à l'ouverture suivante, une seule fois.
-- Les étapes déjà obtenues avant cette migration sont marquées vues (pas de pluie de cartes); les nouvelles partent à 0.
-- Rejouable : la colonne n'est ajoutée qu'une fois, la valeur par défaut est ensuite remise à 0.
SET NAMES utf8mb4;
ALTER TABLE badges_obtenus ADD COLUMN IF NOT EXISTS vu TINYINT(1) NOT NULL DEFAULT 1;
ALTER TABLE badges_obtenus ALTER COLUMN vu SET DEFAULT 0;
