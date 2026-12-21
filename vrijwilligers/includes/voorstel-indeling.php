<?php
// Eenmalige voorgestelde indeling van de bestaande taken in hoofdtaken (december 2026,
// naar het handgeschreven overzicht van de vrijwilligerscommissie). Wordt alleen gebruikt
// voor taken die nog geen hoofdtaak hebben; zodra alles is ingedeeld verdwijnt de knop vanzelf.
// Ontbrekende hoofdtaken (Jeugd, Accommodatie) worden bij het toepassen aangemaakt.

const VOORSTEL_INDELING = [
    'Acties' => [
        'Grote clubactie',
        'Groenteactie',
    ],
    'Evenementen' => [
        'Arie Stam toernooi',
        'Nieuwjaarsreceptie',
        'Pietenvoetbal',
        'Jeugdweekend',
    ],
    'Hoofdbestuur' => [
        'Voorzitter',
        'Penningmeester',
        'Secretaris',
        'Wedstrijdzaken',
        'Jaarvergadering',
        'Sponsorzaken',
        'Materialen',
        'Beleidsplannen onderhouden',
    ],
    'Jeugd' => [
        'Jeugdcommissie',
        'Bestuursdienst - jeugd',
        'Coordinatie jeugdtrainers / teamindeling',
        'Jeugdwintercompetitie - SZVV',
    ],
    'Accommodatie' => [
        'Onderhoudsploeg',
        'Schoonmaak',
        'Lijnentrekken',
    ],
];

function indelingSleutel(string $naam): string
{
    return mb_strtolower(preg_replace('/\s+/u', ' ', trim($naam)), 'UTF-8');
}

// Taken zonder hoofdtaak die in het voorstel staan: [taak-id => naam hoofdtaak]
function voorstelIndeling(PDO $pdo): array
{
    $perTaak = [];
    foreach (VOORSTEL_INDELING as $hoofdtaak => $taken) {
        foreach ($taken as $taak) $perTaak[indelingSleutel($taak)] = $hoofdtaak;
    }
    $uit = [];
    $rijen = $pdo->query("
        SELECT t.id, t.name
        FROM tasks t
        LEFT JOIN main_tasks m ON m.id = t.main_task_id
        WHERE m.id IS NULL
    ")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rijen as $t) {
        $hoofdtaak = $perTaak[indelingSleutel($t['name'])] ?? null;
        if ($hoofdtaak) $uit[(int) $t['id']] = $hoofdtaak;
    }
    return $uit;
}
