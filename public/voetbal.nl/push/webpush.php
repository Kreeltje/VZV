<?php
// Pushmeldingen versturen volgens de Web Push-standaard, zonder externe bibliotheken:
// VAPID-ondertekening (RFC 8292) en versleuteling van de inhoud (RFC 8291, aes128gcm).
// Daarnaast het bijhouden van de aanmeldingen in abonnees.json.

const PUSH_ABONNEES = __DIR__ . '/abonnees.json';
const PUSH_CONTACT = 'https://www.vzvvoetbal.nl';

// Alleen de pushdiensten van Google, Mozilla, Apple en Microsoft: de server stuurt
// berichten naar deze adressen, dus niet naar willekeurige adressen van buitenaf
function pushDienstToegestaan(string $endpoint): bool {
    $delen = parse_url($endpoint);
    if (($delen['scheme'] ?? '') !== 'https' || empty($delen['host'])) return false;
    return (bool) preg_match('/(^|\.)(fcm\.googleapis\.com|push\.services\.mozilla\.com|push\.apple\.com|notify\.windows\.com)$/i', $delen['host']);
}

function b64url(string $data): string {
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
}

function b64urlDecode(string $data): string {
    return (string) base64_decode(strtr($data, '-_', '+/'), true);
}

// --- Aanmeldingen: { sha256(endpoint): {endpoint, p256dh, auth, teams[], sinds} } ---

function leesAbonnees(): array {
    $data = file_exists(PUSH_ABONNEES) ? json_decode((string) file_get_contents(PUSH_ABONNEES), true) : [];
    return is_array($data) ? $data : [];
}

// Lezen, aanpassen en wegschrijven onder één slot, zodat gelijktijdige aanmeldingen elkaar niet overschrijven
function wijzigAbonnees(callable $wijzig) {
    $fp = fopen(PUSH_ABONNEES, 'c+');
    if (!$fp) return null;
    flock($fp, LOCK_EX);
    $data = json_decode((string) stream_get_contents($fp), true);
    $data = is_array($data) ? $data : [];
    $resultaat = $wijzig($data);
    ftruncate($fp, 0);
    rewind($fp);
    fwrite($fp, json_encode($data, JSON_UNESCAPED_SLASHES));
    fflush($fp);
    flock($fp, LOCK_UN);
    fclose($fp);
    return $resultaat;
}

// --- VAPID ---

// openssl levert een ECDSA-handtekening in DER; JWT wil r en s als 2 x 32 bytes
function derNaarRaw(string $der): string {
    $pos = 2;
    if (ord($der[1]) & 0x80) $pos += ord($der[1]) & 0x7f;
    $uit = '';
    for ($i = 0; $i < 2; $i++) {
        $lengte = ord($der[$pos + 1]);
        $getal = ltrim(substr($der, $pos + 2, $lengte), "\0");
        $uit .= str_pad($getal, 32, "\0", STR_PAD_LEFT);
        $pos += 2 + $lengte;
    }
    return $uit;
}

function vapidHeader(string $endpoint, array $sleutels): ?string {
    $delen = parse_url($endpoint);
    $kop = b64url(json_encode(['typ' => 'JWT', 'alg' => 'ES256']));
    $claims = b64url(json_encode([
        'aud' => $delen['scheme'] . '://' . $delen['host'],
        'exp' => time() + 12 * 3600,
        'sub' => PUSH_CONTACT,
    ], JSON_UNESCAPED_SLASHES));
    $prive = openssl_pkey_get_private($sleutels['prive']);
    if (!$prive || !openssl_sign("$kop.$claims", $der, $prive, OPENSSL_ALGO_SHA256)) return null;
    return "vapid t=$kop.$claims." . b64url(derNaarRaw($der)) . ', k=' . $sleutels['publiek'];
}

// --- Versleuteling (aes128gcm) ---

// Ruwe P-256-publieke sleutel (65 bytes) als PEM, zodat openssl hem kan gebruiken
function rawNaarPem(string $raw): string {
    $der = hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200') . $raw;
    return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END PUBLIC KEY-----\n";
}

function versleutel(string $tekst, string $p256dh, string $auth): ?string {
    $ontvangerPubliek = b64urlDecode($p256dh);
    $authGeheim = b64urlDecode($auth);
    if (strlen($ontvangerPubliek) !== 65 || strlen($authGeheim) !== 16) return null;

    // Eenmalig sleutelpaar van de afzender
    $eigen = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
    if (!$eigen) return null;
    $ec = openssl_pkey_get_details($eigen)['ec'];
    $eigenPubliek = "\x04" . str_pad($ec['x'], 32, "\0", STR_PAD_LEFT) . str_pad($ec['y'], 32, "\0", STR_PAD_LEFT);

    $gedeeld = openssl_pkey_derive(openssl_pkey_get_public(rawNaarPem($ontvangerPubliek)), $eigen);
    if ($gedeeld === false) return null;

    $ikm = hash_hkdf('sha256', $gedeeld, 32, "WebPush: info\0" . $ontvangerPubliek . $eigenPubliek, $authGeheim);
    $zout = random_bytes(16);
    $cek = hash_hkdf('sha256', $ikm, 16, "Content-Encoding: aes128gcm\0", $zout);
    $nonce = hash_hkdf('sha256', $ikm, 12, "Content-Encoding: nonce\0", $zout);

    $versleuteld = openssl_encrypt($tekst . "\x02", 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, $tag);
    if ($versleuteld === false) return null;

    return $zout . pack('N', 4096) . chr(65) . $eigenPubliek . $versleuteld . $tag;
}

// --- Versturen ---

// Geeft de HTTP-status van de pushdienst terug (201 = gelukt; 404/410 = aanmelding bestaat niet meer)
function stuurPush(array $abonnee, array $bericht): int {
    static $sleutels = null;
    $sleutels ??= require __DIR__ . '/sleutels.php';

    if (!pushDienstToegestaan($abonnee['endpoint'] ?? '')) return 0;
    $inhoud = versleutel(json_encode($bericht, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $abonnee['p256dh'], $abonnee['auth']);
    $vapid = vapidHeader($abonnee['endpoint'], $sleutels);
    if ($inhoud === null || $vapid === null) {
        error_log('Pushmelding: versleutelen of ondertekenen mislukt');
        return 0;
    }

    $ch = curl_init($abonnee['endpoint']);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $inhoud,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 10,
        CURLOPT_HTTPHEADER => [
            'Authorization: ' . $vapid,
            'Content-Encoding: aes128gcm',
            'Content-Type: application/octet-stream',
            'TTL: 86400',
            'Urgency: high',
        ],
    ]);
    $antwoord = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($status >= 400 && !in_array($status, [404, 410], true)) {
        error_log("Pushmelding: status $status van " . parse_url($abonnee['endpoint'], PHP_URL_HOST) . ': ' . substr((string) $antwoord, 0, 200));
    }
    return $status;
}
