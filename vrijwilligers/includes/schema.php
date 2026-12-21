<?php
// Kleine aanpassingen aan de database die de app zelf doorvoert, zodat er niets
// met de hand in phpMyAdmin hoeft. Elke stap controleert eerst of hij al gedaan is.

require_once __DIR__ . '/gegevens.php'; // netjesTelefoon, netjesPostcode, netjesPlaats, gegevensProblemen

function bijwerkenDatabase(PDO $pdo): void
{
    // Vrijwilligers: veld "Functie" (optioneel), bijvoorbeeld "Trainer O10-1" of "Kantine"
    // Een vrijwilliger kan meerdere functies hebben ("Trainer O10-1, Kantine"), daarom 500 tekens
    $kolom = $pdo->query("SHOW COLUMNS FROM volunteers LIKE 'job_title'")->fetch(PDO::FETCH_ASSOC);
    if (!$kolom) {
        $pdo->exec("ALTER TABLE volunteers ADD COLUMN job_title VARCHAR(500) NULL");
    } elseif (stripos($kolom['Type'], 'varchar(100)') === 0) {
        $pdo->exec("ALTER TABLE volunteers MODIFY job_title VARCHAR(500) NULL");
    }

    // Vrijwilligers: geboortedatum en adres (optioneel), bijvoorbeeld aangevuld uit een Sportlink-export
    $nieuw = [
        'birth_date'   => 'DATE NULL',
        'street'       => 'VARCHAR(150) NULL',
        'house_number' => 'VARCHAR(20) NULL',
        'postal_code'  => 'VARCHAR(10) NULL',
        'city'         => 'VARCHAR(100) NULL',
        // Naam in delen; de kolom name blijft de volledige naam (die gebruikt de rest van de app)
        'first_name'   => 'VARCHAR(100) NULL',
        'infix'        => 'VARCHAR(30) NULL',
        'last_name'    => 'VARCHAR(150) NULL',
        // Verklaring Omtrent het Gedrag: ja/nee, met de twee nummers van de verklaring
        'vog'             => 'TINYINT(1) NOT NULL DEFAULT 0',
        'vog_kenmerk'     => 'VARCHAR(50) NULL',
        'vog_certificaat' => 'VARCHAR(50) NULL',
    ];
    $bestaand = array_column($pdo->query("SHOW COLUMNS FROM volunteers")->fetchAll(PDO::FETCH_ASSOC), 'Field');
    foreach ($nieuw as $kolom => $type) {
        if (!in_array($kolom, $bestaand, true)) {
            $pdo->exec("ALTER TABLE volunteers ADD COLUMN $kolom $type");
        }
    }

    // De oude kolom name (volledige naam) is vervangen door first_name, infix en last_name.
    // Nieuwe vrijwilligers krijgen geen name meer, dus die mag leeg. Zodra iedereen gesplitst is,
    // gaat de kolom weg; de oude namen blijven bewaard in volunteers_name_backup.
    $naamKolom = $pdo->query("SHOW COLUMNS FROM volunteers LIKE 'name'")->fetch(PDO::FETCH_ASSOC);
    if ($naamKolom) {
        if ($naamKolom['Null'] === 'NO') {
            $pdo->exec("ALTER TABLE volunteers MODIFY name {$naamKolom['Type']} NULL");
        }
        $ongesplitst = (int) $pdo->query("SELECT COUNT(*) FROM volunteers WHERE COALESCE(first_name, '') = '' AND COALESCE(last_name, '') = ''")->fetchColumn();
        if ($ongesplitst === 0) {
            $pdo->exec("CREATE TABLE IF NOT EXISTS volunteers_name_backup AS SELECT id, name FROM volunteers");
            $pdo->exec("ALTER TABLE volunteers DROP COLUMN name");
        }
    }

    // Taken (zonder subtaken) krijgen net als subtaken een veld voor opmerkingen
    if (!$pdo->query("SHOW COLUMNS FROM tasks LIKE 'notes'")->fetch()) {
        $pdo->exec("ALTER TABLE tasks ADD COLUMN notes TEXT NULL");
    }

    // Indeling in drie lagen: hoofdtaak (groep, bijv. "Acties") > taak (hier plan je vrijwilligers in)
    // > subtaken (genummerde stappen, zonder vrijwilligers).
    $pdo->exec("CREATE TABLE IF NOT EXISTS main_tasks (
        id INT AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(255) NOT NULL,
        sort_order INT NOT NULL DEFAULT 0
    ) DEFAULT CHARSET=utf8mb4");

    // Eenmalige overstap, herkenbaar aan de kolom tasks.main_task_id (die komt er als laatste bij)
    if (!$pdo->query("SHOW COLUMNS FROM tasks LIKE 'main_task_id'")->fetch()) {
        // Wie bij een subtaak stond, komt bij de taak erboven (alleen als de oude tabel
        // "assignments" er nog is; die is na de overstap opgeruimd).
        if ($pdo->query("SHOW TABLES LIKE 'assignments'")->fetch()) $pdo->exec("
            INSERT INTO task_assignments (task_id, volunteer_id)
            SELECT DISTINCT s.task_id, a.volunteer_id
            FROM assignments a
            INNER JOIN subtasks s ON s.id = a.subtask_id
            WHERE NOT EXISTS (
                SELECT 1 FROM task_assignments ta
                WHERE ta.task_id = s.task_id AND ta.volunteer_id = a.volunteer_id
            )
        ");

        // Benodigd aantal per taak: de optelsom van de subtaken (0 = geen vast aantal)
        if (!$pdo->query("SHOW COLUMNS FROM tasks LIKE 'required_volunteers'")->fetch()) {
            $pdo->exec("ALTER TABLE tasks ADD COLUMN required_volunteers INT NOT NULL DEFAULT 0");
        }
        $pdo->exec("
            UPDATE tasks t
            INNER JOIN (SELECT task_id, SUM(required_volunteers) AS nodig FROM subtasks GROUP BY task_id) s
                ON s.task_id = t.id
            SET t.required_volunteers = s.nodig
            WHERE t.required_volunteers = 0
        ");

        // Subtaken krijgen een stapnummer; de huidige volgorde is op naam
        if (!$pdo->query("SHOW COLUMNS FROM subtasks LIKE 'sort_order'")->fetch()) {
            $pdo->exec("ALTER TABLE subtasks ADD COLUMN sort_order INT NOT NULL DEFAULT 0");
        }
        $nummer = [];
        $bijwerken = $pdo->prepare("UPDATE subtasks SET sort_order = ? WHERE id = ?");
        foreach ($pdo->query("SELECT id, task_id FROM subtasks ORDER BY task_id, name")->fetchAll(PDO::FETCH_ASSOC) as $s) {
            $nummer[$s['task_id']] = ($nummer[$s['task_id']] ?? 0) + 1;
            $bijwerken->execute([$nummer[$s['task_id']], $s['id']]);
        }

        $pdo->exec("ALTER TABLE tasks ADD COLUMN main_task_id INT NULL");
    }

    // Gebruikers: welke kolommen ze in de vrijwilligerslijst willen zien (NULL = standaard)
    $kolom = $pdo->query("SHOW COLUMNS FROM users LIKE 'volunteer_columns'")->fetch();
    if (!$kolom) {
        $pdo->exec("ALTER TABLE users ADD COLUMN volunteer_columns VARCHAR(255) NULL");
    }

    // Telefoon, postcode en woonplaats overal op dezelfde manier schrijven ("0612345678", "3891 AB", "Zeewolde")
    $rijen = $pdo->query("SELECT id, phone, postal_code, city FROM volunteers")->fetchAll(PDO::FETCH_ASSOC);
    $bijwerken = $pdo->prepare("UPDATE volunteers SET phone = ?, postal_code = ?, city = ? WHERE id = ?");
    foreach ($rijen as $rij) {
        $telefoon = $rij['phone'] === null ? null : netjesTelefoon($rij['phone']);
        $postcode = netjesPostcode($rij['postal_code']);
        $plaats = netjesPlaats($rij['city']);
        if ($telefoon !== $rij['phone'] || $postcode !== $rij['postal_code'] || $plaats !== $rij['city']) {
            $bijwerken->execute([$telefoon, $postcode, $plaats, $rij['id']]);
        }
    }
}

bijwerkenDatabase($pdo);
