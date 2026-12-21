<?php

require '../../includes/auth.php';
require '../../includes/config.php';
require '../../includes/schema.php';
require '../../includes/validatie.php';

$id = (int)($_POST['id'] ?? 0);

$stmt = $pdo->prepare("SELECT task_id FROM subtasks WHERE id = ?");
$stmt->execute([$id]);
$taskId = (int) $stmt->fetchColumn();
if (!$taskId) {
    jsonAntwoord(['success' => false, 'message' => 'Subtaak niet gevonden.']);
}

$stmt = $pdo->prepare("
    UPDATE subtasks
    SET
        name = ?,
        notes = ?
    WHERE id = ?
");

$stmt->execute([
    veld('name', 255, true, 'Naam'),
    veld('notes', 5000),
    $id
]);

zetStap($pdo, $taskId, $id, max(1, (int) ($_POST['sort_order'] ?? 1)));

jsonAntwoord([
    'success' => true,
    'redirect' => "subtask.php?id=$id"
]);
