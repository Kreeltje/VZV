<?php
// Hoofdtaak opslaan: nieuw (id 0) of bestaand
require '../../includes/auth.php';
require '../../includes/config.php';
require '../../includes/schema.php';
require '../../includes/validatie.php';

$id = (int) ($_POST['id'] ?? 0);
$naam = veld('name', 255, true, 'Naam');
$volgorde = max(0, (int) ($_POST['sort_order'] ?? 0));

if ($id) {
    $stmt = $pdo->prepare("UPDATE main_tasks SET name = ?, sort_order = ? WHERE id = ?");
    $stmt->execute([$naam, $volgorde, $id]);
} else {
    $stmt = $pdo->prepare("INSERT INTO main_tasks (name, sort_order) VALUES (?, ?)");
    $stmt->execute([$naam, $volgorde]);
    $id = (int) $pdo->lastInsertId();
}

jsonAntwoord([
    'success' => true,
    'redirect' => "tasks.php#hoofdtaak-$id" // tasks.php klapt deze open en haalt het #-deel weer weg
]);
