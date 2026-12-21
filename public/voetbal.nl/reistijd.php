<?php
// Reistijd met de auto van Sportpark VZV naar het sportpark van een wedstrijd.
//   reistijd.php?wedstrijd=<wedstrijdcode>  →  {"minuten": 10, "km": 7.9, "adres": "..."}
// Adres uit Sportlink (of de correctielijst in sportpark.php), coördinaten via PDOK (overheid),
// route via OSRM (OpenStreetMap). Alles wordt bewaard: elk adres wordt maar één keer opgezocht.

require __DIR__ . '/sportpark.php';

const VZV = [4.86156, 52.74016]; // lengte, breedte van Sportpark VZV

header('Content-Type: application/json; charset=utf-8');
// Niet in de browser bewaren (de server bewaart het al), zodat een correctie meteen geldt
header('Cache-Control: no-cache');

$code = $_GET['wedstrijd'] ?? '';
if (!preg_match('/^\d{1,12}$/', $code)) {
    http_response_code(400);
    exit('{"fout":"Ongeldige wedstrijd"}');
}

$cache = leesCache();
$park = sportpark($code, $cache);
if (!$park || !$park['adres']) {
    schrijfCache($cache);
    http_response_code(404);
    exit('{"fout":"Geen adres bekend"}');
}
$adres = $park['adres'];

// Reistijd naar dat adres (per adres bewaard)
$reis = $cache['routes'][$adres] ?? null;
if ($reis === null) {
    $punt = coordinaten($adres, $cache);
    if (!$punt) {
        schrijfCache($cache);
        http_response_code(404);
        exit('{"fout":"Adres niet gevonden"}');
    }
    $route = haalJson('https://router.project-osrm.org/route/v1/driving/' . VZV[0] . ',' . VZV[1] . ";{$punt[0]},{$punt[1]}?overview=false");
    $sec = $route['routes'][0]['duration'] ?? null;
    if ($sec === null) {
        schrijfCache($cache);
        http_response_code(502);
        exit('{"fout":"Route niet beschikbaar"}');
    }
    $reis = ['minuten' => (int) ceil($sec / 60), 'km' => round($route['routes'][0]['distance'] / 1000, 1)];
    $cache['routes'][$adres] = $reis;
}

schrijfCache($cache);
echo json_encode($reis + ['adres' => $adres], JSON_UNESCAPED_UNICODE);
