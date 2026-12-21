<?php
require_once __DIR__ . '/db.php';

// Foutmeldingen nooit aan bezoekers tonen (ze komen wel in error_log).
ini_set('display_errors', '0');

if (!headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
}

if (session_status() === PHP_SESSION_NONE) {
    session_start([
        'cookie_httponly' => true,
        'cookie_samesite' => 'Lax',
        'cookie_secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'use_strict_mode' => true,
    ]);
}

/**
 * De ingelogde trainer, elke aanvraag opnieuw uit de database gehaald. Zo
 * wordt een gedeactiveerde trainer meteen uitgelogd en gaat een gewijzigde
 * beheerdersrol direct in.
 */
function huidigeTrainer(): ?array {
    static $trainer = false;
    if ($trainer !== false) return $trainer;

    $id = (int)($_SESSION['trainer']['id'] ?? 0);
    $trainer = null;
    if ($id) {
        $stmt = getDB()->prepare('SELECT * FROM trainers WHERE id = ? AND actief = 1');
        $stmt->execute([$id]);
        $rij = $stmt->fetch();
        if ($rij) {
            unset($rij['wachtwoord_hash']);
            $_SESSION['trainer'] = $trainer = $rij;
        } else {
            unset($_SESSION['trainer']);
        }
    }
    return $trainer;
}

function vereistLogin(): array {
    $trainer = huidigeTrainer();
    if (!$trainer) {
        header('Location: /login.php');
        exit;
    }
    return $trainer;
}

function vereistAdmin(): array {
    $trainer = vereistLogin();
    if (empty($trainer['is_admin'])) {
        http_response_code(403);
        die('Alleen voor beheerders.');
    }
    return $trainer;
}

// --- CSRF bescherming ---
function csrfToken(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrfVeld(): string {
    $token = htmlspecialchars(csrfToken(), ENT_QUOTES, 'UTF-8');
    return '<input type="hidden" name="csrf_token" value="' . $token . '">';
}

function checkCsrf(): void {
    $verzonden = $_POST['csrf_token'] ?? '';
    if ($verzonden && hash_equals($_SESSION['csrf_token'] ?? '', $verzonden)) {
        return;
    }

    // Val netjes terug i.p.v. een kale, ongestylede foutpagina (die er op een
    // telefoon uitziet alsof er niets gebeurt). Dit gebeurt vooral als een
    // pagina al een tijd open stond voordat er iets op werd ingestuurd,
    // waardoor het beveiligingstoken niet meer bij de sessie past. Stuur
    // terug naar waar de aanvraag vandaan kwam, met een duidelijke melding.
    require_once __DIR__ . '/helpers.php';

    $terug = '/index.php';
    $referer = $_SERVER['HTTP_REFERER'] ?? '';
    if ($referer && parse_url($referer, PHP_URL_HOST) === ($_SERVER['HTTP_HOST'] ?? null)) {
        $pad = parse_url($referer, PHP_URL_PATH) ?: '/index.php';
        $query = parse_url($referer, PHP_URL_QUERY);
        $terug = $pad . ($query ? '?' . $query : '');
    }

    redirectMetMelding($terug, 'fout', 'Deze actie is verlopen (de pagina stond mogelijk al even open). Probeer het opnieuw.');
}

// --- Rem op inlogpogingen: max. 10 mislukte pogingen per 15 minuten per IP ---
function inlogPogingenBestand(): string {
    return sys_get_temp_dir() . '/oefenstof-login-' . hash('sha256', $_SERVER['REMOTE_ADDR'] ?? '') . '.json';
}

function inlogPogingen(): array {
    $pogingen = json_decode((string)@file_get_contents(inlogPogingenBestand()), true);
    return array_values(array_filter(is_array($pogingen) ? $pogingen : [], fn($t) => $t > time() - 900));
}

function teVeelInlogPogingen(): bool {
    return count(inlogPogingen()) >= 10;
}

function inloggen(string $email, string $wachtwoord): bool {
    $db = getDB();
    $stmt = $db->prepare('SELECT * FROM trainers WHERE email = ? AND actief = 1');
    $stmt->execute([$email]);
    $trainer = $stmt->fetch();

    if ($trainer && password_verify($wachtwoord, $trainer['wachtwoord_hash'])) {
        @unlink(inlogPogingenBestand());
        session_regenerate_id(true);
        unset($trainer['wachtwoord_hash']);
        $_SESSION['trainer'] = $trainer;
        return true;
    }

    $pogingen = inlogPogingen();
    $pogingen[] = time();
    @file_put_contents(inlogPogingenBestand(), json_encode($pogingen), LOCK_EX);
    return false;
}

function uitloggen(): void {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 3600, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}
