<?php
// Kolommen van de vrijwilligerslijst (Naam staat altijd vooraan en aan).
// Per gebruiker bewaard in users.volunteer_columns als volgorde van alle kolommen,
// verborgen kolommen met een "-" ervoor, bijv. "phone,job_title,-email,...".

const VRIJWILLIGER_KOLOMMEN = [
    'first_name'  => 'Voornaam',
    'infix'       => 'Tussenvoegsel',
    'last_name'   => 'Achternaam',
    'job_title'   => 'Functies',
    'phone'       => 'Telefoon',
    'email'       => 'E-mail',
    'birth_date'  => 'Geboortedatum',
    'age'         => 'Leeftijd',
    'address'     => 'Adres',
    'postal_code' => 'Postcode',
    'city'        => 'Woonplaats',
    'vog'             => 'VOG',
    'vog_kenmerk'     => 'VOG ons kenmerk',
    'vog_certificaat' => 'VOG certificaatnummer',
    'active'      => 'Actief',
];

const VRIJWILLIGER_KOLOMMEN_STANDAARD = ['job_title', 'phone', 'email', 'active'];

/**
 * Alle kolommen in de volgorde van de gebruiker: [sleutel => zichtbaar (bool)].
 * Oude bewaarde waarden (alleen de zichtbare kolommen) werken ook nog.
 */
function kolomInstelling(PDO $pdo): array
{
    $stmt = $pdo->prepare("SELECT volunteer_columns FROM users WHERE id = ?");
    $stmt->execute([$_SESSION['user_id'] ?? 0]);
    $waarde = $stmt->fetchColumn();

    $instelling = [];
    if ($waarde === false || $waarde === null) {
        foreach (VRIJWILLIGER_KOLOMMEN_STANDAARD as $sleutel) $instelling[$sleutel] = true;
    } else {
        foreach (explode(',', $waarde) as $deel) {
            $sleutel = ltrim($deel, '-');
            if (isset(VRIJWILLIGER_KOLOMMEN[$sleutel]) && !isset($instelling[$sleutel])) {
                $instelling[$sleutel] = !str_starts_with($deel, '-');
            }
        }
    }
    // Kolommen die er (nog) niet in staan: achteraan, verborgen
    foreach (VRIJWILLIGER_KOLOMMEN as $sleutel => $label) {
        if (!isset($instelling[$sleutel])) $instelling[$sleutel] = false;
    }
    return $instelling;
}

/** Een lijst sleutels uit een formulier/verzoek, alleen geldige en zonder dubbele. */
function geldigeKolommen(string $lijst, bool $metStreepje = false): array
{
    $uit = [];
    foreach (explode(',', $lijst) as $deel) {
        $sleutel = $metStreepje ? ltrim($deel, '-') : $deel;
        if (isset(VRIJWILLIGER_KOLOMMEN[$sleutel]) && !isset($uit[$sleutel])) $uit[$sleutel] = $deel;
    }
    return array_values($uit);
}

/** De waarde van een kolom als platte tekst (voor de tabel én de export). */
function kolomWaarde(array $v, string $sleutel, DateTime $vandaag): string
{
    $geboren = !empty($v['birth_date']) ? new DateTime($v['birth_date']) : null;
    return match ($sleutel) {
        'birth_date' => $geboren ? $geboren->format('d-m-Y') : '',
        'age'        => $geboren ? (string) $geboren->diff($vandaag)->y : '',
        'address'    => trim(($v['street'] ?? '') . ' ' . ($v['house_number'] ?? '')),
        'active'     => $v['active'] ? 'Actief' : 'Inactief',
        'vog'        => !empty($v['vog']) ? 'Ja' : 'Nee',
        default      => (string) ($v[$sleutel] ?? ''),
    };
}
