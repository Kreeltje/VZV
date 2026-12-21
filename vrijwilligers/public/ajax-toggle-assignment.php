<?php

require '../includes/auth.php';
require '../includes/config.php';

$volunteerId = (int)$_POST['volunteer_id'];
$checked = (int)$_POST['checked'];

// Vrijwilligers plan je alleen in bij een taak (niet bij een hoofdtaak of subtaak)
if (!empty($_POST['task_id'])) {

    $taskId = (int)$_POST['task_id'];

    if ($checked) {

        $stmt = $pdo->prepare("
            INSERT IGNORE INTO task_assignments
            (
                task_id,
                volunteer_id
            )
            VALUES
            (
                ?,
                ?
            )
        ");

        $stmt->execute([
            $taskId,
            $volunteerId
        ]);

    } else {

        $stmt = $pdo->prepare("
            DELETE
            FROM task_assignments
            WHERE task_id = ?
              AND volunteer_id = ?
        ");

        $stmt->execute([
            $taskId,
            $volunteerId
        ]);

    }

} else {
    jsonAntwoord(['success' => false, 'message' => 'Vrijwilligers plan je in bij een taak.']);
}

header('Content-Type: application/json');

echo json_encode([
    'success' => true
]);