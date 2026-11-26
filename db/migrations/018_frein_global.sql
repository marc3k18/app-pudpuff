-- R45 (version 1.1.0) : frein global de la connexion par mot de passe (toutes adresses). Départ : 20. Rejouable.
SET NAMES utf8mb4;
INSERT IGNORE INTO reglages (cle, valeur) VALUES ('max_tentatives_global', '20');
