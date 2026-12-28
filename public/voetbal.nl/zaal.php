<?php
// Zaalcompetitie van de jeugd (SZVV Jeugdwintercompetitie) als extra programma naast Sportlink.
// SZVV publiceert het programma als HTML-export van een Excel-bestand. We halen alleen de
// wedstrijden van VZV-teams eruit en bewaren ze als cache/zaal.json, in dezelfde vorm als
// de Sportlink-gegevens (thuisteam, uitteam, wedstrijddatum, ...) plus "zaal": true.
// Wordt geladen door update_teams_cache.php en agenda.php.

require_once __DIR__ . '/szvv.php';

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

// Haal de wedstrijden uit de HTML van SZVV (programma of uitslagen); standaard alleen die van VZV-teams.
// Gelezen op betekenis, niet op kolomnummer:
//   - een kopregel heeft een datum ("zaterdag 12 december 2026") en de sporthal ("DE TERP - Wieringerwerf");
//   - een wedstrijdregel heeft een poule ("JO12 - 4"), twee teams met "-" ertussen, een tijd ("9:40")
//     en daarna eventueel de score ("3 - 1"); het wedstrijdnummer staat (soms) vóór de poule.
// SZVV zet regels soms dubbel op de pagina (verborgen met nummer, zichtbaar zonder): die tellen één keer.
function zaalWedstrijdenUitHtml(string $html, bool $alles = false): array
{
    $maanden = ['januari' => 1, 'februari' => 2, 'maart' => 3, 'april' => 4, 'mei' => 5, 'juni' => 6, 'juli' => 7,
        'augustus' => 8, 'september' => 9, 'oktober' => 10, 'november' => 11, 'december' => 12];
    $amsterdam = new DateTimeZone('Europe/Amsterdam');
    $isPoule = fn($c) => (bool) preg_match('/^[A-Z]{1,3}\d{1,2}\s*-\s*\d{1,2}$/i', $c);
    $isLeeg = fn($c) => $c === '' || $c === '-' || $c === '#';

    $hal = '';
    $datum = null;
    $perSleutel = [];
    foreach (szvvRegels($html) as [, $td]) {
        // Kopregel: een cel met een volledige datum
        $datumCel = null;
        foreach ($td as $i => $cel) {
            if (preg_match('/(\d{1,2})\s+([a-z]+)\s+(\d{4})$/iu', $cel, $m) && isset($maanden[mb_strtolower($m[2])])) {
                $datum = sprintf('%04d-%02d-%02d', $m[3], $maanden[mb_strtolower($m[2])], $m[1]);
                $datumCel = $i;
            }
        }
        if ($datumCel !== null) {
            // De sporthal: de eerste gevulde cel die geen datum, nummer of streepje is
            $hal = '';
            foreach ($td as $i => $cel) {
                if ($i !== $datumCel && !$isLeeg($cel) && !preg_match('/^\d+$/', $cel)) { $hal = $cel; break; }
            }
            continue;
        }

        // Wedstrijdregel: tijd, en daarvóór poule, thuis, "-", uit
        $t = null;
        foreach ($td as $i => $cel) if (preg_match('/^(\d{1,2}):(\d{2})$/', $cel)) { $t = $i; break; }
        if (!$datum || $t === null) continue;
        $p = null;
        for ($i = $t - 1; $i >= 0; $i--) if ($isPoule($td[$i])) { $p = $i; break; }
        if ($p === null) continue;
        $teams = array_values(array_filter(array_slice($td, $p + 1, $t - $p - 1), fn($c) => !$isLeeg($c)));
        if (count($teams) !== 2) continue;
        [$thuis, $tegen] = $teams;
        if (!$alles && !preg_match('/^VZV\b/i', $thuis) && !preg_match('/^VZV\b/i', $tegen)) continue;
        // Wedstrijdnummer: de gevulde cel vóór de poule, als dat een getal is
        $nr = null;
        for ($i = $p - 1; $i >= 0; $i--) {
            if ($td[$i] === '') continue;
            if (preg_match('/^\d+$/', $td[$i])) $nr = (int) $td[$i];
            break;
        }
        // Score: de eerste twee getallen na de tijd, met een "-" ertussen (". - ." = nog niet gespeeld)
        $na = array_values(array_filter(array_slice($td, $t + 1), fn($c) => $c !== ''));
        $gespeeld = count($na) >= 3 && preg_match('/^\d+$/', $na[0]) && $na[1] === '-' && preg_match('/^\d+$/', $na[2]);

        $sleutel = "$datum {$td[$t]} $thuis|$tegen";
        if (isset($perSleutel[$sleutel]) && ($perSleutel[$sleutel]['nr'] !== null || $nr === null)) {
            // Al gezien: alleen de score aanvullen
            if ($gespeeld && $perSleutel[$sleutel]['uitslag'] === null) $perSleutel[$sleutel]['uitslag'] = "$na[0] - $na[2]";
            continue;
        }
        $vorige = $perSleutel[$sleutel] ?? null;

        // "DE TERP - Wieringerwerf" of "T ZIJVELD - 't Veld - hal 2"
        $delen = array_map('trim', explode(' - ', $hal));
        $naam = zaalNaam($delen[0] ?? '');
        if ($naam !== '' && !preg_match('/hal$/iu', $naam)) $naam = "Sporthal $naam";
        if (!empty($delen[2])) $naam .= ' (' . $delen[2] . ')';

        preg_match('/^(\d{1,2}):(\d{2})$/', $td[$t], $tijd);
        $moment = new DateTime(sprintf('%s %02d:%02d:00', $datum, $tijd[1], $tijd[2]), $amsterdam);
        $uitslag = $gespeeld ? "$na[0] - $na[2]" : ($vorige['uitslag'] ?? null);
        $perSleutel[$sleutel] = [
            'nr'             => $nr,
            'wedstrijddatum' => $moment->format('Y-m-d\TH:i:sO'),
            'aanvangstijd'   => $moment->format('H:i'),
            'thuisteam'      => $thuis,
            'uitteam'        => $tegen,
            'accommodatie'   => $naam,
            'plaats'         => $delen[1] ?? '',
            'klassepoule'    => 'Zaalcompetitie SZVV ' . $td[$p],
            'poule'          => zaalPoule($td[$p]),
            'uitslag'        => $uitslag,
        ];
    }

    // Wedstrijdcode: negatief, zodat hij nooit botst met Sportlink. Met wedstrijdnummer zoals altijd
    // (datum * 1000 + nummer); zonder nummer een vaste code uit tijd en teams (vanaf 500 op die dag).
    $uit = [];
    $bezet = [];
    foreach ($perSleutel as $w) if ($w['nr'] !== null) $bezet[substr($w['wedstrijddatum'], 0, 10) . ' ' . $w['nr']] = true;
    foreach ($perSleutel as $w) {
        $dag = substr($w['wedstrijddatum'], 0, 10);
        $nr = $w['nr'];
        if ($nr === null) {
            $nr = 500 + crc32($w['aanvangstijd'] . '|' . $w['thuisteam'] . '|' . $w['uitteam']) % 499;
            while (isset($bezet["$dag $nr"])) $nr = $nr >= 998 ? 500 : $nr + 1;
            $bezet["$dag $nr"] = true;
        }
        unset($w['nr']);
        $uit[] = ['wedstrijdcode' => -((int) str_replace('-', '', $dag) * 1000 + $nr)] + $w + [
            'status' => $w['uitslag'] !== null ? 'Gespeeld' : 'Te spelen',
            'zaal'   => true,
        ];
    }
    usort($uit, fn($a, $b) => strcmp($a['wedstrijddatum'], $b['wedstrijddatum']));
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
// Per poule: een regel "poule JO12-4", dan de kopregel (TEAM G W G V PNT DV DT DS) en de teams.
// De kolommen volgen uit de kopregel, dus een extra of verschoven kolom maakt niet uit.
// Poules waarvan de stand niet klopt (zie szvvStandFout), vallen weg; de reden staat in $fouten.
function zaalStandenUitHtml(string $html, ?array &$fouten = null): array
{
    $standen = [];
    $poule = '';
    $kol = null;
    foreach (szvvRegels($html) as [, $td]) {
        foreach ($td as $cel) {
            if (preg_match('/^poule\s+\S/i', $cel)) { $poule = zaalPoule($cel); $kol = null; continue 2; }
        }
        if ($poule === '') continue;
        if ($k = szvvKolommen($td)) { $kol = $k; continue; }
        if ($kol === null || !($r = szvvStandRegel($td, $kol))) continue;
        unset($r['straf']);
        $standen[$poule][] = $r;
    }
    $fouten = [];
    foreach ($standen as $p => &$regels) {
        foreach ($regels as $i => &$r) $r['positie'] ??= $i + 1;
        unset($r);
        if ($f = szvvStandFout($regels)) { $fouten[$p] = $f; unset($standen[$p]); }
    }
    unset($regels);
    return array_filter($standen, fn($regels) => (bool) array_filter($regels, fn($r) => preg_match('/^VZV\b/i', $r['team'])));
}

// Stand per poule uitgerekend uit de uitslagen (alle wedstrijden, niet alleen die van VZV),
// voor poules waarin VZV speelt. Reserve als de standenpagina niet te lezen is.
function zaalStandenUitUitslagen(array $alleWedstrijden): array
{
    $perPoule = [];
    $teams = [];
    foreach ($alleWedstrijden as $w) {
        $teams[$w['poule']][$w['thuisteam']] = $teams[$w['poule']][$w['uitteam']] = true;
        if ($w['uitslag'] === null || !preg_match('/^(\d+) - (\d+)$/', $w['uitslag'], $s)) continue;
        $perPoule[$w['poule']][] = ['thuis' => $w['thuisteam'], 'uit' => $w['uitteam'], 'a' => (int) $s[1], 'b' => (int) $s[2]];
    }
    $uit = [];
    foreach ($teams as $poule => $namen) {
        if (!preg_grep('/^VZV\b/i', array_keys($namen))) continue;
        $uit[$poule] = szvvStandUitUitslagen($perPoule[$poule] ?? [], array_keys($namen));
    }
    return $uit;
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

    // Programma (alle wedstrijden: die van de andere teams zijn nodig om zelf een stand uit te rekenen)
    $html = zaalHaal($c['bron']);
    if (!$html) return; // site even onbereikbaar: vorige gegevens laten staan
    $alle = zaalWedstrijdenUitHtml($html, true);
    $vanVzv = fn($w) => preg_match('/^VZV\b/i', $w['thuisteam']) || preg_match('/^VZV\b/i', $w['uitteam']);
    $wedstrijden = array_values(array_filter($alle, $vanVzv));

    // Ineens niets of veel minder te lezen: waarschijnlijk een andere opmaak. Dan de vorige gegevens houden.
    $vorige = zaalWedstrijden($cacheDir);
    $fout = szvvWedstrijdenFout(count($wedstrijden), count($vorige));
    szvvMelding($cacheDir, 'jeugd: programma', $fout);
    if ($fout) return;

    $dagen = array_map(fn($w) => substr($w['wedstrijddatum'], 0, 10), $wedstrijden);
    $status['eerste'] = $dagen ? min($dagen) : null;
    $status['laatste'] = $dagen ? max($dagen) : null;
    file_put_contents($statusBestand, json_encode($status, JSON_UNESCAPED_SLASHES), LOCK_EX);

    // Geen VZV-wedstrijden, of het programma is van een afgelopen (of nog ver weg liggend) seizoen
    if (!zaalSeizoen($status['eerste'], $status['laatste'])) {
        $leeg();
        return;
    }

    // Uitslagen: zelfde opmaak; scores van daar gaan vóór, wedstrijden die alleen daar staan komen erbij.
    // Op datum, tijd en teams (niet op wedstrijdcode: niet elke regel heeft een wedstrijdnummer).
    $sleutel = fn($w) => $w['wedstrijddatum'] . ' ' . $w['thuisteam'] . '|' . $w['uitteam'];
    $html = zaalHaal($c['uitslagen'] ?? '');
    if ($html) {
        $uitslagen = zaalWedstrijdenUitHtml($html, true);
        $gespeeldVzv = fn($lijst) => count(array_filter($lijst, fn($w) => $w['uitslag'] !== null && $vanVzv($w)));
        $fout = szvvWedstrijdenFout($gespeeldVzv($uitslagen), $gespeeldVzv($vorige));
        szvvMelding($cacheDir, 'jeugd: uitslagen', $fout);
        if (!$fout) {
            $perSleutel = [];
            foreach ($alle as $w) $perSleutel[$sleutel($w)] = $w;
            foreach ($uitslagen as $u) {
                $k = $sleutel($u);
                if (!isset($perSleutel[$k])) $perSleutel[$k] = $u;
                elseif ($u['uitslag'] !== null) {
                    $perSleutel[$k]['uitslag'] = $u['uitslag'];
                    $perSleutel[$k]['status'] = 'Gespeeld';
                }
            }
            $alle = array_values($perSleutel);
            usort($alle, fn($a, $b) => strcmp($a['wedstrijddatum'], $b['wedstrijddatum']));
            $wedstrijden = array_values(array_filter($alle, $vanVzv));
        }
    }
    zaalSchrijf($bestand, zaalAdressen($wedstrijden, $cacheDir));

    // Standen: van de standenpagina als die klopt; anders zelf uitgerekend uit de uitslagen;
    // en als dat ook niet kan de vorige stand.
    $poules = array_unique(array_column($wedstrijden, 'poule'));
    $vorigeStanden = is_file($standenBestand) ? (json_decode((string) file_get_contents($standenBestand), true) ?: []) : [];
    $html = zaalHaal($c['standen'] ?? '');
    $fouten = [];
    $vanSzvv = $html ? zaalStandenUitHtml($html, $fouten) : [];
    $berekend = zaalStandenUitUitslagen($alle);
    $standen = [];
    $zelf = [];
    foreach ($poules as $p) {
        $gespeeld = array_sum(array_column($berekend[$p] ?? [], 'gespeeld'));
        if (isset($vanSzvv[$p])) $standen[$p] = $vanSzvv[$p];
        elseif ($gespeeld > 0) { $standen[$p] = $berekend[$p]; $zelf[] = $p; }
        elseif (isset($vorigeStanden[$p])) $standen[$p] = $vorigeStanden[$p];
    }
    // Melden als de standenpagina er wel is, maar (een deel) niet te lezen is terwijl er al gespeeld is
    $fout = null;
    if ($html && ($fouten || $zelf)) {
        $fout = $zelf ? 'stand van ' . implode(', ', $zelf) . ' niet te lezen, zelf uitgerekend uit de uitslagen' : '';
        foreach ($fouten as $p => $f) $fout .= ($fout === '' ? '' : '; ') . "poule $p: $f";
    }
    szvvMelding($cacheDir, 'jeugd: standen', $fout);
    if ($standen) zaalSchrijf($standenBestand, (object) $standen);
    elseif (!$poules) file_put_contents($standenBestand, '{}', LOCK_EX);
}

// Inhoud van cache/zaal.json (leeg als die er niet is)
function zaalWedstrijden(string $cacheDir): array
{
    $bestand = $cacheDir . '/zaal.json';
    return file_exists($bestand) ? (json_decode(file_get_contents($bestand), true) ?: []) : [];
}
