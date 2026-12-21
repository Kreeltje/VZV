<?php
// Wordt bij elk bezoek aan de site aangeroepen en start update_teams_cache.php
// hooguit eens per $interval seconden. Dat script bepaalt zelf per soort gegeven
// of het opnieuw opgehaald moet worden. De bezoeker wacht hier niet op:
// het antwoord gaat direct terug en het verversen gebeurt daarna.

$interval = 5 * 60;

// Zorg dat de teksten van de site bestaan, ook voordat iemand in het beheer iets heeft opgeslagen
$inhoud = dirname(__DIR__) . '/inhoud';
if (!is_dir($inhoud)) @mkdir($inhoud, 0755, true);
foreach (glob(dirname(__DIR__) . '/beheer/standaard/*.json') ?: [] as $standaard) {
    $doel = $inhoud . '/' . basename($standaard);
    if (!file_exists($doel)) @copy($standaard, $doel);
}
$cacheDir = __DIR__ . '/cache';
$stempel = $cacheDir . '/laatst-ververst.txt';
if (!is_dir($cacheDir)) @mkdir($cacheDir, 0755, true);

header('Cache-Control: no-store');

if (file_exists($stempel) && time() - filemtime($stempel) < $interval) {
    http_response_code(204);
    exit;
}

// Voorkom dat meerdere bezoekers tegelijk gaan verversen
$lock = fopen($cacheDir . '/ververs.lock', 'c');
if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
    http_response_code(204);
    exit;
}
touch($stempel);

// Antwoord meteen afronden, daarna op de achtergrond verversen
ignore_user_abort(true);
set_time_limit(300);
http_response_code(202);
header('Content-Length: 0');
header('Connection: close');
if (function_exists('fastcgi_finish_request')) {
    fastcgi_finish_request();
} else {
    while (ob_get_level()) ob_end_flush();
    flush();
}

ob_start();
include __DIR__ . '/update_teams_cache.php';
ob_end_clean();

flock($lock, LOCK_UN);
fclose($lock);
