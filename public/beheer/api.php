<?php
// Serverkant van het beheer op /beheer/. Regelt inloggen, gebruikers en het opslaan van teksten.
// Teksten komen als JSON in /inhoud/ (de site leest ze daar). Gebruikers, inlogpogingen en
// reservekopieën staan in een map buiten de website als dat kan, anders in /beheer-data/.

declare(strict_types=1);

// ---------- Paden ----------

// $webroot is de map van deze site; dat kan ook een submap zijn (bijv. /test/).
$webroot = dirname(__DIR__);
$documentRoot = rtrim(realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: $webroot, '/');
$subsite = $webroot === $documentRoot ? '' : '-' . basename($webroot);
$boven = dirname($documentRoot);
$DATA = is_writable($boven) ? $boven . '/vzv-beheer' . $subsite : $webroot . '/beheer-data';
$INHOUD = $webroot . '/inhoud';
$STANDAARD = __DIR__ . '/standaard';
$GEBRUIKERS = $DATA . '/gebruikers.php';
$MAIL = $DATA . '/mail.php';

const SLEUTELS = ['mededeling', 'lidmaatschap', 'contributie', 'bestuur', 'gedragsregels', 'vriendenclub', 'zaalcompetitie'];
const MAX_POGINGEN = 5;
const BLOKKADE = 15 * 60;
const SESSIE_DUUR = 2 * 3600;
const MIN_WACHTWOORD = 10;
const UITNODIGING_GELDIG = 48 * 3600;
const HERSTEL_GELDIG = 3600;
// Vast adres voor links in mails, zodat een vervalste Host-header geen andere site in de link kan zetten
const SITE_HOST = 'www.vzvvoetbal.nl';

// Beheerdata alleen voor PHP; de teksten moeten door de webserver aan bezoekers getoond kunnen worden
foreach ([$DATA, $DATA . '/geschiedenis'] as $map) {
    if (!is_dir($map)) mkdir($map, 0750, true);
}
if (!is_dir($INHOUD)) mkdir($INHOUD, 0755, true);
// Als de data toch in de website staat: niet opvraagbaar maken
if (strpos($DATA, $documentRoot . '/') === 0 && !file_exists($DATA . '/.htaccess')) {
    file_put_contents($DATA . '/.htaccess', "Require all denied\nDeny from all\n");
    file_put_contents($DATA . '/index.html', '');
}

// ---------- Sessie ----------

$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['SERVER_PORT'] ?? '') === '443';
ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
session_name('vzv_beheer');
session_set_cookie_params([
    'lifetime' => 0,
    'path' => rtrim(dirname($_SERVER['SCRIPT_NAME']), '/') . '/',
    'secure' => $https,
    'httponly' => true,
    'samesite' => 'Strict',
]);
session_start();

if (isset($_SESSION['laatst']) && time() - $_SESSION['laatst'] > SESSIE_DUUR) {
    $_SESSION = [];
    session_regenerate_id(true);
}
$_SESSION['laatst'] = time();
$_SESSION['csrf'] ??= bin2hex(random_bytes(32));

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

// ---------- Hulpfuncties ----------

// antwoord() en fout() stoppen het script altijd
function antwoord(array $data, int $status = 200)
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function fout(string $melding, int $status = 400)
{
    antwoord(['ok' => false, 'melding' => $melding], $status);
}

function schrijfAtomisch(string $bestand, string $inhoud): void
{
    $tmp = $bestand . '.' . bin2hex(random_bytes(4)) . '.tmp';
    if (file_put_contents($tmp, $inhoud, LOCK_EX) === false || !rename($tmp, $bestand)) {
        @unlink($tmp);
        fout('Opslaan op de server mislukt. Controleer de schrijfrechten.', 500);
    }
}

function logboek(string $regel): void
{
    global $DATA;
    $wie = $_SESSION['gebruiker'] ?? '-';
    file_put_contents($DATA . '/logboek.txt', date('Y-m-d H:i:s') . " [$wie] $regel\n", FILE_APPEND | LOCK_EX);
}

function laadGebruikers(): array
{
    global $GEBRUIKERS;
    if (!file_exists($GEBRUIKERS)) return [];
    if (function_exists('opcache_invalidate')) opcache_invalidate($GEBRUIKERS, true);
    $lijst = include $GEBRUIKERS;
    return is_array($lijst) ? $lijst : [];
}

function bewaarGebruikers(array $lijst): void
{
    global $GEBRUIKERS;
    // Als PHP-bestand, zodat het via de browser nooit leesbaar is
    schrijfAtomisch($GEBRUIKERS, "<?php\nreturn " . var_export($lijst, true) . ";\n");
    if (function_exists('opcache_invalidate')) opcache_invalidate($GEBRUIKERS, true);
}

function ingelogd(): array
{
    $gebruikers = laadGebruikers();
    $naam = $_SESSION['gebruiker'] ?? null;
    if (!$naam || !isset($gebruikers[$naam])) fout('Je bent niet (meer) ingelogd.', 401);
    return ['naam' => $naam, 'rol' => $gebruikers[$naam]['rol']];
}

function alleenBeheerder(): array
{
    $ik = ingelogd();
    if ($ik['rol'] !== 'beheerder') fout('Alleen een beheerder mag dit.', 403);
    return $ik;
}

function geldigeNaam(string $naam): string
{
    $naam = strtolower(trim($naam));
    if (!preg_match('/^[a-z0-9._-]{3,40}$/', $naam)) {
        fout('Gebruikersnaam: 3 tot 40 tekens, alleen letters, cijfers, punt, streepje of liggend streepje.');
    }
    return $naam;
}

function geldigWachtwoord(string $wachtwoord): string
{
    if (mb_strlen($wachtwoord) < MIN_WACHTWOORD) fout('Kies een wachtwoord van minimaal ' . MIN_WACHTWOORD . ' tekens.');
    if (mb_strlen($wachtwoord) > 200) fout('Dat wachtwoord is te lang.');
    return $wachtwoord;
}

// ---------- Inlogpogingen beperken ----------

function pogingen(?callable $wijzig = null): array
{
    global $DATA;
    $bestand = $DATA . '/pogingen.json';
    $fh = fopen($bestand, 'c+');
    flock($fh, LOCK_EX);
    $data = json_decode(stream_get_contents($fh) ?: '[]', true) ?: [];
    // Oude regels opruimen
    $data = array_filter($data, fn($p) => time() - $p['laatst'] < BLOKKADE);
    if ($wijzig) {
        $data = $wijzig($data);
        ftruncate($fh, 0);
        rewind($fh);
        fwrite($fh, json_encode($data));
    }
    flock($fh, LOCK_UN);
    fclose($fh);
    return $data;
}

function pogingSleutels(string $naam): array
{
    $ip = 'ip:' . hash('sha256', $_SERVER['REMOTE_ADDR'] ?? '');
    return $naam === '' ? [$ip] : [$ip, 'naam:' . strtolower($naam)];
}

function controleerBlokkade(string $naam): void
{
    $data = pogingen();
    foreach (pogingSleutels($naam) as $s) {
        if (($data[$s]['aantal'] ?? 0) >= MAX_POGINGEN) {
            $minuten = (int) ceil((BLOKKADE - (time() - $data[$s]['laatst'])) / 60);
            fout("Te veel mislukte pogingen. Probeer het over $minuten minuten opnieuw.", 429);
        }
    }
}

function registreerMislukt(string $naam): void
{
    pogingen(function ($data) use ($naam) {
        foreach (pogingSleutels($naam) as $s) {
            $data[$s] = ['aantal' => ($data[$s]['aantal'] ?? 0) + 1, 'laatst' => time()];
        }
        return $data;
    });
}

function wisPogingen(string $naam): void
{
    pogingen(function ($data) use ($naam) {
        foreach (pogingSleutels($naam) as $s) unset($data[$s]);
        return $data;
    });
}

// ---------- Invoer opschonen ----------

function tekst($waarde, int $max = 200): string
{
    return mb_substr(trim(strip_tags((string) $waarde)), 0, $max);
}

function lijst($waarde, int $max): array
{
    return is_array($waarde) ? array_slice(array_values($waarde), 0, $max) : [];
}

function email($waarde): string
{
    $e = tekst($waarde, 120);
    if ($e !== '' && !filter_var($e, FILTER_VALIDATE_EMAIL)) fout("\"$e\" is geen geldig e-mailadres.");
    return $e;
}

function slug(string $tekst): string
{
    $s = strtolower(iconv('UTF-8', 'ASCII//TRANSLIT', $tekst) ?: $tekst);
    return trim(preg_replace('/[^a-z0-9]+/', '-', $s), '-') ?: 'pagina';
}

// Alleen eenvoudige opmaak blijft over; scripts, stijlen en vreemde links verdwijnen.
function schoonHtml($html): string
{
    $html = mb_substr((string) $html, 0, 100000);
    if (trim(strip_tags($html)) === '') return '';

    $doc = new DOMDocument();
    libxml_use_internal_errors(true);
    $doc->loadHTML('<?xml encoding="utf-8"?><div>' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
    libxml_clear_errors();

    $wortel = $doc->getElementsByTagName('div')->item(0);
    schoonNode($wortel);

    $uit = '';
    foreach ($wortel->childNodes as $kind) $uit .= $doc->saveHTML($kind);
    return $uit;
}

function schoonNode(DOMNode $node): void
{
    $toegestaan = ['p', 'br', 'strong', 'b', 'em', 'i', 'u', 's', 'ul', 'ol', 'li', 'h2', 'h3', 'a', 'blockquote', 'hr'];
    $weg = ['script', 'style', 'iframe', 'object', 'embed', 'template', 'svg', 'math', 'form', 'input', 'button', 'textarea', 'select'];

    foreach (iterator_to_array($node->childNodes) as $kind) {
        if ($kind instanceof DOMText) continue;
        if (!$kind instanceof DOMElement) { $node->removeChild($kind); continue; }

        $tag = strtolower($kind->tagName);
        if (in_array($tag, $weg, true)) { $node->removeChild($kind); continue; }

        schoonNode($kind);

        if (!in_array($tag, $toegestaan, true)) {
            // Onbekende tag (bijv. div of span): wel de tekst houden
            while ($kind->firstChild) $node->insertBefore($kind->firstChild, $kind);
            $node->removeChild($kind);
            continue;
        }

        $href = $tag === 'a' ? trim($kind->getAttribute('href')) : '';
        foreach (iterator_to_array($kind->attributes) as $attr) $kind->removeAttribute($attr->nodeName);

        if ($tag === 'a' && preg_match('~^(https?://|mailto:|tel:|/(?!/))~i', $href)) {
            $kind->setAttribute('href', $href);
            if (preg_match('~^https?://~i', $href)) {
                $kind->setAttribute('target', '_blank');
                $kind->setAttribute('rel', 'noopener');
            }
        }
    }
}

function persoon($p): array
{
    return ['naam' => tekst($p['naam'] ?? '', 100), 'email' => email($p['email'] ?? ''), 'telefoon' => tekst($p['telefoon'] ?? '', 30)];
}

// Controleert en schoont elk soort inhoud volgens een vast model
function schoonInhoud(string $sleutel, $data): array
{
    if (!is_array($data)) fout('Ongeldige gegevens.');

    switch ($sleutel) {
        case 'mededeling':
            // tot: moment tot wanneer de mededeling getoond wordt (JJJJ-MM-DDTUU:MM), of leeg
            $tot = preg_match('/^\d{4}-\d{2}-\d{2}(T\d{2}:\d{2})?$/', $data['tot'] ?? '') ? $data['tot'] : '';
            return ['actief' => !empty($data['actief']), 'tot' => $tot, 'html' => schoonHtml($data['html'] ?? '')];

        case 'lidmaatschap':
            return ['intro' => schoonHtml($data['intro'] ?? ''), 'letop' => schoonHtml($data['letop'] ?? '')];

        case 'vriendenclub':
            return ['html' => schoonHtml($data['html'] ?? '')];

        case 'zaalcompetitie':
            // De server haalt deze adressen zelf op: alleen gewone webpagina's toestaan
            $adres = function ($waarde, string $wat): string {
                $url = trim((string) $waarde);
                $host = strtolower((string) parse_url($url, PHP_URL_HOST));
                if ($url !== '' && (!preg_match('~^https?://~i', $url) || !filter_var($url, FILTER_VALIDATE_URL) || $host === ''
                    || $host === 'localhost' || filter_var($host, FILTER_VALIDATE_IP) || strlen($url) > 300)) {
                    fout("Vul bij $wat een geldig webadres in, beginnend met https://");
                }
                return $url;
            };
            $site = trim((string) ($data['site'] ?? ''));
            if ($site !== '' && !preg_match('~^https?://~i', $site)) $site = 'https://' . $site;
            return ['actief' => !empty($data['actief']), 'site' => $adres($site, 'de site van SZVV')];

        case 'contributie':
            return [
                'seizoen' => tekst($data['seizoen'] ?? '', 30),
                'rijen' => array_values(array_filter(array_map(fn($r) => [
                    'geboortejaar' => tekst($r['geboortejaar'] ?? '', 100),
                    'bedrag' => tekst($r['bedrag'] ?? '', 30),
                ], lijst($data['rijen'] ?? [], 50)), fn($r) => $r['geboortejaar'] !== '' || $r['bedrag'] !== '')),
            ];

        case 'bestuur':
            return array_values(array_filter(array_map(fn($p) => [
                'functie' => tekst($p['functie'] ?? '', 100),
            ] + persoon($p), lijst($data, 50)), fn($p) => $p['naam'] !== '' || $p['functie'] !== ''));

        case 'gedragsregels':
            $gebruikt = [];
            $uit = [];
            foreach (lijst($data, 30) as $pagina) {
                $titel = tekst($pagina['titel'] ?? '', 120);
                if ($titel === '') continue;
                $s = slug($titel);
                for ($basis = $s, $i = 2; in_array($s, $gebruikt, true); $i++) $s = "$basis-$i";
                $gebruikt[] = $s;
                $uit[] = [
                    'slug' => $s,
                    'titel' => $titel,
                    'personen' => array_values(array_filter(array_map('persoon', lijst($pagina['personen'] ?? [], 20)), fn($p) => $p['naam'] !== '')),
                    'html' => schoonHtml($pagina['html'] ?? ''),
                ];
            }
            return $uit;
    }
    fout('Onbekend onderdeel.');
}

function leesInhoud(string $sleutel)
{
    global $INHOUD, $STANDAARD;
    $bestand = file_exists("$INHOUD/$sleutel.json") ? "$INHOUD/$sleutel.json" : "$STANDAARD/$sleutel.json";
    $data = json_decode((string) @file_get_contents($bestand), true);
    // Zaalcompetitie: velden die later zijn bijgekomen, aanvullen uit de standaardversie
    if ($sleutel === 'zaalcompetitie' && is_array($data)) {
        $data += json_decode((string) @file_get_contents("$STANDAARD/$sleutel.json"), true) ?: [];
    }
    return $data;
}

function zetStandaardInhoud(): void
{
    global $INHOUD, $STANDAARD;
    foreach (SLEUTELS as $sleutel) {
        if (!file_exists("$INHOUD/$sleutel.json") && file_exists("$STANDAARD/$sleutel.json")) {
            copy("$STANDAARD/$sleutel.json", "$INHOUD/$sleutel.json");
        }
    }
}

// De code staat in een PHP-bestand naast dit script: via FTP te lezen, via de browser leeg.
const CODE_BESTAND = __DIR__ . '/eenmalige-code.php';

function eenmaligeCode(): string
{
    if (!file_exists(CODE_BESTAND)) {
        $code = strtoupper(bin2hex(random_bytes(5)));
        @file_put_contents(CODE_BESTAND, "<?php\n// Eenmalige code voor het aanmaken van de eerste beheerder:\n// $code\n// Dit bestand verdwijnt vanzelf zodra de beheerder is aangemaakt.\n");
    }
    preg_match('/\/\/ ([0-9A-F]{10})\n/', (string) @file_get_contents(CODE_BESTAND), $m);
    return $m[1] ?? '';
}

// ---------- Uitnodigen en wachtwoord herstellen per mail ----------

// Maakt een eenmalige link waarmee de gebruiker zelf een wachtwoord kiest.
// Alleen een hash van het token wordt bewaard.
function nieuweLink(array &$gebruikers, string $naam, int $geldig): string
{
    $token = bin2hex(random_bytes(32));
    $gebruikers[$naam]['token'] = ['hash' => hash('sha256', $token), 'tot' => time() + $geldig];
    bewaarGebruikers($gebruikers);
    return 'https://' . SITE_HOST . rtrim(dirname($_SERVER['SCRIPT_NAME']), '/') . '/#instellen=' . $token;
}

// SMTP-gegevens staan net als de gebruikers in een PHP-bestand buiten de website
function laadMailInstellingen(): array
{
    global $MAIL;
    $standaard = ['host' => '', 'poort' => 587, 'beveiliging' => 'starttls', 'gebruikersnaam' => '', 'wachtwoord' => '',
        'van' => 'noreply@' . preg_replace('/^www\./', '', SITE_HOST), 'vanNaam' => 'VZV website'];
    if (!file_exists($MAIL)) return $standaard;
    if (function_exists('opcache_invalidate')) opcache_invalidate($MAIL, true);
    $c = include $MAIL;
    return is_array($c) ? $c + $standaard : $standaard;
}

// Maakt van een mail een platte tekst en een opgemaakte HTML-versie in de huisstijl.
// $m = ['titel' => …, 'tekst' => [alinea's], 'knop' => [tekst, url] (optioneel), 'na' => [alinea's]]
// In alinea's maakt **zo** de tekst vet.
function maakMail(array $m): array
{
    $knop = $m['knop'] ?? null;
    $kaal = fn(string $s) => str_replace('**', '', $s);

    $tekst = implode("\n\n", array_map($kaal, $m['tekst']))
        . ($knop ? "\n\n{$knop[0]}:\n{$knop[1]}" : '')
        . (($m['na'] ?? []) ? "\n\n" . implode("\n\n", array_map($kaal, $m['na'])) : '')
        . "\n\nSportieve groet,\nVoetbalvereniging VZV";

    $alinea = fn(string $s) => '<p style="margin:0 0 16px;font-family:Arial,Helvetica,sans-serif;font-size:16px;line-height:1.55;color:#333333;">'
        . preg_replace('/\*\*(.+?)\*\*/', '<strong style="color:#1a1a18;">$1</strong>', htmlspecialchars($s, ENT_QUOTES, 'UTF-8')) . '</p>';
    $e = fn(string $s) => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
    $site = 'https://' . SITE_HOST . rtrim(dirname(dirname($_SERVER['SCRIPT_NAME'])), '/\\');

    $knopHtml = $knop ? '
        <table role="presentation" cellpadding="0" cellspacing="0" style="margin:8px 0 24px;"><tr>
          <td style="background:#e3000f;border-radius:6px;">
            <a href="' . $e($knop[1]) . '" style="display:inline-block;padding:15px 30px;font-family:Arial,Helvetica,sans-serif;font-size:16px;font-weight:bold;letter-spacing:0.04em;text-transform:uppercase;color:#ffffff;text-decoration:none;">' . $e($knop[0]) . '</a>
          </td></tr></table>
        <p style="margin:0 0 24px;font-family:Arial,Helvetica,sans-serif;font-size:13px;line-height:1.5;color:#8a8a85;">Werkt de knop niet? Kopieer dan deze link naar je browser:<br>
          <a href="' . $e($knop[1]) . '" style="color:#c4000d;word-break:break-all;">' . $e($knop[1]) . '</a></p>' : '';

    $html = '<!doctype html><html lang="nl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>' . $e($m['titel']) . '</title></head>
<body style="margin:0;padding:0;background:#f4f4f2;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f4f4f2;"><tr><td align="center" style="padding:32px 12px;">
  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;background:#ffffff;border-radius:12px;overflow:hidden;">
    <tr><td style="padding:24px 32px 20px;">
      <a href="' . $e($site . '/') . '"><img src="' . $e($site . '/logo.png') . '" width="150" alt="Voetbalvereniging VZV" style="display:block;border:0;width:150px;height:auto;"></a>
    </td></tr>
    <tr><td style="height:6px;line-height:6px;font-size:0;background:#e3000f;">&nbsp;</td></tr>
    <tr><td style="padding:32px 32px 8px;">
      <h1 style="margin:0 0 20px;font-family:\'Arial Narrow\',Arial,Helvetica,sans-serif;font-size:30px;line-height:1.05;font-weight:bold;font-style:italic;text-transform:uppercase;color:#1a1a18;">' . $e($m['titel']) . '</h1>
      ' . implode('', array_map($alinea, $m['tekst'])) . $knopHtml . implode('', array_map($alinea, $m['na'] ?? [])) . '
      <p style="margin:0 0 24px;font-family:Arial,Helvetica,sans-serif;font-size:16px;line-height:1.55;color:#333333;">Sportieve groet,<br><strong style="color:#1a1a18;">Voetbalvereniging VZV</strong></p>
    </td></tr>
    <tr><td style="padding:18px 32px;background:#1a1a18;font-family:Arial,Helvetica,sans-serif;font-size:13px;line-height:1.5;color:#bbbbbb;">
      <a href="' . $e($site . '/') . '" style="color:#ffffff;font-weight:bold;text-decoration:none;">vzvvoetbal.nl</a> &nbsp;·&nbsp; Deze mail is automatisch verstuurd vanuit het beheer van de website.
    </td></tr>
  </table>
</td></tr></table>
</body></html>';

    return [$tekst, $html];
}

// Verstuurt een mail via SMTP als dat is ingesteld, anders via PHP's mail().
// Geeft '' terug als het gelukt is, anders een foutmelding.
function stuurMail(string $aan, string $onderwerp, array $m): string
{
    [$tekst, $html] = maakMail($m);
    $c = laadMailInstellingen();
    $vanNaam = str_replace(["\r", "\n", '"'], '', $c['vanNaam']);
    $onderwerp = '=?UTF-8?B?' . base64_encode($onderwerp) . '?=';
    $grens = 'vzv-' . bin2hex(random_bytes(8));
    $kop = "From: \"=?UTF-8?B?" . base64_encode($vanNaam) . "?=\" <{$c['van']}>\r\n"
        . "MIME-Version: 1.0\r\nContent-Type: multipart/alternative; boundary=\"$grens\"";
    $inhoud = "--$grens\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
        . chunk_split(base64_encode($tekst))
        . "--$grens\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
        . chunk_split(base64_encode($html))
        . "--$grens--\r\n";

    if ($c['host'] === '') {
        // Met -f komt de mail minder snel in de spam; niet elke hosting staat dat toe
        $gelukt = @mail($aan, $onderwerp, $inhoud, $kop, '-f' . $c['van']) || @mail($aan, $onderwerp, $inhoud, $kop);
        return $gelukt ? '' : 'De server kon de mail niet versturen. Vul de SMTP-gegevens in bij Mail-instellingen.';
    }

    $bericht = "Date: " . date('r') . "\r\nTo: <$aan>\r\nSubject: $onderwerp\r\n"
        . 'Message-ID: <' . bin2hex(random_bytes(12)) . '@' . SITE_HOST . ">\r\n$kop\r\n\r\n$inhoud";
    try {
        smtp($c, $aan, $bericht);
        return '';
    } catch (RuntimeException $e) {
        logboek('mail mislukt: ' . $e->getMessage());
        return $e->getMessage();
    }
}

// Eenvoudige SMTP-verbinding: SSL (meestal poort 465) of STARTTLS (meestal 587), met inloggen.
function smtp(array $c, string $aan, string $bericht): void
{
    $context = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'peer_name' => $c['host']]]);
    $adres = ($c['beveiliging'] === 'ssl' ? 'ssl://' : 'tcp://') . $c['host'] . ':' . $c['poort'];
    $s = @stream_socket_client($adres, $nr, $melding, 15, STREAM_CLIENT_CONNECT, $context);
    if (!$s) throw new RuntimeException("Geen verbinding met {$c['host']}:{$c['poort']} ($melding).");
    stream_set_timeout($s, 15);

    $lees = function (array $verwacht) use ($s): void {
        $antwoord = '';
        while (($regel = fgets($s, 1024)) !== false) {
            $antwoord .= $regel;
            if (strlen($regel) < 4 || $regel[3] === ' ') break;
        }
        if (!in_array((int) substr($antwoord, 0, 3), $verwacht, true)) {
            throw new RuntimeException('De mailserver antwoordde: ' . (trim($antwoord) ?: 'niets (time-out)'));
        }
    };
    $zeg = function (string $regel, array $verwacht) use ($s, $lees): void {
        fwrite($s, $regel . "\r\n");
        $lees($verwacht);
    };

    try {
        $lees([220]);
        $zeg('EHLO ' . SITE_HOST, [250]);
        if ($c['beveiliging'] === 'starttls') {
            $zeg('STARTTLS', [220]);
            $methode = STREAM_CRYPTO_METHOD_TLS_CLIENT;
            if (defined('STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT')) $methode |= STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT;
            if (defined('STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT')) $methode |= STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT;
            if (!@stream_socket_enable_crypto($s, true, $methode)) throw new RuntimeException('Beveiligde verbinding (STARTTLS) mislukt.');
            $zeg('EHLO ' . SITE_HOST, [250]);
        }
        if ($c['gebruikersnaam'] !== '') {
            $zeg('AUTH LOGIN', [334]);
            $zeg(base64_encode($c['gebruikersnaam']), [334]);
            try {
                $zeg(base64_encode($c['wachtwoord']), [235]);
            } catch (RuntimeException $e) {
                throw new RuntimeException('Inloggen bij de mailserver mislukt. Controleer gebruikersnaam en wachtwoord.');
            }
        }
        $zeg("MAIL FROM:<{$c['van']}>", [250]);
        $zeg("RCPT TO:<$aan>", [250, 251]);
        $zeg('DATA', [354]);
        $zeg($bericht . "\r\n.", [250]);
        fwrite($s, "QUIT\r\n");
    } finally {
        fclose($s);
    }
}

function stuurUitnodiging(array &$gebruikers, string $naam): array
{
    $g = $gebruikers[$naam];
    if (empty($g['email'])) fout("$naam heeft geen e-mailadres.");
    $link = nieuweLink($gebruikers, $naam, UITNODIGING_GELDIG);
    $wie = $_SESSION['gebruiker'] ?? 'Een beheerder';
    $actief = !empty($g['hash']);
    $mailFout = stuurMail($g['email'], $actief ? 'Nieuw wachtwoord voor het beheer van de VZV-website' : 'Je account voor het beheer van de VZV-website', [
        'titel' => $actief ? 'Kies een nieuw wachtwoord' : 'Welkom bij het beheer',
        'tekst' => $actief
            ? ['Hallo,', "$wie heeft een link voor je aangevraagd om een nieuw wachtwoord te kiezen voor het beheer van de VZV-website.", "Je gebruikersnaam is **$naam**."]
            : ['Hallo,', "$wie heeft je toegang gegeven tot het beheer van de VZV-website, als **{$g['rol']}**. Daarmee kun je onder andere de mededeling op de homepage en de teksten op de site aanpassen.", "Je gebruikersnaam is **$naam**. Kies via de knop hieronder je eigen wachtwoord."],
        'knop' => [$actief ? 'Nieuw wachtwoord kiezen' : 'Wachtwoord kiezen', $link],
        'na' => ['De link is 48 uur geldig en werkt één keer. Daarna log je in via ' . 'https://' . SITE_HOST . rtrim(dirname($_SERVER['SCRIPT_NAME']), '/') . '/'],
    ]);
    logboek("uitnodiging voor $naam " . ($mailFout === '' ? 'gemaild' : 'NIET gemaild'));
    return ['ok' => true, 'gemaild' => $mailFout === '', 'mailFout' => $mailFout, 'link' => $link];
}

function logIn(string $naam): void
{
    session_regenerate_id(true);
    $_SESSION['gebruiker'] = $naam;
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}

// ---------- Verzoek afhandelen ----------

$methode = $_SERVER['REQUEST_METHOD'];
$actie = $_GET['actie'] ?? '';
$in = [];

if ($methode === 'POST') {
    // Alleen verzoeken vanaf deze site, met het geheime formuliertoken
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    if ($origin !== '' && parse_url($origin, PHP_URL_HOST) !== ($_SERVER['HTTP_HOST'] ?? '')) fout('Ongeldig verzoek.', 403);
    if (!hash_equals($_SESSION['csrf'], $_SERVER['HTTP_X_CSRF'] ?? '')) fout('Je sessie is verlopen. Ververs de pagina.', 403);

    $in = json_decode((string) file_get_contents('php://input'), true);
    if (!is_array($in)) fout('Ongeldige gegevens.');
}

$gebruikers = laadGebruikers();

switch ("$methode $actie") {

    case 'GET status':
        $naam = $_SESSION['gebruiker'] ?? null;
        if ($naam && !isset($gebruikers[$naam])) $naam = null;
        antwoord([
            'ok' => true,
            'csrf' => $_SESSION['csrf'],
            'setupNodig' => !$gebruikers,
            'codeMislukt' => !$gebruikers && eenmaligeCode() === '',
            'gebruiker' => $naam,
            'rol' => $naam ? $gebruikers[$naam]['rol'] : null,
            'email' => $naam ? ($gebruikers[$naam]['email'] ?? '') : null,
        ]);

    case 'POST setup':
        if ($gebruikers) fout('Er is al een beheerder.', 403);
        controleerBlokkade('setup');
        $code = eenmaligeCode();
        if ($code === '' || !hash_equals($code, strtoupper(trim((string) ($in['code'] ?? ''))))) {
            registreerMislukt('setup');
            fout('De eenmalige code klopt niet.', 403);
        }
        $naam = geldigeNaam((string) ($in['gebruikersnaam'] ?? ''));
        $hash = password_hash(geldigWachtwoord((string) ($in['wachtwoord'] ?? '')), PASSWORD_DEFAULT);
        bewaarGebruikers([$naam => ['hash' => $hash, 'rol' => 'beheerder', 'email' => email($in['email'] ?? ''), 'aangemaakt' => date('c')]]);
        @unlink(CODE_BESTAND);
        @unlink($DATA . '/eenmalige-code.txt'); // oude plek, uit een eerdere versie
        zetStandaardInhoud();
        logIn($naam);
        logboek('eerste beheerder aangemaakt');
        antwoord(['ok' => true, 'csrf' => $_SESSION['csrf']]);

    case 'POST inloggen':
        $naam = strtolower(trim((string) ($in['gebruikersnaam'] ?? '')));
        $wachtwoord = (string) ($in['wachtwoord'] ?? '');
        controleerBlokkade($naam);

        // Ook bij een onbekende naam een echte hash controleren, zodat de responstijd niets verraadt.
        // Een uitgenodigde gebruiker zonder wachtwoord kan nog niet inloggen.
        $bestaat = !empty($gebruikers[$naam]['hash']);
        $hash = $bestaat ? $gebruikers[$naam]['hash'] : password_hash(bin2hex(random_bytes(8)), PASSWORD_DEFAULT);
        if (!password_verify($wachtwoord, $hash) || !$bestaat) {
            registreerMislukt($naam);
            fout('Gebruikersnaam of wachtwoord klopt niet.', 401);
        }
        wisPogingen($naam);
        if (password_needs_rehash($hash, PASSWORD_DEFAULT)) {
            $gebruikers[$naam]['hash'] = password_hash($wachtwoord, PASSWORD_DEFAULT);
            bewaarGebruikers($gebruikers);
        }
        logIn($naam);
        logboek('ingelogd');
        antwoord(['ok' => true, 'csrf' => $_SESSION['csrf'], 'gebruiker' => $naam, 'rol' => $gebruikers[$naam]['rol'], 'email' => $gebruikers[$naam]['email'] ?? '']);

    case 'POST wachtwoord-vergeten':
        // Altijd hetzelfde antwoord, zodat niemand kan uitproberen welke namen of adressen bestaan
        $wie = strtolower(trim((string) ($in['gebruikersnaam'] ?? '')));
        controleerBlokkade($wie);
        registreerMislukt($wie); // telt als poging: beperkt het aantal mails
        foreach ($gebruikers as $naam => $g) {
            if ($wie === '' || ($wie !== $naam && $wie !== strtolower($g['email'] ?? '')) || empty($g['email'])) continue;
            $link = nieuweLink($gebruikers, $naam, HERSTEL_GELDIG);
            stuurMail($g['email'], 'Nieuw wachtwoord voor het beheer van de VZV-website', [
                'titel' => 'Wachtwoord vergeten?',
                'tekst' => ['Hallo,', "Er is gevraagd om een nieuw wachtwoord voor jouw account **$naam** in het beheer van de VZV-website."],
                'knop' => ['Nieuw wachtwoord kiezen', $link],
                'na' => ['De link is 1 uur geldig en werkt één keer.', 'Heb je dit niet zelf gevraagd? Dan kun je deze mail negeren; je wachtwoord blijft hetzelfde.'],
            ]);
            logboek("herstellink gevraagd voor $naam");
            break;
        }
        antwoord(['ok' => true]);

    case 'POST wachtwoord-instellen':
        controleerBlokkade(''); // alleen per IP: het token zelf is niet te raden
        $tokenHash = hash('sha256', (string) ($in['token'] ?? ''));
        $gevonden = null;
        foreach ($gebruikers as $naam => $g) {
            if (isset($g['token']) && hash_equals($g['token']['hash'], $tokenHash) && $g['token']['tot'] > time()) $gevonden = $naam;
        }
        if ($gevonden === null) {
            registreerMislukt('');
            fout('Deze link is verlopen of al gebruikt. Vraag een nieuwe aan via "Wachtwoord vergeten?".', 403);
        }
        $gebruikers[$gevonden]['hash'] = password_hash(geldigWachtwoord((string) ($in['wachtwoord'] ?? '')), PASSWORD_DEFAULT);
        unset($gebruikers[$gevonden]['token']);
        bewaarGebruikers($gebruikers);
        wisPogingen($gevonden);
        logIn($gevonden);
        logboek('wachtwoord ingesteld via link');
        antwoord(['ok' => true, 'csrf' => $_SESSION['csrf'], 'gebruiker' => $gevonden, 'rol' => $gebruikers[$gevonden]['rol'], 'email' => $gebruikers[$gevonden]['email'] ?? '']);

    case 'POST uitloggen':
        logboek('uitgelogd');
        $_SESSION = [];
        session_regenerate_id(true);
        antwoord(['ok' => true]);

    case 'GET lees':
        ingelogd();
        $sleutel = $_GET['sleutel'] ?? '';
        if (!in_array($sleutel, SLEUTELS, true)) fout('Onbekend onderdeel.');
        antwoord(['ok' => true, 'data' => leesInhoud($sleutel)]);

    case 'POST opslaan':
        ingelogd();
        $sleutel = (string) ($in['sleutel'] ?? '');
        if (!in_array($sleutel, SLEUTELS, true)) fout('Onbekend onderdeel.');
        $data = schoonInhoud($sleutel, $in['data'] ?? null);

        // Reservekopie van de vorige versie (de laatste 30 per onderdeel)
        $huidig = "$INHOUD/$sleutel.json";
        if (file_exists($huidig)) {
            copy($huidig, "$DATA/geschiedenis/$sleutel-" . date('Ymd-His') . '-' . $_SESSION['gebruiker'] . '.json');
            $oud = glob("$DATA/geschiedenis/$sleutel-*.json");
            sort($oud);
            foreach (array_slice($oud, 0, max(0, count($oud) - 30)) as $f) unlink($f);
        }
        schrijfAtomisch($huidig, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        logboek("$sleutel opgeslagen");
        antwoord(['ok' => true, 'data' => $data]);

    case 'POST wachtwoord':
        $ik = ingelogd();
        if (!password_verify((string) ($in['huidig'] ?? ''), $gebruikers[$ik['naam']]['hash'])) fout('Je huidige wachtwoord klopt niet.', 403);
        $gebruikers[$ik['naam']]['hash'] = password_hash(geldigWachtwoord((string) ($in['nieuw'] ?? '')), PASSWORD_DEFAULT);
        unset($gebruikers[$ik['naam']]['token']);
        bewaarGebruikers($gebruikers);
        session_regenerate_id(true);
        logboek('wachtwoord gewijzigd');
        antwoord(['ok' => true]);

    case 'GET gebruikers':
        alleenBeheerder();
        $lijst = [];
        foreach ($gebruikers as $naam => $g) {
            $lijst[] = ['naam' => $naam, 'rol' => $g['rol'], 'email' => $g['email'] ?? '', 'actief' => !empty($g['hash']), 'aangemaakt' => $g['aangemaakt'] ?? ''];
        }
        antwoord(['ok' => true, 'gebruikers' => $lijst]);

    case 'POST gebruiker-toevoegen':
        alleenBeheerder();
        $naam = geldigeNaam((string) ($in['gebruikersnaam'] ?? ''));
        if (isset($gebruikers[$naam])) fout('Die gebruikersnaam bestaat al.');
        $email = email($in['email'] ?? '');
        if ($email === '') fout('Vul een e-mailadres in; daar gaat de uitnodiging naartoe.');
        $rol = ($in['rol'] ?? '') === 'beheerder' ? 'beheerder' : 'redacteur';
        // Nog geen wachtwoord: dat kiest de gebruiker zelf via de link in de uitnodiging
        $gebruikers[$naam] = ['hash' => '', 'rol' => $rol, 'email' => $email, 'aangemaakt' => date('c')];
        bewaarGebruikers($gebruikers);
        logboek("gebruiker $naam ($rol) toegevoegd");
        antwoord(stuurUitnodiging($gebruikers, $naam));

    case 'POST gebruiker-uitnodigen':
        alleenBeheerder();
        $naam = strtolower((string) ($in['gebruikersnaam'] ?? ''));
        if (!isset($gebruikers[$naam])) fout('Die gebruiker bestaat niet.');
        antwoord(stuurUitnodiging($gebruikers, $naam));

    case 'POST gebruiker-email':
        // Iedereen mag zijn eigen adres wijzigen, een beheerder ook dat van anderen
        $ik = ingelogd();
        $naam = strtolower((string) ($in['gebruikersnaam'] ?? $ik['naam']));
        if ($naam !== $ik['naam'] && $ik['rol'] !== 'beheerder') fout('Alleen een beheerder mag dit.', 403);
        if (!isset($gebruikers[$naam])) fout('Die gebruiker bestaat niet.');
        $gebruikers[$naam]['email'] = email($in['email'] ?? '');
        bewaarGebruikers($gebruikers);
        logboek("e-mailadres van $naam gewijzigd");
        antwoord(['ok' => true, 'email' => $gebruikers[$naam]['email']]);

    case 'GET mail-instellingen':
        alleenBeheerder();
        $c = laadMailInstellingen();
        // Het wachtwoord gaat nooit terug naar de browser
        $c['wachtwoordIngesteld'] = $c['wachtwoord'] !== '';
        unset($c['wachtwoord']);
        antwoord(['ok' => true, 'instellingen' => $c]);

    case 'POST mail-instellingen':
        alleenBeheerder();
        $oud = laadMailInstellingen();
        $host = tekst($in['host'] ?? '', 120);
        if ($host !== '' && !preg_match('/^[a-z0-9.-]+$/i', $host)) fout('Dat is geen geldige servernaam.');
        $poort = (int) ($in['poort'] ?? 0);
        if ($host !== '' && ($poort < 1 || $poort > 65535)) fout('Vul een geldige poort in (meestal 587 of 465).');
        $van = email($in['van'] ?? '');
        if ($van === '') fout('Vul het afzenderadres in.');
        $wachtwoord = (string) ($in['wachtwoord'] ?? '');
        $c = [
            'host' => $host,
            'poort' => $poort ?: 587,
            'beveiliging' => in_array($in['beveiliging'] ?? '', ['ssl', 'starttls', 'geen'], true) ? $in['beveiliging'] : 'starttls',
            'gebruikersnaam' => tekst($in['gebruikersnaam'] ?? '', 120),
            // Leeg laten betekent: huidig wachtwoord houden
            'wachtwoord' => $wachtwoord !== '' ? mb_substr($wachtwoord, 0, 200) : $oud['wachtwoord'],
            'van' => $van,
            'vanNaam' => tekst($in['vanNaam'] ?? '', 80) ?: 'VZV website',
        ];
        if ($c['gebruikersnaam'] === '') $c['wachtwoord'] = '';
        schrijfAtomisch($MAIL, "<?php\nreturn " . var_export($c, true) . ";\n");
        if (function_exists('opcache_invalidate')) opcache_invalidate($MAIL, true);
        logboek('mail-instellingen gewijzigd');
        antwoord(['ok' => true]);

    case 'POST mail-test':
        $ik = alleenBeheerder();
        $aan = email($in['aan'] ?? '');
        if ($aan === '') fout('Vul een adres in voor de testmail.');
        $mailFout = stuurMail($aan, 'Testmail van de VZV-website', [
            'titel' => 'Het werkt!',
            'tekst' => ['Hallo,', "Dit is een testmail uit het beheer van de VZV-website, verstuurd door **{$ik['naam']}**.", 'Komt deze aan, dan zijn de mail-instellingen goed. Uitnodigingen en wachtwoord-links komen er voortaan zo uit te zien.'],
        ]);
        if ($mailFout !== '') fout($mailFout);
        logboek("testmail naar $aan");
        antwoord(['ok' => true]);

    case 'POST gebruiker-verwijderen':
        $ik = alleenBeheerder();
        $naam = strtolower((string) ($in['gebruikersnaam'] ?? ''));
        if ($naam === $ik['naam']) fout('Je kunt jezelf niet verwijderen.');
        if (!isset($gebruikers[$naam])) fout('Die gebruiker bestaat niet.');
        unset($gebruikers[$naam]);
        bewaarGebruikers($gebruikers);
        logboek("gebruiker $naam verwijderd");
        antwoord(['ok' => true]);
}

fout('Onbekende actie.', 404);
