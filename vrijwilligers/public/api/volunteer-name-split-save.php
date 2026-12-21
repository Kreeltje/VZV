<?php
// Slaat de gesplitste namen van volunteer-name-split.php op.

require '../../includes/auth.php';
require '../../includes/config.php';
require '../../includes/schema.php';

$rijen = json_decode($_POST['rijen'] ?? '[]', true);
if (!is_array($rijen)) {
    jsonAntwoord(['success' => false, 'message' => 'Er ging iets mis met de gegevens.']);
}

$opslaan = $pdo->prepare("UPDATE volunteers SET first_name = ?, infix = ?, last_name = ? WHERE id = ?");
$opgeslagen = 0;

foreach ($rijen as $rij) {
    if (!is_array($rij)) continue;
    $schoon = fn($w, $max) => mb_substr(trim(preg_replace('/\s+/u', ' ', (string) $w)), 0, $max);
    $voornaam = $schoon($rij['voornaam'] ?? '', 100);
    $tussenvoegsel = mb_strtolower($schoon($rij['tussenvoegsel'] ?? '', 30));
    $achternaam = $schoon($rij['achternaam'] ?? '', 150);
    if ($voornaam === '' && $achternaam === '') continue; // leeg gelaten: niets veranderen

    $opslaan->execute([
        $voornaam ?: null, $tussenvoegsel ?: null, $achternaam ?: null,
        (int) ($rij['id'] ?? 0),
    ]);
    $opgeslagen += $opslaan->rowCount() > 0 ? 1 : 0;
}

jsonAntwoord(['success' => true, 'opgeslagen' => $opgeslagen]);
