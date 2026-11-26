# Migrations de Pu d'Puff!

Le compte `pudpuff`@`localhost` n'a que SELECT, INSERT, UPDATE, DELETE : toute migration se fait en root.

0. Version 1.1.0 : chaque migration est rejouable (IF NOT EXISTS, INSERT IGNORE, condition sur le texte de départ) et a d'abord été essayée deux fois sur une copie de la base.
1. Prendre un dump : `umask 077; mariadb-dump --single-transaction pudpuff > /root/pudpuff-AAAAMMJJ.sql`
2. Appliquer : `mariadb pudpuff < db/migrations/NNN_nom.sql`
3. Noter la migration ici.

| Fichier | Appliqué le | Contenu |
|---|---|---|
| 001_etapes_sante.sql | 2026-11-25 | Étapes santé de Santé Canada, avec la source |
| 002_ressources.sql | 2026-11-25 | Adresse J'ARRÊTE vérifiée, avis sur SMAT |
| 003_nom_unique.sql | 2026-11-25 | Nom d'utilisateur unique |
| 004_vocabulaire_argent.sql | 2026-11-25 | R14 : badges et phrase de la cartouche, « économie » au lieu de « sauvé » |
| 005_question_secondes.sql | 2026-11-25 | R31 : réglage question_secondes (puces du déclencheur) |
| 006_semaine_debut.sql | 2026-11-26 | R01 : réglage semaine_debut (1 : lundi) |
| 007_fiches_info.sql | (à la publication) | R19 : table fiches_info, 5 fiches sourcées, inactives |
| 008_plan_declencheur.sql | (à la publication) | R20 : colonne declencheurs.plan |
| 009_preparation_arret.sql | (à la publication) | R21 : réglage date_arret, table preparation_arret |
| 010_ressources_cat.sql | (à la publication) | R23 : centres d'abandon du tabagisme, Cesser en toute confiance |
| 011_badges_vus.sql | (à la publication) | R25 : colonne badges_obtenus.vu |
| 012_badges_nouveaux.sql | (à la publication) | R26 : types baisse et periode, 4 nouvelles étapes |
| 013_ecarts_reflexion.sql | (à la publication) | R28 : colonnes ecarts.declencheur_id et note |
| 014_message_veille.sql | (à la publication) | R24 : réglage msg_veille |
| 015_notif_discret.sql | (à la publication) | R30 : réglage notif_discret |
| 016_theme.sql | (à la publication) | R37 : réglage theme |
| 017_cles_etrangeres.sql | (à la publication) | R42 : 7 clés étrangères (essayée sur une copie de la vraie base) |
| 018_frein_global.sql | (à la publication) | R45 : réglage max_tentatives_global |
