<?php
// Test van het uitlezen van de SZVV-pagina's (public/voetbal.nl/zaal.php en zaalvoetbal.php).
//
//   php tests/szvv/test.php              testen
//   php tests/szvv/test.php --bijwerken  verwacht.json opnieuw maken (na een bewuste wijziging)
//
// De .htm-bestanden hier zijn opgeslagen pagina's van szvv.nl (december 2026). Naast de pagina's zelf
// test het varianten met een andere opmaak (extra kolommen, verborgen regels weg, kolommen in een
// andere volgorde, andere namen in de kopregel): daar moet hetzelfde uitkomen. En kapotte varianten:
// die moeten worden afgekeurd, zodat ze nooit op de site komen.
// Nieuwe pagina's opslaan (bijv. als SZVV iets veranderd heeft): zie LEESMIJ.md.

define('SZVV_GEEN_MAIL', 1);
require __DIR__ . '/../../public/voetbal.nl/zaalvoetbal.php';

$map = __DIR__;
$lees = fn($f) => file_get_contents("$map/$f");
$geslaagd = $mislukt = 0;
function controleer(string $naam, bool $ok, string $uitleg = ''): void
{
    global $geslaagd, $mislukt;
    $ok ? $geslaagd++ : $mislukt++;
    echo ($ok ? '  ok    ' : '  FOUT  ') . $naam . ($uitleg !== '' ? "  ($uitleg)" : '') . "\n";
}

// Wat er uit de pagina's komt
function alles(callable $pagina): array
{
    $uit = [
        'jwc_programma' => zaalWedstrijdenUitHtml($pagina('jwc_programma.htm')),
        'jwc_uitslagen' => zaalWedstrijdenUitHtml($pagina('jwc_uitslagen.htm')),
        'jwc_standen'   => zaalStandenUitHtml($pagina('jwc_standen.htm')),
        'wedkal'        => zvvWedstrijdenUitHtml($pagina('wedkal.htm')),
    ];
    foreach (glob(__DIR__ . '/stand-*.htm') as $s) $uit[basename($s, '.htm')] = zvvStandUitHtml($pagina(basename($s)));
    return $uit;
}
// Vergelijken zonder wedstrijdcode (die hangt af van het wedstrijdnummer, en dat ontbreekt in sommige varianten)
$zonderCode = fn(array $a) => array_map(fn($x) => is_array($x) && isset($x[0]['wedstrijdcode'])
    ? array_map(fn($w) => array_diff_key($w, ['wedstrijdcode' => 1]), $x) : $x, $a);

$verwachtBestand = "$map/verwacht.json";
$nu = alles($lees);
if (in_array('--bijwerken', $argv, true)) {
    file_put_contents($verwachtBestand, json_encode($nu, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n");
    echo "verwacht.json bijgewerkt\n";
    exit;
}
$verwacht = json_decode((string) @file_get_contents($verwachtBestand), true);
if (!$verwacht) exit("verwacht.json ontbreekt: eerst php tests/szvv/test.php --bijwerken\n");

echo "Opgeslagen pagina's\n";
foreach ($verwacht as $k => $v) controleer("$k: " . count($v) . (str_contains($k, 'stand') ? ' regels/poules' : ' wedstrijden'), $nu[$k] === $v);
$gespeeld = array_count_values(array_map(fn($w) => substr($w['wedstrijddatum'], 0, 10), array_filter($nu['jwc_uitslagen'], fn($w) => $w['uitslag'] !== null)));
controleer('jeugd: elke gespeelde speeldag 18 VZV-uitslagen (9 teams, 2 per team)', $gespeeld && !array_diff($gespeeld, [18]), json_encode($gespeeld));

// Varianten met een andere opmaak: hetzelfde resultaat
$varianten = [
    'extra lege kolom vooraan' => fn($h) => preg_replace('~(<tr\b[^>]*>)~i', '$1<td></td>', $h),
    'extra lege kolom in het midden' => fn($h) => preg_replace_callback('~(<tr\b[^>]*>)(.*?)(</tr>)~is',
        fn($m) => $m[1] . preg_replace('~(</t[dh]>)~i', '$1<td>&nbsp;</td>', $m[2], 1) . $m[3], $h),
    'kopregel met andere namen' => fn($h) => str_ireplace(['>PNT<', '>TEAM<', '>gespeeld<', '>punten<'], ['>Punten<', '>Team<', '>GS<', '>Pnt<'], $h),
    'th in plaats van td' => fn($h) => preg_replace(['~<td\b~i', '~</td>~i'], ['<th', '</th>'], $h),
];
foreach ($varianten as $naam => $verander) {
    echo "Variant: $naam\n";
    $v = alles(fn($f) => $verander($lees($f)));
    foreach ($verwacht as $k => $x) controleer($k, $zonderCode($v)[$k] === $zonderCode($verwacht)[$k]);
}

// Kolommen van de stand in een andere volgorde (punten achteraan): de kopregel bepaalt wat wat is
echo "Variant: kolommen van de stand in een andere volgorde\n";
$wissel = fn($h) => preg_replace_callback('~(<tr\b[^>]*>)(.*?)(</tr>)~is', function ($m) {
    preg_match_all('~<t[dh]\b[^>]*>.*?</t[dh]>~is', $m[2], $c);
    $c = $c[0];
    // Bij de jeugd staat PNT op plek 8, bij zaalvoetbal "punten" op plek 5: naar het eind
    foreach ([8, 5] as $i) if (isset($c[$i]) && preg_match('~>\s*(PNT|punten|\d+)\s*<~i', $c[$i]) && count($c) > $i + 3) { $p = array_splice($c, $i, 1); $c[] = $p[0]; break; }
    return $m[1] . implode('', $c) . $m[3];
}, $h);
controleer('jeugd standen', zaalStandenUitHtml($wissel($lees('jwc_standen.htm'))) === $verwacht['jwc_standen']);
foreach (glob("$map/stand-*.htm") as $s) controleer(basename($s, '.htm'), zvvStandUitHtml($wissel(file_get_contents($s))) === $verwacht[basename($s, '.htm')]);

// Verborgen regels weg (SZVV zet het programma deels dubbel op de pagina, verborgen en zichtbaar)
echo "Variant: verborgen regels weggehaald\n";
$zichtbaar = fn($h) => preg_replace("~<tr\b[^>]*display:\s*none.*?</tr>~is", '', $h);
foreach (['jwc_programma', 'jwc_uitslagen'] as $k) {
    $w = zaalWedstrijdenUitHtml($zichtbaar($lees("$k.htm")));
    controleer("$k: " . count($w) . ' van de ' . count($verwacht[$k]) . ' wedstrijden', count($w) > 0,
        count($w) < count($verwacht[$k]) ? 'een deel staat alleen in verborgen regels' : '');
}

// Kapotte varianten: moeten worden afgekeurd (anders komt er onzin op de site)
echo "Afkeuren als het niet klopt\n";
$schuif = fn($h) => preg_replace_callback('~(<tr\b[^>]*>)(.*?)(</tr>)~is',
    function ($m) {
        // Teamregels: de vijfde cel (een cijfer) weg en achteraan een 0; de kopregel blijft zoals hij was
        if (preg_match('~>\s*(TEAM|team)\s*<~', $m[2])) return $m[0];
        preg_match_all('~<t[dh]\b[^>]*>.*?</t[dh]>~is', $m[2], $c);
        $c = $c[0];
        if (count($c) > 6) array_splice($c, 4, 1);
        return $m[1] . implode('', $c) . '<td>0</td>' . $m[3];
    }, $h);
zaalStandenUitHtml($schuif($lees('jwc_standen.htm')), $fouten);
controleer('jeugd: verschoven cijfers in de stand worden afgekeurd', count($fouten) >= 9, count($fouten) . ' poules afgekeurd');
zvvStandUitHtml($schuif($lees('stand-11.htm')), $fout);
controleer('zaalvoetbal: verschoven cijfers in de stand worden afgekeurd', $fout !== null, (string) $fout);
zvvStandUitHtml('<table><tr><td>VZV 1</td><td>3</td></tr></table>', $fout);
controleer('zaalvoetbal: stand zonder kopregel wordt afgekeurd', $fout !== null, (string) $fout);
$onderhoud = '<html><body><p>Wegens onderhoud niet beschikbaar</p></body></html>';
controleer('pagina zonder wedstrijden: melding (vorige gegevens blijven staan)',
    szvvWedstrijdenFout(count(zaalWedstrijdenUitHtml($onderhoud)), count($verwacht['jwc_programma'])) !== null);
controleer('veel minder wedstrijden: melding', szvvWedstrijdenFout(10, 82) !== null);
controleer('normaal aantal wedstrijden: geen melding', szvvWedstrijdenFout(80, 82) === null);

// Reserve: stand zelf uitrekenen uit de uitslagen. Bij de jeugd moet dat (bijna) gelijk zijn aan
// de stand van SZVV; verschillen zitten alleen in de volgorde bij gelijke punten.
echo "Stand zelf uitrekenen uit de uitslagen (jeugd)\n";
$zelf = zaalStandenUitUitslagen(zaalWedstrijdenUitHtml($lees('jwc_uitslagen.htm'), true));
$cijfers = fn($r) => [$r['gespeeld'], $r['gewonnen'], $r['gelijk'], $r['verloren'], $r['punten']];
foreach ($verwacht['jwc_standen'] as $p => $regels) {
    $z = array_column($zelf[$p] ?? [], null, 'team');
    $gelijk = !array_filter($regels, fn($r) => !isset($z[$r['team']]) || $cijfers($z[$r['team']]) !== $cijfers($r));
    controleer("$p: punten en aantallen gelijk aan SZVV", $gelijk);
}

echo "\n$geslaagd geslaagd, $mislukt mislukt\n";
exit($mislukt ? 1 : 0);
