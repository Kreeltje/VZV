<?php
// Basis voor elke pagina en elk API-script: foutmeldingen, sessie en beveiliging.
// Wordt geladen door auth.php en door de pagina's zonder inlog (login, wachtwoord vergeten).

if (defined('VZV_BOOTSTRAP')) return;
define('VZV_BOOTSTRAP', true);

// Fouten alleen in het error_log, nooit op het scherm (dat verraadt paden en database-info)
ini_set('display_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

date_default_timezone_set('Europe/Amsterdam');

// Beveiligingskoppen
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: same-origin');

// Sessiecookie: alleen via https, niet leesbaar voor JavaScript, niet mee bij verzoeken van andere sites
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

// Formulieren en API-verzoeken (POST) alleen accepteren vanaf deze site zelf (tegen CSRF)
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $herkomst = $_SERVER['HTTP_ORIGIN'] ?? $_SERVER['HTTP_REFERER'] ?? '';
    if ($herkomst !== '' && parse_url($herkomst, PHP_URL_HOST) !== ($_SERVER['HTTP_HOST'] ?? '')) {
        http_response_code(403);
        exit('Verzoek geweigerd');
    }
}

// Kort voor htmlspecialchars in de templates
function e($tekst): string
{
    return htmlspecialchars((string) $tekst, ENT_QUOTES, 'UTF-8');
}

// Antwoord voor de API-scripts
function jsonAntwoord(array $data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data);
    exit;
}

// Eenvoudige rem op inlogpogingen per IP-adres (bestand in de tijdelijke map van de server)
function inlogPogingen(): array
{
    $bestand = sys_get_temp_dir() . '/vzv-planning-login-' . md5($_SERVER['REMOTE_ADDR'] ?? '') . '.json';
    $data = is_file($bestand) ? (json_decode((string) file_get_contents($bestand), true) ?: []) : [];
    // Alleen pogingen van het afgelopen kwartier tellen
    $data = array_values(array_filter($data, fn($t) => $t > time() - 900));
    return [$bestand, $data];
}

function teVeelInlogPogingen(): bool
{
    return count(inlogPogingen()[1]) >= 10;
}

function registreerMislukteInlog(): void
{
    [$bestand, $data] = inlogPogingen();
    $data[] = time();
    @file_put_contents($bestand, json_encode($data), LOCK_EX);
}

function wisInlogPogingen(): void
{
    @unlink(inlogPogingen()[0]);
}
