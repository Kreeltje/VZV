<?php
// Haalt Sportlink-gegevens op en bewaart ze als JSON in /cache.
// Wordt aangeroepen door ververs.php (hooguit eens per 5 minuten) en door de cronjob.
// Elk soort gegeven wordt alleen opnieuw opgehaald als het ouder is dan wat voor dat
// gegeven nodig is.

// Alleen via de cronjob of via ververs.php, niet rechtstreeks vanuit de browser
if (PHP_SAPI !== 'cli' && get_included_files()[0] === __FILE__) {
    http_response_code(403);
    exit;
}

date_default_timezone_set('Europe/Amsterdam');

$client_id = "RsRgFOzKOz";
$cacheDir = __DIR__ . '/cache';
$logoDir = __DIR__ . '/logos';
$fotoDir = __DIR__ . '/teamfoto';

const MINUUT = 60;
const UUR = 3600;
const DAG = 86400;

$isWeekend = in_array(date('N'), ['6', '7']);

// Hoe oud mag elk soort gegeven worden voordat we het opnieuw ophalen?
$maxLeeftijd = [
    'clubprogramma' => 5 * MINUUT,
    'afgelastingen' => 5 * MINUUT,
    'poule'         => $isWeekend ? 15 * MINUUT : UUR,   // programma, uitslagen, stand
    'teams'         => DAG,
    'teamgegevens'  => DAG,                               // bevat de (grote) teamfoto
    'logo'          => 30 * DAG,
];

// Zorg dat de mappen bestaan
foreach ([$cacheDir, $logoDir, $fotoDir] as $dir) {
    if (!is_dir($dir)) mkdir($dir, 0755, true);
}

// Via de cronjob: niet tegelijk met een verversing die een bezoeker via ververs.php startte,
// en die daarna 5 minuten laten rusten
if (PHP_SAPI === 'cli') {
    $cronLock = fopen($cacheDir . '/ververs.lock', 'c');
    if (!$cronLock || !flock($cronLock, LOCK_EX | LOCK_NB)) exit;
    touch($cacheDir . '/laatst-ververst.txt');
}

// --- Functie: is een bestand ouder dan $seconden (of bestaat het nog niet)? ---
// Met een halve minuut speling: een cronjob die elke 5 minuten draait, moet een bestand
// van "net geen 5 minuten" oud ook verversen, anders wordt het in de praktijk 10 minuten.
function isVerouderd($filename, $seconden) {
    return !file_exists($filename) || time() - filemtime($filename) >= $seconden - 30;
}

// --- Functie: download JSON als de cache verouderd is, en sla alleen op als gewijzigd ---
function getCachedData($filename, $url, $seconden) {
    $bestaand = file_exists($filename) ? json_decode(file_get_contents($filename), true) : [];
    if (!isVerouderd($filename, $seconden)) return $bestaand;

    $json = @file_get_contents($url);
    if (!$json) return $bestaand; // Sportlink niet bereikbaar: oude gegevens blijven staan

    if (!file_exists($filename) || md5_file($filename) !== md5($json)) {
        file_put_contents($filename, $json);
    } else {
        touch($filename); // ongewijzigd, maar wel net gecontroleerd
    }
    return json_decode($json, true);
}

// --- Functie: download clublogo (alleen als het ontbreekt of heel oud is) ---
$downloadedClubs = [];
function downloadLogo($clubcode, $logoDir, $seconden, &$downloadedClubs) {
    if (in_array($clubcode, $downloadedClubs)) return;
    $downloadedClubs[] = $clubcode;

    $logoFile = $logoDir . '/' . $clubcode . '.png';
    if (!isVerouderd($logoFile, $seconden)) return;

    $img = @file_get_contents("https://logoapi.voetbal.nl/logo.php?clubcode=$clubcode");
    if ($img === false) {
        echo "Kon logo voor club $clubcode niet downloaden.\n";
        return;
    }
    if (!file_exists($logoFile) || md5_file($logoFile) !== md5($img)) {
        file_put_contents($logoFile, $img);
        echo "Logo voor club $clubcode opgeslagen/gewijzigd.\n";
    } else {
        touch($logoFile);
    }
}

// --- Functie: teamfoto uit de teamgegevens opslaan ---
function saveTeamFotoFromBase64($teamcode, $teamDataFile, $fotoDir) {
    $data = json_decode(file_get_contents($teamDataFile), true);
    if (empty($data['team']['teamfoto'])) return;

    $imgData = base64_decode($data['team']['teamfoto']);
    if ($imgData === false) {
        echo "Kon Base64 van team $teamcode niet decoderen.\n";
        return;
    }

    $fotoFile = $fotoDir . '/' . $teamcode . '.jpg';
    $webFile = $fotoDir . '/' . $teamcode . '-web.jpg';
    if (!file_exists($fotoFile) || md5_file($fotoFile) !== md5($imgData) || !file_exists($webFile)) {
        file_put_contents($fotoFile, $imgData);
        saveWebVersie($imgData, $webFile);
        echo "Teamfoto voor team $teamcode opgeslagen/gewijzigd.\n";
    }
}

// --- Functie: kleine versie van de teamfoto voor de website (max. 1200px breed) ---
function saveWebVersie($imgData, $webFile) {
    $bron = @imagecreatefromstring($imgData);
    if ($bron === false) return;

    $breedte = imagesx($bron);
    $hoogte = imagesy($bron);
    $nieuweBreedte = min(1200, $breedte);
    $klein = imagescale($bron, $nieuweBreedte, (int) round($hoogte * $nieuweBreedte / $breedte));

    imagejpeg($klein, $webFile, 80);
    imagedestroy($bron);
    imagedestroy($klein);
}

// --- Functie: maak een slug van teamnaam ---
function slugify($text) {
    $text = strtolower($text);
    $text = preg_replace('~[^\pL\d]+~u', '-', $text);
    $text = iconv('utf-8', 'us-ascii//TRANSLIT', $text);
    $text = preg_replace('~[^-\w]+~', '', $text);
    $text = trim($text, '-');
    return $text;
}

// --- 1. Clubprogramma en afgelastingen (het vaakst nodig, dus eerst) ---
$dagen = (date('D') == 'Sun') ? 5 : 6;
getCachedData($cacheDir . '/clubprogramma.json', 'https://data.sportlink.com/programma?client_id=' . $client_id . '&aantaldagen=' . $dagen, $maxLeeftijd['clubprogramma']);
getCachedData($cacheDir . '/afgelastingen.json', 'https://data.sportlink.com/afgelastingen?client_id=' . $client_id . '&aantaldagen=' . $dagen, $maxLeeftijd['afgelastingen']);

// Zaalcompetitie van de jeugd (SZVV): op zaterdag vaak, voor tijdswijzigingen en uitslagen
require_once __DIR__ . '/zaal.php';
ververZaal($cacheDir, $isWeekend ? 10 * MINUUT : UUR);

// Zaalvoetbal van ZVV VZV (senioren en junioren, SZVV): elk uur, op een wedstrijdavond vaker
require_once __DIR__ . '/zaalvoetbal.php';
ververZaalvoetbal($cacheDir, UUR);

// Nieuwe afgelastingen direct als pushmelding versturen
if (file_exists(__DIR__ . '/push/controleer.php')) include __DIR__ . '/push/controleer.php';

// Eigen Google-agenda's van de club bijwerken (doet niets zolang google/sleutel.json ontbreekt)
try {
    require_once __DIR__ . '/google-agenda.php';
    googleAgendasBijwerken($cacheDir);
} catch (Throwable $e) {
    // Google mag het verversen van de rest van de site nooit tegenhouden
}

// --- 2. Lijst van teams; per teamcode alleen de hoogste poulecode ---
$teamsRaw = getCachedData($cacheDir . '/teams_raw.json', 'https://data.sportlink.com/teams?client_id=' . $client_id . '&competitiesoort=regulier', $maxLeeftijd['teams']);

$uniqueTeams = [];
foreach ($teamsRaw ?: [] as $team) {
    $teamcode = $team['teamcode'];
    if (!isset($uniqueTeams[$teamcode]) || $team['poulecode'] > $uniqueTeams[$teamcode]['poulecode']) {
        $uniqueTeams[$teamcode] = $team;
    }
}
foreach ($uniqueTeams as $teamcode => $team) {
    $uniqueTeams[$teamcode]['slug'] = slugify($team['teamnaam']);
}
if ($uniqueTeams) {
    file_put_contents($cacheDir . '/teams.json', json_encode(array_values($uniqueTeams), JSON_PRETTY_PRINT));
}

// --- 3. Per team: poulegegevens en teamgegevens, elk op hun eigen tempo ---
foreach ($uniqueTeams as $team) {
    $poulecode = $team['poulecode'];
    $teamcode = $team['teamcode'];

    getCachedData($cacheDir . '/uitslagen_' . $poulecode . '.json', 'https://data.sportlink.com/pouleuitslagen?client_id=' . $client_id . '&poulecode=' . $poulecode . '&eigenwedstrijden=nee', $maxLeeftijd['poule']);
    getCachedData($cacheDir . '/programma_' . $poulecode . '.json', 'https://data.sportlink.com/poule-programma?client_id=' . $client_id . '&poulecode=' . $poulecode . '&eigenwedstrijden=nee', $maxLeeftijd['poule']);
    getCachedData($cacheDir . '/standen_' . $poulecode . '.json', 'https://data.sportlink.com/poulestand?client_id=' . $client_id . '&poulecode=' . $poulecode, $maxLeeftijd['poule']);

    // Teamgegevens bevatten de teamfoto (soms ~9 MB): alleen ophalen als ze verouderd zijn
    $teamFile = $cacheDir . '/team_' . $teamcode . '.json';
    if (isVerouderd($teamFile, $maxLeeftijd['teamgegevens'])) {
        getCachedData($teamFile, 'https://data.sportlink.com/team-gegevens?client_id=' . $client_id . '&teamcode=' . $teamcode . '&lokaleteamcode=-1', 0);
        saveTeamFotoFromBase64($teamcode, $teamFile, $fotoDir);
    }
}

// --- 4. Clublogo's uit standen en programma's (alleen ontbrekende of heel oude) ---
foreach (glob($cacheDir . '/standen_*.json') as $file) {
    foreach (json_decode(file_get_contents($file), true) ?: [] as $rij) {
        if (!empty($rij['clubrelatiecode'])) downloadLogo($rij['clubrelatiecode'], $logoDir, $maxLeeftijd['logo'], $downloadedClubs);
    }
}
foreach (glob($cacheDir . '/programma_*.json') as $file) {
    foreach (json_decode(file_get_contents($file), true) ?: [] as $wedstrijd) {
        if (!empty($wedstrijd['thuisteamclubrelatiecode'])) downloadLogo($wedstrijd['thuisteamclubrelatiecode'], $logoDir, $maxLeeftijd['logo'], $downloadedClubs);
        if (!empty($wedstrijd['uitteamclubrelatiecode'])) downloadLogo($wedstrijd['uitteamclubrelatiecode'], $logoDir, $maxLeeftijd['logo'], $downloadedClubs);
    }
}

// --- 5. Coördinaten van de sportparken van uitwedstrijden (komende 14 dagen) voor de routeknoppen ---
// routes.json: wedstrijdcode => "breedte,lengte". Elk sportpark en adres wordt maar één keer opgezocht
// (in cache/reistijden.json); per keer hooguit 15 nieuwe, zodat een verversing niet lang duurt.
require_once __DIR__ . '/sportpark.php';
$uitCodes = [];
$tot = time() + 14 * DAG;
foreach (array_merge([$cacheDir . '/clubprogramma.json'], glob($cacheDir . '/programma_*.json')) as $file) {
    foreach (json_decode(@file_get_contents($file), true) ?: [] as $w) {
        $wanneer = strtotime($w['wedstrijddatum'] ?? '');
        $isUit = preg_match('/^VZV\b/i', $w['uitteam'] ?? '') && !preg_match('/^VZV\b/i', $w['thuisteam'] ?? '');
        if ($isUit && $wanneer && $wanneer > time() - DAG && $wanneer < $tot && !empty($w['wedstrijdcode'])) {
            $uitCodes[(string) $w['wedstrijdcode']] = true;
        }
    }
}
$parkCache = leesCache();
$routes = [];
$nieuw = 0;
foreach (array_keys($uitCodes) as $code) {
    if (!isset($parkCache['parken'][$code])) {
        if ($nieuw >= 15) continue;
        $nieuw++;
    }
    $park = sportpark($code, $parkCache);
    if (!$park || !$park['adres']) continue;
    if (!isset($parkCache['punten'][$park['adres']])) {
        if ($nieuw >= 15) continue;
        $nieuw++;
    }
    $punt = coordinaten($park['adres'], $parkCache);
    if ($punt) $routes[$code] = "$punt[1],$punt[0]";
}
schrijfCache($parkCache);
$routesJson = json_encode($routes);
if (!file_exists($cacheDir . '/routes.json') || file_get_contents($cacheDir . '/routes.json') !== $routesJson) {
    file_put_contents($cacheDir . '/routes.json', $routesJson);
}

echo "Cache update voltooid.\n";
