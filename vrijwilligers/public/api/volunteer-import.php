<?php
// Vrijwilligers importeren vanuit volunteer-import.php.
// Bestaande vrijwilligers (zelfde e-mailadres, of zonder e-mail dezelfde naam) worden niet dubbel
// aangemaakt; met "aanvullen" worden alleen hun lege velden ingevuld.

require '../../includes/auth.php';
require '../../includes/config.php';
require '../../includes/schema.php';

$rijen = json_decode($_POST['rijen'] ?? '[]', true);
$aanvullen = ($_POST['aanvullen'] ?? '') === '1';
// Zonder dit vinkje worden alleen bestaande vrijwilligers aangevuld (handig bij een ledenlijst uit Sportlink)
$toevoegen = ($_POST['toevoegen'] ?? '1') === '1';

if (!is_array($rijen) || !$rijen) {
    jsonAntwoord(['success' => false, 'message' => 'Er staan geen vrijwilligers in de lijst.']);
}
if (count($rijen) > 2000) {
    jsonAntwoord(['success' => false, 'message' => 'Te veel regels in één keer (maximaal 2000).']);
}

$schoon = fn($w, $max) => mb_substr(trim((string) $w), 0, $max);
$sleutel = fn($w) => mb_strtolower(trim((string) $w));
// Namen vergelijken na het rechtzetten van tussenvoegsels ("Kroon van der" = "van der Kroon")
$naamSleutel = fn($w) => mb_strtolower(netjesNaam((string) $w));

// Bestaande vrijwilligers op e-mail en op naam
$bestaand = $pdo->query("SELECT * FROM volunteers")->fetchAll(PDO::FETCH_ASSOC);
$opEmail = [];
$opNaam = [];
foreach ($bestaand as $v) {
    if ($v['email']) $opEmail[$sleutel($v['email'])] = $v;
    $opNaam[$naamSleutel(vrijwilligerNaam($v))] = $v;
}

$invoegen = $pdo->prepare("INSERT INTO volunteers (first_name, infix, last_name, job_title, phone, email, birth_date, street, house_number, postal_code, city) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
$toegevoegd = $aangevuld = $overgeslagen = $nietGevonden = 0;

foreach ($rijen as $rij) {
    if (!is_array($rij)) continue;

    // Naamdelen: uit losse kolommen als die er zijn, anders gesplitst uit de volledige naam
    $voornaam = $schoon($rij['first_name'] ?? '', 100);
    $tussenvoegsel = mb_strtolower($schoon($rij['infix'] ?? '', 30));
    $achternaam = $schoon($rij['last_name'] ?? '', 150);
    if ($voornaam !== '' || $achternaam !== '') {
        // Sportlink zet het tussenvoegsel soms achter de achternaam ("Kroon van der")
        $gesplitst = splitsNaam(volledigeNaam($voornaam, $tussenvoegsel, $achternaam));
        if ($tussenvoegsel === '' && $gesplitst['tussenvoegsel'] !== '' && $gesplitst['voornaam'] === $voornaam) {
            [$tussenvoegsel, $achternaam] = [$gesplitst['tussenvoegsel'], $gesplitst['achternaam']];
        }
        $naam = netjesNaam(volledigeNaam($voornaam, $tussenvoegsel, $achternaam));
    } else {
        // Alleen een volledige naam: zo goed mogelijk splitsen (controleren kan via Bewerken)
        $naam = netjesNaam($schoon($rij['name'] ?? '', 255));
        $gesplitst = splitsNaam($naam);
        [$voornaam, $tussenvoegsel, $achternaam] = [$gesplitst['voornaam'], $gesplitst['tussenvoegsel'], $gesplitst['achternaam']];
    }
    if ($naam === '') continue;
    $naamDelen = array_map(fn($w) => $w !== '' ? $w : null, [$voornaam, $tussenvoegsel, $achternaam]);

    $functie = netjesFuncties($schoon($rij['job_title'] ?? '', 1000));
    $telefoon = netjesTelefoon($schoon($rij['phone'] ?? '', 50)); // ongeldig blijft staan en komt in de controlelijst
    $email = $schoon($rij['email'] ?? '', 255);
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) $email = '';

    // Geboortedatum als JJJJ-MM-DD (de browser zet "1-2-1990" al om); anders leeg
    $geboren = $schoon($rij['birth_date'] ?? '', 10);
    $d = DateTime::createFromFormat('!Y-m-d', $geboren);
    if (!$d || $d->format('Y-m-d') !== $geboren) $geboren = '';
    $adres = [
        'birth_date'   => $geboren,
        'street'       => $schoon($rij['street'] ?? '', 150),
        'house_number' => $schoon($rij['house_number'] ?? '', 20),
        'postal_code'  => netjesPostcode($schoon($rij['postal_code'] ?? '', 10)) ?? '',
        'city'         => netjesPlaats($schoon($rij['city'] ?? '', 100)) ?? '',
    ];

    $gevonden = ($email !== '' ? ($opEmail[$sleutel($email)] ?? null) : null) ?? ($opNaam[$naamSleutel($naam)] ?? null);

    if ($gevonden) {
        // Alleen velden invullen die nu leeg zijn en in de import wél een waarde hebben
        $velden = [];
        if ($aanvullen) {
            foreach (['job_title' => $functie, 'phone' => $telefoon, 'email' => $email] + $adres as $kolom => $waarde) {
                if ($waarde !== '' && trim((string) ($gevonden[$kolom] ?? '')) === '') $velden[$kolom] = $waarde;
            }
            // Naamdelen alleen als die nog ontbreken en de naam echt dezelfde is
            $heeftDelen = trim((string) ($gevonden['first_name'] ?? '')) !== '' || trim((string) ($gevonden['last_name'] ?? '')) !== '';
            if (!$heeftDelen && ($naamDelen[0] || $naamDelen[2]) && $naamSleutel(vrijwilligerNaam($gevonden)) === $naamSleutel($naam)) {
                [$velden['first_name'], $velden['infix'], $velden['last_name']] = $naamDelen;
            }
        }
        if ($velden) {
            $set = implode(', ', array_map(fn($k) => "$k = ?", array_keys($velden)));
            $pdo->prepare("UPDATE volunteers SET $set WHERE id = ?")->execute([...array_values($velden), $gevonden['id']]);
            $aangevuld++;
        } else {
            $overgeslagen++;
        }
        continue;
    }

    if (!$toevoegen) {
        $nietGevonden++;
        continue;
    }

    $invoegen->execute([...$naamDelen, $functie ?: null, $telefoon, $email, ...array_map(fn($w) => $w !== '' ? $w : null, array_values($adres))]);
    $toegevoegd++;

    // Ook dubbelen binnen de geïmporteerde lijst zelf voorkomen
    $nieuw = ['id' => $pdo->lastInsertId(), 'first_name' => $naamDelen[0], 'infix' => $naamDelen[1], 'last_name' => $naamDelen[2], 'job_title' => $functie, 'phone' => $telefoon, 'email' => $email] + $adres;
    if ($email !== '') $opEmail[$sleutel($email)] = $nieuw;
    $opNaam[$naamSleutel($naam)] = $nieuw;
}

jsonAntwoord([
    'success' => true,
    'toegevoegd' => $toegevoegd,
    'aangevuld' => $aangevuld,
    'overgeslagen' => $overgeslagen,
    'nietGevonden' => $nietGevonden,
]);
