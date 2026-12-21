<?php

require '../../includes/auth.php';
require '../../includes/config.php';
require '../../includes/schema.php';
require '../../includes/validatie.php';

$id = (int)($_POST['id'] ?? 0);

$frequency = in_array($_POST['frequency'] ?? '', FREQUENTIES, true) ? $_POST['frequency'] : 'once';

$stmt = $pdo->prepare("
    UPDATE tasks
    SET
        name = ?,
        main_task_id = ?,
        required_volunteers = ?,
        frequency = ?,
        start_date = ?,
        location = ?,
        description = ?
    WHERE id = ?
");

$stmt->execute([
    veld('name', 255, true, 'Naam'),
    hoofdtaakVeld($pdo),
    aantalVeld('required_volunteers'),
    $frequency,
    datumVeld('start_date'),
    veld('location'),
    veld('description', 5000),
    $id
]);

jsonAntwoord([
    'success' => true,
    'redirect' => "task.php?id=$id"
]);
