<?php
// Gegevens van vrijwilligers netjes en op één manier schrijven, en controleren of ze kloppen.
// Wordt geladen door includes/schema.php, dus overal beschikbaar waar vrijwilligers worden gebruikt.

// Tussenvoegsels die (zoals in een Sportlink-export) achter de achternaam kunnen staan.
// Bewust geen "le", "la", "da" enz.: dat zijn ook gewone achternamen.
const TUSSENVOEGSELS = ['van', 'de', 'der', 'den', 'het', "'t", 'ten', 'ter', 'te', 'in', 'op', 'aan', 'bij', 'uit', 'von', 'vom', 'zu'];

/**
 * Tussenvoegsels achteraan naar voren: "Kroon van der" -> "van der Kroon",
 * "Piet Trappen van" -> "Piet van Trappen", "Jan vd Kroon" -> "Jan van der Kroon".
 * Andere namen blijven zoals ze zijn.
 */
function netjesNaam(string $naam): string
{
    $naam = trim(preg_replace('/\s+/u', ' ', $naam));
    // Afkorting uitschrijven: "Jan vd Kroon" / "Kroon v.d." -> "van der"
    $naam = preg_replace('/(?<=^|\s)v\.?d\.?(?=\s|$)/iu', 'van der', $naam);
    $woorden = explode(' ', $naam);
    $achter = [];
    while (count($woorden) > 1 && in_array(mb_strtolower(end($woorden)), TUSSENVOEGSELS, true)) {
        array_unshift($achter, mb_strtolower(array_pop($woorden)));
    }
    if (!$achter) return $naam;
    $achternaam = rtrim(array_pop($woorden), ','); // "Kroon, van der"
    return implode(' ', [...$woorden, ...$achter, $achternaam]);
}

/**
 * Beste gok voor voornaam, tussenvoegsel en achternaam uit een volledige naam.
 * 'zeker' is false als de gok twijfelachtig is (bijv. "Jan Willem Kroon": twee voornamen of dubbele achternaam?).
 */
function splitsNaam(string $naam): array
{
    $woorden = array_values(array_filter(explode(' ', netjesNaam($naam)), 'strlen'));
    $n = count($woorden);
    $isTussen = fn($w) => in_array(mb_strtolower($w), TUSSENVOEGSELS, true);

    for ($i = 1; $i < $n - 1; $i++) {
        if ($isTussen($woorden[$i])) {
            $j = $i;
            while ($j < $n - 1 && $isTussen($woorden[$j])) $j++;
            return [
                'voornaam'      => implode(' ', array_slice($woorden, 0, $i)),
                'tussenvoegsel' => mb_strtolower(implode(' ', array_slice($woorden, $i, $j - $i))),
                'achternaam'    => implode(' ', array_slice($woorden, $j)),
                'zeker'         => $i === 1,
            ];
        }
    }
    return [
        'voornaam'      => $woorden[0] ?? '',
        'tussenvoegsel' => '',
        'achternaam'    => implode(' ', array_slice($woorden, 1)),
        'zeker'         => $n === 2,
    ];
}

/** De delen van de naam van een vrijwilliger: wat is opgeslagen, of anders de gok. */
function naamDelen(?array $v): array
{
    if ($v && (($v['first_name'] ?? '') !== '' || ($v['last_name'] ?? '') !== '')) {
        return ['voornaam' => (string) $v['first_name'], 'tussenvoegsel' => (string) ($v['infix'] ?? ''), 'achternaam' => (string) ($v['last_name'] ?? ''), 'zeker' => true];
    }
    return splitsNaam((string) ($v['name'] ?? ''));
}

function volledigeNaam(string $voornaam, string $tussenvoegsel, string $achternaam): string
{
    return implode(' ', array_filter([trim($voornaam), trim($tussenvoegsel), trim($achternaam)], 'strlen'));
}

/** De naam van een vrijwilliger om te tonen ("Jan van der Kroon"), uit de naamdelen. */
function vrijwilligerNaam(array $v): string
{
    $naam = volledigeNaam((string) ($v['first_name'] ?? ''), (string) ($v['infix'] ?? ''), (string) ($v['last_name'] ?? ''));
    return $naam !== '' ? $naam : (string) ($v['name'] ?? ''); // oude kolom, zolang die nog bestaat
}

/** Sorteren op achternaam, dan voornaam ("van der Kroon" bij de K). Met tabelalias, bijv. 'v.'. */
function vrijwilligerSortering(string $alias = ''): string
{
    return "COALESCE(NULLIF({$alias}last_name, ''), {$alias}first_name), {$alias}first_name";
}

/**
 * Functies van een vrijwilliger. Opgeslagen in job_title als "Trainer O10-1, Kantine".
 * Maakt er een lijst van zonder lege en dubbele (hoofdletters tellen niet mee).
 */
function functieLijst(?string $functies): array
{
    $uit = [];
    foreach (explode(',', (string) $functies) as $f) {
        $f = trim(preg_replace('/\s+/u', ' ', $f));
        if ($f !== '' && !isset($uit[mb_strtolower($f)])) $uit[mb_strtolower($f)] = mb_substr($f, 0, 100);
    }
    return array_values($uit);
}

/** De functies netjes als één tekst om op te slaan, of '' als er geen zijn. */
function netjesFuncties(?string $functies): string
{
    return mb_substr(implode(', ', functieLijst($functies)), 0, 500);
}

/** "3891ab" / "3891 Ab" -> "3891 AB". Geen Nederlandse postcode: alleen hoofdletters en spaties netjes. */
function netjesPostcode(?string $postcode): ?string
{
    $postcode = mb_strtoupper(trim(preg_replace('/\s+/u', ' ', (string) $postcode)));
    if ($postcode === '') return null;
    if (preg_match('/^(\d{4})\s?([A-Z]{2})$/', $postcode, $m)) {
        return "$m[1] $m[2]";
    }
    return $postcode;
}

/**
 * "ZEEWOLDE" / "zeewolde" -> "Zeewolde", "ALPHEN AAN DEN RIJN" -> "Alphen aan den Rijn",
 * "'S-HERTOGENBOSCH" -> "'s-Hertogenbosch", "ijsselmuiden" -> "IJsselmuiden".
 * Al gemengd geschreven (bijv. "Zeewolde") blijft zoals het is.
 */
function netjesPlaats(?string $plaats): ?string
{
    $plaats = trim(preg_replace('/\s+/u', ' ', (string) $plaats));
    if ($plaats === '') return null;
    if ($plaats !== mb_strtoupper($plaats) && $plaats !== mb_strtolower($plaats)) {
        return $plaats;
    }

    $kleineWoorden = ['aan', 'op', 'de', 'den', 'der', 'en', 'bij', 'in', 'ter', 'ten', 'van', 'onder', 'over'];
    $hoofdletter = function (string $deel): string {
        if ($deel === "'s" || $deel === "'t") return $deel;
        if (str_starts_with($deel, 'ij')) return 'IJ' . mb_substr($deel, 2);
        return mb_strtoupper(mb_substr($deel, 0, 1)) . mb_substr($deel, 1);
    };

    $woorden = explode(' ', mb_strtolower($plaats));
    foreach ($woorden as $i => $woord) {
        if ($i > 0 && in_array($woord, $kleineWoorden, true)) continue;
        $woorden[$i] = implode('-', array_map($hoofdletter, explode('-', $woord)));
    }
    return implode(' ', $woorden);
}

/**
 * Telefoonnummer op één manier: Nederlandse nummers als "0612345678" (ook vanuit
 * "+31 6 1234 5678", "06-12345678" of "0031..."), buitenlandse als "+32470123456".
 * Wat geen geldig nummer oplevert, blijft zoals het was (zie telefoonGeldig).
 */
function netjesTelefoon(?string $telefoon): string
{
    $origineel = trim(preg_replace('/\s+/u', ' ', (string) $telefoon));
    $cijfers = preg_replace('/[\s\-\.\/\(\)]/', '', $origineel);
    $cijfers = preg_replace('/^00/', '+', $cijfers);
    if (preg_match('/^\+31(0?)(\d{9})$/', $cijfers, $m)) $cijfers = '0' . $m[2];
    if (preg_match('/^6\d{8}$/', $cijfers)) $cijfers = '0' . $cijfers; // Excel at de 0 weg
    return telefoonGeldig($cijfers) ? $cijfers : $origineel;
}

function telefoonGeldig(string $telefoon): bool
{
    return $telefoon === ''
        || preg_match('/^0[1-9]\d{8}$/', $telefoon)        // Nederlands: 10 cijfers
        || preg_match('/^\+(?!31)[1-9]\d{6,14}$/', $telefoon); // buitenland
}

/** Wat er (mogelijk) niet klopt aan de gegevens van een vrijwilliger. Leeg = alles in orde. */
function gegevensProblemen(array $v): array
{
    $problemen = [];

    $telefoon = (string) ($v['phone'] ?? '');
    if (!telefoonGeldig($telefoon)) $problemen[] = "telefoonnummer klopt niet ($telefoon)";

    $email = (string) ($v['email'] ?? '');
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) $problemen[] = "e-mailadres klopt niet ($email)";

    $postcode = (string) ($v['postal_code'] ?? '');
    if ($postcode !== '' && !preg_match('/^\d{4} [A-Z]{2}$/', $postcode)) $problemen[] = "geen Nederlandse postcode ($postcode)";

    if (!empty($v['birth_date'])) {
        $leeftijd = (new DateTime($v['birth_date']))->diff(new DateTime('today'));
        if ($leeftijd->invert || $leeftijd->y < 10 || $leeftijd->y > 100) {
            $problemen[] = 'geboortedatum lijkt niet te kloppen (' . date('d-m-Y', strtotime($v['birth_date'])) . ')';
        }
    }

    $adres = array_filter([$v['street'] ?? '', $v['house_number'] ?? '', $postcode, $v['city'] ?? ''], fn($x) => trim((string) $x) !== '');
    if ($adres && count($adres) < 4) $problemen[] = 'adres is niet compleet';
    if (!empty($v['house_number']) && !preg_match('/^\d/', $v['house_number'])) $problemen[] = "huisnummer klopt niet ({$v['house_number']})";

    return $problemen;
}
