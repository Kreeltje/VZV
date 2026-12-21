<?php
require '../../includes/auth.php';
require '../../includes/config.php';
require '../../includes/bijlagen.php';

$id = (int)($_POST['id'] ?? 0);

if (!$id) {
    jsonAntwoord(['success' => false]);
}

/*
 * Eerst planning en bijlagen verwijderen, daarna de subtaak.
 */
$pdo->prepare("DELETE FROM assignments WHERE subtask_id = ?")->execute([$id]);
verwijderBijlagen($pdo, 'subtask_id', $id);
$pdo->prepare("DELETE FROM subtasks WHERE id = ?")->execute([$id]);

jsonAntwoord(['success' => true]);
