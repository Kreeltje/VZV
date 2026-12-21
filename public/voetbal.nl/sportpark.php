<?php
// Sportpark van een wedstrijd, gedeeld door reistijd.php en route.php.
// Het adres komt uit Sportlink; dat klopt niet altijd, daarom eerst de correctielijst
// sportparken.json (naam van het sportpark zoals Sportlink hem noemt => juist adres).
// Die lijst gebruikt de site ook zelf voor de routeknoppen.

define('SPORTPARK_CORRECTIES', json_decode(@file_get_contents(__DIR__ . '/sportparken.json') ?: '{}', true) ?: []);

const SPORTLINK_CLIENT = 'RsRgFOzKOz';
const SPORTPARK_CACHE = __DIR__ . '/cache/reistijden.json';

function leesCache(): array
{
    $cache = file_exists(SPORTPARK_CACHE) ? (json_decode(file_get_contents(SPORTPARK_CACHE), true) ?: []) : [];
    // Oude onderdelen (vóór de correctielijst) niet meer gebruiken
    unset($cache['wedstrijden'], $cache['adressen'], $cache['bestemmingen'], $cache['sportparken']);
    return $cache + ['parken' => [], 'routes' => [], 'punten' => []];
}

function schrijfCache(array $cache): void
{
    if (!is_dir(dirname(SPORTPARK_CACHE))) @mkdir(dirname(SPORTPARK_CACHE), 0755, true);
    file_put_contents(SPORTPARK_CACHE, json_encode($cache, JSON_UNESCAPED_UNICODE), LOCK_EX);
}

function haalJson(string $url): ?array
{
    $context = stream_context_create(['http' => ['timeout' => 8, 'header' => "User-Agent: vzvvoetbal.nl\r\n"]]);
    $json = @file_get_contents($url, false, $context);
    return $json === false ? null : json_decode($json, true);
}

// [lengte, breedte] van een adres via PDOK (overheid), of null. Per adres bewaard.
// Kaarten-apps zoeken op naam soms een heel ander sportpark ("Sportpark De Meer" → Amsterdam),
// met coördinaten kan dat niet misgaan.
function coordinaten(string $adres, array &$cache): ?array
{
    if (isset($cache['punten'][$adres])) return $cache['punten'][$adres];
    // "Voorpolderweg 2C 1746BA Dirkshorn" → zoek op straat + postcode, dat is het nauwkeurigst
    $zoek = preg_replace('/^(.*?\b\d{4}\s?[A-Z]{2})\b.*$/i', '$1', $adres);
    $pdok = haalJson('https://api.pdok.nl/bzk/locatieserver/search/v3_1/free?rows=1&fl=centroide_ll&q=' . urlencode($zoek));
    $punt = $pdok['response']['docs'][0]['centroide_ll'] ?? '';
    if (!preg_match('/POINT\(([\d.]+) ([\d.]+)\)/', $punt, $m)) return null;
    return $cache['punten'][$adres] = [(float) $m[1], (float) $m[2]];
}

// ['naam' => 'Sportpark Dirkshorn', 'plaats' => 'Dirkshorn', 'adres' => 'Voorpolderweg 2C 1746BA Dirkshorn'], of null
function sportpark(string $code, array &$cache): ?array
{
    $park = $cache['parken'][$code] ?? null;
    if ($park === null) {
        $context = stream_context_create(['http' => ['timeout' => 8]]);
        $json = @file_get_contents('https://data.sportlink.com/wedstrijd-informatie?client_id=' . SPORTLINK_CLIENT . "&wedstrijdcode=$code", false, $context);
        $acc = $json === false ? null : (json_decode($json, true)['accommodatie'] ?? null);
        if (!$acc || (empty($acc['straat']) && empty($acc['naam']))) return null;
        $park = [
            'naam' => trim($acc['naam'] ?? ''),
            // "1746AV DIRKSHORN" → "Dirkshorn"
            'plaats' => ucwords(mb_strtolower(trim(preg_replace('/^\d{4}\s?[A-Z]{2}\s+/i', '', $acc['plaats'] ?? '')))),
            'adres' => trim(($acc['straat'] ?? '') . ' ' . ($acc['plaats'] ?? '')),
        ];
        $cache['parken'][$code] = $park;
    }
    // Correctie pas hier toepassen, zodat een nieuwe correctie ook voor bewaarde wedstrijden geldt
    $park['gecorrigeerd'] = isset(SPORTPARK_CORRECTIES[$park['naam']]);
    if ($park['gecorrigeerd']) $park['adres'] = SPORTPARK_CORRECTIES[$park['naam']];
    return $park;
}
