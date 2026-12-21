<?php
require '../../includes/auth.php';
require '../../includes/config.php';
require '../../includes/bijlagen.php';

$id = (int)($_POST['id'] ?? 0);

if (!$id) {
    jsonAntwoord(['success' => false]);
}

/*
 * Eerst de bijlagen verwijderen, daarna de subtaak.
 */
verwijderBijlagen($pdo, 'subtask_id', $id);
$pdo->prepare("DELETE FROM subtasks WHERE id = ?")->execute([$id]);

jsonAntwoord(['success' => true]);
