<?php
/**
 * Geeft een bijlage van een oefening. Alleen voor ingelogde trainers, of met
 * de link van een extern gedeelde training waar deze oefening in zit.
 * Foto's en pdf's openen in de browser; Office-bestanden worden gedownload.
 */
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/bijlagen.php';
$db = getDB();
zorgVoorBijlagenTabel($db);

$stmt = $db->prepare('SELECT * FROM oefening_bijlagen WHERE id = ?');
$stmt->execute([(int) ($_GET['id'] ?? 0)]);
$bijlage = $stmt->fetch();

if (!$bijlage) {
    http_response_code(404);
    die('Bijlage niet gevonden.');
}

$mag = huidigeTrainer() !== null;
$token = (string) ($_GET['token'] ?? '');
if (!$mag && $token !== '') {
    $check = $db->prepare('SELECT 1 FROM trainingen t
                           JOIN training_oefeningen tof ON tof.training_id = t.id
                           WHERE t.share_token = ? AND t.extern_deelbaar = 1 AND tof.oefening_id = ?');
    $check->execute([$token, $bijlage['oefening_id']]);
    $mag = (bool) $check->fetch();
}
if (!$mag) vereistLogin();

$pad = UPLOAD_DIR . '/bijlagen/' . basename($bijlage['bestand_pad']);
if (!is_file($pad)) {
    http_response_code(404);
    die('Bijlage niet gevonden.');
}

$soort = BIJLAGE_SOORTEN[$bijlage['extensie']] ?? '';
$inline = in_array($soort, ['afbeelding', 'pdf'], true) && !isset($_GET['download']);

// Bestandsnaam: een eenvoudige versie voor oude browsers en de echte (met é, spaties enz.)
$naam = str_replace(['"', "\r", "\n", '\\'], '', $bijlage['naam']);
$eenvoudig = preg_replace('/[^A-Za-z0-9._ -]/', '_', $naam);

header('Content-Type: ' . (BIJLAGE_MIME[$bijlage['extensie']] ?? 'application/octet-stream'));
header('Content-Length: ' . filesize($pad));
header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . $eenvoudig . '"; filename*=UTF-8\'\'' . rawurlencode($naam));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, max-age=86400');
readfile($pad);
