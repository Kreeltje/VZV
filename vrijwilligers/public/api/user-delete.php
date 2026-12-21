<?php
require '../../includes/admin.php';
require '../../includes/auth.php';
require '../../includes/config.php';

$id =
    (int)($_POST['id'] ?? 0);
	
/*
 * Voorkom dat gebruiker zichzelf verwijdert
 */
if ($id === (int)$_SESSION['user_id']) {

    header('Content-Type: application/json');

    echo json_encode([
        'success' => false,
        'message' => 'Je kunt jezelf niet verwijderen.'
    ]);

    exit;

}

$stmt = $pdo->prepare("
    DELETE
    FROM users
    WHERE id = ?
");

$stmt->execute([
    $id
]);

header('Content-Type: application/json');

echo json_encode([
    'success' => true
]);