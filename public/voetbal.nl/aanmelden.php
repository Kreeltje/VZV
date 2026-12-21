<?php
// Serverkant van het aanmeldformulier op /lid/. Praat met Sportlink en geeft JSON terug.
//   GET  ?actie=formulier                         -> captcha + nationaliteiten
//   GET  ?actie=postcode&postcode=..&huisnummer=.. -> adres
//   POST                                          -> aanmelding doorsturen naar Sportlink

$clientid = "RsRgFOzKOz";

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function post($key, $default = '')
{
    return isset($_POST[$key]) && is_string($_POST[$key]) ? trim($_POST[$key]) : $default;
}

function antwoord($data, $status = 200)
{
    http_response_code($status);
    echo json_encode($data);
    exit;
}

function haal($url)
{
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 20);
    curl_setopt($ch, CURLOPT_URL, $url);
    $result = curl_exec($ch);
    $http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ($http === 200 && $result) ? $result : null;
}

function isMinor($date)
{
    if (!$date) return false;
    $dob = DateTime::createFromFormat('Y-m-d', $date);
    if (!$dob) return false;
    return $dob->diff(new DateTime())->y < 18;
}

function buildRemarks()
{
    $lines = [];

    $lines[] = "Automatische incasso akkoord: Ja";
    $lines[] = "Foto toestemming: " . post('foto_toestemming');

    if (post('vorige_club') === 'Ja') {
        $lines[] = "";
        $lines[] = "Vorige / huidige vereniging:";
        $lines[] = "- Naam: " . post('vereniging_naam');
        if (post('vereniging_tot')) $lines[] = "- Lid tot: " . post('vereniging_tot');
        if (post('vereniging_relatie')) $lines[] = "- Relatienummer: " . post('vereniging_relatie');
    }

    if (!empty($_POST['vrijwilligerswerk']) && is_array($_POST['vrijwilligerswerk'])) {
        $lines[] = "";
        $lines[] = "Vrijwilligerswerk:";
        foreach ($_POST['vrijwilligerswerk'] as $v) {
            $lines[] = "- " . trim($v);
        }
    }

    if (post('rekeninghouder')) {
        $lines[] = "";
        $lines[] = "Tenaamstelling rekening:";
        $lines[] = post('rekeninghouder');
    }

    if (post('vrije_opmerking')) {
        $lines[] = "";
        $lines[] = "Opmerking:";
        $lines[] = post('vrije_opmerking');
    }

    return implode("\n", $lines);
}

// --- Aanmelding versturen ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (post('incasso') !== 'ja') {
        antwoord(['ok' => false, 'melding' => 'Geef toestemming voor automatische incasso.'], 422);
    }

    $_POST['bondssporten'] = isMinor(post('geboortedatum')) ? 'SOCCER-VE-AL/SATURDAY' : 'SOCCER-VE-AL/SUNDAY';
    $_POST['competitie'] = 'true';
    $_POST['land'] = 'NL';
    $_POST['opmerkingen'] = buildRemarks();

    $active_fields = [
        "voornaam", "tussenvoegsel", "achternaam", "geslacht", "geboortedatum", "land",
        "nationaliteit", "bondssporten", "straatnaam", "huisnummer", "nummertoevoeging",
        "postcode", "plaats", "mobielnummer", "email", "iban", "competitie", "opmerkingen",
        "captcha", "captchaimagestring"
    ];

    $url = "https://data.sportlink.com/aanmeldenaspirantlid?client_id=" . $clientid;
    foreach ($active_fields as $field) {
        if (post($field) !== '') {
            $url .= "&" . $field . "=" . rawurlencode(post($field));
        }
    }

    $response = json_decode(haal($url) ?? '', true);

    // Alleen als Sportlink echt antwoordt zonder fout is de aanmelding binnen.
    if (!is_array($response) || !empty($response['error'])) {
        antwoord(['ok' => false, 'melding' => 'Verzenden mislukt. Controleer de gegevens en de code, en probeer het opnieuw.'], 502);
    }
    antwoord(['ok' => true]);
}

$actie = $_GET['actie'] ?? '';

// --- Adres opzoeken bij postcode + huisnummer ---
if ($actie === 'postcode') {
    $postcode = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $_GET['postcode'] ?? ''));
    $huisnummer = (int) ($_GET['huisnummer'] ?? 0);

    if (!preg_match('/^[1-9][0-9]{3}[A-Z]{2}$/', $postcode) || $huisnummer < 1) {
        antwoord(['ok' => false], 400);
    }

    $data = json_decode(haal("https://gratis-postcodedata.nl/api/postcode/" . $postcode . "/" . $huisnummer) ?? '', true);
    $row = $data[0] ?? null;
    if (!$row) antwoord(['ok' => false], 404);

    antwoord([
        'ok' => true,
        'straat' => $row['straat'] ?? '',
        'huisnummer' => $row['huisnummer'] ?? '',
        'huisletter' => $row['huisletter'] ?? '',
        'postcode' => $row['postcode'] ?? '',
        'plaats' => $row['plaats'] ?? '',
    ]);
}

// --- Captcha en nationaliteiten voor het formulier ---
if ($actie === 'formulier') {
    $json = json_decode(haal("https://data.sportlink.com/aanmeldenaspirantlid-form?client_id=" . $clientid) ?? '', true);
    $data = $json['gegevens'] ?? null;
    if (!$data) antwoord(['ok' => false], 502);

    antwoord([
        'ok' => true,
        'captcha' => $data['captcha'],
        'captchaimagestring' => $data['captchaimagestring'],
        'nationaliteiten' => array_map(function ($n) {
            return ['value' => $n['value'], 'name' => $n['name'], 'selected' => !empty($n['selected'])];
        }, $data['nationaliteit'] ?? []),
    ]);
}

antwoord(['ok' => false], 400);
