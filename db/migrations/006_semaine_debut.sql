-- R01 (version 1.1.0) : vue de la semaine. Premier jour de la semaine (1 : lundi, 0 : dimanche), modifiable dans l'Administration.
-- La limite de la semaine est la somme des objectifs des jours, jamais un nombre écrit en dur. Rejouable.
SET NAMES utf8mb4;
INSERT IGNORE INTO reglages (cle, valeur) VALUES ('semaine_debut', '1');
