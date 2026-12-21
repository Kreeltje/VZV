<?php
// Voorgestelde indeling (includes/voorstel-indeling.php) toepassen op taken zonder hoofdtaak
require '../../includes/auth.php';
require '../../includes/config.php';
require '../../includes/schema.php';
require '../../includes/voorstel-indeling.php';

$voorstel = voorstelIndeling($pdo);

// Bestaande hoofdtaken op naam (hoofdletters maken niet uit); ontbrekende aanmaken, achteraan
$hoofdtaakId = [];
foreach (hoofdtaken($pdo) as $h) $hoofdtaakId[indelingSleutel($h['name'])] = (int) $h['id'];
$volgende = (int) $pdo->query("SELECT COALESCE(MAX(sort_order), 0) + 1 FROM main_tasks")->fetchColumn();
$nieuw = $pdo->prepare("INSERT INTO main_tasks (name, sort_order) VALUES (?, ?)");
$zet = $pdo->prepare("UPDATE tasks SET main_task_id = ? WHERE id = ? AND (main_task_id IS NULL OR main_task_id NOT IN (SELECT id FROM main_tasks))");

$aantal = 0;
foreach ($voorstel as $taakId => $naam) {
    $sleutel = indelingSleutel($naam);
    if (!isset($hoofdtaakId[$sleutel])) {
        $nieuw->execute([$naam, $volgende++]);
        $hoofdtaakId[$sleutel] = (int) $pdo->lastInsertId();
    }
    $zet->execute([$hoofdtaakId[$sleutel], $taakId]);
    $aantal += $zet->rowCount();
}

jsonAntwoord(['success' => true, 'aantal' => $aantal]);
