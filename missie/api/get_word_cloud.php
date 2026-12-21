<?php

require_once '../includes/config.php';

try {

    $sessionCode = $_GET['session_code'] ?? '';
    $stmt = $db->prepare("
        SELECT word, frequency 
        FROM word_entries 
        WHERE session_id = (SELECT id FROM sessions WHERE session_code = :session_code)
        ORDER BY frequency DESC
    ");
    $stmt->execute([':session_code' => $sessionCode]);
    $words = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $html = '';
    foreach ($words as $row) {
        $size = 10 + ($row['frequency'] * 5);
        $html .= "<span style='font-size: {$size}px; margin: 5px;'>{$row['word']}</span>";
    }

    echo json_encode(['html' => $html]);
} catch (Exception $e) {
    echo json_encode(['html' => 'Fout: ' . $e->getMessage()]);
}
?>
