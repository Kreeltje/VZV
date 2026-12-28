<?php
// Zaalvoetbal van ZVV VZV (senioren, vrouwen en junioren) in de competitie van SZVV.
// SZVV heeft een wedstrijdkalender (wedstrijden/wedkal.php, het hele seizoen met uitslagen) en
// standen per klasse (standen/standen.php, via een formulier). We halen de wedstrijden van
// "VZV, ZVV - ..." eruit en de standen van hun klassen, en bewaren alles als cache/zaalvoetbal.json
// voor de pagina /zaalvoetbal/. Wordt geladen door update_teams_cache.php.
//
// Op de site heten de teams gewoon "VZV 1", "VZV Vr 1", "VZV O15-1" (zonder sponsornaam).

require_once __DIR__ . '/szvv.php';
require_once __DIR__ . '/zaal.php'; // zaalInstellingen, zaalHaal, zaalSchrijf, zaalAbsoluut, ZAAL_SITE

const ZVV_VZV = '/^VZV,\s*ZVV\b/i';
// Tot zoveel dagen na de laatste wedstrijd blijft het zaalvoetbal op de site (en in het menu)
const ZVV_NA = 14;

// Winterstop: SZVV publiceert het programma na de winterstop pas later. Is de laatste bekende
// wedstrijd in november t/m februari, dan is het seizoen nog niet afgelopen: blijf tonen tot 1 april
// (daarna gewoon ZVV_NA dagen na de laatste wedstrijd zodra het nieuwe programma er staat).
function zvvNa(?string $laatste): int
{
    if (!$laatste || !($t = strtotime($laatste))) return ZVV_NA;
    $maand = (int) date('n', $t);
    if (!in_array($maand, [11, 12, 1, 2], true)) return ZVV_NA;
    $jaar = (int) date('Y', $t) + ($maand >= 11 ? 1 : 0);
    $tot = strtotime("$jaar-04-01");
    return max(ZVV_NA, (int) ceil(($tot - $t) / 86400));
}

// "VZV, ZVV - 1 Rowa" -> "VZV 1", "VZV, ZVV - Vr 1" -> "VZV Vr 1", "VZV, ZVV - O15-1" -> "VZV O15-1"
function zvvTeamNaam(string $s): string
{
    if (preg_match('/^VZV,\s*ZVV\s*-\s*(Vr\s*\d+|O\d+\s*-\s*\d+|\d+)/i', $s, $m)) {
        $t = preg_replace('/\s+/', '', $m[1]);
        $t = preg_replace('/^vr(\d+)$/i', 'Vr $1', $t);
        return 'VZV ' . strtoupper(substr($t, 0, 1)) . substr($t, 1);
    }
    return trim(preg_replace(ZVV_VZV, 'VZV', $s));
}

// Namen van tegenstanders netjes: "Wieringermeer, CV - 5" -> "CV Wieringermeer 5",
// "Schagen United - Vr 1" -> "Schagen United Vr 1"
function zvvTegenNaam(string $s): string
{
    if (preg_match('/^([^,]+),\s*([^-]+?)\s*-\s*(.+)$/', $s, $m)) $s = "$m[2] $m[1] $m[3]";
    $s = preg_replace('/\s+-\s+/', ' ', $s);
    return trim(preg_replace('/\s+/', ' ', $s));
}

function zvvNaam(string $s): string
{
    return preg_match(ZVV_VZV, $s) ? zvvTeamNaam($s) : zvvTegenNaam($s);
}

// "Zijveld, 't" -> "'t Zijveld", "Terp, de" -> "De Terp"
function zvvHal(string $s): string
{
    if (preg_match('/^(.+?),\s*(.+)$/', trim($s), $m)) {
        $voor = strtolower($m[2]) === "'t" ? "'t" : ucfirst($m[2]);
        return "$voor $m[1]";
    }
    return trim($s);
}

function zvvCellen(string $rij): array
{
    preg_match_all('~<t[dh]\b[^>]*>(.*?)</t[dh]>~is', $rij, $cellen);
    return array_map(fn($s) => trim(preg_replace('/[\s\x{00A0}]+/u', ' ', html_entity_decode(strip_tags($s), ENT_QUOTES | ENT_HTML5, 'UTF-8'))), $cellen[1]);
}

function zvvUtf8(string $html): string
{
    return mb_check_encoding($html, 'UTF-8') ? $html : mb_convert_encoding($html, 'UTF-8', 'Windows-1252');
}

// Adressen van de sporthallen (SZVV: organisatie/hallen.php, per hal organisatie/hal.php?id=..).
// Geeft ["Spartahal" => ["adres" => "Zuiderweg 2 a, 1741 NA Schagen", "plaats" => "Schagen"], ...]
function zvvHallen(string $origin): array
{
    $uit = [];
    $lijst = zaalHaal($origin . '/organisatie/hallen.php');
    preg_match_all('~<option[^>]*value=["\']?(\d+)["\']?[^>]*>(.*?)</option>~is', zvvUtf8($lijst), $opties, PREG_SET_ORDER);
    foreach ($opties as [, $id, $naam]) {
        $html = zvvUtf8(zaalHaal($origin . '/organisatie/hal.php?id=' . $id));
        // Na de navigatielink: straat<br>postcode plaats<br>
        if (!preg_match('~navigatie\s*</a>(.*)$~is', $html, $m)) continue;
        $regels = array_values(array_filter(array_map(
            fn($s) => trim(html_entity_decode(strip_tags($s), ENT_QUOTES | ENT_HTML5, 'UTF-8')),
            preg_split('~<br\s*/?>~i', $m[1])
        ), 'strlen'));
        if (count($regels) < 2 || !preg_match('/^\d{4}\s*[A-Z]{2}\s+(.+)$/i', $regels[1], $p)) continue;
        $uit[trim(html_entity_decode(strip_tags($naam), ENT_QUOTES | ENT_HTML5, 'UTF-8'))] = [
            'adres' => "$regels[0], $regels[1]",
            'plaats' => trim($p[1]),
        ];
    }
    return $uit;
}

// Wedstrijden uit de wedstrijdkalender; standaard alleen die van VZV.
// Gelezen op betekenis: een datum (21-08-2026), daarna de sporthal, een tijd (20:40), de competitie,
// de twee teams en eventueel de score ("8", "-", "2"). Extra of lege kolommen maken niet uit.
function zvvWedstrijdenUitHtml(string $html, array $hallen = [], bool $alles = false): array
{
    $amsterdam = new DateTimeZone('Europe/Amsterdam');
    $uit = [];
    foreach (szvvRegels($html) as [$attributen, $td, $rij]) {
        $d = $t = null;
        foreach ($td as $i => $cel) {
            if ($d === null && preg_match('/^(\d{2})-(\d{2})-(\d{4})$/', $cel, $dm)) $d = $i;
            elseif ($d !== null && preg_match('/^(\d{1,2}):(\d{2})$/', $cel, $tm)) { $t = $i; break; }
        }
        if ($d === null || $t === null) continue;
        $tussen = array_values(array_filter(array_slice($td, $d + 1, $t - $d - 1), 'strlen'));
        $na = array_values(array_filter(array_slice($td, $t + 1), 'strlen'));
        if (count($na) < 3) continue;
        [$competitie, $thuis, $tegen] = $na;
        $thuisVzv = (bool) preg_match(ZVV_VZV, $thuis);
        if (!$alles && !$thuisVzv && !preg_match(ZVV_VZV, $tegen)) continue;

        $moment = new DateTime(sprintf('%s-%s-%s %02d:%02d:00', $dm[3], $dm[2], $dm[1], $tm[1], $tm[2]), $amsterdam);
        // De score: getal, "-", getal na de teams
        $a = $na[3] ?? '';
        $b = ($na[4] ?? '') === '-' ? ($na[5] ?? '') : '';
        $gespeeld = preg_match('/^\d+$/', $a) && preg_match('/^\d+$/', $b);
        $hal = $tussen[0] ?? '';

        $uit[] = [
            // Vaste code (voor de agenda), boven de Sportlink-wedstrijdcodes: het wedstrijdnummer van SZVV
            // (openOverlay('100330304')), dat gelijk blijft als de wedstrijd verzet wordt. Zonder nummer
            // (zou niet moeten voorkomen) de oude manier, op datum en teams.
            'code'       => preg_match("~openOverlay\\('(\\d{1,10})'\\)~", $attributen . $rij, $nr)
                ? 20000000000 + (int) $nr[1]
                : 10000000000 + crc32($moment->format('Y-m-d') . '|' . $thuis . '|' . $tegen),
            'datum'      => $moment->format('Y-m-d\TH:i:sP'),
            'tijd'       => $moment->format('H:i'),
            'team'       => zvvTeamNaam($thuisVzv ? $thuis : $tegen),
            'thuis'      => zvvNaam($thuis),
            'uit'        => zvvNaam($tegen),
            'thuiswedstrijd' => $thuisVzv,
            'hal'        => zvvHal($hal),
            'adres'      => $hallen[$hal]['adres'] ?? null,
            'plaats'     => $hallen[$hal]['plaats'] ?? null,
            'competitie' => $competitie,
            'uitslag'    => $gespeeld ? "$a-$b" : null,
            // SZVV: vet = definitief, schuin = nog in behandeling (concept, kan nog verschuiven)
            'concept'    => !$gespeeld && (bool) preg_match('~<i>\s*\d{2}-\d{2}-\d{4}~i', $rij), // datum in schuine letters
        ];
    }
    usort($uit, fn($x, $y) => strcmp($x['datum'], $y['datum']));
    return $uit;
}

// Keuzelijst op de standenpagina: "2e klasse" => "11"
function zvvCompetities(string $html): array
{
    $uit = [];
    if (preg_match('~<select[^>]*name=["\']?comp["\']?[^>]*>(.*?)</select>~is', zvvUtf8($html), $s)) {
        preg_match_all('~<option[^>]*value=["\']?([^"\'\s>]+)["\']?[^>]*>(.*?)</option>~is', $s[1], $opties, PREG_SET_ORDER);
        foreach ($opties as [, $waarde, $tekst]) $uit[mb_strtolower(trim(strip_tags($tekst)))] = $waarde;
    }
    return $uit;
}

// Stand van één klasse. De kolommen volgen uit de kopregel ("team gespeeld gewonnen gelijk verloren
// punten voor tegen saldo strafpunten"), dus een extra of verschoven kolom maakt niet uit.
// Klopt de stand niet (zie szvvStandFout), dan een lege lijst; de reden staat in $fout.
function zvvStandUitHtml(string $html, ?string &$fout = null): array
{
    $uit = [];
    $kol = null;
    foreach (szvvRegels($html) as [, $td]) {
        if ($kol === null) { $kol = szvvKolommen($td); continue; }
        if (!($r = szvvStandRegel($td, $kol))) continue;
        $uit[] = $r;
    }
    $fout = $kol === null ? 'geen kopregel gevonden' : szvvStandFout($uit);
    if ($fout) return [];
    return array_map(fn($r, $i) => [
        'positie'  => $i + 1,
        'team'     => zvvNaam($r['team']),
        'gespeeld' => $r['gespeeld'],
        'gewonnen' => $r['gewonnen'],
        'gelijk'   => $r['gelijk'],
        'verloren' => $r['verloren'],
        'punten'   => $r['punten'],
        'voor'     => $r['voor'],
        'tegen'    => $r['tegen'],
        'eigen'    => (bool) preg_match(ZVV_VZV, $r['team']),
    ], $uit, array_keys($uit));
}

// Stand van een klasse uitgerekend uit de uitslagen in de wedstrijdkalender (reserve)
function zvvStandUitUitslagen(array $alleWedstrijden, string $competitie): array
{
    $uitslagen = [];
    $teams = [];
    foreach ($alleWedstrijden as $w) {
        if (mb_strtolower($w['competitie']) !== mb_strtolower($competitie)) continue;
        $teams[$w['thuis']] = $teams[$w['uit']] = true;
        if ($w['uitslag'] !== null && preg_match('/^(\d+)-(\d+)$/', $w['uitslag'], $s)) {
            $uitslagen[] = ['thuis' => $w['thuis'], 'uit' => $w['uit'], 'a' => (int) $s[1], 'b' => (int) $s[2]];
        }
    }
    return array_map(fn($r) => $r + ['eigen' => (bool) preg_match('/^VZV\b/', $r['team'])], szvvStandUitUitslagen($uitslagen, array_keys($teams)));
}

function zvvPost(string $url, array $velden): string
{
    $context = stream_context_create(['http' => [
        'method' => 'POST', 'timeout' => 15, 'user_agent' => 'VZV website (vzvvoetbal.nl)',
        'header' => 'Content-Type: application/x-www-form-urlencoded',
        'content' => http_build_query($velden),
    ]]);
    return (string) @file_get_contents($url, false, $context);
}

// Volgorde: senioren (1, 2, 3), vrouwen, dan jeugd van oud naar jong
function zvvTeamVolgorde(string $a, string $b): int
{
    $sleutel = function (string $n): array {
        if (preg_match('/^VZV (\d+)$/', $n, $m)) return [0, (int) $m[1]];
        if (preg_match('/^VZV Vr (\d+)$/', $n, $m)) return [1, (int) $m[1]];
        if (preg_match('/^VZV O(\d+)-(\d+)$/', $n, $m)) return [2, 100 - (int) $m[1], (int) $m[2]];
        return [3, $n];
    };
    return $sleutel($a) <=> $sleutel($b);
}

// De wedstrijden in de vorm van Sportlink (voor agenda.php), met zaalvoetbal => true
function zaalvoetbalWedstrijden(string $cacheDir): array
{
    $bestand = $cacheDir . '/zaalvoetbal.json';
    $z = is_file($bestand) ? (json_decode((string) file_get_contents($bestand), true) ?: []) : [];
    $uit = [];
    foreach ($z['wedstrijden'] ?? [] as $w) {
        if (empty($w['code'])) continue;
        $uit[] = [
            'wedstrijdcode'  => $w['code'],
            'wedstrijddatum' => $w['datum'],
            'aanvangstijd'   => $w['tijd'],
            'thuisteam'      => $w['thuis'],
            'uitteam'        => $w['uit'],
            'accommodatie'   => $w['hal'],
            'adres'          => $w['adres'] ?? null,
            'klassepoule'    => 'Zaalvoetbal ' . $w['competitie'],
            'uitslag'        => $w['uitslag'],
            'team'           => $w['team'],
            'zaalvoetbal'    => true,
            'concept'        => !empty($w['concept']),
        ];
    }
    return $uit;
}

// "VZV 1" -> "zaal-vzv-1" (zoals de site de teampagina's noemt)
function zaalvoetbalSlug(string $naam): string
{
    return 'zaal-' . trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($naam)), '-');
}

// Ververs cache/zaalvoetbal.json. In het seizoen elk $maxLeeftijd (op een wedstrijdavond elke
// 10 minuten), daarbuiten één keer per week kijken of er een nieuw seizoen is.
function ververZaalvoetbal(string $cacheDir, int $maxLeeftijd): void
{
    $bestand = $cacheDir . '/zaalvoetbal.json';
    $statusBestand = $cacheDir . '/zaalvoetbal-status.json';
    $c = zaalInstellingen();
    $site = trim((string) ($c['site'] ?? '')) ?: ZAAL_SITE;
    if (!preg_match('~^https?://~i', $site)) $site = 'https://' . $site;
    // www.szvv.nl heeft geen geldig certificaat: altijd zonder www
    $origin = 'https://' . preg_replace('/^www\./', '', strtolower((string) parse_url($site, PHP_URL_HOST)));

    $status = is_file($statusBestand) ? (json_decode((string) file_get_contents($statusBestand), true) ?: []) : [];
    // versie: ophogen als de opbouw van zaalvoetbal.json verandert, dan wordt hij meteen opnieuw gemaakt
    $zelfde = ($status['origin'] ?? null) === $origin && ($status['versie'] ?? 1) === 4;
    $vandaag = (new DateTime('now', new DateTimeZone('Europe/Amsterdam')))->format('Y-m-d');
    $inSeizoen = $zelfde && zaalSeizoen($status['eerste'] ?? null, $status['laatste'] ?? null, zvvNa($status['laatste'] ?? null));
    $wedstrijdavond = in_array($vandaag, $status['dagen'] ?? [], true) && (int) date('G') >= 17;
    $wacht = !$inSeizoen ? ZAAL_BUITEN_SEIZOEN : ($wedstrijdavond ? 10 * 60 : $maxLeeftijd);
    if ($zelfde && time() - ($status['opgehaald'] ?? 0) < $wacht - 30) return;
    $status = ['origin' => $origin, 'versie' => 4, 'opgehaald' => time()] + ($zelfde ? $status : []);
    file_put_contents($statusBestand, json_encode($status), LOCK_EX); // ook bij mislukken: niet bij elke bezoeker opnieuw

    $leeg = ['bijgewerkt' => date('c'), 'bron' => $origin, 'teams' => [], 'wedstrijden' => [], 'standen' => (object) []];

    $html = zaalHaal($origin . '/wedstrijden/wedkal.php');
    if ($html === '') return; // site even onbereikbaar: vorige gegevens laten staan
    // Adressen van de sporthallen: één keer per week bijwerken
    $hallenBestand = $cacheDir . '/zaalvoetbal-hallen.json';
    $hallen = is_file($hallenBestand) ? (json_decode((string) file_get_contents($hallenBestand), true) ?: []) : [];
    if (!$hallen || time() - filemtime($hallenBestand) > 7 * 86400) {
        $nieuw = zvvHallen($origin);
        if ($nieuw) zaalSchrijf($hallenBestand, $hallen = $nieuw);
        else @touch($hallenBestand); // niet bij elke ronde opnieuw proberen
    }
    // Alle wedstrijden (die van de andere teams zijn nodig om zelf een stand uit te rekenen)
    $alle = zvvWedstrijdenUitHtml($html, $hallen, true);
    $wedstrijden = array_values(array_filter($alle, fn($w) => preg_match('/^VZV\b/', $w['thuis']) || preg_match('/^VZV\b/', $w['uit'])));

    // Ineens niets of veel minder te lezen: waarschijnlijk een andere opmaak. Dan de vorige gegevens houden.
    $vorige = is_file($bestand) ? (json_decode((string) file_get_contents($bestand), true) ?: []) : [];
    $fout = szvvWedstrijdenFout(count($wedstrijden), count($vorige['wedstrijden'] ?? []));
    szvvMelding($cacheDir, 'zaalvoetbal: programma', $fout);
    if ($fout) return;

    $dagen = array_values(array_unique(array_map(fn($w) => substr($w['datum'], 0, 10), $wedstrijden)));
    $status['eerste'] = $dagen ? min($dagen) : null;
    $status['laatste'] = $dagen ? max($dagen) : null;
    $status['dagen'] = $dagen;
    file_put_contents($statusBestand, json_encode($status), LOCK_EX);

    // Buiten het seizoen een lege lijst: dan verdwijnen de pagina's en het menu-item vanzelf
    if (!zaalSeizoen($status['eerste'], $status['laatste'], zvvNa($status['laatste']))) {
        zaalSchrijf($bestand, $leeg);
        return;
    }

    // Teams met hun (laatste) competitie
    $teams = [];
    // Beide kanten: bij een onderling duel (VZV 2 - VZV 3) spelen er twee VZV-teams
    foreach ($wedstrijden as $w) {
        foreach ([$w['thuis'], $w['uit']] as $naam) if (preg_match('/^VZV\b/', $naam)) $teams[$naam] = $w['competitie'];
    }
    uksort($teams, 'zvvTeamVolgorde');

    // Standen van de klassen waarin VZV speelt: van de standenpagina als die klopt; anders de vorige
    // stand; en als die er niet is zelf uitgerekend uit de uitslagen. (In de wedstrijdkalender
    // ontbreken soms wedstrijden die SZVV wel meetelt, dus de vorige stand is meestal preciezer.)
    $standen = $vorige['standen'] ?? [];
    $formulier = zaalHaal($origin . '/standen/standen.php');
    $comps = zvvCompetities($formulier);
    $fouten = [];
    foreach (array_unique(array_values($teams)) as $competitie) {
        $id = $comps[mb_strtolower(trim($competitie))] ?? null;
        $fout = null;
        $stand = [];
        if ($id !== null) {
            $html = zvvPost($origin . '/standen/standen.php', ['comp' => $id, 'submit' => 'OK']);
            $stand = $html ? zvvStandUitHtml($html, $fout) : [];
        } elseif ($formulier !== '') {
            $fout = 'klasse niet in de keuzelijst van de standenpagina';
        }
        if (!$stand && empty($standen[$competitie])) {
            $berekend = zvvStandUitUitslagen($alle, $competitie);
            if (array_sum(array_column($berekend, 'gespeeld')) > 0) {
                $stand = $berekend;
                if ($fout) $fout .= ', zelf uitgerekend uit de uitslagen';
            }
        } elseif (!$stand && $fout) {
            $fout .= ', de vorige stand blijft staan';
        }
        if ($fout) $fouten[] = "$competitie: $fout";
        if ($stand) $standen[$competitie] = $stand;
    }
    szvvMelding($cacheDir, 'zaalvoetbal: standen', $fouten ? implode('; ', $fouten) : null);
    $standen = array_intersect_key($standen, array_flip(array_values($teams)));

    zaalSchrijf($bestand, [
        'bijgewerkt'  => date('c'),
        'bron'        => $origin,
        'teams'       => array_map(fn($naam, $comp) => ['naam' => $naam, 'competitie' => $comp], array_keys($teams), array_values($teams)),
        'wedstrijden' => $wedstrijden,
        'standen'     => (object) $standen,
    ]);
}
