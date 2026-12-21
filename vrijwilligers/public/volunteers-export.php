<?php
// Vrijwilligers als Excel-bestand (.xlsx; CSV als de server geen zip kan maken).
// Vanuit de lijst (POST): alleen de zichtbare kolommen en rijen, in de volgorde van het scherm.
// Rechtstreeks geopend (GET): alle vrijwilligers met de eigen kolomkeuze.

require '../includes/auth.php';
require '../includes/config.php';
require '../includes/schema.php';
require '../includes/vrijwilliger-kolommen.php';

$kolommen = isset($_POST['kolommen'])
    ? geldigeKolommen((string) $_POST['kolommen'])
    : array_keys(array_filter(kolomInstelling($pdo)));

$volunteers = $pdo->query("SELECT * FROM volunteers ORDER BY " . vrijwilligerSortering())->fetchAll(PDO::FETCH_ASSOC);

if (isset($_POST['ids'])) {
    $opId = array_column($volunteers, null, 'id');
    $volunteers = [];
    foreach (explode(',', (string) $_POST['ids']) as $id) {
        if (isset($opId[(int) $id])) {
            $volunteers[] = $opId[(int) $id];
            unset($opId[(int) $id]); // niemand dubbel
        }
    }
}

$kop = ['Naam', ...array_map(fn($k) => VRIJWILLIGER_KOLOMMEN[$k], $kolommen)];
$vandaag = new DateTime('today');

// Excel-bestand: telefoonnummers blijven tekst (met de 0), geboortedatum een echte datum
if (class_exists('ZipArchive')) {
    require '../includes/xlsx.php';
    $rijen = [];
    foreach ($volunteers as $v) {
        $rij = [vrijwilligerNaam($v)];
        foreach ($kolommen as $k) {
            $waarde = kolomWaarde($v, $k, $vandaag);
            $rij[] = match (true) {
                $k === 'birth_date' && !empty($v['birth_date']) => ['datum' => substr($v['birth_date'], 0, 10)],
                $k === 'age' && $waarde !== '' => (int) $waarde,
                default => $waarde,
            };
        }
        $rijen[] = $rij;
    }
    stuurXlsx('vrijwilligers-' . date('Y-m-d') . '.xlsx', 'Vrijwilligers', $kop, $rijen);
}

// Reserve: CSV. Excel voert een cel die met = of @ begint uit als formule: dan een ' ervoor
$veilig = function ($waarde): string {
    $waarde = (string) $waarde;
    return preg_match('/^[=@]|^[+\-][^\d\s]/', $waarde) ? "'" . $waarde : $waarde;
};

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="vrijwilligers-' . date('Y-m-d') . '.csv"');
header('Cache-Control: no-store');

$uit = fopen('php://output', 'w');
fwrite($uit, "\xEF\xBB\xBF"); // zodat Excel de é en ë goed toont

fputcsv($uit, $kop, ';');

foreach ($volunteers as $v) {
    $rij = [vrijwilligerNaam($v)];
    foreach ($kolommen as $k) $rij[] = kolomWaarde($v, $k, $vandaag);
    fputcsv($uit, array_map($veilig, $rij), ';');
}

fclose($uit);
