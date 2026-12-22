<?php
// Zaalcompetitie van de jeugd (SZVV Jeugdwintercompetitie) als extra programma naast Sportlink.
// SZVV publiceert het programma als HTML-export van een Excel-bestand. We halen alleen de
// wedstrijden van VZV-teams eruit en bewaren ze als cache/zaal.json, in dezelfde vorm als
// de Sportlink-gegevens (thuisteam, uitteam, wedstrijddatum, ...) plus "zaal": true.
// Wordt geladen door update_teams_cache.php en agenda.php.

// De instellingen (aan/uit en de adressen) staan in het beheer van de site, onderdeel
// "Zaalcompetitie": /inhoud/zaalcompetitie.json, anders de standaardversie.
const ZAAL_VOORAF = 14; // dagen vóór de eerste speeldag al tonen (programma staat er dan vaak al)
const ZAAL_NA = 7;      // dagen na de laatste speeldag nog tonen (laatste uitslagen)

function zaalInstellingen(): array
{
    $webroot = dirname(__DIR__);
    $lees = function (string $bestand): array {
        $c = is_file($bestand) ? json_decode((string) file_get_contents($bestand), true) : null;
        return is_array($c) ? $c : [];
    };
    $standaard = $lees("$webroot/beheer/standaard/zaalcompetitie.json");
    $eigen = $lees("$webroot/inhoud/zaalcompetitie.json");
    // Velden die in een eerder opgeslagen versie nog niet bestonden, komen uit de standaardversie
    return ($eigen ?: $standaard) + $standaard + ['actief' => false];
}

const ZAAL_BUITEN_SEIZOEN = 7 * 86400; // buiten het seizoen: één keer per week kijken of er een nieuw programma is

// Valt vandaag binnen de periode van de wedstrijden (met wat marge)? De periode volgt uit het
// programma zelf: eerste en laatste speeldag van de VZV-wedstrijden.
function zaalSeizoen(?string $eerste, ?string $laatste, int $na = ZAAL_NA): bool
{
    if (!$eerste || !$laatste) return false;
    $vandaag = (new DateTime('now', new DateTimeZone('Europe/Amsterdam')))->format('Y-m-d');
    return $vandaag >= date('Y-m-d', strtotime($eerste . ' -' . ZAAL_VOORAF . ' days'))
        && $vandaag <= date('Y-m-d', strtotime($laatste . ' +' . $na . ' days'));
}

// "T ZIJVELD" -> "'t Zijveld", "DE TERP" -> "De Terp"
function zaalNaam(string $s): string
{
    $s = mb_convert_case(mb_strtolower(trim($s), 'UTF-8'), MB_CASE_TITLE, 'UTF-8');
    $s = preg_replace("/^T\s/u", "'t ", $s);
    return preg_replace("/'T\b/u", "'t", $s);
}

// Haal de wedstrijden van VZV-teams uit de HTML van SZVV
function zaalWedstrijdenUitHtml(string $html): array
{
    // De export is Windows-1252; maak er UTF-8 van
    if (!mb_check_encoding($html, 'UTF-8')) $html = mb_convert_encoding($html, 'UTF-8', 'Windows-1252');

    $tekst = fn($s) => trim(preg_replace('/[\s\x{00A0}]+/u', ' ', html_entity_decode(strip_tags($s), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    $maanden = ['januari' => 1, 'februari' => 2, 'maart' => 3, 'april' => 4, 'mei' => 5, 'juni' => 6, 'juli' => 7,
        'augustus' => 8, 'september' => 9, 'oktober' => 10, 'november' => 11, 'december' => 12];
    $amsterdam = new DateTimeZone('Europe/Amsterdam');

    $hal = '';
    $datum = null;
    $uit = [];
    preg_match_all('~<tr\b[^>]*>(.*?)</tr>~is', $html, $rijen);
    foreach ($rijen[1] as $rij) {
        preg_match_all('~<td\b[^>]*>(.*?)</td>~is', $rij, $cellen);
        $td = array_map($tekst, $cellen[1]);

        // Kopregel van een blok: "#", "DE TERP - Wieringerwerf", ..., "zaterdag 12 december 2026"
        if (($td[1] ?? '') === '#') {
            $hal = $td[2] ?? '';
            $datum = null;
            foreach ($td as $cel) {
                if (preg_match('/(\d{1,2})\s+([a-z]+)\s+(\d{4})$/iu', $cel, $m) && isset($maanden[mb_strtolower($m[2])])) {
                    $datum = sprintf('%04d-%02d-%02d', $m[3], $maanden[mb_strtolower($m[2])], $m[1]);
                }
            }
            continue;
        }

        // Wedstrijdregel: nr, poule, thuis, "-", uit, tijd, leeg, score thuis, "-", score uit
        if (!$datum || !preg_match('/^\d+$/', $td[1] ?? '') || ($td[4] ?? '') !== '-' || !preg_match('/^(\d{1,2}):(\d{2})$/', $td[6] ?? '', $t)) continue;
        $thuis = $td[3] ?? '';
        $tegen = $td[5] ?? '';
        if (!preg_match('/^VZV\b/i', $thuis) && !preg_match('/^VZV\b/i', $tegen)) continue;

        // "DE TERP - Wieringerwerf" of "T ZIJVELD - 't Veld - hal 2"
        $delen = array_map('trim', explode(' - ', $hal));
        $naam = zaalNaam($delen[0] ?? '');
        if ($naam !== '' && !preg_match('/hal$/iu', $naam)) $naam = "Sporthal $naam";
        if (!empty($delen[2])) $naam .= ' (' . $delen[2] . ')';

        $moment = new DateTime(sprintf('%s %02d:%02d:00', $datum, $t[1], $t[2]), $amsterdam);
        $scoreThuis = $td[8] ?? '';
        $scoreUit = $td[10] ?? '';
        $gespeeld = preg_match('/^\d+$/', $scoreThuis) && preg_match('/^\d+$/', $scoreUit);

        $uit[] = [
            // Negatief, zodat het nooit botst met een wedstrijdcode van Sportlink
            'wedstrijdcode'  => -((int) str_replace('-', '', $datum) * 1000 + (int) $td[1]),
            'wedstrijddatum' => $moment->format('Y-m-d\TH:i:sO'),
            'aanvangstijd'   => $moment->format('H:i'),
            'thuisteam'      => $thuis,
            'uitteam'        => $tegen,
            'accommodatie'   => $naam,
            'plaats'         => $delen[1] ?? '',
            'klassepoule'    => 'Zaalcompetitie SZVV ' . ($td[2] ?? ''),
            'poule'          => zaalPoule($td[2] ?? ''),
            'status'         => $gespeeld ? 'Gespeeld' : 'Te spelen',
            'uitslag'        => $gespeeld ? "$scoreThuis - $scoreUit" : null,
            'zaal'           => true,
        ];
    }
    return $uit;
}

// Volledig adres van een sporthal uit de hallenlijst van SZVV (cache/zaalvoetbal-hallen.json,
// bijgehouden door zaalvoetbal.php). De namen verschillen in schrijfwijze: "Sporthal De Terp" /
// "Terp, de", "Sporthal 't Zijveld (hal 2)" / "Zijveld, 't". Vergelijk daarom zonder lidwoorden,
// "sporthal" en de toevoeging tussen haakjes.
function zaalHalSleutel(string $s): string
{
    $s = mb_strtolower(preg_replace('/\(.*?\)/u', '', $s), 'UTF-8');
    $s = preg_replace("/\b(sporthal|de|het)\b|'t\b|\bt\b/u", ' ', $s);
    return preg_replace('/[^\p{L}\p{N}]+/u', '', $s);
}

function zaalAdressen(array $wedstrijden, string $cacheDir): array
{
    $bestand = $cacheDir . '/zaalvoetbal-hallen.json';
    $hallen = is_file($bestand) ? (json_decode((string) file_get_contents($bestand), true) ?: []) : [];
    $perSleutel = [];
    foreach ($hallen as $naam => $h) if (!empty($h['adres'])) $perSleutel[zaalHalSleutel($naam)] = $h['adres'];
    foreach ($wedstrijden as &$w) {
        $adres = $perSleutel[zaalHalSleutel($w['accommodatie'] ?? '')] ?? null;
        if ($adres) $w['adres'] = $adres;
    }
    return $wedstrijden;
}

// "JO12 - 4" en "poule JO12-4" -> "JO12-4"
function zaalPoule(string $s): string
{
    return strtoupper(preg_replace('/\s+/', '', preg_replace('/^poule\s*/i', '', trim($s))));
}

// Standen per poule, alleen de poules waarin een VZV-team speelt:
// ["JO12-4" => [["positie" => 1, "team" => "...", "gespeeld" => 0, ...], ...], ...]
function zaalStandenUitHtml(string $html): array
{
    if (!mb_check_encoding($html, 'UTF-8')) $html = mb_convert_encoding($html, 'UTF-8', 'Windows-1252');
    $tekst = fn($s) => trim(preg_replace('/[\s\x{00A0}]+/u', ' ', html_entity_decode(strip_tags($s), ENT_QUOTES | ENT_HTML5, 'UTF-8')));

    $standen = [];
    $poule = '';
    preg_match_all('~<tr\b[^>]*>(.*?)</tr>~is', $html, $rijen);
    foreach ($rijen[1] as $rij) {
        preg_match_all('~<td\b[^>]*>(.*?)</td>~is', $rij, $cellen);
        $td = array_map($tekst, $cellen[1]);

        // Kopregel: "-", "poule JO12-4", "TUSSENSTAND"
        foreach ($td as $cel) {
            if (preg_match('/^poule\s+\S/i', $cel)) { $poule = zaalPoule($cel); continue 2; }
        }
        // Teamregel: positie, team, G, W, GL, V, PNT, DV, DT, DS. Waar die begint, verschilt
        // (SZVV zet er soms lege kolommen voor): zoek de eerste cel met een getal en daarna een teamnaam.
        if ($poule === '') continue;
        $td = array_values(array_filter($td, fn($c) => $c !== ''));
        $i = 0;
        while ($i < count($td) && !preg_match('/^\d+$/', $td[$i])) $i++;
        $r = array_slice($td, $i);
        if (!preg_match('/^\d+$/', $r[0] ?? '') || preg_match('/^-?\d+$/', $r[1] ?? '0') || !preg_match('/^\d+$/', $r[6] ?? '')) continue;
        $standen[$poule][] = [
            'positie'  => (int) $r[0],
            'team'     => $r[1],
            'gespeeld' => (int) ($r[2] ?? 0),
            'gewonnen' => (int) ($r[3] ?? 0),
            'gelijk'   => (int) ($r[4] ?? 0),
            'verloren' => (int) ($r[5] ?? 0),
            'punten'   => (int) $r[6],
            'voor'     => (int) ($r[7] ?? 0),
            'tegen'    => (int) ($r[8] ?? 0),
        ];
    }
    return array_filter($standen, fn($regels) => (bool) array_filter($regels, fn($r) => preg_match('/^VZV\b/i', $r['team'])));
}

// Op de site van SZVV (in het beheer in te stellen, standaard https://szvv.nl) staat in het menu
// een kopje "jeugdwintercompetitie" met links naar programma, uitslagen en standen.
// zaalVindBronnen() zoekt die op: eerst op de homepage zelf, dan in de frames ervan (szvv.nl is
// opgebouwd uit frames) en anders in menu.php. Geeft ['bron' => ..., 'uitslagen' => ..., 'standen' => ...],
// [] als het kopje er niet staat, of null als de site niet bereikbaar is.
const ZAAL_SITE = 'https://szvv.nl';

// Adres van een link op een pagina, zonder ?t=... (dat verandert bij elke keer laden)
function zaalAbsoluut(string $href, string $pagina): string
{
    $href = html_entity_decode(preg_replace('/[?#].*$/', '', trim($href)), ENT_QUOTES);
    if (preg_match('~^https?://~i', $href)) return str_replace(' ', '%20', $href);
    $p = parse_url($pagina);
    $origin = $p['scheme'] . '://' . $p['host'];
    $map = isset($p['path']) ? preg_replace('~[^/]*$~', '', $p['path']) : '/';
    return str_replace(' ', '%20', $origin . (str_starts_with($href, '/') ? $href : $map . $href));
}

function zaalLinksUitMenu(string $html, string $pagina, string $host): array
{
    $start = stripos($html, 'jeugdwintercompetitie');
    if ($start === false) return [];
    // Alleen dit onderdeel van het menu: tot het volgende kopje
    $eind = stripos($html, 'AccordionPanelTab', $start + 25);
    $stuk = substr($html, $start, $eind === false ? 4000 : $eind - $start);

    $uit = [];
    preg_match_all('~<a\b[^>]*href\s*=\s*["\']([^"\']+)["\'][^>]*>(.*?)</a>~is', $stuk, $links, PREG_SET_ORDER);
    foreach ($links as [, $href, $tekst]) {
        $tekst = strtolower(trim(strip_tags($tekst)));
        $soort = ['programma' => 'bron', 'uitslagen' => 'uitslagen', 'standen' => 'standen'][$tekst] ?? null;
        if (!$soort || isset($uit[$soort])) continue;
        $url = zaalAbsoluut($href, $pagina);
        // Alleen pagina's van de SZVV-site zelf
        if (preg_replace('/^www\./', '', strtolower((string) parse_url($url, PHP_URL_HOST))) !== $host) continue;
        $uit[$soort] = $url;
    }
    return isset($uit['bron']) ? $uit : [];
}

function zaalVindBronnen(string $site): ?array
{
    $site = trim($site) ?: ZAAL_SITE;
    if (!preg_match('~^https?://~i', $site)) $site = 'https://' . $site;
    $p = parse_url($site);
    if (empty($p['host'])) return null;
    $host = preg_replace('/^www\./', '', strtolower($p['host']));
    // www.szvv.nl heeft geen geldig certificaat: dan zonder www
    $origins = array_unique([$p['scheme'] . '://' . $p['host'], $p['scheme'] . '://' . $host]);

    foreach ($origins as $origin) {
        $home = zaalHaal($origin . '/');
        if ($home === '') continue;
        $paginas = [$origin . '/' => $home];
        preg_match_all('~<i?frame\b[^>]*\bsrc\s*=\s*["\']?([^"\'\s>]+)~i', $home, $frames);
        // Een frame met "menu" in de naam eerst: dan is het meestal bij de eerste poging raak
        $srcs = array_merge($frames[1], ['menu.php']);
        usort($srcs, fn($a, $b) => (int) (stripos($b, 'menu') !== false) <=> (int) (stripos($a, 'menu') !== false));
        foreach ($srcs as $src) {
            $url = zaalAbsoluut($src, $origin . '/');
            if (isset($paginas[$url]) || preg_replace('/^www\./', '', strtolower((string) parse_url($url, PHP_URL_HOST))) !== $host) continue;
            if (count($paginas) > 8) break;
            $paginas[$url] = null;
        }
        foreach ($paginas as $url => $html) {
            $html ??= zaalHaal($url);
            if ($html !== '' && ($gevonden = zaalLinksUitMenu($html, $url, $host))) return $gevonden;
        }
        return []; // site bereikbaar, maar geen jeugdwintercompetitie in het menu
    }
    return null;
}

function zaalHaal(string $url): string
{
    if ($url === '') return '';
    $context = stream_context_create(['http' => ['timeout' => 15, 'user_agent' => 'VZV website (vzvvoetbal.nl)']]);
    return (string) @file_get_contents($url, false, $context);
}

function zaalSchrijf(string $bestand, $data): void
{
    $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if (!file_exists($bestand) || md5_file($bestand) !== md5($json)) file_put_contents($bestand, $json, LOCK_EX);
    else touch($bestand);
}

// Ververs cache/zaal.json (programma + uitslagen) en cache/zaal-standen.json als ze ouder zijn
// dan $maxLeeftijd seconden. Lukt het ophalen niet, of staat er ineens niets meer in (andere
// opmaak?), dan blijft de vorige versie staan.
function ververZaal(string $cacheDir, int $maxLeeftijd): void
{
    $bestand = $cacheDir . '/zaal.json';
    $standenBestand = $cacheDir . '/zaal-standen.json';
    $statusBestand = $cacheDir . '/zaal-status.json';
    @unlink($cacheDir . '/zaal-bron.txt'); // oude versie
    $c = zaalInstellingen();
    $leeg = function () use ($bestand, $standenBestand): void {
        if (!file_exists($bestand) || trim((string) file_get_contents($bestand)) !== '[]') file_put_contents($bestand, '[]', LOCK_EX);
        if (!file_exists($standenBestand) || trim((string) file_get_contents($standenBestand)) !== '{}') file_put_contents($standenBestand, '{}', LOCK_EX);
    };

    // Uitgezet in het beheer: niets ophalen, niets tonen
    if (empty($c['actief'])) {
        $leeg();
        @unlink($statusBestand);
        return;
    }

    // In het seizoen (volgens het programma van de vorige keer) zo vaak als $maxLeeftijd,
    // daarbuiten één keer per week. Ander adres van de SZVV-site ingesteld: meteen.
    $status = is_file($statusBestand) ? (json_decode((string) file_get_contents($statusBestand), true) ?: []) : [];
    $sleutel = trim((string) ($c['site'] ?? '')) ?: ZAAL_SITE;
    $zelfde = ($status['sleutel'] ?? null) === $sleutel;
    $inSeizoen = $zelfde && zaalSeizoen($status['eerste'] ?? null, $status['laatste'] ?? null);
    $wacht = $inSeizoen ? $maxLeeftijd : ZAAL_BUITEN_SEIZOEN;
    if ($zelfde && time() - ($status['opgehaald'] ?? 0) < $wacht - 30) {
        if (!$inSeizoen) $leeg();
        return;
    }
    $status = ['sleutel' => $sleutel, 'opgehaald' => time()] + ($zelfde ? $status : []);
    file_put_contents($statusBestand, json_encode($status), LOCK_EX); // ook bij mislukken: niet bij elke bezoeker opnieuw

    // Adressen zelf opzoeken in het menu van de SZVV-site: buiten het seizoen bij elke (wekelijkse)
    // controle, in het seizoen hooguit één keer per dag. Site onbereikbaar: de vorige adressen.
    if (!$inSeizoen || empty($status['gevonden']) || time() - ($status['gezocht'] ?? 0) > 86400) {
        $gevonden = zaalVindBronnen($sleutel);
        if ($gevonden !== null) {
            $status['gevonden'] = $gevonden;
            $status['gezocht'] = time();
        }
    }
    file_put_contents($statusBestand, json_encode($status, JSON_UNESCAPED_SLASHES), LOCK_EX);
    $c = ($status['gevonden'] ?? []) + ['bron' => '', 'uitslagen' => '', 'standen' => ''];
    if ($c['bron'] === '') { $leeg(); return; } // geen jeugdwintercompetitie te vinden

    // Programma
    $html = zaalHaal($c['bron']);
    if (!$html) return; // site even onbereikbaar: vorige gegevens laten staan
    $wedstrijden = zaalWedstrijdenUitHtml($html);
    $dagen = array_map(fn($w) => substr($w['wedstrijddatum'], 0, 10), $wedstrijden);
    $status['eerste'] = $dagen ? min($dagen) : null;
    $status['laatste'] = $dagen ? max($dagen) : null;
    file_put_contents($statusBestand, json_encode($status, JSON_UNESCAPED_SLASHES), LOCK_EX);

    // Geen VZV-wedstrijden, of het programma is van een afgelopen (of nog ver weg liggend) seizoen
    if (!zaalSeizoen($status['eerste'], $status['laatste'])) {
        $leeg();
        return;
    }

    // Uitslagen: zelfde opmaak; scores van daar gaan vóór, wedstrijden die alleen daar staan komen erbij
    $html = zaalHaal($c['uitslagen'] ?? '');
    if ($html) {
        $perCode = array_column($wedstrijden, null, 'wedstrijdcode');
        foreach (zaalWedstrijdenUitHtml($html) as $u) {
            if (!isset($perCode[$u['wedstrijdcode']])) $perCode[$u['wedstrijdcode']] = $u;
            elseif ($u['uitslag'] !== null) {
                $perCode[$u['wedstrijdcode']]['uitslag'] = $u['uitslag'];
                $perCode[$u['wedstrijdcode']]['status'] = 'Gespeeld';
            }
        }
        $wedstrijden = array_values($perCode);
        usort($wedstrijden, fn($a, $b) => strcmp($a['wedstrijddatum'], $b['wedstrijddatum']));
    }
    zaalSchrijf($bestand, zaalAdressen($wedstrijden, $cacheDir));

    // Standen
    $html = zaalHaal($c['standen'] ?? '');
    $standen = $html ? zaalStandenUitHtml($html) : [];
    if ($standen) zaalSchrijf($standenBestand, (object) $standen);
    elseif (($c['standen'] ?? '') === '' || $html) file_put_contents($standenBestand, '{}', LOCK_EX);
}

// Inhoud van cache/zaal.json (leeg als die er niet is)
function zaalWedstrijden(string $cacheDir): array
{
    $bestand = $cacheDir . '/zaal.json';
    return file_exists($bestand) ? (json_decode(file_get_contents($bestand), true) ?: []) : [];
}
