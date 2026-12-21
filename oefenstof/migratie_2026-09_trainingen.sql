-- ============================================================
-- Migratie voor de BESTAANDE database (vzvvoe1q_oefenstof).
-- Voer dit eenmalig uit via phpMyAdmin -> SQL-tab.
-- Voegt de mogelijkheid toe om een training samen te stellen (oefeningen +
-- datum) en te delen via een link.
-- ============================================================

CREATE TABLE trainingen (
    id INT AUTO_INCREMENT PRIMARY KEY,
    naam VARCHAR(150) NOT NULL,
    datum DATE NULL,
    trainer_id INT NOT NULL,
    share_token VARCHAR(40) NOT NULL UNIQUE,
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
