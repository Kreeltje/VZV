<?php
require '../../includes/admin.php';
require '../../includes/config.php';

$id =
    (int)($_POST['id'] ?? 0);

$name =
    mb_substr(trim($_POST['name'] ?? ''), 0, 255);

$email =
    trim(
        $_POST['email'] ?? ''
    );

$role =
    ($_POST['role'] ?? '') === 'admin'
    ? 'admin'
    : 'planner';

$active =
    isset($_POST['active'])
    ? 1
    : 0;

if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    die('Vul een naam en een geldig e-mailadres in.');
}

// Jezelf niet per ongeluk buitensluiten
if ($id === (int)$_SESSION['user_id']) {
    $role = 'admin';
    $active = 1;
}

if ($id > 0) {

    $stmt = $pdo->prepare("
        UPDATE users
        SET
            name = ?,
            email = ?,
            role = ?,
            active = ?
        WHERE id = ?
    ");

    $stmt->execute([
        $name,
        $email,
        $role,
        $active,
        $id
    ]);

} else {

    $stmt = $pdo->prepare("
        INSERT INTO users
        (
            name,
            email,
            role,
            active
        )
        VALUES
        (
            ?, ?, ?, ?
        )
    ");

    $stmt->execute([
        $name,
        $email,
        $role,
        $active
    ]);

    $id =
        $pdo->lastInsertId();

}

header(
    'Location: ../user.php?id=' .
    $id
);

exit;
