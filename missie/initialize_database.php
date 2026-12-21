<?php
require_once 'config.php';

try {
    // Database aanmaken als deze niet bestaat
    $db->exec("CREATE DATABASE IF NOT EXISTS woordwolk");
    $db->exec("USE woordwolk");

    // Tabellen aanmaken
    $db->exec("
        CREATE TABLE IF NOT EXISTS sessions (
            id INT AUTO_INCREMENT PRIMARY KEY,
            session_code VARCHAR(6) NOT NULL UNIQUE,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )
    ");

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
?>
