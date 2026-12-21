<?php
require '../../includes/admin.php';
require '../../includes/auth.php';
require '../../includes/config.php';
require '../../includes/mail.php';

$id =
    (int)($_POST['id'] ?? 0);

$stmt = $pdo->prepare("
    SELECT *
    FROM users
    WHERE id = ?
");

$stmt->execute([$id]);

$user =
    $stmt->fetch(PDO::FETCH_ASSOC);
	
header('Content-Type: application/json');

if (!$user) {

    echo json_encode([
        'success' => false,
        'message' => 'Gebruiker niet gevonden'
    ]);

    exit;

}

$token =
    bin2hex(
        random_bytes(32)
    );

$expiresAt =
    date(
        'Y-m-d H:i:s',
        strtotime('+24 hours')
    );
	
$stmt = $pdo->prepare("
    DELETE
    FROM user_tokens
    WHERE user_id = ?
");

$stmt->execute([
    $user['id']
]);

$stmt = $pdo->prepare("
    INSERT INTO user_tokens
    (
        user_id,
        token,
        expires_at
    )
    VALUES
    (
        ?, ?, ?
    )
");

$stmt->execute([
    $user['id'],
    $token,
    $expiresAt
]);

$link =
    'https://planning.vzvvoetbal.nl/set-password.php?token=' .
    $token;

// Al geactiveerd? Dan is het een mail om een nieuw wachtwoord in te stellen
$isReset =
    !empty($user['password_hash']);

$html = '
<p>Beste ' .
htmlspecialchars($user['name']) .
 ',</p>

<p>
' . ($isReset
    ? 'Je kunt een nieuw wachtwoord instellen voor VZV Planning.'
    : 'Er is een account voor je aangemaakt.') . '
</p>

<p>
Klik op onderstaande link om een wachtwoord in te stellen:
</p>

<p>
<a href="' .
$link .
'">
' . ($isReset ? 'Nieuw wachtwoord instellen' : 'Account activeren') . '
</a>
</p>

<p>
Deze link is 24 uur geldig.' . ($isReset ? ' Je huidige wachtwoord blijft werken tot je een nieuw instelt.' : '') . '
</p>
';

$result =
    sendMail(
        $user['email'],
        $user['name'],
        $isReset ? 'Nieuw wachtwoord VZV Planning' : 'Uitnodiging VZV Planning',
        $html
    );

header(
    'Content-Type: application/json'
);

echo json_encode([
    'success' => $result,
    'message' => $result
        ? ($isReset ? 'Mail verstuurd' : 'Uitnodiging verstuurd')
        : 'Versturen mislukt'
]);