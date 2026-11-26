-- Ressources d'aide vérifiées le 2026-11-25 (plan 13.1)
-- quebecsanstabac.ca existe : c'est le portail Québec sans tabac; la page J'ARRÊTE est /jarrete.
-- smat.ca existe : les inscriptions à SMAT sont suspendues pour une durée indéterminée (texte du site).
SET NAMES utf8mb4;
UPDATE ressources SET url = 'https://quebecsanstabac.ca/jarrete', nom = 'Site J''ARRÊTE (Québec sans tabac)' WHERE url = 'https://quebecsanstabac.ca';
UPDATE ressources SET details = 'Messages texte pour t''accompagner pendant l''arrêt. Selon le site, les inscriptions sont suspendues pour l''instant.' WHERE url = 'https://smat.ca';
