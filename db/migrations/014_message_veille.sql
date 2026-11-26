-- R24 (version 1.1.0) : messages calculés à partir des vrais résultats. Le réglage msg_veille garde la clé du message
-- d'hier et d'aujourd'hui, pour ne pas montrer le même message deux jours de suite. État interne, pas dans l'Administration.
SET NAMES utf8mb4;
INSERT IGNORE INTO reglages (cle, valeur) VALUES ('msg_veille', '');
