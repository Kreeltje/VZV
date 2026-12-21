<?php
// Wedstrijden in eigen Google-agenda's van de club (per team één openbare agenda).
// Waarom: in de Google Agenda-app op Android kun je geen agenda via een webadres (agenda.php) toevoegen;
// een agenda die al bij Google staat wel, met één tik. Wijzigingen staan er bovendien binnen minuten in.
//
// Werking: per team leest dit onze eigen agenda (agenda.php?team=…), zodat Google precies dezelfde
// wedstrijden, labels en afgelastingen krijgt, en zet de verschillen door naar Google Calendar.
// Gespeelde wedstrijden blijven staan, ook als ze na het seizoen uit agenda.php verdwijnen.
//
// Nodig: een service-account van Google Cloud (Calendar API aan) met de JSON-sleutel in
// google/sleutel.json. Die map is van buitenaf niet bereikbaar (.htaccess). De agenda's zijn van
// het service-account zelf; alleen de agenda-ID's (openbaar) staan in cache/google-agendas.json voor de site.
//
// Wordt aangeroepen vanuit update_teams_cache.php: googleAgendasBijwerken($cacheDir).

// Teams die een Google-agenda krijgen (slugs zoals op de site); ['*'] = alle teams
const GOOGLE_TEAMS = ['*'];
const GOOGLE_INTERVAL = 10 * 60;   // hooguit eens per 10 minuten bijwerken
const GOOGLE_MAX_AANROEPEN = 300;  // per ronde, zodat een verversing nooit lang duurt
const GOOGLE_AGENDA_URL = 'https://www.vzvvoetbal.nl/voetbal.nl/agenda.php';
// Mail als de koppeling een dag lang alleen fouten geeft (daarna hooguit eens per week een herinnering).
// Het adres staat in google/meldadres.txt (één regel, alleen het e-mailadres); zonder dat bestand geen mail.
const GOOGLE_MELD_NA = 24 * 3600;
const GOOGLE_MELD_HERHAAL = 7 * 24 * 3600;

function gaMap(): string { return __DIR__ . '/google'; }

function gaLees(string $bestand): array
{
    return is_file($bestand) ? (json_decode((string) file_get_contents($bestand), true) ?: []) : [];
}

function gaSchrijf(string $bestand, $data): void
{
    @file_put_contents($bestand, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), LOCK_EX);
}

// HTTP-aanroep; geeft [statuscode, body]
function gaHttp(string $methode, string $url, ?string $body = null, array $kopregels = []): array
{
    $context = stream_context_create(['http' => [
        'method' => $methode, 'timeout' => 20, 'ignore_errors' => true, 'user_agent' => 'VZV Google-agenda',
        'header' => implode("\r\n", $kopregels), 'content' => (string) $body,
    ]]);
    $antwoord = @file_get_contents($url, false, $context);
    $kop = function_exists('http_get_last_response_headers') ? (http_get_last_response_headers() ?: []) : ($http_response_header ?? []);
    $status = preg_match('~^HTTP/\S+\s+(\d{3})~', $kop[0] ?? '', $m) ? (int) $m[1] : 0;
    return [$status, $antwoord === false ? '' : $antwoord];
}

// Toegangstoken van het service-account (JWT, RS256), een uur geldig en zolang bewaard
function gaToken(): ?string
{
    $tokenBestand = gaMap() . '/token.json';
    $t = gaLees($tokenBestand);
    if (!empty($t['token']) && ($t['tot'] ?? 0) > time() + 120) return $t['token'];

    $k = gaLees(gaMap() . '/sleutel.json');
    if (empty($k['private_key']) || empty($k['client_email'])) return null;
    $b64 = fn(string $s) => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
    $nu = time();
    $ondertekend = $b64(json_encode(['alg' => 'RS256', 'typ' => 'JWT'])) . '.' . $b64(json_encode([
        'iss' => $k['client_email'], 'scope' => 'https://www.googleapis.com/auth/calendar',
        'aud' => 'https://oauth2.googleapis.com/token', 'iat' => $nu, 'exp' => $nu + 3600,
    ]));
    if (!openssl_sign($ondertekend, $handtekening, $k['private_key'], 'sha256WithRSAEncryption')) return null;
    [$status, $body] = gaHttp('POST', 'https://oauth2.googleapis.com/token', http_build_query([
        'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => $ondertekend . '.' . $b64($handtekening),
    ]), ['Content-Type: application/x-www-form-urlencoded']);
    $j = json_decode($body, true) ?: [];
    if ($status !== 200 || empty($j['access_token'])) {
        throw new RuntimeException('Inloggen bij Google mislukt (' . $status . ': ' . ($j['error_description'] ?? $j['error'] ?? 'onbekend') . ')');
    }
    gaSchrijf($tokenBestand, ['token' => $j['access_token'], 'tot' => $nu + (int) ($j['expires_in'] ?? 3600)]);
    return $j['access_token'];
}

// Aanroep van de Calendar API; geeft [statuscode, json]
function gaApi(string $token, string $methode, string $pad, ?array $data = null): array
{
    $GLOBALS['gaAanroepen'] = ($GLOBALS['gaAanroepen'] ?? 0) + 1;
    if ($GLOBALS['gaAanroepen'] > GOOGLE_MAX_AANROEPEN) throw new RuntimeException('Maximum aantal aanroepen voor deze ronde bereikt');
    [$status, $body] = gaHttp($methode, 'https://www.googleapis.com/calendar/v3/' . $pad,
        $data === null ? null : json_encode($data, JSON_UNESCAPED_UNICODE),
        array_merge(['Authorization: Bearer ' . $token], $data === null ? [] : ['Content-Type: application/json; charset=utf-8']));
    return [$status, json_decode($body, true) ?: []];
}

function gaFout(string $wat, array $antwoord): RuntimeException
{
    return new RuntimeException("$wat mislukt ({$antwoord[0]}: " . ($antwoord[1]['error']['message'] ?? 'onbekend') . ')');
}

// Onze eigen agenda (iCalendar) inlezen: naam en wedstrijden
function gaIcs(string $slug): ?array
{
    [$status, $ics] = gaHttp('GET', GOOGLE_AGENDA_URL . '?team=' . rawurlencode($slug));
    if ($status !== 200 || strpos($ics, 'BEGIN:VCALENDAR') === false) return null;
    $ics = str_replace(["\r\n ", "\r\n\t", "\n ", "\n\t"], '', $ics);
    $los = fn(string $s) => strtr($s, ['\\n' => "\n", '\\N' => "\n", '\\,' => ',', '\\;' => ';', '\\\\' => '\\']);
    $tijd = function (string $s): ?string {
        $d = DateTime::createFromFormat('Ymd\THis\Z', $s, new DateTimeZone('UTC'));
        return $d ? $d->format('Y-m-d\TH:i:s\Z') : null;
    };
    $naam = preg_match('/^X-WR-CALNAME:(.*)$/m', $ics, $m) ? $los(trim($m[1])) : $slug;
    $wedstrijden = [];
    preg_match_all('/BEGIN:VEVENT\r?\n(.*?)END:VEVENT/s', $ics, $blokken);
    foreach ($blokken[1] as $blok) {
        $v = [];
        foreach (preg_split('/\r?\n/', trim($blok)) as $regel) {
            if (preg_match('/^([A-Z-]+)(?:;[^:]*)?:(.*)$/', $regel, $x)) $v[$x[1]] = $x[2];
        }
        $start = $tijd($v['DTSTART'] ?? '');
        $eind = $tijd($v['DTEND'] ?? '');
        if (empty($v['UID']) || !$start || !$eind) continue;
        $w = [
            'summary' => $los($v['SUMMARY'] ?? ''),
            'location' => $los($v['LOCATION'] ?? ''),
            'description' => $los($v['DESCRIPTION'] ?? ''),
            'start' => ['dateTime' => $start, 'timeZone' => 'Europe/Amsterdam'],
            'end' => ['dateTime' => $eind, 'timeZone' => 'Europe/Amsterdam'],
            // Afgelast blijft zichtbaar (met "AFGELAST" in de titel); "cancelled" zou hem bij Google wissen
            'status' => ($v['STATUS'] ?? '') === 'TENTATIVE' ? 'tentative' : 'confirmed',
        ];
        $w['extendedProperties'] = ['private' => ['h' => md5(json_encode($w))]];
        $wedstrijden[md5($v['UID'])] = $w; // Google-ID: alleen 0-9 en a-v, md5 (hex) past daarin
        $uids[] = $v['UID'];
    }
    return ['naam' => $naam, 'wedstrijden' => $wedstrijden, 'uids' => $uids ?? []];
}

// Agenda van een team: bestaande opzoeken of nieuwe (openbare) maken
function gaAgenda(string $token, string $slug, string $naam, array &$agendas): string
{
    if (!empty($agendas[$slug]['id'])) return $agendas[$slug]['id'];
    // Zaalvoetbal en veld hebben dezelfde teamnamen; in Google moeten ze uit elkaar te houden zijn
    $titel = strpos($slug, 'zaal-') === 0 ? preg_replace('/ wedstrijden$/', '', $naam) . ' zaalvoetbal' : $naam;
    $a = gaApi($token, 'POST', 'calendars', [
        'summary' => $titel, 'timeZone' => 'Europe/Amsterdam',
        'description' => 'Wedstrijden van ' . preg_replace('/ (wedstrijden|zaalvoetbal)$/', '', $titel) . ', automatisch bijgewerkt door vzvvoetbal.nl. Kijk bij twijfel op de site.',
    ]);
    if ($a[0] !== 200 || empty($a[1]['id'])) throw gaFout("Agenda maken voor $slug", $a);
    $id = $a[1]['id'];
    $agendas[$slug] = ['id' => $id, 'naam' => $titel, 'gemaakt' => date('c')];
    gaSchrijf(gaMap() . '/agendas.json', $agendas);
    // Openbaar (alleen lezen), zodat iedereen hem kan toevoegen
    $acl = gaApi($token, 'POST', 'calendars/' . rawurlencode($id) . '/acl', ['role' => 'reader', 'scope' => ['type' => 'default']]);
    if ($acl[0] !== 200) throw gaFout("Agenda $slug openbaar maken", $acl);
    return $id;
}

// De wedstrijden van één team naar Google: alleen wat nieuw of veranderd is
function gaTeamBijwerken(string $token, string $slug, array &$agendas): array
{
    $ics = gaIcs($slug);
    if ($ics === null) throw new RuntimeException("Agenda van $slug niet te lezen");
    $id = gaAgenda($token, $slug, $ics['naam'], $agendas);
    $pad = 'calendars/' . rawurlencode($id) . '/events';

    // Wat staat er nu in (ook verwijderde: een ID kan maar één keer worden aangemaakt)
    $bestaand = [];
    $pagina = '';
    do {
        $l = gaApi($token, 'GET', $pad . '?showDeleted=true&maxResults=2500&fields=' . rawurlencode('items(id,status,start,extendedProperties),nextPageToken') . ($pagina ? '&pageToken=' . rawurlencode($pagina) : ''));
        if ($l[0] !== 200) throw gaFout("Wedstrijden van $slug ophalen", $l);
        foreach ($l[1]['items'] ?? [] as $e) $bestaand[$e['id']] = $e;
        $pagina = $l[1]['nextPageToken'] ?? '';
    } while ($pagina);

    $teller = ['nieuw' => 0, 'gewijzigd' => 0, 'verwijderd' => 0];
    foreach ($ics['wedstrijden'] as $eid => $w) {
        $nu = $bestaand[$eid] ?? null;
        if ($nu && $nu['status'] !== 'cancelled' && ($nu['extendedProperties']['private']['h'] ?? '') === $w['extendedProperties']['private']['h']) continue;
        if ($nu) {
            $a = gaApi($token, 'PUT', $pad . '/' . $eid, $w);
            if ($a[0] !== 200) throw gaFout("Wedstrijd bijwerken ($slug)", $a);
            $teller['gewijzigd']++;
        } else {
            $a = gaApi($token, 'POST', $pad, ['id' => $eid] + $w);
            if ($a[0] === 409) $a = gaApi($token, 'PUT', $pad . '/' . $eid, $w); // bestond toch al
            if ($a[0] !== 200) throw gaFout("Wedstrijd toevoegen ($slug)", $a);
            $teller['nieuw']++;
        }
    }
    // Niet meer in het programma: weg, behalve wedstrijden die al gespeeld zijn (die blijven als archief).
    // Eenmalig bij zaalvoetbal: alles weg wat niet in het programma staat, ook gespeelde wedstrijden.
    // Die kregen een nieuwe code (wedstrijdnummer van SZVV i.p.v. datum + teams) en stonden anders dubbel.
    $overstap = strpos($slug, 'zaal-') === 0 && empty($agendas[$slug]['szvvNummers']);
    foreach ($bestaand as $eid => $e) {
        if (isset($ics['wedstrijden'][$eid]) || $e['status'] === 'cancelled') continue;
        $start = strtotime($e['start']['dateTime'] ?? ($e['start']['date'] ?? ''));
        if (!$overstap && $start && $start < time()) continue;
        $a = gaApi($token, 'DELETE', $pad . '/' . $eid);
        if (!in_array($a[0], [200, 204, 404, 410], true)) throw gaFout("Wedstrijd verwijderen ($slug)", $a);
        $teller['verwijderd']++;
    }
    // Overstap pas afvinken als de nieuwe codes er echt zijn (anders volgende ronde opnieuw)
    if ($overstap && preg_grep('/^wedstrijd-2\d{10}@/', $ics['uids'])) {
        $agendas[$slug]['szvvNummers'] = true;
        gaSchrijf(gaMap() . '/agendas.json', $agendas);
    }
    return $teller;
}

// Welke teams: de lijst hierboven, of bij '*' alle teams van de site (veld en zaalvoetbal)
function gaTeams(string $cacheDir): array
{
    if (GOOGLE_TEAMS !== ['*']) return GOOGLE_TEAMS;
    $slugs = array_column(gaLees($cacheDir . '/teams.json'), 'slug');
    if (function_exists('zaalvoetbalSlug')) {
        foreach (gaLees($cacheDir . '/zaalvoetbal.json')['teams'] ?? [] as $t) $slugs[] = zaalvoetbalSlug($t['naam']);
    }
    return array_values(array_unique(array_filter($slugs)));
}

function googleAgendasBijwerken(string $cacheDir): void
{
    $map = gaMap();
    // Nog nooit ingesteld: niets doen. Wel ingesteld geweest maar sleutel weg: dat is een fout (voor de mail)
    if (!is_file($map . '/sleutel.json') && !is_file($map . '/agendas.json')) return;
    $stempel = $map . '/laatst.txt';
    if (is_file($stempel) && time() - filemtime($stempel) < GOOGLE_INTERVAL - 30) return;
    @touch($stempel);

    $agendas = gaLees($map . '/agendas.json');
    $status = ['bijgewerkt' => date('c'), 'teams' => [], 'fouten' => []];
    try {
        $token = gaToken();
        if (!$token) throw new RuntimeException('Sleutel (google/sleutel.json) ontbreekt, is onleesbaar of onvolledig');
        foreach (gaTeams($cacheDir) as $slug) {
            try {
                $status['teams'][$slug] = gaTeamBijwerken($token, $slug, $agendas);
            } catch (RuntimeException $e) {
                // Maximum per ronde bereikt (bijv. bij het eerste aanmaken): geen fout, de volgende ronde gaat verder
                if (($GLOBALS['gaAanroepen'] ?? 0) >= GOOGLE_MAX_AANROEPEN) { $status['uitgesteld'] = true; break; }
                $status['fouten'][] = $e->getMessage();
            }
        }
    } catch (RuntimeException $e) {
        $status['fouten'][] = $e->getMessage();
    }
    // Voor de site: per team de (openbare) agenda-ID; plus een korte status zonder geheimen
    gaSchrijf($cacheDir . '/google-agendas.json', (object) array_map(fn($a) => $a['id'], $agendas));
    gaSchrijf($cacheDir . '/google-status.json', $status);
    gaMeldingBijwerken($status);
}

// Foutmail: pas na een dag waarin elke ronde fouten gaf; bij herstel een kort bericht
function gaMeldingBijwerken(array $status): void
{
    $bestand = gaMap() . '/melding.json';
    $m = gaLees($bestand);
    $goed = !$status['fouten'] && ($status['teams'] || !empty($status['uitgesteld']));
    if ($goed) {
        if (!empty($m['gemaild'])) gaMail('Google-agenda\'s werken weer', "De koppeling met de Google-agenda's van VZV werkt weer. De wedstrijden worden weer bijgewerkt.");
        if ($m) gaSchrijf($bestand, []);
        return;
    }
    $m['foutSinds'] = $m['foutSinds'] ?? time();
    $m['laatsteFout'] = implode("\n", $status['fouten']) ?: 'Geen enkel team bijgewerkt';
    $nodig = time() - $m['foutSinds'] >= GOOGLE_MELD_NA && time() - ($m['gemaild'] ?? 0) >= GOOGLE_MELD_HERHAAL;
    if ($nodig && gaMail('Google-agenda\'s van VZV worden niet bijgewerkt',
        "De koppeling met de Google-agenda's van VZV geeft al sinds " . date('d-m-Y H:i', $m['foutSinds']) . " alleen foutmeldingen.\n"
        . "Wedstrijden die er al in staan blijven staan, maar wijzigingen komen er niet meer bij.\n"
        . "De gewone agenda-link (iPhone/Outlook) werkt gewoon door.\n\n"
        . "Laatste melding:\n" . $m['laatsteFout'] . "\n\n"
        . "Veelvoorkomende oorzaken: de sleutel (voetbal.nl/google/sleutel.json) is verwijderd of uitgeschakeld in Google Cloud,\n"
        . "of het project \"VZV agenda\" is stilgelegd.\n\n"
        . "Status: https://www.vzvvoetbal.nl/voetbal.nl/cache/google-status.json")) {
        $m['gemaild'] = time();
    }
    gaSchrijf($bestand, $m);
}

// Platte-tekstmail via de SMTP-instellingen van het beheer (zelfde bestand als beheer/api.php), anders mail()
function gaMail(string $onderwerp, string $tekst): bool
{
    $webroot = dirname(__DIR__);
    $documentRoot = rtrim(realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: $webroot, '/');
    $subsite = $webroot === $documentRoot ? '' : '-' . basename($webroot);
    $boven = dirname($documentRoot);
    $instellingen = (is_writable($boven) ? $boven . '/vzv-beheer' . $subsite : $webroot . '/beheer-data') . '/mail.php';
    $c = (is_file($instellingen) ? (include $instellingen) : []) ?: [];
    $c += ['host' => '', 'poort' => 587, 'beveiliging' => 'starttls', 'gebruikersnaam' => '', 'wachtwoord' => '', 'van' => 'noreply@vzvvoetbal.nl', 'vanNaam' => 'VZV website'];

    $aan = trim((string) @file_get_contents(gaMap() . '/meldadres.txt'));
    if (!filter_var($aan, FILTER_VALIDATE_EMAIL)) return false;
    $onderwerp = '=?UTF-8?B?' . base64_encode($onderwerp) . '?=';
    $kop = 'From: "=?UTF-8?B?' . base64_encode(str_replace(["\r", "\n", '"'], '', $c['vanNaam'])) . "?=\" <{$c['van']}>\r\n"
        . "MIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64";
    $inhoud = chunk_split(base64_encode($tekst . "\n\n-- \nAutomatisch bericht van vzvvoetbal.nl"));
    if ($c['host'] === '') return @mail($aan, $onderwerp, $inhoud, $kop, '-f' . $c['van']) || @mail($aan, $onderwerp, $inhoud, $kop);

    $context = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'peer_name' => $c['host']]]);
    $s = @stream_socket_client(($c['beveiliging'] === 'ssl' ? 'ssl://' : 'tcp://') . $c['host'] . ':' . $c['poort'], $nr, $fout, 15, STREAM_CLIENT_CONNECT, $context);
    if (!$s) return false;
    stream_set_timeout($s, 15);
    $lees = function () use ($s): int {
        $antwoord = '';
        while (($regel = fgets($s, 1024)) !== false) {
            $antwoord .= $regel;
            if (strlen($regel) < 4 || $regel[3] === ' ') break;
        }
        return (int) substr($antwoord, 0, 3);
    };
    $zeg = function (string $regel) use ($s, $lees): int { fwrite($s, $regel . "\r\n"); return $lees(); };
    $ok = $lees() === 220 && $zeg('EHLO www.vzvvoetbal.nl') === 250;
    if ($ok && $c['beveiliging'] === 'starttls') {
        $ok = $zeg('STARTTLS') === 220
            && @stream_socket_enable_crypto($s, true, STREAM_CRYPTO_METHOD_TLS_CLIENT | (defined('STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT') ? STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT : 0))
            && $zeg('EHLO www.vzvvoetbal.nl') === 250;
    }
    if ($ok && $c['gebruikersnaam'] !== '') {
        $ok = $zeg('AUTH LOGIN') === 334 && $zeg(base64_encode($c['gebruikersnaam'])) === 334 && $zeg(base64_encode($c['wachtwoord'])) === 235;
    }
    $bericht = 'Date: ' . date('r') . "\r\nTo: <$aan>\r\nSubject: $onderwerp\r\nMessage-ID: <" . bin2hex(random_bytes(12)) . "@www.vzvvoetbal.nl>\r\n$kop\r\n\r\n$inhoud";
    $ok = $ok && $zeg("MAIL FROM:<{$c['van']}>") === 250 && in_array($zeg("RCPT TO:<$aan>"), [250, 251], true)
        && $zeg('DATA') === 354 && $zeg(str_replace("\n.", "\n..", $bericht) . "\r\n.") === 250;
    @fwrite($s, "QUIT\r\n");
    fclose($s);
    return $ok;
}
