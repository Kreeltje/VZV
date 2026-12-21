<?php
// Kop voor de schermen zonder menu (inloggen, wachtwoord vergeten, account activeren).
// Verwacht $paginaTitel en optioneel $paginaUitleg.
?>
<!DOCTYPE html>
<html lang="nl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title><?= e($paginaTitel) ?> · Vrijwilligersplanning VZV</title>
    <link rel="icon" href="favicon.ico">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Barlow+Condensed:ital,wght@1,800&family=Barlow:wght@400;600;700&display=swap" rel="stylesheet">

    <link href="assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="assets/vendor/bootstrap-icons/bootstrap-icons.min.css" rel="stylesheet">
    <link href="assets/css/vzv.css?v=3" rel="stylesheet">
</head>
<body>

<div class="vzv-los">
    <div class="vzv-los-kaart">
        <div class="vzv-los-kop">
            <img src="assets/img/logo.png" alt="VZV">
            <h1><?= e($paginaTitel) ?></h1>
            <p><?= e($paginaUitleg ?? 'Vrijwilligersplanning') ?></p>
        </div>
        <div class="vzv-los-body">
