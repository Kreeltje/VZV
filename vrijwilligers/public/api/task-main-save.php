<?php
// Alleen de hoofdtaak van een taak wijzigen (snel indelen vanuit het takenoverzicht)
require '../../includes/auth.php';
require '../../includes/config.php';
require '../../includes/schema.php';
require '../../includes/validatie.php';

$id = (int) ($_POST['id'] ?? 0);
if (!$id) {
    jsonAntwoord(['success' => false, 'message' => 'Geen taak opgegeven.']);
}

$pdo->prepare("UPDATE tasks SET main_task_id = ? WHERE id = ?")->execute([hoofdtaakVeld($pdo), $id]);

jsonAntwoord(['success' => true]);
