<?php
require '../../includes/bootstrap.php';
require '../../includes/config.php';

$token =
    $_POST['token'] ?? '';

$password =
    $_POST['password'] ?? '';

$passwordConfirm =
    $_POST['password_confirm'] ?? '';

if ($password !== $passwordConfirm) {

    die(
        'Wachtwoorden komen niet overeen.'
    );

}

if (strlen($password) < 10) {

    die(
        'Kies een wachtwoord van minimaal 10 tekens.'
    );

}

$stmt = $pdo->prepare("
    SELECT *
    FROM user_tokens
    WHERE token = ?
");

$stmt->execute([
    $token
]);

$invite =
    $stmt->fetch(PDO::FETCH_ASSOC);

if (
    !$invite
    || strtotime($invite['expires_at']) < time()
) {

    die(
        'Deze activatielink is ongeldig of verlopen.'
    );

}

$passwordHash =
    password_hash(
        $password,
        PASSWORD_DEFAULT
    );

$stmt = $pdo->prepare("
    UPDATE users
    SET password_hash = ?
    WHERE id = ?
");

$stmt->execute([
    $passwordHash,
    $invite['user_id']
]);

$stmt = $pdo->prepare("
    DELETE
    FROM user_tokens
    WHERE user_id = ?
");

$stmt->execute([
    $invite['user_id']
]);

header(
    'Location: ../login.php?activated=1'
);

exit;