<?php

require '../../includes/auth.php';
require '../../includes/config.php';

$id = (int)($_POST['id'] ?? 0);

if (!$id) {
    jsonAntwoord(['success' => false]);
}

/*
 * Eerst de planning (subtaken én hoofdtaken), daarna de vrijwilliger
 */
$pdo->prepare("DELETE FROM assignments WHERE volunteer_id = ?")->execute([$id]);
$pdo->prepare("DELETE FROM task_assignments WHERE volunteer_id = ?")->execute([$id]);
$pdo->prepare("DELETE FROM volunteers WHERE id = ?")->execute([$id]);

jsonAntwoord(['success' => true]);
