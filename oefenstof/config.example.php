<?php
// ============================================================
// Kopieer dit bestand naar config.php en vul je eigen gegevens in.
// config.php NIET uploaden naar een publieke Git-repo!
// ============================================================

// Database
define('DB_HOST', 'localhost');
define('DB_NAME', 'vzv_oefeningen');
define('DB_USER', 'jouw_db_gebruiker');
define('DB_PASS', 'jouw_db_wachtwoord');

// Uploads
define('UPLOAD_DIR', __DIR__ . '/uploads');       // fysieke map op de server
define('UPLOAD_URL', '/uploads');                  // publieke URL-pad
define('MAX_UPLOAD_MB', 100);                       // max. video grootte in MB
define('TOEGESTANE_EXTENSIES', ['mp4', 'mov', 'webm']);

// Sessie / beveiliging
define('SITE_NAAM', 'VZV Oefeningenbank');
define('SITE_URL', 'https://oefenstof.vzvvoetbal.nl');

// Alleen ingelogde trainers mogen registreren? Zo niet, maak accounts handmatig aan via de admin.
define('OPEN_REGISTRATIE', false);
