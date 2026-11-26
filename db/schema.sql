-- Schéma de Pu d'Puff! (MariaDB 12.3, utf8mb4). Appliqué en root : mariadb pudpuff < db/schema.sql
-- Les valeurs de départ (réglages, phrases, formats, badges...) sont dans db/depart.sql.
-- Horodatages en UTC (DATETIME). Jours logiques en DATE. Argent en cents entiers.

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS reglages (
    cle VARCHAR(64) NOT NULL PRIMARY KEY,
    valeur TEXT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Fuseau et heure de changement de journée, avec date d'effet (effet au prochain jour logique). effet NULL : depuis toujours.
CREATE TABLE IF NOT EXISTS fuseaux (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    effet DATE NULL,
    tz VARCHAR(64) NOT NULL,
    coupure_min SMALLINT UNSIGNED NOT NULL,
    cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY u_effet (effet)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS prix_cartouche (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    effet DATE NOT NULL,
    prix_cents INT UNSIGNED NOT NULL,
    UNIQUE KEY u_effet (effet)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS methodes_historique (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    effet DATE NOT NULL,
    methode CHAR(1) NOT NULL,
    params JSON NOT NULL,
    horaire TINYINT(1) NOT NULL DEFAULT 0,
    cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY k_effet (effet, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Une ligne par jour logique, figée une fois la journée terminée (plan 3.2)
CREATE TABLE IF NOT EXISTS plan_jours (
    jour DATE NOT NULL PRIMARY KEY,
    permises SMALLINT UNSIGNED NOT NULL,
    methode CHAR(1) NOT NULL,
    hist_id INT UNSIGNED NOT NULL,
    k INT UNSIGNED NOT NULL DEFAULT 0,
    reference SMALLINT UNSIGNED NOT NULL,
    prix_cents INT UNSIGNED NULL,
    nb_cigs INT UNSIGNED NULL,
    pause TINYINT(1) NOT NULL DEFAULT 0,
    prolongation TINYINT(1) NOT NULL DEFAULT 0,
    horaire TINYINT(1) NOT NULL DEFAULT 0,
    intervalle_min SMALLINT UNSIGNED NULL,
    termine TINYINT(1) NOT NULL DEFAULT 0,
    zero_confirme TINYINT(1) NOT NULL DEFAULT 0,
    cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS pauses (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    debut DATE NOT NULL,
    fin DATE NULL,
    cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Écart (jour où fumées > permises) et décision prise le lendemain
CREATE TABLE IF NOT EXISTS ecarts (
    jour DATE NOT NULL PRIMARY KEY,
    decision ENUM('continuer','rester') NULL,
    jours SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    decide_le DATETIME NULL,
    declencheur_id INT UNSIGNED NULL,
    note VARCHAR(200) NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS declencheurs (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    nom VARCHAR(60) NOT NULL,
    actif TINYINT(1) NOT NULL DEFAULT 1,
    ordre SMALLINT NOT NULL DEFAULT 0,
    plan VARCHAR(200) NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS moments (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    nom VARCHAR(60) NOT NULL,
    quantite SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    difficulte TINYINT UNSIGNED NOT NULL DEFAULT 3,
    ordre SMALLINT NOT NULL DEFAULT 0,
    declencheur_id INT UNSIGNED NULL,
    actif TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cigarettes (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    uuid CHAR(36) NOT NULL,
    ts DATETIME NOT NULL,
    jour DATE NOT NULL,
    declencheur_id INT UNSIGNED NULL,
    moment_id INT UNSIGNED NULL,
    avant_temps TINYINT(1) NOT NULL DEFAULT 0,
    hors_plan TINYINT(1) NOT NULL DEFAULT 0,
    supprimee TINYINT(1) NOT NULL DEFAULT 0,
    apres_coup TINYINT(1) NOT NULL DEFAULT 0,
    cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY u_uuid (uuid),
    KEY k_jour (jour, supprimee),
    KEY k_ts (ts)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS envies (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    uuid CHAR(36) NOT NULL,
    ts DATETIME NOT NULL,
    jour DATE NOT NULL,
    origine ENUM('bouton','minuteur') NOT NULL,
    resultat ENUM('en_cours','resistee','pas_resistee','abandonnee') NOT NULL,
    cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY u_uuid (uuid),
    KEY k_jour (jour)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Heures de l'horaire planifié déplacées pour un jour (ce jour seulement)
CREATE TABLE IF NOT EXISTS horaire_jour (
    jour DATE NOT NULL,
    idx SMALLINT UNSIGNED NOT NULL,
    minute SMALLINT UNSIGNED NOT NULL,
    PRIMARY KEY (jour, idx)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS formats_achat (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    nom VARCHAR(60) NOT NULL,
    nb_cigs SMALLINT UNSIGNED NOT NULL,
    prix_cents INT UNSIGNED NULL,
    ouvre_decompte TINYINT(1) NOT NULL DEFAULT 0,
    actif TINYINT(1) NOT NULL DEFAULT 1,
    ordre SMALLINT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS achats (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    jour DATE NOT NULL,
    format_id INT UNSIGNED NULL,
    nom_format VARCHAR(60) NOT NULL,
    quantite SMALLINT UNSIGNED NOT NULL,
    prix_total_cents INT UNSIGNED NOT NULL,
    nb_cigs INT UNSIGNED NOT NULL,
    cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY k_jour (jour, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ajustements_stock (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    jour DATE NOT NULL,
    delta INT NOT NULL,
    note VARCHAR(120) NULL,
    cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS periodes_cartouche (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    achat_id INT UNSIGNED NULL,
    jour1 DATE NOT NULL,
    budget INT UNSIGNED NOT NULL,
    duree SMALLINT UNSIGNED NOT NULL,
    date_cible DATE NOT NULL,
    jours_pause SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    ferme_le DATE NULL,
    cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY k_jour1 (jour1, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS phrases (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    contexte VARCHAR(20) NOT NULL,
    texte VARCHAR(300) NOT NULL,
    actif TINYINT(1) NOT NULL DEFAULT 1,
    KEY k_contexte (contexte, actif)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS trucs (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    texte VARCHAR(200) NOT NULL,
    actif TINYINT(1) NOT NULL DEFAULT 1,
    ordre SMALLINT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS badges (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    type ENUM('serie','cartouche','sauve','palier','zero','baisse','periode') NOT NULL,
    nom VARCHAR(80) NOT NULL,
    description VARCHAR(200) NOT NULL,
    seuil INT NOT NULL DEFAULT 0,
    actif TINYINT(1) NOT NULL DEFAULT 1,
    ordre SMALLINT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS badges_obtenus (
    badge_id INT UNSIGNED NOT NULL PRIMARY KEY,
    jour DATE NOT NULL,
    obtenu_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    vu TINYINT(1) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS etapes_sante (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    delai_minutes INT UNSIGNED NOT NULL,
    delai_texte VARCHAR(60) NOT NULL,
    texte VARCHAR(400) NOT NULL,
    source_url VARCHAR(300) NOT NULL,
    ordre SMALLINT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ressources (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    nom VARCHAR(100) NOT NULL,
    telephone VARCHAR(30) NULL,
    url VARCHAR(300) NULL,
    details VARCHAR(400) NULL,
    ordre SMALLINT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS objectif_epargne (
    id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
    nom VARCHAR(100) NOT NULL,
    montant_cents INT UNSIGNED NOT NULL,
    actif TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS comptes (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    nom VARCHAR(60) NOT NULL,
    mdp_hash VARCHAR(255) NULL,
    session_v INT UNSIGNED NOT NULL DEFAULT 1,
    cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY u_nom (nom)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cles_acces (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    compte_id INT UNSIGNED NOT NULL,
    cred_id VARCHAR(255) NOT NULL,
    public_key TEXT NOT NULL,
    alg SMALLINT NOT NULL,
    sign_count INT UNSIGNED NOT NULL DEFAULT 0,
    nom VARCHAR(80) NOT NULL,
    cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    utilise_le DATETIME NULL,
    UNIQUE KEY u_cred (cred_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Liens d'accès à usage unique (création du compte, dépannage). Seul le hachage du jeton est gardé.
CREATE TABLE IF NOT EXISTS liens_acces (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    hash CHAR(64) NOT NULL,
    expire_le DATETIME NOT NULL,
    utilise_le DATETIME NULL,
    cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY u_hash (hash)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tentatives (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    ip VARCHAR(45) NOT NULL,
    ok TINYINT(1) NOT NULL,
    ts DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY k_ip (ip, ts)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS abonnements_push (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    hash CHAR(64) NOT NULL,
    endpoint VARCHAR(1000) NOT NULL,
    p256dh VARCHAR(120) NOT NULL,
    auth VARCHAR(60) NOT NULL,
    cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY u_hash (hash)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Chaque envoi de notification; la clé unique empêche les doublons (type, jour, détail)
CREATE TABLE IF NOT EXISTS notifications_envois (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    type VARCHAR(20) NOT NULL,
    jour DATE NOT NULL,
    cle VARCHAR(80) NOT NULL,
    envoye_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY u_cle (cle)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Fiches « Les aides pour arrêter » (R19) : information seulement, chacune avec sa source. Actives seulement une fois relues par Marc.
CREATE TABLE IF NOT EXISTS fiches_info (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    titre VARCHAR(100) NOT NULL,
    texte VARCHAR(800) NOT NULL,
    source_nom VARCHAR(100) NOT NULL,
    source_url VARCHAR(300) NOT NULL,
    ordre SMALLINT NOT NULL DEFAULT 0,
    actif TINYINT(1) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Cases de préparation à l'arrêt (R21), modifiables dans l'Administration.
CREATE TABLE IF NOT EXISTS preparation_arret (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    texte VARCHAR(200) NOT NULL,
    fait TINYINT(1) NOT NULL DEFAULT 0,
    ordre SMALLINT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- R42 : clés étrangères (mêmes définitions que db/migrations/017_cles_etrangeres.sql)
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
