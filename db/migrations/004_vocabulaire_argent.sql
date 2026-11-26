-- R14 (version 1.1.0) : « dépensé » pour le réel, « économie » pour la comparaison avec la référence. Le mot « sauvé » quitte l'écran.
-- Rejouable : chaque ligne n'est changée que si son texte est encore celui de départ (un texte changé par Marc reste).
-- Appliqué en root : mariadb pudpuff < db/migrations/004_vocabulaire_argent.sql
SET NAMES utf8mb4;
UPDATE badges SET nom = '100 $ d''économie', description = '100 $ d''économie par rapport à avant, depuis le début.'
 WHERE type = 'sauve' AND nom = '100 $ sauvés' AND description = '100 $ de sauvés depuis le début.';
UPDATE badges SET nom = '500 $ d''économie', description = '500 $ d''économie par rapport à avant, depuis le début.'
 WHERE type = 'sauve' AND nom = '500 $ sauvés' AND description = '500 $ de sauvés depuis le début.';
UPDATE phrases SET texte = 'Ta cartouche dure plus longtemps que prévu. Ça, c''est de l''argent qui reste dans tes poches.'
 WHERE contexte = 'cartouche' AND texte = 'Ta cartouche dure plus longtemps que prévu. Ça, c''est de l''argent sauvé.';
