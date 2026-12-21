<?php
/**
 * Bijlagen bij een oefening: foto's, pdf's en Office-documenten.
 * Ze staan in UPLOAD_DIR/bijlagen, dat niet rechtstreeks bereikbaar is (zie
 * uploads/bijlagen/.htaccess). Opvragen gaat via bijlage.php, dat controleert
 * of je ze mag zien: ingelogd, of via de link van een extern gedeelde training.
 */

const BIJLAGE_SOORTEN = [
    'jpg' => 'afbeelding', 'jpeg' => 'afbeelding', 'png' => 'afbeelding', 'gif' => 'afbeelding', 'webp' => 'afbeelding',
    'pdf' => 'pdf',
    'doc' => 'word', 'docx' => 'word',
    'xls' => 'excel', 'xlsx' => 'excel',
    'ppt' => 'powerpoint', 'pptx' => 'powerpoint',
];

const BIJLAGE_MIME = [
    'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'gif' => 'image/gif', 'webp' => 'image/webp',
    'pdf' => 'application/pdf',
    'doc' => 'application/msword',
    'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    'xls' => 'application/vnd.ms-excel',
    'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    'ppt' => 'application/vnd.ms-powerpoint',
    'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
];

const BIJLAGE_ICOON = [
    'afbeelding' => 'bi-file-earmark-image', 'pdf' => 'bi-file-earmark-pdf', 'word' => 'bi-file-earmark-word',
    'excel' => 'bi-file-earmark-excel', 'powerpoint' => 'bi-file-earmark-ppt',
];

const BIJLAGE_MAX_MB = 20;
const BIJLAGEN_PER_KEER = 10;
const BIJLAGE_ACCEPT = '.jpg,.jpeg,.png,.gif,.webp,.pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx';

/**
 * Maakt de tabel aan als die er nog niet is, zodat er niets met de hand in
 * phpMyAdmin hoeft. Aanroepen buiten een transactie (CREATE TABLE sluit die af).
 */
function zorgVoorBijlagenTabel(PDO $db): void {
    static $klaar = false;
    if ($klaar) return;
    $klaar = true;
    $db->exec('CREATE TABLE IF NOT EXISTS oefening_bijlagen (
        id INT AUTO_INCREMENT PRIMARY KEY,
        oefening_id INT NOT NULL,
        bestand_pad VARCHAR(100) NOT NULL,
        naam VARCHAR(200) NOT NULL,
        extensie VARCHAR(10) NOT NULL,
        grootte INT NOT NULL,
        toegevoegd_door INT NULL,
        aangemaakt_op DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (oefening_id) REFERENCES oefeningen(id) ON DELETE CASCADE
    ) ENGINE=InnoDB');

    // Een oefening mag ook zonder video (alleen beschrijving en/of bijlagen)
    $kolom = $db->query("SHOW COLUMNS FROM oefeningen LIKE 'bron_type'")->fetch();
    if ($kolom && !str_contains((string) $kolom['Type'], "'geen'")) {
        $db->exec("ALTER TABLE oefeningen MODIFY bron_type ENUM('link','upload','geen') NOT NULL DEFAULT 'link'");
    }
}

/** De gekozen videobron uit het formulier; onbekende waarden worden 'link'. */
function gekozenBronType(): string {
    $type = $_POST['bron_type'] ?? 'link';
    return in_array($type, ['link', 'upload', 'geen'], true) ? $type : 'link';
}

/** Klopt de inhoud bij de extensie? (Een hernoemd script wordt zo geweigerd.) */
function bijlageInhoudKlopt(string $pad, string $extensie): bool {
    $begin = (string) @file_get_contents($pad, false, null, 0, 8);
    return match (BIJLAGE_SOORTEN[$extensie]) {
        'afbeelding' => @getimagesize($pad) !== false,
        'pdf' => str_starts_with($begin, '%PDF'),
        // docx/xlsx/pptx zijn zip-bestanden; doc/xls/ppt het oude Office-formaat
        default => str_starts_with($begin, "PK\x03\x04") || str_starts_with($begin, "\xD0\xCF\x11\xE0"),
    };
}

/**
 * Controleert de bestanden uit een <input type="file" name="bijlagen[]" multiple>.
 * Geeft [goedgekeurde bestanden, foutmeldingen] terug; er wordt nog niets opgeslagen.
 */
function controleerBijlagen(?array $veld): array {
    $goed = [];
    $fouten = [];
    if (!$veld || !is_array($veld['name'] ?? null)) return [$goed, $fouten];

    foreach ($veld['name'] as $i => $naam) {
        $code = $veld['error'][$i];
        if ($code === UPLOAD_ERR_NO_FILE) continue;
        $naam = mb_substr(basename((string) $naam), 0, 200);
        if ($code !== UPLOAD_ERR_OK) {
            $fouten[] = "$naam: " . uploadFoutmelding($code);
            continue;
        }
        $extensie = strtolower(pathinfo($naam, PATHINFO_EXTENSION));
        if (!isset(BIJLAGE_SOORTEN[$extensie])) {
            $fouten[] = "$naam: dit soort bestand kan niet als bijlage. Wel: foto's (jpg, png, gif, webp), pdf, Word, Excel en PowerPoint.";
            continue;
        }
        if ($veld['size'][$i] > BIJLAGE_MAX_MB * 1024 * 1024) {
            $fouten[] = "$naam: te groot (max " . BIJLAGE_MAX_MB . ' MB per bestand).';
            continue;
        }
        if (!bijlageInhoudKlopt($veld['tmp_name'][$i], $extensie)) {
            $fouten[] = "$naam: dit lijkt geen echt .$extensie-bestand.";
            continue;
        }
        $goed[] = ['tmp' => $veld['tmp_name'][$i], 'naam' => $naam, 'extensie' => $extensie, 'grootte' => (int) $veld['size'][$i]];
    }

    if (count($goed) > BIJLAGEN_PER_KEER) {
        $fouten[] = 'Maximaal ' . BIJLAGEN_PER_KEER . ' bijlagen tegelijk.';
    }
    return [$goed, $fouten];
}

/**
 * Zet de goedgekeurde bestanden op hun plek en legt ze vast bij de oefening.
 * Geeft de opgeslagen bestandsnamen terug (om op te ruimen als de transactie mislukt).
 */
function slaBijlagenOp(array $goed, int $oefeningId, int $trainerId, PDO $db): array {
    $map = UPLOAD_DIR . '/bijlagen';
    if (!is_dir($map)) mkdir($map, 0755, true);
    $stmt = $db->prepare('INSERT INTO oefening_bijlagen (oefening_id, bestand_pad, naam, extensie, grootte, toegevoegd_door)
                          VALUES (?, ?, ?, ?, ?, ?)');
    $opgeslagen = [];
    try {
        foreach ($goed as $b) {
            $bestand = bin2hex(random_bytes(16)) . '.' . $b['extensie'];
            if (!move_uploaded_file($b['tmp'], "$map/$bestand")) {
                throw new RuntimeException('Bijlage opslaan mislukt');
            }
            $opgeslagen[] = $bestand;
            $stmt->execute([$oefeningId, $bestand, $b['naam'], $b['extensie'], $b['grootte'], $trainerId]);
        }
    } catch (Throwable $e) {
        verwijderBijlageBestanden($opgeslagen);
        throw $e;
    }
    return $opgeslagen;
}

function verwijderBijlageBestanden(array $bestanden): void {
    foreach ($bestanden as $bestand) {
        $pad = UPLOAD_DIR . '/bijlagen/' . basename($bestand);
        if (is_file($pad)) unlink($pad);
    }
}

/** Bijlagen van één of meer oefeningen, per oefening-id. */
function bijlagenVan(PDO $db, array $oefeningIds): array {
    $oefeningIds = array_values(array_unique(array_map('intval', $oefeningIds)));
    if (!$oefeningIds) return [];
    $in = implode(',', array_fill(0, count($oefeningIds), '?'));
    $stmt = $db->prepare("SELECT * FROM oefening_bijlagen WHERE oefening_id IN ($in) ORDER BY id");
    $stmt->execute($oefeningIds);
    $perOefening = [];
    foreach ($stmt->fetchAll() as $b) {
        $perOefening[$b['oefening_id']][] = $b;
    }
    return $perOefening;
}

/** Bestanden van alle bijlagen van een oefening weghalen (de rijen gaan mee met ON DELETE CASCADE). */
function verwijderBijlagenVanOefening(PDO $db, int $oefeningId): void {
    verwijderBijlageBestanden(array_column(bijlagenVan($db, [$oefeningId])[$oefeningId] ?? [], 'bestand_pad'));
}

function bijlageUrl(array $bijlage, ?string $deelToken = null, bool $download = false): string {
    $url = '/bijlage.php?id=' . (int) $bijlage['id'];
    if ($deelToken) $url .= '&token=' . urlencode($deelToken);
    if ($download) $url .= '&download=1';
    return $url;
}

function grootteTekst(int $bytes): string {
    if ($bytes >= 1024 * 1024) return number_format($bytes / 1024 / 1024, 1, ',', '') . ' MB';
    return max(1, (int) round($bytes / 1024)) . ' kB';
}
