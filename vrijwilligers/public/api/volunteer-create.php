<?php

require '../../includes/auth.php';
require '../../includes/config.php';
require '../../includes/schema.php';
require '../../includes/validatie.php';

$stmt = $pdo->prepare("
    INSERT INTO volunteers
    (
        first_name,
        infix,
        last_name,
        job_title,
        phone,
        email,
        birth_date,
        street,
        house_number,
        postal_code,
        city,
        vog,
        vog_kenmerk,
        vog_certificaat
    )
    VALUES
    (
        ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?
    )
");

$stmt->execute([
    ...naamVelden(),
    netjesFuncties(veld('job_title', 1000)) ?: null,
    telefoonVeld('phone'),
    emailVeld('email'),
    ...adresVelden(),
    ...vogVelden()
]);

$id = $pdo->lastInsertId();

jsonAntwoord([
    'success' => true,
    'redirect' => "volunteer.php?id=$id"
]);
