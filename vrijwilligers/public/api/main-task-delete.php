<?php
// Hoofdtaak verwijderen. De taken erin blijven bestaan (zonder hoofdtaak).
require '../../includes/auth.php';
require '../../includes/config.php';
require '../../includes/schema.php';

$id = (int) ($_POST['id'] ?? 0);

if (!$id) {
    jsonAntwoord(['success' => false]);
}

$pdo->prepare("UPDATE tasks SET main_task_id = NULL WHERE main_task_id = ?")->execute([$id]);
$pdo->prepare("DELETE FROM main_tasks WHERE id = ?")->execute([$id]);

jsonAntwoord(['success' => true]);
