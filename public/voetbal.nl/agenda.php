<?php
// Agenda-abonnement (iCalendar) met alle wedstrijden van het seizoen.
//   agenda.php              alle VZV-teams
//   agenda.php?team=<slug>  één team
// Agenda-apps halen dit zelf periodiek opnieuw op, dus wijzigingen komen vanzelf door.
// Afgelaste wedstrijden blijven staan met "AFGELAST" ervoor.

$client_id = "RsRgFOzKOz";
$cacheDir = __DIR__ . '/cache';
const MAX_LEEFTIJD = 3600;
// Afgelastingen vaker verversen: die moeten zo snel mogelijk in de agenda staan
const MAX_LEEFTIJD_AFGELAST = 300;

if (!is_dir($cacheDir)) @mkdir($cacheDir, 0755, true);

// Haal een Sportlink-lijst op, of gebruik de cache als die nog vers genoeg is
function lijst($bestand, $url, $maxLeeftijd = MAX_LEEFTIJD) {
    if (file_exists($bestand) && time() - filemtime($bestand) < $maxLeeftijd) {
        return json_decode(file_get_contents($bestand), true) ?: [];
    }
    $json = @file_get_contents($url);
    if ($json !== false && is_array(json_decode($json, true))) {
        file_put_contents($bestand, $json, LOCK_EX);
        return json_decode($json, true);
    }
    // Sportlink niet bereikbaar: oude gegevens gebruiken
    return file_exists($bestand) ? (json_decode(file_get_contents($bestand), true) ?: []) : [];
}

$programma = lijst($cacheDir . '/agenda-programma.json', "https://data.sportlink.com/programma?client_id=$client_id&aantaldagen=400&aantalregels=1000");
$afgelast = lijst($cacheDir . '/agenda-afgelast.json', "https://data.sportlink.com/afgelastingen?client_id=$client_id&aantaldagen=400", MAX_LEEFTIJD_AFGELAST);

// Zaalvoetbal van ZVV VZV (SZVV); "VZV 1" in de zaal is een ander team dan VZV 1 op het veld
require_once __DIR__ . '/zaalvoetbal.php';
$zaalvoetbal = zaalvoetbalWedstrijden($cacheDir);

// Optioneel filteren op één team
$teamnaam = null;
$zaalvoetbalTeam = false;
$slug = isset($_GET['team']) ? (string) $_GET['team'] : '';
if (strpos($slug, 'zaal-') === 0) {
    foreach ($zaalvoetbal as $w) {
        foreach ([$w['thuisteam'], $w['uitteam']] as $naam) if (zaalvoetbalSlug($naam) === $slug) $teamnaam = $naam;
    }
    $zaalvoetbalTeam = true;
    if ($teamnaam === null) {
        // Buiten het zaalseizoen staat het team even niet in de lijst. Geef dan een lege agenda
        // (geen 404), anders kan Google Agenda het abonnement weggooien. "zaal-vzv-vr-1" -> "VZV Vr 1"
        if (!preg_match('/^zaal-vzv(-[a-z0-9]+){1,3}$/', $slug)) {
            http_response_code(404);
            exit('Onbekend team');
        }
        $teamnaam = 'VZV ' . implode(' ', array_map(fn($d) => preg_match('/^o\d+$/', $d) ? strtoupper($d) : ucfirst($d), explode('-', substr($slug, 9))));
    }
} elseif ($slug !== '') {
    $teams = file_exists($cacheDir . '/teams.json') ? json_decode(file_get_contents($cacheDir . '/teams.json'), true) : [];
    foreach ($teams ?: [] as $t) {
        if ($t['slug'] === $slug) $teamnaam = $t['teamnaam'];
    }
    // Teams die alleen in de zaalcompetitie spelen (niet in Sportlink), zoals de site ze ook toont
    if ($teamnaam === null) {
        require_once __DIR__ . '/zaal.php';
        foreach (zaalWedstrijden($cacheDir) as $w) {
            foreach ([$w['thuisteam'] ?? '', $w['uitteam'] ?? ''] as $naam) {
                if (trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($naam)), '-') === $slug) $teamnaam = $naam;
            }
        }
    }
    if ($teamnaam === null) {
        // Team (nu) niet in de lijsten, bijvoorbeeld een zaalteam buiten de wintercompetitie:
        // lege agenda in plaats van 404, zodat het abonnement blijft bestaan
        if (!preg_match('/^vzv(-[a-z0-9]+){1,3}$/', $slug)) {
            http_response_code(404);
            exit('Onbekend team');
        }
        $teamnaam = 'VZV ' . strtoupper(substr($slug, 4));
    }
}

// Bijhouden wanneer Google Agenda (of een andere agenda-app) een agenda ophaalt: alleen het team,
// de soort app en het tijdstip, geen IP-adressen. Zo is te zien of een abonnement echt wordt opgehaald.
$app = $_SERVER['HTTP_USER_AGENT'] ?? '';
$soortApp = preg_match('/Google/i', $app) ? 'google' : (preg_match('/iOS|Mac OS|CalendarAgent|dataaccessd/i', $app) ? 'apple' : (preg_match('/Outlook|Microsoft/i', $app) ? 'outlook' : null));
if ($soortApp) {
    $logBestand = $cacheDir . '/agenda-ophalers.json';
    $log = is_file($logBestand) ? (json_decode((string) file_get_contents($logBestand), true) ?: []) : [];
    $sleutel = ($slug ?: 'alle') . ' ' . $soortApp;
    if (isset($log[$sleutel]) || count($log) < 500) {
        // Geschat aantal apparaten per week. Per apparaat een onherkenbare code (IP + app, met een geheime
        // sleutel die elke week wisselt); het IP-adres zelf wordt nergens bewaard. De codes staan in een
        // afgeschermd PHP-bestand en vervallen na een week; in het openbare logboek staan alleen aantallen.
        // Google en Outlook.com halen centraal op (één keer voor iedereen): daar zegt het aantal weinig.
        $week = date('o-\WW');
        $prive = $cacheDir . '/agenda-apparaten.php';
        $p = is_file($prive) ? (json_decode(substr((string) file_get_contents($prive), 15), true) ?: []) : [];
        if (($p['week'] ?? '') !== $week) $p = ['week' => $week, 'zout' => bin2hex(random_bytes(16)), 'codes' => []];
        $code = substr(hash_hmac('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . '|' . $app, $p['zout']), 0, 12);
        $p['codes'][$sleutel][$code] = 1;
        @file_put_contents($prive, "<?php exit; ?>\n" . json_encode($p), LOCK_EX);

        $oud = $log[$sleutel] ?? [];
        $apparaten = count($p['codes'][$sleutel]);
        $log[$sleutel] = [
            'laatst' => date('c'),
            'aantal' => (int) ($oud['aantal'] ?? 0) + 1,
            'eerst' => $oud['eerst'] ?? date('c'),
            'week' => $week,
            'apparaten deze week' => $apparaten,
            // Bij een nieuwe week: het eindtotaal van de vorige week bewaren
            'apparaten vorige week' => ($oud['week'] ?? $week) === $week ? (int) ($oud['apparaten vorige week'] ?? 0)
                : (($oud['week'] ?? '') === date('o-\WW', strtotime('-7 days')) ? (int) ($oud['apparaten deze week'] ?? 0) : 0),
        ];
        @file_put_contents($logBestand, json_encode($log, JSON_PRETTY_PRINT), LOCK_EX);
    }
}

$isVzv = function ($naam) { return (bool) preg_match('/^VZV\b/i', (string) $naam); };
$vanVzv = function ($w) use ($teamnaam, $isVzv, $zaalvoetbalTeam) {
    if ($teamnaam !== null) {
        if (!empty($w['zaalvoetbal']) !== $zaalvoetbalTeam) return false;
        return ($w['thuisteam'] ?? '') === $teamnaam || ($w['uitteam'] ?? '') === $teamnaam;
    }
    return $isVzv($w['thuisteam'] ?? '') || $isVzv($w['uitteam'] ?? '');
};

// Speelduur (incl. rust) naar leeftijd: O8/O10 kort, O12 iets langer, de rest een volle wedstrijd
function duurMinuten($w) {
    $naam = ($w['thuisteam'] ?? '') . ' ' . ($w['uitteam'] ?? '');
    // Zaalwedstrijden van de jeugd zijn kort (een paar per team op één ochtend of middag)
    if (!empty($w['zaal'])) return 20;
    // Zaalvoetbal: 2 x 20 minuten plus rust
    if (!empty($w['zaalvoetbal'])) return 50;
    if (preg_match('/\b[JM]?O(\d+)/', $naam, $m)) {
        $leeftijd = (int) $m[1];
        if ($leeftijd <= 10) return 60;
        if ($leeftijd <= 12) return 75;
        if ($leeftijd <= 15) return 90;
    }
    return 105;
}

function ics($tekst) {
    return str_replace(["\\", ";", ",", "\r\n", "\n"], ["\\\\", "\\;", "\\,", "\\n", "\\n"], (string) $tekst);
}

// Regels mogen max. 75 bytes zijn; langer wordt gevouwen (zonder UTF-8-tekens te breken)
function vouw($regel) {
    $uit = '';
    while (strlen($regel) > 75) {
        $stuk = function_exists('mb_strcut') ? mb_strcut($regel, 0, 75, 'UTF-8') : substr($regel, 0, 75);
        $uit .= $stuk . "\r\n ";
        $regel = substr($regel, strlen($stuk));
    }
    return $uit . $regel . "\r\n";
}

function utc($w, $plusMinuten = 0) {
    $datum = preg_replace('/([+-]\d\d)(\d\d)$/', '$1:$2', (string) ($w['wedstrijddatum'] ?? ''));
    try {
        $d = new DateTime($datum);
    } catch (Exception $e) {
        return null;
    }
    if ($plusMinuten) $d->modify("+$plusMinuten minutes");
    $d->setTimezone(new DateTimeZone('UTC'));
    return $d->format('Ymd\THis\Z');
}

$site = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http') . '://' . $_SERVER['HTTP_HOST']
    . rtrim(dirname(dirname($_SERVER['SCRIPT_NAME'])), '/\\');
$sitePagina = $slug !== '' ? "$site/teams/?team=" . rawurlencode($slug) : "$site/";

// Zaalcompetitie van de jeugd (SZVV), bijgehouden door update_teams_cache.php
require_once __DIR__ . '/zaal.php';
// Zaalvoetbal alleen in de agenda van een zaalvoetbalteam, niet in die van de hele club
$programma = array_merge($programma, zaalWedstrijden($cacheDir), $zaalvoetbalTeam ? $zaalvoetbal : []);

$wedstrijden = [];
foreach ($programma as $w) if ($vanVzv($w)) $wedstrijden[$w['wedstrijdcode']] = $w + ['afgelast' => false];
foreach ($afgelast as $w) if ($vanVzv($w)) $wedstrijden[$w['wedstrijdcode']] = $w + ['afgelast' => true];

$naam = $teamnaam ?: 'VZV';
$nu = gmdate('Ymd\THis\Z');

$uit = "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//VZV//Wedstrijdprogramma//NL\r\nCALSCALE:GREGORIAN\r\nMETHOD:PUBLISH\r\n";
$uit .= vouw('X-WR-CALNAME:' . ics($naam . ' wedstrijden'));
$uit .= "X-WR-TIMEZONE:Europe/Amsterdam\r\nREFRESH-INTERVAL;VALUE=DURATION:PT1H\r\nX-PUBLISHED-TTL:PT1H\r\n";

foreach ($wedstrijden as $code => $w) {
    $start = utc($w);
    if (!$start) continue;

    $thuis = $teamnaam !== null ? ($w['thuisteam'] ?? '') === $teamnaam : $isVzv($w['thuisteam'] ?? '');
    $titel = ($w['thuisteam'] ?? '') . ' - ' . ($w['uitteam'] ?? '');
    if ($w['afgelast']) $titel = 'AFGELAST: ' . $titel;
    // Zaalvoetbal: SZVV heeft de datum nog niet definitief vastgesteld
    $concept = !$w['afgelast'] && !empty($w['concept']);
    if ($concept) $titel .= ' (onder voorbehoud)';

    $kleedkamer = $thuis ? ($w['kleedkamerthuisteam'] ?? '') : ($w['kleedkameruitteam'] ?? '');
    $regels = array_filter([
        $w['afgelast'] ? 'Deze wedstrijd is afgelast.' : '',
        $concept ? 'Onder voorbehoud: de SZVV heeft datum, tijd en sporthal nog niet definitief vastgesteld.' : '',
        !empty($w['zaal'])
            ? (stripos($w['accommodatie'] ?? '', 'zijveld') !== false ? 'Thuiswedstrijd in de zaal (onze eigen sporthal)' : 'Zaalwedstrijd')
            : (!empty($w['zaalvoetbal']) ? (stripos($w['accommodatie'] ?? '', 'zijveld') !== false ? 'Zaalvoetbal, thuiswedstrijd (onze eigen sporthal)' : 'Zaalvoetbal, uitwedstrijd') :($thuis ? 'Thuiswedstrijd' : 'Uitwedstrijd')),
        !empty($w['uitslag']) ? 'Uitslag: ' . $w['uitslag'] : '',
        !empty($w['klassepoule']) ? 'Competitie: ' . $w['klassepoule'] : '',
        !empty($w['aanvangstijd']) ? 'Aanvang: ' . $w['aanvangstijd'] : '',
        !empty($w['verzameltijd']) ? 'Verzamelen: ' . $w['verzameltijd'] : '',
        !empty($w['vertrektijd']) ? 'Vertrek: ' . $w['vertrektijd'] : '',
        !empty($w['veld']) ? 'Veld: ' . $w['veld'] : '',
        $kleedkamer ? 'Kleedkamer: ' . $kleedkamer : '',
        !empty($w['scheidsrechter']) ? 'Scheidsrechter: ' . $w['scheidsrechter'] : '',
        !empty($w['rijders']) ? 'Rijders: ' . $w['rijders'] : '',
    ]);
    $locatie = !empty($w['adres'])
        ? ($w['accommodatie'] ?? '') . ', ' . $w['adres']
        : trim(($w['accommodatie'] ?? '') . (!empty($w['plaats']) ? ', ' . ucwords(strtolower($w['plaats'])) : ''), ', ');

    $uit .= "BEGIN:VEVENT\r\n";
    $uit .= vouw('UID:wedstrijd-' . $code . '@vzvvoetbal.nl');
    $uit .= "DTSTAMP:$nu\r\nDTSTART:$start\r\nDTEND:" . utc($w, duurMinuten($w)) . "\r\n";
    $uit .= vouw('SUMMARY:' . ics($titel));
    if ($locatie) $uit .= vouw('LOCATION:' . ics($locatie));
    $uit .= vouw('DESCRIPTION:' . ics(implode("\n", $regels) . "\n\nLaatste stand van zaken: $sitePagina"));
    if ($w['afgelast']) $uit .= "STATUS:CANCELLED\r\n";
    // Voorlopig: Apple/Google kennen STATUS, Outlook toont "Voorlopig" via de BUSYSTATUS
    elseif ($concept) $uit .= "STATUS:TENTATIVE\r\nX-MICROSOFT-CDO-BUSYSTATUS:TENTATIVE\r\n";
    $uit .= "END:VEVENT\r\n";
}
$uit .= "END:VCALENDAR\r\n";

header('Content-Type: text/calendar; charset=utf-8');
header('Content-Disposition: inline; filename="' . ($slug ?: 'vzv') . '.ics"');
header('Cache-Control: max-age=300');
echo $uit;
