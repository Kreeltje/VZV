<?php
// Aan- of afmelden voor pushmeldingen bij afgelastingen van een team (vanaf de teampagina).
// POST (JSON): { endpoint, keys: { p256dh, auth }, team: "<slug>", actie: "aan" | "uit" }
// Bij aanmelden volgt meteen een bevestiging als pushmelding: zo is direct te zien of het werkt.

require __DIR__ . '/webpush.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function antwoord(int $status, array $data) {
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') antwoord(405, ['fout' => 'Alleen POST']);

// Alleen vanaf de eigen site
$herkomst = $_SERVER['HTTP_ORIGIN'] ?? '';
if ($herkomst && parse_url($herkomst, PHP_URL_HOST) !== ($_SERVER['HTTP_HOST'] ?? '')) antwoord(403, ['fout' => 'Niet toegestaan']);

$in = json_decode((string) file_get_contents('php://input', false, null, 0, 10000), true);
$endpoint = (string) ($in['endpoint'] ?? '');
$p256dh = (string) ($in['keys']['p256dh'] ?? '');
$auth = (string) ($in['keys']['auth'] ?? '');
$slug = (string) ($in['team'] ?? '');
$aan = ($in['actie'] ?? '') === 'aan';

if (strlen($endpoint) > 1000 || !pushDienstToegestaan($endpoint)) antwoord(400, ['fout' => 'Onbekende pushdienst']);
if (!preg_match('/^[A-Za-z0-9_-]{80,100}$/', $p256dh) || !preg_match('/^[A-Za-z0-9_-]{20,30}$/', $auth)) antwoord(400, ['fout' => 'Ongeldige sleutels']);

$teams = json_decode((string) @file_get_contents(dirname(__DIR__) . '/cache/teams.json'), true) ?: [];
$teamnaam = null;
foreach ($teams as $t) if (($t['slug'] ?? '') === $slug) $teamnaam = $t['teamnaam'];
if ($teamnaam === null) antwoord(400, ['fout' => 'Onbekend team']);

$sleutel = hash('sha256', $endpoint);
$gelukt = wijzigAbonnees(function (array &$abonnees) use ($sleutel, $endpoint, $p256dh, $auth, $slug, $aan) {
    if ($aan) {
        if (!isset($abonnees[$sleutel]) && count($abonnees) >= 20000) return false;
        $huidig = $abonnees[$sleutel]['teams'] ?? [];
        $abonnees[$sleutel] = [
            'endpoint' => $endpoint,
            'p256dh' => $p256dh,
            'auth' => $auth,
            'teams' => array_values(array_unique([...$huidig, $slug])),
            'sinds' => $abonnees[$sleutel]['sinds'] ?? date('c'),
        ];
    } elseif (isset($abonnees[$sleutel])) {
        $abonnees[$sleutel]['teams'] = array_values(array_diff($abonnees[$sleutel]['teams'], [$slug]));
        if (!$abonnees[$sleutel]['teams']) unset($abonnees[$sleutel]);
    }
    return true;
});
if (!$gelukt) antwoord(503, ['fout' => 'Aanmelden lukt nu niet']);

if ($aan) {
    $status = stuurPush(['endpoint' => $endpoint, 'p256dh' => $p256dh, 'auth' => $auth], [
        'titel' => "Meldingen voor $teamnaam staan aan",
        'tekst' => 'Wordt er een wedstrijd van dit team afgelast, dan hoor je het hier meteen.',
        'url' => '/teams/?team=' . rawurlencode($slug),
        'tag' => 'aanmelding-' . $slug,
    ]);
    antwoord(200, ['ok' => true, 'bevestiging' => $status >= 200 && $status < 300]);
}
antwoord(200, ['ok' => true]);
