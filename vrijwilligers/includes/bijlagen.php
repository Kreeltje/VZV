<?php
// Bijlagen (bestand + databaseregel) verwijderen bij het verwijderen van een taak of subtaak.

function verwijderBijlagen(PDO $pdo, string $kolom, int $id): void
{
    $stmt = $pdo->prepare("SELECT id, stored_filename FROM attachments WHERE $kolom = ?");
    $stmt->execute([$id]);

    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $bijlage) {
        $pad = __DIR__ . '/../uploads/' . basename($bijlage['stored_filename']);
        if (is_file($pad)) unlink($pad);
    }

    $pdo->prepare("DELETE FROM attachments WHERE $kolom = ?")->execute([$id]);
}
