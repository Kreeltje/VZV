<?php

require '../../includes/auth.php';
require '../../includes/config.php';
require '../../includes/schema.php';
require '../../includes/validatie.php';

$frequency = in_array($_POST['frequency'] ?? '', FREQUENTIES, true) ? $_POST['frequency'] : 'once';

$stmt = $pdo->prepare("
    INSERT INTO tasks
    (
        name,
        main_task_id,
        required_volunteers,
        frequency,
        start_date,
        location,
        description
    )
    VALUES
    (
        ?, ?, ?, ?, ?, ?, ?
    )
");

$stmt->execute([
    veld('name', 255, true, 'Naam'),
    hoofdtaakVeld($pdo),
    aantalVeld('required_volunteers'),
    $frequency,
    datumVeld('start_date'),
    veld('location'),
    veld('description', 5000)
]);

$id = $pdo->lastInsertId();

jsonAntwoord([
    'success' => true,
    'redirect' => "task.php?id=$id"
]);
