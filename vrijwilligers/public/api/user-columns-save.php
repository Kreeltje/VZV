<?php
// Bewaart de kolommen (volgorde en zichtbaarheid) van de vrijwilligerslijst voor de ingelogde gebruiker.

require '../../includes/auth.php';
require '../../includes/config.php';
require '../../includes/schema.php';
require '../../includes/vrijwilliger-kolommen.php';

$kolommen = geldigeKolommen((string) ($_POST['kolommen'] ?? ''), true);

$stmt = $pdo->prepare("UPDATE users SET volunteer_columns = ? WHERE id = ?");
$stmt->execute([implode(',', $kolommen), $_SESSION['user_id']]);

jsonAntwoord(['success' => true]);
