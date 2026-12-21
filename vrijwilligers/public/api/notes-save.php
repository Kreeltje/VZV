<?php
// Slaat de opmerkingen van een taak of subtaak op (vanuit het veld op task.php / subtask.php).

require '../../includes/auth.php';
require '../../includes/config.php';
require '../../includes/schema.php';
require '../../includes/validatie.php';

$id = (int) ($_POST['id'] ?? 0);
$notities = veld('notes', 5000);

$tabel = match ($_POST['soort'] ?? '') {
    'task'    => 'tasks',
    'subtask' => 'subtasks',
    default   => null,
};
if (!$tabel || !$id) {
    jsonAntwoord(['success' => false, 'message' => 'Onbekende taak.']);
}

$pdo->prepare("UPDATE $tabel SET notes = ? WHERE id = ?")->execute([$notities, $id]);

jsonAntwoord(['success' => true]);
