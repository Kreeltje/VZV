-- Bijlagen bij oefeningen (foto's, pdf's, Office-documenten).
-- De app maakt deze tabel zelf aan (includes/bijlagen.php). Alleen nodig als dat
-- niet mag van de databasegebruiker: dan dit één keer uitvoeren in phpMyAdmin.

CREATE TABLE IF NOT EXISTS oefening_bijlagen (
    id INT AUTO_INCREMENT PRIMARY KEY,
    oefening_id INT NOT NULL,
    bestand_pad VARCHAR(100) NOT NULL,
    naam VARCHAR(200) NOT NULL,
    extensie VARCHAR(10) NOT NULL,
    grootte INT NOT NULL,
    toegevoegd_door INT NULL,
    aangemaakt_op DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (oefening_id) REFERENCES oefeningen(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Oefening zonder video mogelijk maken
ALTER TABLE oefeningen MODIFY bron_type ENUM('link','upload','geen') NOT NULL DEFAULT 'link';
