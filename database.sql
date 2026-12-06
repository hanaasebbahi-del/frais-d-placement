-- =====================================================================
-- Script de création de la base "frais_deplacement"
-- À importer dans phpMyAdmin (onglet "Importer")
-- =====================================================================

-- Création de la base (encodage utf8mb4 pour gérer les accents)
CREATE DATABASE IF NOT EXISTS frais_deplacement
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE frais_deplacement;

-- On supprime les anciennes tables (dans l'ordre inverse des dépendances)
-- pour pouvoir réimporter le script autant de fois que nécessaire
SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS justificatifs;
DROP TABLE IF EXISTS frais;
DROP TABLE IF EXISTS missions;
DROP TABLE IF EXISTS categories;
DROP TABLE IF EXISTS utilisateurs;
SET FOREIGN_KEY_CHECKS = 1;

-- ---------------------------------------------------------------------
-- Table UTILISATEURS
-- Un utilisateur a un rôle ; un employé peut être rattaché à un manager
-- (auto-référence sur la même table via id_manager).
-- ---------------------------------------------------------------------
CREATE TABLE utilisateurs (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    nom           VARCHAR(100) NOT NULL,
    email         VARCHAR(150) NOT NULL,
    mot_de_passe  VARCHAR(255) NOT NULL,              -- hash généré par password_hash()
    role          ENUM('admin', 'manager', 'employe') NOT NULL DEFAULT 'employe',
    id_manager    INT UNSIGNED NULL,                  -- manager responsable (pour les employés)
    date_creation DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_utilisateurs_email (email),
    -- Si le manager est supprimé, ses employés n'ont plus de manager (NULL)
    CONSTRAINT fk_utilisateurs_manager FOREIGN KEY (id_manager)
        REFERENCES utilisateurs (id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Table CATEGORIES (transport, hébergement, restauration, autres)
-- ---------------------------------------------------------------------
CREATE TABLE categories (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    nom         VARCHAR(80) NOT NULL,
    description VARCHAR(255) NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_categories_nom (nom)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Table MISSIONS : appartient à un employé
-- Supprimer l'employé supprime ses missions (CASCADE)
-- ---------------------------------------------------------------------
CREATE TABLE missions (
    id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
    id_utilisateur INT UNSIGNED NOT NULL,
    destination    VARCHAR(150) NOT NULL,
    date_debut     DATE NOT NULL,
    date_fin       DATE NOT NULL,
    objectif       TEXT NOT NULL,
    date_creation  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    CONSTRAINT fk_missions_utilisateur FOREIGN KEY (id_utilisateur)
        REFERENCES utilisateurs (id) ON DELETE CASCADE ON UPDATE CASCADE,
    -- La date de fin ne peut pas précéder la date de début
    CONSTRAINT ck_missions_dates CHECK (date_fin >= date_debut)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Table FRAIS : liée à une mission et à une catégorie
-- Le propriétaire du frais est celui de la mission.
-- ---------------------------------------------------------------------
CREATE TABLE frais (
    id                  INT UNSIGNED NOT NULL AUTO_INCREMENT,
    id_mission          INT UNSIGNED NOT NULL,
    id_categorie        INT UNSIGNED NOT NULL,
    montant             DECIMAL(10,2) NOT NULL,
    date_frais          DATE NOT NULL,
    description         VARCHAR(255) NOT NULL,
    statut              ENUM('en_attente', 'valide', 'refuse', 'rembourse')
                        NOT NULL DEFAULT 'en_attente',
    commentaire_manager VARCHAR(500) NULL,            -- motif de validation / refus
    id_validateur       INT UNSIGNED NULL,            -- manager ayant pris la décision
    date_decision       DATETIME NULL,
    date_creation       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    CONSTRAINT fk_frais_mission FOREIGN KEY (id_mission)
        REFERENCES missions (id) ON DELETE CASCADE ON UPDATE CASCADE,
    -- RESTRICT : on ne peut pas supprimer une catégorie encore utilisée
    CONSTRAINT fk_frais_categorie FOREIGN KEY (id_categorie)
        REFERENCES categories (id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_frais_validateur FOREIGN KEY (id_validateur)
        REFERENCES utilisateurs (id) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT ck_frais_montant CHECK (montant > 0)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Table JUSTIFICATIFS : fichiers (factures) rattachés à un frais
-- nom_fichier = nom unique sur le disque ; nom_original = nom d'origine
-- ---------------------------------------------------------------------
CREATE TABLE justificatifs (
    id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
    id_frais     INT UNSIGNED NOT NULL,
    nom_original VARCHAR(255) NOT NULL,
    nom_fichier  VARCHAR(255) NOT NULL,
    type_mime    VARCHAR(100) NOT NULL,
    taille       INT UNSIGNED NOT NULL,               -- en octets
    date_upload  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_justificatifs_fichier (nom_fichier),
    CONSTRAINT fk_justificatifs_frais FOREIGN KEY (id_frais)
        REFERENCES frais (id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

-- =====================================================================
-- DONNÉES DE TEST
-- Tous les comptes ont le mot de passe : password
-- (le hash ci-dessous est le hash bcrypt de "password")
-- =====================================================================

INSERT INTO utilisateurs (id, nom, email, mot_de_passe, role, id_manager) VALUES
(1, 'Karim Alaoui',    'admin@frais.test',    '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'admin',   NULL),
(2, 'Nadia Bennani',   'manager@frais.test',  '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'manager', NULL),
(3, 'Youssef Idrissi', 'youssef@frais.test',  '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'employe', 2),
(4, 'Salma Tazi',      'salma@frais.test',    '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'employe', 2);

INSERT INTO categories (id, nom, description) VALUES
(1, 'Transport',        'Avion, train, taxi, location de voiture, carburant'),
(2, 'Hébergement',      'Hôtel, location'),
(3, 'Restauration',     'Repas pendant la mission'),
(4, 'Autres dépenses',  'Frais divers liés à la mission');

INSERT INTO missions (id, id_utilisateur, destination, date_debut, date_fin, objectif) VALUES
(1, 3, 'Paris',     '2026-09-14', '2026-09-16', 'Réunion avec le client Atlas Conseil'),
(2, 3, 'Lyon',      '2026-10-05', '2026-10-06', 'Formation sur le logiciel de gestion'),
(3, 4, 'Marrakech', '2026-10-12', '2026-10-14', 'Visite du client Sahara Tech'),
(4, 4, 'Tanger',    '2026-11-02', '2026-11-03', 'Salon professionnel');

INSERT INTO frais
(id_mission, id_categorie, montant, date_frais, description, statut, commentaire_manager, id_validateur, date_decision) VALUES
(1, 1, 1850.00, '2026-09-14', 'Billet d''avion aller-retour', 'rembourse', 'Remboursé avec la paie de septembre', 2, '2026-09-25 10:00:00'),
(1, 2, 1260.00, '2026-09-15', 'Hôtel, 2 nuits',               'valide',    'Facture conforme',                      2, '2026-09-20 09:30:00'),
(1, 3,  240.50, '2026-09-15', 'Dîner avec le client',           'refuse',    'Justificatif illisible, merci de le renvoyer', 2, '2026-09-20 09:35:00'),
(2, 1,  420.00, '2026-10-05', 'Train aller-retour',             'en_attente', NULL, NULL, NULL),
(2, 3,   95.00, '2026-10-05', 'Déjeuner pendant la formation',  'en_attente', NULL, NULL, NULL),
(3, 1,  600.00, '2026-10-12', 'Location de voiture',            'valide',    'Validé', 2, '2026-10-20 14:00:00'),
(3, 2,  900.00, '2026-10-13', 'Hôtel, 2 nuits',                 'en_attente', NULL, NULL, NULL),
(4, 4,  150.00, '2026-11-02', 'Frais d''inscription au salon',  'en_attente', NULL, NULL, NULL);