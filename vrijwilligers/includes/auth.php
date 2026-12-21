<?php

require_once __DIR__ . '/bootstrap.php';

if (!isset($_SESSION['user_id'])) {

    // API-verzoeken krijgen een foutmelding, pagina's gaan naar het inlogscherm
    if (str_contains($_SERVER['SCRIPT_NAME'] ?? '', '/api/') || str_contains($_SERVER['SCRIPT_NAME'] ?? '', 'ajax-')) {
        jsonAntwoord(['success' => false, 'message' => 'Je bent niet (meer) ingelogd.'], 401);
    }

    header('Location: login.php');
    exit;
}
