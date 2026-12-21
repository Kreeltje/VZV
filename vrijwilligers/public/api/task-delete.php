<?php

require '../../includes/auth.php';
require '../../includes/config.php';
require '../../includes/bijlagen.php';

$id = (int)($_POST['id'] ?? 0);

if (!$id) {
    jsonAntwoord(['success' => false]);
}

/*
 * Bij elke subtaak: planning en bijlagen verwijderen.
 */
$stmt = $pdo->prepare("SELECT id FROM subtasks WHERE task_id = ?");
$stmt->execute([$id]);

foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $subtaskId) {
    $pdo->prepare("DELETE FROM assignments WHERE subtask_id = ?")->execute([$subtaskId]);
    verwijderBijlagen($pdo, 'subtask_id', (int)$subtaskId);
}

/*
 * Daarna de subtaken, de planning en bijlagen van de taak zelf, en de taak.
 */
$pdo->prepare("DELETE FROM subtasks WHERE task_id = ?")->execute([$id]);
$pdo->prepare("DELETE FROM task_assignments WHERE task_id = ?")->execute([$id]);
verwijderBijlagen($pdo, 'task_id', $id);
$pdo->prepare("DELETE FROM tasks WHERE id = ?")->execute([$id]);

jsonAntwoord(['success' => true]);
