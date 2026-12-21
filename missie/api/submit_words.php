<?php

require_once '../includes/config.php';

try {

    // Gegevens ontvangen
    $sessionCode = $_POST['session_code'] ?? '';
    $connection = $_POST['connection'] ?? '';
    $words = trim($_POST['words'] ?? '');

    // Sessiecode valideren
    $stmt = $db->prepare("SELECT id FROM sessions WHERE session_code = :session_code");
    $stmt->execute([':session_code' => $sessionCode]);
    $session = $stmt->fetch();

    if (!$session) {
        echo json_encode(['message' => 'Ongeldige sessiecode.']);
        exit;
    }

    // Opschonen en verwerken
    $wordArray = explode(',', $words);
    $cleanedWords = array_map(fn($word) => preg_replace('/[^a-zA-Z0-9]/', '', strtolower(trim($word))), $wordArray);
    $cleanedWords = array_filter($cleanedWords, fn($word) => strlen($word) > 0);

    $stmt = $db->prepare("INSERT INTO word_entries (word, frequency, connection_type, session_id) 
                          VALUES (:word, 1, :connection, :session_id) 
                          ON DUPLICATE KEY UPDATE frequency = frequency + 1");

    foreach ($cleanedWords as $word) {
        $stmt->execute([
            ':word' => $word,
            ':connection' => $connection,
            ':session_id' => $session['id']
        ]);
    }

    echo json_encode(['message' => 'Woorden succesvol opgeslagen!']);
} catch (Exception $e) {
    echo json_encode(['message' => 'Er is een fout opgetreden: ' . $e->getMessage()]);
}
?>
