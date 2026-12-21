<?php
// Verwerkt "toevoegen aan/verwijderen uit/herschikken in een training" vanaf
// het overzicht, de oefeningpagina en training_samenstellen.php. Het mandje
// zelf leeft alleen in de sessie (nog niet opgeslagen), tot een trainer het
// op training_samenstellen.php een naam + datum geeft en deelt.
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/helpers.php';
vereistLogin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: /index.php');
    exit;
}

checkCsrf();

if (!isset($_SESSION['mandje']) || !is_array($_SESSION['mandje'])) {
    $_SESSION['mandje'] = [];
}

$actie = $_POST['actie'] ?? '';
$oefeningId = (int)($_POST['oefening_id'] ?? 0);

if ($actie === 'toevoegen' && $oefeningId) {
    $_SESSION['mandje'][$oefeningId] = true;
} elseif ($actie === 'verwijderen' && $oefeningId) {
    unset($_SESSION['mandje'][$oefeningId]);
    unset($_SESSION['mandje_trainers'][$oefeningId]);
} elseif ($actie === 'omhoog' && $oefeningId) {
    verplaatsInMandje($oefeningId, -1);
} elseif ($actie === 'omlaag' && $oefeningId) {
    verplaatsInMandje($oefeningId, 1);
} elseif ($actie === 'legen') {
    $_SESSION['mandje'] = [];
    $_SESSION['mandje_trainers'] = [];
    unset($_SESSION['bewerkTrainingId']);
}

$terug = $_POST['terug'] ?? '/index.php';
// Alleen relatieve paden toestaan (geen open redirect naar een andere host).
if (!is_string($terug) || $terug === '' || $terug[0] !== '/' || str_starts_with($terug, '//')) {
    $terug = '/index.php';
}

header('Location: ' . $terug);
exit;
