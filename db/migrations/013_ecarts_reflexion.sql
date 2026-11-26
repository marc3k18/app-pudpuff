-- R28 (version 1.1.0) : « Qu'est-ce qui a pesé hier? », facultatif, sur la carte du lendemain d'un dépassement.
-- Rejouable.
SET NAMES utf8mb4;
ALTER TABLE ecarts ADD COLUMN IF NOT EXISTS declencheur_id INT UNSIGNED NULL, ADD COLUMN IF NOT EXISTS note VARCHAR(200) NULL;
