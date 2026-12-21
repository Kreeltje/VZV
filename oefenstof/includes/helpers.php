<?php

function h(?string $tekst): string {
    return htmlspecialchars($tekst ?? '', ENT_QUOTES, 'UTF-8');
}

/**
 * Herkent het platform van een externe link en geeft een naam + icoon terug.
 */
function herkenPlatform(string $url): array {
    $url = trim($url);
    if (preg_match('/(youtube\.com|youtu\.be)/i', $url)) {
        return ['platform' => 'YouTube', 'icon' => 'youtube'];
    }
    if (preg_match('/tiktok\.com/i', $url)) {
        return ['platform' => 'TikTok', 'icon' => 'tiktok'];
    }
    if (preg_match('/instagram\.com/i', $url)) {
        return ['platform' => 'Instagram', 'icon' => 'instagram'];
    }
    if (preg_match('/facebook\.com|fb\.watch/i', $url)) {
        return ['platform' => 'Facebook', 'icon' => 'facebook'];
    }
    return ['platform' => 'Link', 'icon' => 'link'];
}

function youtubeEmbedUrl(string $url): ?string {
    if (preg_match('/(?:youtube\.com\/watch\?v=|youtu\.be\/)([A-Za-z0-9_-]{11})/', $url, $m)) {
        return 'https://www.youtube.com/embed/' . $m[1];
    }
    return null;
}

/**
 * TikTok: bruikbaar via het publieke embed-endpoint, dat werkt op basis van
 * het numerieke video-ID uit de URL. Verkorte links (vm.tiktok.com,
 * vt.tiktok.com) bevatten dat ID niet direct — die proberen we eerst
 * server-side te herleiden naar de volledige URL via een korte HTTP-request.
 * Lukt dat niet (bijv. cURL uitgeschakeld op de server, of een
 * afgeschermd/verwijderd filmpje), dan geven we null terug en valt de
 * pagina automatisch terug op de "bekijk op TikTok"-knop.
 */
function tiktokEmbedUrl(string $url): ?string {
    if (preg_match('/tiktok\.com\/@[\w.\-]+\/video\/(\d+)/i', $url, $m)) {
        return 'https://www.tiktok.com/embed/v2/' . $m[1];
    }

    // Verkorte link: proberen te herleiden naar de volledige URL.
    if (preg_match('/(vm|vt)\.tiktok\.com\//i', $url)) {
        $volledigeUrl = herleidRedirectUrl($url);
        if ($volledigeUrl && preg_match('/tiktok\.com\/@[\w.\-]+\/video\/(\d+)/i', $volledigeUrl, $m)) {
            return 'https://www.tiktok.com/embed/v2/' . $m[1];
        }
    }

    return null;
}

/**
 * Facebook: het officiële video-embed-plugin werkt zonder API-key voor
 * publieke video's, via een iframe met de originele URL als parameter.
 */
function facebookEmbedUrl(string $url): ?string {
    if (preg_match('/facebook\.com|fb\.watch/i', $url)) {
        return 'https://www.facebook.com/plugins/video.php?href=' . urlencode($url) . '&show_text=false';
    }
    return null;
}

/**
 * Instagram: geen kant-en-klare iframe-URL, maar wel een publiek embed-script
 * (embed.js) dat een blockquote met de post-link omzet naar een ingebedde
 * video. Werkt alleen voor openbare posts/reels.
 */
function isInstagramUrl(string $url): bool {
    return (bool)preg_match('/instagram\.com\/(reel|p|tv)\//i', $url);
}

/**
 * Volgt server-side een redirect (bijv. voor TikTok-verkorte links) en geeft
 * de uiteindelijke URL terug. Geeft null terug als dit niet lukt, zodat de
 * aanroepende code netjes kan terugvallen op de link-knop.
 */
function herleidRedirectUrl(string $url): ?string {
    if (!function_exists('curl_init')) {
        return null;
    }
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_NOBODY => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS => 5,
        CURLOPT_TIMEOUT => 5,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_USERAGENT => 'Mozilla/5.0 (compatible; VZV-Oefeningenbank/1.0)',
    ]);
    curl_exec($ch);
    $finaleUrl = curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
    $fout = curl_errno($ch);
    curl_close($ch);
    return $fout ? null : ($finaleUrl ?: null);
}

/**
 * Haalt basis-metadata (titel, auteur, thumbnail) op via het publieke
 * oEmbed-endpoint van het platform. Werkt betrouwbaar zonder API-key voor
 * YouTube en TikTok. Instagram en Facebook bieden sinds hun API-wijziging
 * in 2020 geen open oEmbed meer aan zonder eigen Meta-app-toegang, dus
 * daar wordt bewust niets automatisch opgehaald — de titel/beschrijving
 * die de trainer zelf invult is daar de duurzame back-up.
 */
function haalOembedOp(string $url, string $platformNaam): ?array {
    if (!function_exists('curl_init')) return null;

    $oembedUrl = match ($platformNaam) {
        'YouTube' => 'https://www.youtube.com/oembed?format=json&url=' . urlencode($url),
        'TikTok' => 'https://www.tiktok.com/oembed?url=' . urlencode($url),
        default => null,
    };
    if (!$oembedUrl) return null;

    $ch = curl_init($oembedUrl);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 6,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_USERAGENT => 'Mozilla/5.0 (compatible; VZV-Oefeningenbank/1.0)',
    ]);
    $body = curl_exec($ch);
    $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if (!$body || $status !== 200) return null;
    $data = json_decode($body, true);
    if (!is_array($data)) return null;

    return [
        'titel' => $data['title'] ?? null,
        'auteur' => $data['author_name'] ?? null,
        'thumbnail_url' => $data['thumbnail_url'] ?? null,
    ];
}

/**
 * Downloadt een thumbnail-afbeelding naar /uploads/thumbnails en geeft het
 * relatieve pad terug. Zo blijft er een beeld van de oefening beschikbaar
 * ook als de originele post later offline gaat.
 */
function downloadThumbnail(string $thumbnailUrl): ?string {
    if (!function_exists('curl_init')) return null;

    $ch = curl_init($thumbnailUrl);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 6,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_USERAGENT => 'Mozilla/5.0 (compatible; VZV-Oefeningenbank/1.0)',
    ]);
    $data = curl_exec($ch);
    $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if (!$data || $status !== 200) return null;

    $extensie = 'jpg';
    $urlPad = (string)parse_url($thumbnailUrl, PHP_URL_PATH);
    $gok = strtolower(pathinfo($urlPad, PATHINFO_EXTENSION));
    if (in_array($gok, ['jpg', 'jpeg', 'png', 'webp'], true)) $extensie = $gok;

    $map = UPLOAD_DIR . '/thumbnails';
    if (!is_dir($map)) mkdir($map, 0755, true);

    $bestandsnaam = bin2hex(random_bytes(16)) . '.' . $extensie;
    if (file_put_contents($map . '/' . $bestandsnaam, $data) === false) return null;

    return 'thumbnails/' . $bestandsnaam;
}

/**
 * Archiveert zoveel mogelijk van de bron-post op het moment van toevoegen:
 * platform, titel/auteur (waar beschikbaar) en een lokale kopie van de
 * thumbnail. Geeft altijd een array terug (velden zijn null als ophalen
 * niet lukte), zodat een trage/onbereikbare bron nooit het toevoegen van
 * de oefening blokkeert.
 */
function archiveerBron(string $url): array {
    $platform = herkenPlatform($url);
    $resultaat = [
        'bron_platform' => $platform['platform'],
        'bron_titel' => null,
        'bron_auteur' => null,
        'bron_thumbnail_pad' => null,
        'bron_opgehaald_op' => date('Y-m-d H:i:s'),
    ];

    $meta = haalOembedOp($url, $platform['platform']);
    if ($meta) {
        $resultaat['bron_titel'] = $meta['titel'];
        $resultaat['bron_auteur'] = $meta['auteur'];
        if (!empty($meta['thumbnail_url'])) {
            $resultaat['bron_thumbnail_pad'] = downloadThumbnail($meta['thumbnail_url']);
        }
    }

    return $resultaat;
}

/**
 * Vertaalt een PHP upload-foutcode (uit $_FILES[...]['error']) naar een
 * begrijpelijke Nederlandse melding voor de trainer, in plaats van een kale
 * foutcode die niemand iets zegt.
 */
function uploadFoutmelding(int $code): string {
    return match ($code) {
        UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE =>
            'Dit bestand is te groot voor de huidige serverinstelling (upload_max_filesize in php.ini). '
            . 'Vraag de beheerder om de upload-limiet te verhogen, of deel de video liever als link.',
        UPLOAD_ERR_PARTIAL =>
            'De upload werd halverwege onderbroken (bijv. door een wisselende internetverbinding). Probeer het opnieuw.',
        UPLOAD_ERR_NO_TMP_DIR, UPLOAD_ERR_CANT_WRITE =>
            'Kon het bestand niet opslaan op de server. Probeer het later opnieuw, of neem contact op met de beheerder.',
        UPLOAD_ERR_EXTENSION =>
            'Een server-instelling blokkeerde deze upload. Neem contact op met de beheerder.',
        default => 'Uploaden van het bestand is mislukt (foutcode ' . $code . ').',
    };
}

/**
 * Verwerkt een geüploade video: valideert extensie/grootte en slaat hem op
 * in UPLOAD_DIR onder een willekeurige bestandsnaam. Geeft [pad, fout] terug
 * (pad is null bij een fout). Gebruikt zowel voor de primaire upload-optie
 * als voor de optionele eigen back-up video bij een link.
 */
function verwerkVideoUpload(array $bestand): array {
    $extensie = strtolower(pathinfo($bestand['name'], PATHINFO_EXTENSION));

    if (!in_array($extensie, TOEGESTANE_EXTENSIES, true)) {
        return [null, 'Alleen video-bestanden toegestaan: ' . implode(', ', TOEGESTANE_EXTENSIES) . '.'];
    }
    if ($bestand['size'] > MAX_UPLOAD_MB * 1024 * 1024) {
        return [null, 'Bestand is te groot (max ' . MAX_UPLOAD_MB . ' MB).'];
    }

    if (!is_dir(UPLOAD_DIR)) mkdir(UPLOAD_DIR, 0755, true);
    $bestandsnaam = bin2hex(random_bytes(16)) . '.' . $extensie;
    $doel = UPLOAD_DIR . '/' . $bestandsnaam;
    if (!move_uploaded_file($bestand['tmp_name'], $doel)) {
        return [null, 'Kon het bestand niet opslaan op de server.'];
    }

    return [$bestandsnaam, null];
}

/**
 * Genereert een lange, niet-raadbare token voor een deelbare training-link.
 */
function genereerShareToken(): string {
    return bin2hex(random_bytes(20));
}

/**
 * Verplaatst een oefening één plek naar voren of naar achteren binnen het
 * mandje (de volgorde waarin een training wordt samengesteld). $richting is
 * -1 (omhoog) of +1 (omlaag). Buiten de grenzen wordt niets gedaan.
 */
function verplaatsInMandje(int $oefeningId, int $richting): void {
    if (empty($_SESSION['mandje']) || !is_array($_SESSION['mandje'])) return;

    $ids = array_keys($_SESSION['mandje']);
    $index = array_search($oefeningId, $ids, true);
    if ($index === false) return;

    $nieuweIndex = $index + $richting;
    if ($nieuweIndex < 0 || $nieuweIndex >= count($ids)) return;

    [$ids[$index], $ids[$nieuweIndex]] = [$ids[$nieuweIndex], $ids[$index]];

    $nieuw = [];
    foreach ($ids as $id) $nieuw[$id] = true;
    $_SESSION['mandje'] = $nieuw;
}

function tijdGeleden(string $datumTijd): string {
    $verschil = time() - strtotime($datumTijd);
    if ($verschil < 60) return 'zojuist';
    if ($verschil < 3600) return floor($verschil / 60) . ' min geleden';
    if ($verschil < 86400) return floor($verschil / 3600) . ' uur geleden';
    if ($verschil < 2592000) return floor($verschil / 86400) . ' dagen geleden';
    return date('d-m-Y', strtotime($datumTijd));
}

/**
 * Mag deze trainer een oefening bewerken/verwijderen?
 * Toegestaan voor de trainer die hem heeft toegevoegd, en voor beheerders.
 */
function magBeheren(array $oefening, array $trainer): bool {
    return !empty($trainer['is_admin']) || (int)$oefening['toegevoegd_door'] === (int)$trainer['id'];
}

function redirectMetMelding(string $locatie, string $type, string $bericht): void {
    $_SESSION['melding'] = ['type' => $type, 'bericht' => $bericht];
    header('Location: ' . $locatie);
    exit;
}

function toonMelding(): string {
    if (empty($_SESSION['melding'])) return '';
    $m = $_SESSION['melding'];
    unset($_SESSION['melding']);
    $klasse = $m['type'] === 'fout' ? 'danger' : 'success';
    return '<div class="alert alert-' . $klasse . ' alert-dismissible fade show" role="alert">'
        . h($m['bericht'])
        . '<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>';
}
