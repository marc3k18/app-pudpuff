# Migrations de Pu d'Puff!

Le compte `pudpuff`@`localhost` n'a que SELECT, INSERT, UPDATE, DELETE : toute migration se fait en root.

1. Prendre un dump : `umask 077; mariadb-dump --single-transaction pudpuff > /root/pudpuff-AAAAMMJJ.sql`
2. Appliquer : `mariadb pudpuff < db/migrations/NNN_nom.sql`
3. Noter la migration ici.

| Fichier | Appliqué le | Contenu |
|---|---|---|
| 001_etapes_sante.sql | 2026-11-25 | Étapes santé de Santé Canada, avec la source |
| 002_ressources.sql | 2026-11-25 | Adresse J'ARRÊTE vérifiée, avis sur SMAT |
| 003_nom_unique.sql | 2026-11-25 | Nom d'utilisateur unique |
