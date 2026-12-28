<?php
// Gedeelde hulpjes voor de pagina's van SZVV (jeugdwintercompetitie in zaal.php, zaalvoetbal in
// zaalvoetbal.php). SZVV past de opmaak van die pagina's soms aan (een extra kolom, verborgen regels,
// een andere kopregel). Daarom:
//   - lezen we op betekenis (kopregel, tijd, score, datum) in plaats van op een vaste kolom;
//   - rekenen we nieuwe gegevens na voordat ze de vorige vervangen;
//   - kan de stand zelf uitgerekend worden uit de uitslagen, als de standenpagina niet te lezen is;
//   - komt er een mail als iets langere tijd niet lukt (en weer een als het weer werkt).
// Testen: php tests/szvv/test.php (met opgeslagen pagina's en varianten met een andere opmaak).

const SZVV_MELD_NA = 3 * 3600;          // pas mailen als het zo lang achter elkaar misgaat
const SZVV_MELD_HERHAAL = 7 * 24 * 3600; // daarna hooguit eens per week herinneren

function szvvUtf8(string $html): string
{
    return mb_check_encoding($html, 'UTF-8') ? $html : mb_convert_encoding($html, 'UTF-8', 'Windows-1252');
}

// Tekst van de cellen van één tabelregel (td en th), zonder opmaak en met enkele spaties
function szvvCellen(string $rij): array
{
    preg_match_all('~<t[dh]\b[^>]*>(.*?)</t[dh]>~is', $rij, $cellen);
    return array_map(fn($s) => trim(preg_replace('/[\s\x{00A0}]+/u', ' ', html_entity_decode(strip_tags($s), ENT_QUOTES | ENT_HTML5, 'UTF-8'))), $cellen[1]);
}

// Alle tabelregels van een pagina: [[attributen, cellen], ...]
function szvvRegels(string $html): array
{
    preg_match_all('~<tr\b([^>]*)>(.*?)</tr>~is', szvvUtf8($html), $rijen, PREG_SET_ORDER);
    return array_map(fn($r) => [$r[1], szvvCellen($r[2]), $r[2]], $rijen);
}

// Is dit de kopregel van een stand? Geeft per gegeven de kolom, bijvoorbeeld
// ['team' => 3, 'gespeeld' => 4, 'gewonnen' => 5, ...], of null.
// Kent "TEAM G W G V PNT DV DT DS" (jeugd: de eerste G is gespeeld, de tweede gelijk)
// en "team gespeeld gewonnen gelijk verloren punten voor tegen saldo strafpunten" (zaalvoetbal).
function szvvKolommen(array $td): ?array
{
    $namen = [
        'team' => ['team', 'teams', 'ploeg', 'naam', 'vereniging'],
        'gespeeld' => ['gespeeld', 'gs', 'gesp', 'wedstrijden'],
        'gewonnen' => ['gewonnen', 'w', 'gew', 'winst'],
        'gelijk' => ['gelijk', 'gl', 'gel'],
        'verloren' => ['verloren', 'v', 'verl', 'verlies'],
        'punten' => ['punten', 'pnt', 'pt', 'ptn', 'p'],
        'voor' => ['voor', 'dv', 'dpv', 'doelpunten voor'],
        'tegen' => ['tegen', 'dt', 'dpt', 'doelpunten tegen'],
        'saldo' => ['saldo', 'ds', 'doelsaldo', '+/-'],
        'straf' => ['strafpunten', 'sp', 'straf'],
    ];
    $kol = [];
    foreach ($td as $i => $cel) {
        $c = mb_strtolower(trim($cel, " :"));
        if ($c === '') continue;
        // "G" komt twee keer voor: eerst gespeeld, daarna gelijk
        if ($c === 'g') { $kol[isset($kol['gespeeld']) ? 'gelijk' : 'gespeeld'] ??= $i; continue; }
        foreach ($namen as $sleutel => $woorden) {
            if (in_array($c, $woorden, true) && !isset($kol[$sleutel])) { $kol[$sleutel] = $i; continue 2; }
        }
    }
    return isset($kol['team'], $kol['punten'], $kol['gespeeld']) ? $kol : null;
}

// Eén regel van een stand volgens de kolommen uit szvvKolommen(), of null als het geen teamregel is.
// De positie staat (als die er is) in de kolom vóór de teamnaam.
function szvvStandRegel(array $td, array $kol): ?array
{
    $team = $td[$kol['team']] ?? '';
    $getal = fn($k) => isset($kol[$k]) && preg_match('/^-?\d+$/', $td[$kol[$k]] ?? '') ? (int) $td[$kol[$k]] : null;
    if ($team === '' || preg_match('/^-?\d+$/', $team) || $getal('punten') === null || $getal('gespeeld') === null) return null;
    $positie = null;
    for ($i = $kol['team'] - 1; $i >= 0; $i--) {
        if (($td[$i] ?? '') === '') continue;
        if (preg_match('/^(\d+)\.?$/', $td[$i], $m)) $positie = (int) $m[1];
        break;
    }
    return [
        'positie'  => $positie,
        'team'     => $team,
        'gespeeld' => $getal('gespeeld'),
        'gewonnen' => $getal('gewonnen') ?? 0,
        'gelijk'   => $getal('gelijk') ?? 0,
        'verloren' => $getal('verloren') ?? 0,
        'punten'   => $getal('punten'),
        'voor'     => $getal('voor') ?? 0,
        'tegen'    => $getal('tegen') ?? 0,
        'straf'    => $getal('straf') ?? 0,
    ];
}

// Klopt deze stand? Geeft null als het klopt, anders wat er niet klopt.
// Per team: gespeeld = gewonnen + gelijk + verloren, punten = 3 x gewonnen + gelijk (min strafpunten).
// Eén afwijkend team (bijv. een correctie van SZVV) mag, meer niet.
function szvvStandFout(array $regels): ?string
{
    if (count($regels) < 2) return 'stand met minder dan 2 teams';
    $fout = 0;
    foreach ($regels as $r) {
        $ok = $r['gespeeld'] === $r['gewonnen'] + $r['gelijk'] + $r['verloren']
            && $r['punten'] === 3 * $r['gewonnen'] + $r['gelijk'] - ($r['straf'] ?? 0)
            && min($r['gespeeld'], $r['gewonnen'], $r['gelijk'], $r['verloren'], $r['voor'], $r['tegen']) >= 0;
        if (!$ok) $fout++;
    }
    if ($fout > max(1, intdiv(count($regels), 5))) return "$fout van de " . count($regels) . ' teams kloppen niet (punten of aantallen)';
    $posities = array_filter(array_column($regels, 'positie'), fn($p) => $p !== null);
    if (count(array_unique($posities)) !== count($posities)) return 'een positie staat er dubbel in';
    $teams = array_column($regels, 'team');
    if (count(array_unique($teams)) !== count($teams)) return 'een team staat er dubbel in';
    return null;
}

// Stand uitrekenen uit uitslagen: [['thuis' => ..., 'uit' => ..., 'a' => 3, 'b' => 1], ...]
// Volgorde: punten, doelsaldo, doelpunten voor, naam. (SZVV kan bij gelijke stand anders kiezen.)
function szvvStandUitUitslagen(array $uitslagen, array $teams = []): array
{
    $leeg = ['gespeeld' => 0, 'gewonnen' => 0, 'gelijk' => 0, 'verloren' => 0, 'punten' => 0, 'voor' => 0, 'tegen' => 0];
    $s = array_fill_keys($teams, $leeg);
    foreach ($uitslagen as $u) {
        foreach ([[$u['thuis'], $u['a'], $u['b']], [$u['uit'], $u['b'], $u['a']]] as [$team, $voor, $tegen]) {
            $s[$team] ??= $leeg;
            $s[$team]['gespeeld']++;
            $s[$team]['voor'] += $voor;
            $s[$team]['tegen'] += $tegen;
            $uitkomst = $voor <=> $tegen;
            $s[$team][[-1 => 'verloren', 0 => 'gelijk', 1 => 'gewonnen'][$uitkomst]]++;
            $s[$team]['punten'] += [-1 => 0, 0 => 1, 1 => 3][$uitkomst];
        }
    }
    uksort($s, fn($x, $y) => [$s[$y]['punten'], $s[$y]['voor'] - $s[$y]['tegen'], $s[$y]['voor'], $x]
        <=> [$s[$x]['punten'], $s[$x]['voor'] - $s[$x]['tegen'], $s[$x]['voor'], $y]);
    $uit = [];
    foreach ($s as $team => $r) $uit[] = ['positie' => count($uit) + 1, 'team' => (string) $team] + $r;
    return $uit;
}

// Nieuwe lijst wedstrijden vergeleken met de vorige: null als het goed lijkt, anders de reden.
// Een lijst die ineens leeg is of veel korter, wijst op een andere opmaak (niet op minder wedstrijden).
function szvvWedstrijdenFout(int $nieuw, int $vorig): ?string
{
    if ($vorig > 0 && $nieuw === 0) return "geen enkele wedstrijd meer te lezen (vorige keer $vorig)";
    if ($vorig >= 10 && $nieuw < $vorig / 2) return "veel minder wedstrijden te lezen dan de vorige keer ($nieuw in plaats van $vorig)";
    return null;
}

// Bijhouden wat er misgaat, per onderdeel ("jeugd: standen", "zaalvoetbal: programma", ...), en mailen
// als het langer dan SZVV_MELD_NA aanhoudt. $fout = null betekent: dit onderdeel werkt (weer).
// De status staat in cache/szvv-status.json (zonder geheimen), de mail gaat naar google/meldadres.txt.
function szvvMelding(string $cacheDir, string $onderdeel, ?string $fout): void
{
    $bestand = $cacheDir . '/szvv-status.json';
    $status = is_file($bestand) ? (json_decode((string) file_get_contents($bestand), true) ?: []) : [];
    $m = $status[$onderdeel] ?? [];

    if ($fout === null) {
        if (!empty($m['gemaild'])) szvvMail("SZVV: $onderdeel werkt weer",
            "Het onderdeel \"$onderdeel\" van de SZVV-koppeling werkt weer. De site is weer bijgewerkt.");
        if ($m) { unset($status[$onderdeel]); file_put_contents($bestand, json_encode($status, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX); }
        return;
    }
    $m['sinds'] ??= time();
    $m['fout'] = $fout;
    $m['laatst'] = date('c');
    if (time() - $m['sinds'] >= SZVV_MELD_NA && time() - ($m['gemaild'] ?? 0) >= SZVV_MELD_HERHAAL) {
        $ok = szvvMail("SZVV: $onderdeel lukt niet",
            "Sinds " . date('d-m-Y H:i', $m['sinds']) . " lukt het niet om \"$onderdeel\" van de site van SZVV te lezen.\n"
            . "Reden: $fout\n\n"
            . "Op de site blijven de laatste goede gegevens staan (de stand wordt zo mogelijk zelf uitgerekend uit de uitslagen).\n"
            . "Waarschijnlijk heeft SZVV de opmaak van de pagina veranderd; dan moet zaal.php of zaalvoetbal.php worden aangepast.\n\n"
            . "Status: https://www.vzvvoetbal.nl/voetbal.nl/cache/szvv-status.json");
        if ($ok) $m['gemaild'] = time();
    }
    $status[$onderdeel] = $m;
    file_put_contents($bestand, json_encode($status, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX);
}

// Via dezelfde mailfunctie als de Google-agenda's (SMTP-instellingen van het beheer)
function szvvMail(string $onderwerp, string $tekst): bool
{
    if (defined('SZVV_GEEN_MAIL')) return false; // tests
    require_once __DIR__ . '/google-agenda.php';
    return gaMail($onderwerp, $tekst);
}
