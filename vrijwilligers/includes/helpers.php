<?php

function frequencyLabel($frequency)
{
    $labels = [
        'once' => 'Eenmalig',
        'weekly' => 'Wekelijks',
        'biweekly' => '2-wekelijks',
        'monthly' => 'Maandelijks',
        'quarterly' => 'Per kwartaal',
        'yearly' => 'Jaarlijks'
    ];

    return $labels[$frequency] ?? $frequency;
}

// Bezetting van een taak: [kleur, icoon, tekst]. Nodig 0 = geen vast aantal.
function bezetting(int $ingepland, int $nodig): array
{
    if ($nodig > 0 && $ingepland >= $nodig) return ['success', 'bi-check-circle-fill', 'Volledig bezet'];
    if ($ingepland > 0) return $nodig > 0 ? ['warning', 'bi-exclamation-circle-fill', 'Nog ' . ($nodig - $ingepland) . ' nodig'] : ['success', 'bi-check-circle-fill', 'Ingepland'];
    return ['danger', 'bi-x-circle-fill', 'Niemand ingepland'];
}

// Alle hoofdtaken, op volgorde
function hoofdtaken(PDO $pdo): array
{
    return $pdo->query("SELECT * FROM main_tasks ORDER BY sort_order, name")->fetchAll(PDO::FETCH_ASSOC);
}

function attachmentIcon($mimeType)
{
    if (str_starts_with($mimeType, 'image/')) {

        return 'bi-image';

    }

    if ($mimeType === 'application/pdf') {

        return 'bi-file-earmark-pdf';

    }

    if (
        str_contains(
            $mimeType,
            'spreadsheet'
        )
        ||
        str_contains(
            $mimeType,
            'excel'
        )
    ) {

        return 'bi-file-earmark-excel';

    }

    if (
        str_contains(
            $mimeType,
            'word'
        )
        ||
        str_contains(
            $mimeType,
            'document'
        )
    ) {

        return 'bi-file-earmark-word';

    }

    if (
        str_starts_with(
            $mimeType,
            'text/'
        )
    ) {

        return 'bi-file-earmark-text';

    }

    return 'bi-paperclip';
}
