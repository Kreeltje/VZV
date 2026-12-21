<?php

require '../../includes/bootstrap.php';
require '../../includes/config.php';
require '../../includes/mail.php';

$email =
    trim(
        $_POST['email'] ?? ''
    );

$stmt = $pdo->prepare("
    SELECT *
    FROM users
    WHERE email = ?
      AND active = 1
");

$stmt->execute([
    $email
]);

$user =
    $stmt->fetch(PDO::FETCH_ASSOC);

/*
 * Altijd dezelfde response geven
 * zodat niemand kan testen
 * welke e-mailadressen bestaan.
 */
if (!$user) {

    header(
        'Location: ../forgot-password.php?sent=1'
    );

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

$html = '
<p>Beste ' .
htmlspecialchars($user['name']) .
',</p>

<p>
Er is een verzoek gedaan om je wachtwoord opnieuw in te stellen.
</p>

<p>
Klik op onderstaande link:
</p>

<p>
<a href="' .
$link .
'">
Nieuw wachtwoord instellen
</a>
</p>

<p>
Deze link is 24 uur geldig.
</p>

<p>
Heb je dit verzoek niet gedaan?
Dan kun je deze e-mail negeren.
</p>
';

sendMail(
    $user['email'],
    $user['name'],
    'Wachtwoord resetten',
    $html
);

header(
    'Location: ../forgot-password.php?sent=1'
);

exit;