-- R20 (version 1.1.0) : un plan « quand, alors » d'une ligne par déclencheur, écrit par Marc. Rejouable.
SET NAMES utf8mb4;
ALTER TABLE declencheurs ADD COLUMN IF NOT EXISTS plan VARCHAR(200) NULL;
