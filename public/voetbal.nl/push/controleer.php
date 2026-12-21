<?php
// Stuurt een pushmelding bij elke nieuwe afgelasting naar wie zich voor dat team heeft aangemeld.
// Wordt ingeladen door update_teams_cache.php, direct nadat de afgelastingen zijn opgehaald.
// In verstuurd.json staat welke wedstrijden al gemeld zijn, zodat niemand een melding twee keer krijgt.

require_once __DIR__ . '/webpush.php';

(function () {
    $cache = dirname(__DIR__) . '/cache';
    $verstuurdBestand = __DIR__ . '/verstuurd.json';

    $afgelast = json_decode((string) @file_get_contents($cache . '/afgelastingen.json'), true);
    $teams = json_decode((string) @file_get_contents($cache . '/teams.json'), true);
    if (!is_array($afgelast) || !is_array($teams)) return;

    $verstuurd = json_decode((string) @file_get_contents($verstuurdBestand), true);
    $eersteKeer = !is_array($verstuurd);
    $verstuurd = is_array($verstuurd) ? $verstuurd : [];

    $slugVan = [];
    foreach ($teams as $t) $slugVan[$t['teamnaam']] = $t['slug'];

    $dagen = ['zondag', 'maandag', 'dinsdag', 'woensdag', 'donderdag', 'vrijdag', 'zaterdag'];
    $maanden = ['januari', 'februari', 'maart', 'april', 'mei', 'juni', 'juli', 'augustus', 'september', 'oktober', 'november', 'december'];

    $nieuw = [];
    foreach ($afgelast as $w) {
        $code = (string) ($w['wedstrijdcode'] ?? '');
        if ($code === '' || isset($verstuurd[$code])) continue;
        $verstuurd[$code] = time();

        // De eerste keer alleen onthouden wat er al afgelast was, zonder iedereen te bestoken
        if ($eersteKeer) continue;
        try {
            $datum = new DateTime(preg_replace('/([+-]\d\d)(\d\d)$/', '$1:$2', (string) $w['wedstrijddatum']));
        } catch (Exception $e) {
            continue;
        }
        if ($datum->getTimestamp() < time()) continue;

        $wanneer = ucfirst($dagen[(int) $datum->format('w')]) . ' ' . $datum->format('j') . ' ' . $maanden[(int) $datum->format('n') - 1] . ', ' . ($w['aanvangstijd'] ?? $datum->format('H:i'));
        foreach ([$w['thuisteam'] ?? '', $w['uitteam'] ?? ''] as $naam) {
            if (!isset($slugVan[$naam])) continue;
            $nieuw[$slugVan[$naam]][] = [
                'titel' => "Afgelast: $naam",
                'tekst' => "$wanneer\n" . ($w['thuisteam'] ?? '') . ' – ' . ($w['uitteam'] ?? ''),
                'url' => '/teams/?team=' . rawurlencode($slugVan[$naam]),
                'tag' => 'afgelast-' . $code,
            ];
        }
    }

    // Oude regels opruimen (na 60 dagen)
    $verstuurd = array_filter($verstuurd, fn($t) => $t > time() - 60 * 86400);
    file_put_contents($verstuurdBestand, json_encode($verstuurd), LOCK_EX);

    if (!$nieuw) return;

    $verlopen = [];
    foreach (leesAbonnees() as $sleutel => $abonnee) {
        foreach ($abonnee['teams'] ?? [] as $slug) {
            foreach ($nieuw[$slug] ?? [] as $bericht) {
                $status = stuurPush($abonnee, $bericht);
                if ($status === 404 || $status === 410) $verlopen[] = $sleutel;
            }
        }
    }

    // Aanmeldingen die de pushdienst niet meer kent (app verwijderd, meldingen uitgezet) weghalen
    if ($verlopen) {
        wijzigAbonnees(function (array &$abonnees) use ($verlopen) {
            foreach ($verlopen as $sleutel) unset($abonnees[$sleutel]);
        });
    }
})();
