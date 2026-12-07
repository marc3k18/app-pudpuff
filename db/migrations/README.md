# Database migrations

The app account (`pudpuff`@`localhost`) only has `SELECT, INSERT, UPDATE, DELETE`: every migration runs as an
administrator (root over the local socket, never with a password on the command line).

Since version 1.1.0, every migration is replayable (`IF NOT EXISTS`, `INSERT IGNORE`, a condition on the original
text) and is first tried twice on a copy of the database.

1. Take a dump: `umask 077; mariadb-dump --single-transaction pudpuff > pudpuff-YYYYMMDD.sql`
2. Apply: `mariadb pudpuff < db/migrations/NNN_name.sql`
3. Record the migration in the table below.

| File | Applied on | Content |
|---|---|---|
| 001_etapes_sante.sql | 2026-11-25 | Health milestones from Health Canada, with their source |
| 002_ressources.sql | 2026-11-25 | Verified J'ARRÊTE link, note about SMAT |
| 003_nom_unique.sql | 2026-11-25 | Unique user name |
| 004_vocabulaire_argent.sql | 2026-11-25 | R14: badges and carton sentence say "économie" instead of "sauvé" |
| 005_question_secondes.sql | 2026-11-25 | R31: setting question_secondes (trigger chips) |
| 006_semaine_debut.sql | 2026-11-26 | R01: setting semaine_debut (1: Monday) |
| 007_fiches_info.sql | 2026-11-26 | R19: table fiches_info, 5 sourced info cards, inactive |
| 008_plan_declencheur.sql | 2026-11-26 | R20: column declencheurs.plan |
| 009_preparation_arret.sql | 2026-11-26 | R21: setting date_arret, table preparation_arret |
| 010_ressources_cat.sql | 2026-11-26 | R23: quit smoking centres, "Cesser en toute confiance" |
| 011_badges_vus.sql | 2026-11-26 | R25: column badges_obtenus.vu |
| 012_badges_nouveaux.sql | 2026-11-26 | R26: badge types baisse and periode, 4 new milestones |
| 013_ecarts_reflexion.sql | 2026-11-26 | R28: columns ecarts.declencheur_id and note |
| 014_message_veille.sql | 2026-11-26 | R24: setting msg_veille |
| 015_notif_discret.sql | 2026-11-26 | R30: setting notif_discret |
| 016_theme.sql | 2026-11-26 | R37: setting theme |
| 017_cles_etrangeres.sql | 2026-11-26 | R42: 7 foreign keys (tried on a copy of the real database) |
| 018_frein_global.sql | 2026-11-26 | R45: setting max_tentatives_global |
