<?php

require '../../includes/auth.php';
require '../../includes/config.php';

$id = (int)($_POST['id'] ?? 0);

$stmt = $pdo->prepare("
    SELECT *
    FROM attachments
    WHERE id = ?
");

$stmt->execute([$id]);

$file = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$file) {
    jsonAntwoord(['success' => false, 'message' => 'Bijlage niet gevonden.']);
}

$path = __DIR__ . '/../../uploads/' . basename($file['stored_filename']);

if (is_file($path)) {
    unlink($path);
}

$pdo->prepare("DELETE FROM attachments WHERE id = ?")->execute([$id]);

jsonAntwoord(['success' => true]);
