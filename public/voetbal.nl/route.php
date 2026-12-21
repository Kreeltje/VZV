<?php
// Korte routelink voor in WhatsApp: vzvvoetbal.nl/route/<wedstrijdcode> (zie .htaccess)
// stuurt door naar Apple Kaarten (iPhone/iPad) of Google Maps, met het sportpark als bestemming.

require __DIR__ . '/sportpark.php';

$code = $_GET['wedstrijd'] ?? '';
if (!preg_match('/^\d{1,12}$/', $code)) {
    header('Location: /', true, 302);
    exit;
}

$cache = leesCache();
$park = sportpark($code, $cache);

// Coördinaten van het (eventueel gecorrigeerde) adres; lukt dat niet, dan het adres zelf.
// Niet de naam van het sportpark: daarmee vond Apple Kaarten "Sportpark De Kuil" in Hilversum
// in plaats van Tuitjenhorn.
$bestemming = null;
if ($park) {
    $punt = $park['adres'] ? coordinaten($park['adres'], $cache) : null;
    $bestemming = $punt ? "$punt[1],$punt[0]" : ($park['adres'] ?: implode(', ', array_filter([$park['naam'], $park['plaats']])));
}
schrijfCache($cache);

$agent = $_SERVER['HTTP_USER_AGENT'] ?? '';
$google = 'https://www.google.com/maps/dir/?api=1&destination=' . urlencode($bestemming ?? '');
if (!$bestemming) {
    $doel = '/#programma'; // onbekend: dan maar naar het programma op de site
} elseif (preg_match('/iPhone|iPad|iPod/', $agent)) {
    $doel = 'https://maps.apple.com/?daddr=' . urlencode($bestemming) . '&dirflg=d';
} elseif (preg_match('/Android/', $agent)) {
    // Direct de Google Maps-app openen; vanuit de webapp blijft de Maps-website anders
    // hangen op "Upgraden naar slimmere Google Maps". Zonder app: toch de website.
    $doel = 'intent://www.google.com/maps/dir/?api=1&destination=' . urlencode($bestemming)
        . '#Intent;scheme=https;package=com.google.android.apps.maps;S.browser_fallback_url=' . urlencode($google) . ';end';
} else {
    $doel = $google;
}
// Niet bewaren: het doel verschilt per telefoon en een correctie moet meteen gelden
header('Cache-Control: no-store');
header('Location: ' . $doel, true, 302);
