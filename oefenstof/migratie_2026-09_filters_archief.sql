-- ============================================================
-- Migratie voor de BESTAANDE database (vzvvoe1q_oefenstof).
-- Voer dit eenmalig uit via phpMyAdmin -> SQL-tab.
-- Voegt kolommen toe voor: filter-onthouden per trainer, en
-- archivering van de bron-post (titel/auteur/thumbnail + optionele
-- eigen back-up video bij een link).
-- ============================================================

ALTER TABLE trainers
    ADD COLUMN laatste_team_id INT NULL AFTER actief,
    ADD COLUMN laatste_categorie_id INT NULL AFTER laatste_team_id,
    ADD FOREIGN KEY (laatste_team_id) REFERENCES teams(id) ON DELETE SET NULL,
    ADD FOREIGN KEY (laatste_categorie_id) REFERENCES categorieen(id) ON DELETE SET NULL;

ALTER TABLE oefeningen
    ADD COLUMN bron_platform VARCHAR(20) NULL AFTER bestand_pad,
    ADD COLUMN bron_titel VARCHAR(255) NULL AFTER bron_platform,
    ADD COLUMN bron_auteur VARCHAR(150) NULL AFTER bron_titel,
    ADD COLUMN bron_thumbnail_pad VARCHAR(500) NULL AFTER bron_auteur,
    ADD COLUMN bron_opgehaald_op DATETIME NULL AFTER bron_thumbnail_pad;
