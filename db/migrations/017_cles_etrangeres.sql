-- R42 (version 1.1.0) : clés étrangères qui protègent l'historique. Rejouable (IF NOT EXISTS).
-- Avant d'appliquer : aucune ligne orpheline (vérifié le 2026-11-26 sur la vraie base et sur une copie).
SET NAMES utf8mb4;
ALTER TABLE cigarettes
    ADD CONSTRAINT fk_cigarettes_declencheur FOREIGN KEY IF NOT EXISTS (declencheur_id) REFERENCES declencheurs (id) ON DELETE RESTRICT,
    ADD CONSTRAINT fk_cigarettes_moment FOREIGN KEY IF NOT EXISTS (moment_id) REFERENCES moments (id) ON DELETE RESTRICT;
ALTER TABLE moments
    ADD CONSTRAINT fk_moments_declencheur FOREIGN KEY IF NOT EXISTS (declencheur_id) REFERENCES declencheurs (id) ON DELETE SET NULL;
ALTER TABLE ecarts
    ADD CONSTRAINT fk_ecarts_declencheur FOREIGN KEY IF NOT EXISTS (declencheur_id) REFERENCES declencheurs (id) ON DELETE SET NULL;
ALTER TABLE badges_obtenus
    ADD CONSTRAINT fk_badges_obtenus_badge FOREIGN KEY IF NOT EXISTS (badge_id) REFERENCES badges (id) ON DELETE CASCADE;
ALTER TABLE cles_acces
    ADD CONSTRAINT fk_cles_acces_compte FOREIGN KEY IF NOT EXISTS (compte_id) REFERENCES comptes (id) ON DELETE CASCADE;
ALTER TABLE periodes_cartouche
    ADD CONSTRAINT fk_periodes_achat FOREIGN KEY IF NOT EXISTS (achat_id) REFERENCES achats (id) ON DELETE SET NULL;
