<?php
try {
    // Databaseverbinding
    $db = new PDO("mysql:host=localhost;charset=utf8", "vzvvoe1q_missie", "PZCzRPN2ZqO#");
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // Database aanmaken als deze niet bestaat
    $dbName = "vzvvoe1q_missie";
    $db->exec("CREATE DATABASE IF NOT EXISTS $dbName");
    $db->exec("USE $dbName");

    // Tabel `sessions` aanmaken als deze niet bestaat
    $db->exec("
        CREATE TABLE IF NOT EXISTS sessions (
            id INT AUTO_INCREMENT PRIMARY KEY,
            session_code VARCHAR(6) NOT NULL UNIQUE,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )
    ");

    // Tabel `word_entries` aanmaken als deze niet bestaat
    $db->exec("
        CREATE TABLE IF NOT EXISTS word_entries (
            id INT AUTO_INCREMENT PRIMARY KEY,
            word VARCHAR(255) NOT NULL,
            frequency INT DEFAULT 1,
            connection_type ENUM('lid', 'vrijwilliger', 'ouder/verzorger', 'supporter') NOT NULL,
            session_id INT NOT NULL,
            FOREIGN KEY (session_id) REFERENCES sessions(id),
            UNIQUE(word, session_id)
        )
    ");

    echo "Database en tabellen zijn succesvol geconfigureerd!";
} catch (Exception $e) {
    echo "Fout bij het configureren van de database: " . $e->getMessage();
}
