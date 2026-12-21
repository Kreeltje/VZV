<?php
require_once '../includes/config.php';

try {
    $sessionCode = strtoupper(substr(md5(uniqid(mt_rand(), true)), 0, 6));

    $stmt = $db->prepare("INSERT INTO sessions (session_code) VALUES (:session_code)");
    $stmt->execute([':session_code' => $sessionCode]);

    echo json_encode(['session_code' => $sessionCode]);
} catch (Exception $e) {
    echo json_encode(['error' => 'Er is een fout opgetreden: ' . $e->getMessage()]);
}
?>
