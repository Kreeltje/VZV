<?php

require '../../includes/auth.php';
require '../../includes/config.php';
require '../../includes/schema.php';
require '../../includes/validatie.php';

$id = (int)($_POST['id'] ?? 0);

$stmt = $pdo->prepare("
    UPDATE volunteers
    SET
        first_name = ?,
        infix = ?,
        last_name = ?,
        job_title = ?,
        phone = ?,
        email = ?,
        birth_date = ?,
        street = ?,
        house_number = ?,
        postal_code = ?,
        city = ?,
        vog = ?,
        vog_kenmerk = ?,
        vog_certificaat = ?,
        active = ?
    WHERE id = ?
");

$stmt->execute([
    ...naamVelden(),
    netjesFuncties(veld('job_title', 1000)) ?: null,
    telefoonVeld('phone'),
    emailVeld('email'),
    ...adresVelden(),
    ...vogVelden(),
    !empty($_POST['active']) ? 1 : 0,
    $id
]);

jsonAntwoord([
    'success' => true,
    'redirect' => "volunteer.php?id=$id"
]);
