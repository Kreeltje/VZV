<?php
// Subtaak (stap van een taak) toevoegen. Vrijwilligers plan je in bij de taak, niet hier.

require '../../includes/auth.php';
require '../../includes/config.php';
require '../../includes/schema.php';
require '../../includes/validatie.php';

$taskId = (int)($_POST['task_id'] ?? 0);

$stmt = $pdo->prepare("SELECT id FROM tasks WHERE id = ?");
$stmt->execute([$taskId]);
if (!$taskId || !$stmt->fetchColumn()) {
    jsonAntwoord(['success' => false, 'message' => 'Geen taak opgegeven.']);
}

$stmt = $pdo->prepare("
    INSERT INTO subtasks
    (
        task_id,
        name,
        required_volunteers,
        notes,
        sort_order
    )
    VALUES
    (
        ?, ?, 0, ?, 0
    )
");

$stmt->execute([
    $taskId,
    veld('name', 255, true, 'Naam'),
    veld('notes', 5000)
]);

zetStap($pdo, $taskId, (int) $pdo->lastInsertId(), max(1, (int) ($_POST['sort_order'] ?? 999)));

jsonAntwoord([
    'success' => true,
    'redirect' => "task.php?id=$taskId"
]);
