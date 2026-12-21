<?php
// Controle van formuliervelden voor de API-scripts. Bij een fout krijgt de browser
// een nette melding (saveForm in app.js toont die) in plaats van een databasefout.

const FREQUENTIES = ['once', 'weekly', 'biweekly', 'monthly', 'quarterly', 'yearly'];

function veld(string $naam, int $max = 255, bool $verplicht = false, string $label = ''): string
{
    $waarde = trim((string) ($_POST[$naam] ?? ''));
    if ($verplicht && $waarde === '') {
        jsonAntwoord(['success' => false, 'message' => ($label ?: ucfirst($naam)) . ' is verplicht.']);
    }
    return mb_substr($waarde, 0, $max);
}

// Gekozen hoofdtaak van een taak: id van een bestaande hoofdtaak, anders NULL
function hoofdtaakVeld(PDO $pdo): ?int
{
    $id = (int) ($_POST['main_task_id'] ?? 0);
    if ($id <= 0) return null;
    $stmt = $pdo->prepare("SELECT id FROM main_tasks WHERE id = ?");
    $stmt->execute([$id]);
    return $stmt->fetchColumn() ? $id : null;
}

// Zet subtaak $subtaakId op stap $stap binnen zijn taak en nummer de rest opnieuw (1, 2, 3, …),
// zodat er geen gaten of dubbele nummers ontstaan
function zetStap(PDO $pdo, int $taakId, int $subtaakId, int $stap): void
{
    $stmt = $pdo->prepare("SELECT id FROM subtasks WHERE task_id = ? AND id <> ? ORDER BY sort_order, name");
    $stmt->execute([$taakId, $subtaakId]);
    $volgorde = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    array_splice($volgorde, max(0, min($stap - 1, count($volgorde))), 0, [$subtaakId]);
    $bijwerken = $pdo->prepare("UPDATE subtasks SET sort_order = ? WHERE id = ?");
    foreach ($volgorde as $i => $id) $bijwerken->execute([$i + 1, $id]);
}

function aantalVeld(string $naam): int
{
    return min(999, max(0, (int) ($_POST[$naam] ?? 0)));
}

function datumVeld(string $naam): ?string
{
    $waarde = trim((string) ($_POST[$naam] ?? ''));
    if ($waarde === '') return null;
    $datum = DateTime::createFromFormat('Y-m-d', $waarde);
    if (!$datum || $datum->format('Y-m-d') !== $waarde) {
        jsonAntwoord(['success' => false, 'message' => 'Ongeldige datum.']);
    }
    return $waarde;
}

// Geboortedatum en adres van een vrijwilliger, in de volgorde van de kolommen
// birth_date, street, house_number, postal_code, city (leeg = NULL)
function adresVelden(): array
{
    $geboren = datumVeld('birth_date');
    if ($geboren && ($geboren > date('Y-m-d') || $geboren < date('Y-m-d', strtotime('-110 years')))) {
        jsonAntwoord(['success' => false, 'message' => 'Die geboortedatum klopt niet.']);
    }

    return [
        $geboren,
        veld('street', 150) ?: null,
        veld('house_number', 20) ?: null,
        netjesPostcode(veld('postal_code', 10)),   // uit includes/schema.php
        netjesPlaats(veld('city', 100)),
    ];
}

// VOG: [heeft VOG (0/1), ons kenmerk, certificaatnummer]. Zonder VOG worden de nummers leeggemaakt.
function vogVelden(): array
{
    if (empty($_POST['vog'])) return [0, null, null];
    return [1, veld('vog_kenmerk', 50) ?: null, veld('vog_certificaat', 50) ?: null];
}

// Naam uit de velden voornaam, tussenvoegsel en achternaam: [voornaam, tussenvoegsel, achternaam] (leeg = NULL)
function naamVelden(): array
{
    $voornaam = veld('first_name', 100);
    $tussenvoegsel = mb_strtolower(veld('infix', 30));
    $achternaam = veld('last_name', 150);
    if ($voornaam === '' && $achternaam === '') {
        jsonAntwoord(['success' => false, 'message' => 'Vul een voornaam of achternaam in.']);
    }
    return [$voornaam ?: null, $tussenvoegsel ?: null, $achternaam ?: null];
}

// Telefoonnummer, netjes geschreven (zie netjesTelefoon in includes/gegevens.php)
function telefoonVeld(string $naam): string
{
    $waarde = netjesTelefoon(veld($naam, 50));
    if (!telefoonGeldig($waarde)) {
        jsonAntwoord(['success' => false, 'message' => 'Dat telefoonnummer klopt niet. Een Nederlands nummer heeft 10 cijfers (bijv. 06 12345678); een buitenlands nummer begint met + en de landcode.']);
    }
    return $waarde;
}

function emailVeld(string $naam): string
{
    $waarde = veld($naam);
    if ($waarde !== '' && !filter_var($waarde, FILTER_VALIDATE_EMAIL)) {
        jsonAntwoord(['success' => false, 'message' => 'Dat e-mailadres klopt niet.']);
    }
    return $waarde;
}
