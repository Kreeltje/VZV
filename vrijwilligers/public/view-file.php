<?php

require '../includes/auth.php';
require '../includes/config.php';

$id = (int)($_GET['id'] ?? 0);

$stmt = $pdo->prepare("
    SELECT *
    FROM attachments
    WHERE id = ?
");

$stmt->execute([$id]);

$file = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$file) {
    http_response_code(404);
    die('Bestand niet gevonden');
}

$path = __DIR__ . '/../uploads/' . basename($file['stored_filename']);

if (!is_file($path)) {
    http_response_code(404);
    die('Bestand ontbreekt');
}

// Alleen pdf en gewone afbeeldingen in de browser tonen; al het andere downloaden.
// (Een geüpload HTML- of SVG-bestand zou anders als pagina van deze site kunnen draaien.)
$inline = ['application/pdf', 'image/jpeg', 'image/png', 'image/gif', 'image/webp'];
$toon = in_array($file['mime_type'], $inline, true);

$naam = str_replace(['"', "\r", "\n", '\\'], '', $file['filename']);

header('Content-Type: ' . ($toon ? $file['mime_type'] : 'application/octet-stream'));
header('Content-Disposition: ' . ($toon ? 'inline' : 'attachment')
    . '; filename="' . $naam . '"; filename*=UTF-8\'\'' . rawurlencode($naam));
header('Content-Length: ' . filesize($path));
header('Cache-Control: private, max-age=3600');

readfile($path);
exit;
