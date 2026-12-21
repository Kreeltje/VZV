-- ============================================================
-- VZV Voetbal - Oefeningenbank database schema
-- ============================================================

CREATE DATABASE IF NOT EXISTS vzv_oefeningen CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE vzv_oefeningen;

-- Trainers (inlog)
CREATE TABLE trainers (
    id INT AUTO_INCREMENT PRIMARY KEY,
    naam VARCHAR(100) NOT NULL,
    email VARCHAR(150) NOT NULL UNIQUE,
    wachtwoord_hash VARCHAR(255) NOT NULL,
    is_admin TINYINT(1) NOT NULL DEFAULT 0,
    actief TINYINT(1) NOT NULL DEFAULT 1,
    -- Laatst gebruikte filters op het oefeningenoverzicht, zodat een trainer
    -- die opnieuw inlogt meteen zijn/haar eigen team + categorie ziet.
    laatste_team_id INT NULL,
    laatste_categorie_id INT NULL,
    aangemaakt_op DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- Teams (JO8, JO9, JO10, MO12, Senioren 1, etc.)
CREATE TABLE teams (
    id INT AUTO_INCREMENT PRIMARY KEY,
    naam VARCHAR(50) NOT NULL UNIQUE,
    volgorde INT NOT NULL DEFAULT 0
) ENGINE=InnoDB;

-- Categorieën (warming-up, techniek, partijvorm, afwerken, positiespel, conditie...)
CREATE TABLE categorieen (
    id INT AUTO_INCREMENT PRIMARY KEY,
    naam VARCHAR(60) NOT NULL UNIQUE,
    volgorde INT NOT NULL DEFAULT 0
) ENGINE=InnoDB;

-- Oefeningen
CREATE TABLE oefeningen (
    id INT AUTO_INCREMENT PRIMARY KEY,
    titel VARCHAR(150) NOT NULL,
    beschrijving TEXT NULL,
    materiaal VARCHAR(255) NULL,          -- bijv. "8 pionnen, 4 hesjes"
    aantal_spelers VARCHAR(50) NULL,      -- bijv. "6-10"
    categorie_id INT NULL,
    bron_type ENUM('link','upload') NOT NULL DEFAULT 'link',
    bron_url VARCHAR(500) NULL,           -- TikTok/YouTube/Instagram/Facebook link
    bestand_pad VARCHAR(500) NULL,        -- pad naar video in /uploads: het geüploade
                                           -- bestand (bron_type=upload), óf een optionele
                                           -- eigen back-up video bij een link (bron_type=link)
    -- Automatisch gearchiveerde info van de bron-post, opgehaald op het moment
    -- van toevoegen. Blijft zichtbaar/bruikbaar ook als de originele post
    -- (TikTok/Insta/YouTube/Facebook) later verwijderd wordt.
    bron_platform VARCHAR(20) NULL,
    bron_titel VARCHAR(255) NULL,
    bron_auteur VARCHAR(150) NULL,
    bron_thumbnail_pad VARCHAR(500) NULL, -- lokale kopie van de thumbnail, in /uploads/thumbnails
    bron_opgehaald_op DATETIME NULL,
    toegevoegd_door INT NOT NULL,
    aangemaakt_op DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    bijgewerkt_op DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (categorie_id) REFERENCES categorieen(id) ON DELETE SET NULL,
    FOREIGN KEY (toegevoegd_door) REFERENCES trainers(id) ON DELETE CASCADE,
    FULLTEXT KEY ft_zoeken (titel, beschrijving)
) ENGINE=InnoDB;

ALTER TABLE trainers
    ADD FOREIGN KEY (laatste_team_id) REFERENCES teams(id) ON DELETE SET NULL,
    ADD FOREIGN KEY (laatste_categorie_id) REFERENCES categorieen(id) ON DELETE SET NULL;

-- Koppeltabel: welke teams passen bij een oefening (many-to-many)
CREATE TABLE oefening_teams (
    oefening_id INT NOT NULL,
    team_id INT NOT NULL,
    PRIMARY KEY (oefening_id, team_id),
    FOREIGN KEY (oefening_id) REFERENCES oefeningen(id) ON DELETE CASCADE,
    FOREIGN KEY (team_id) REFERENCES teams(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Tags (vrij zoekbare labels, bijv. "1v1", "afronden", "conditie")
CREATE TABLE tags (
    id INT AUTO_INCREMENT PRIMARY KEY,
    naam VARCHAR(40) NOT NULL UNIQUE
) ENGINE=InnoDB;

CREATE TABLE oefening_tags (
    oefening_id INT NOT NULL,
    tag_id INT NOT NULL,
    PRIMARY KEY (oefening_id, tag_id),
    FOREIGN KEY (oefening_id) REFERENCES oefeningen(id) ON DELETE CASCADE,
    FOREIGN KEY (tag_id) REFERENCES tags(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Waardering: trainers kunnen oefeningen een duimpje omhoog geven
CREATE TABLE waarderingen (
    oefening_id INT NOT NULL,
    trainer_id INT NOT NULL,
    aangemaakt_op DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (oefening_id, trainer_id),
    FOREIGN KEY (oefening_id) REFERENCES oefeningen(id) ON DELETE CASCADE,
    FOREIGN KEY (trainer_id) REFERENCES trainers(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Trainingen: een trainer kiest een aantal oefeningen bij elkaar voor een
-- trainingsavond, met een datum (zodat je later kunt terugzoeken wat er op
-- welke datum is gedaan) en kan het geheel delen via een link (met een
-- lange, niet-raadbare token).
CREATE TABLE trainingen (
    id INT AUTO_INCREMENT PRIMARY KEY,
    naam VARCHAR(150) NOT NULL,
    datum DATE NULL,
    trainer_id INT NOT NULL,
    share_token VARCHAR(40) NOT NULL UNIQUE,
    -- Staat de deel-link ook open voor niet-ingelogde bezoekers (bijv. om te
    -- appen naar een assistent-trainer of ouder)? Zo niet, dan is de link
    -- alleen te openen door ingelogde trainers.
    extern_deelbaar TINYINT(1) NOT NULL DEFAULT 0,
    aangemaakt_op DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (trainer_id) REFERENCES trainers(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE training_oefeningen (
    training_id INT NOT NULL,
    oefening_id INT NOT NULL,
    volgorde INT NOT NULL DEFAULT 0,
    PRIMARY KEY (training_id, oefening_id),
    FOREIGN KEY (training_id) REFERENCES trainingen(id) ON DELETE CASCADE,
    FOREIGN KEY (oefening_id) REFERENCES oefeningen(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ============================================================
-- Standaard data
-- ============================================================

INSERT INTO teams (naam, volgorde) VALUES
('JO7',1),('JO8',2),('JO9',3),('JO10',4),('JO11',5),('JO12',6),
('JO13',7),('JO14',8),('JO15',9),('JO16',10),('JO17',11),('JO19',12),
('MO9',13),('MO11',14),('MO13',15),('MO15',16),('MO17',17),
('Senioren',18),('Dames',19);

INSERT INTO categorieen (naam, volgorde) VALUES
('Warming-up',1),
('Techniek',2),
('Passing & trap',3),
('Dribbelen & 1v1',4),
('Afwerken',5),
('Positiespel',6),
('Partijvorm',7),
('Conditie',8),
('Keeperstraining',9),
('Overig',10);

-- Eerste admin-trainer (wachtwoord instellen via wachtwoord-reset of handmatig hashen)
-- Voorbeeld: INSERT INTO trainers (naam, email, wachtwoord_hash, is_admin) VALUES
-- ('Krijn', 'krijn@vzvvoetbal.nl', '$2y$10$voorbeeldhash', 1);
