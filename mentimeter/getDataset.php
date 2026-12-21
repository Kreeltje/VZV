<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);

$projectId = 'vzv-voetbal';
$apiKey = 'AIzaSyBznYOJmfbF4RhBMlIm15wZ-KhU-D_FSDE';


function fetchCollection($projectId, $collection, $apiKey){
    $url = "https://firestore.googleapis.com/v1/projects/$projectId/databases/(default)/documents/$collection?key=$apiKey";
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    $response = curl_exec($ch);
    curl_close($ch);
    return json_decode($response, true)['documents'] ?? [];
}

// Data ophalen
$questionsData = fetchCollection($projectId, 'questions', $apiKey);
$answersData = fetchCollection($projectId, 'answers', $apiKey);
$participantsData = fetchCollection($projectId, 'participants', $apiKey);

// Maps maken voor snelle lookup
$questionsMap = [];
foreach($questionsData as $q){
    $qId = basename($q['name']);
    $questionsMap[$qId] = $q['fields']['text']['stringValue'] ?? '';
}

$participantsMap = [];
foreach($participantsData as $p){
    $pId = basename($p['name']);
    $participantsMap[$pId] = isset($p['fields']['age']['integerValue']) ? (int)$p['fields']['age']['integerValue'] : 0;
}

// Dataset combineren
$dataset = [];
foreach($answersData as $a){
    $fields = $a['fields'];
    $userId = $fields['userId']['stringValue'] ?? '';
    $questionId = $fields['questionId']['stringValue'] ?? '';
    
    $dataset[] = [
        'questionId' => $questionId,
        'questionText' => $questionsMap[$questionId] ?? '',
        'answer' => $fields['answer']['stringValue'] ?? '',
        'userId' => $userId,
        'age' => $participantsMap[$userId] ?? 0,
        'role' => $fields['userRole']['stringValue'] ?? ''
    ];
}

// JSON output
header('Content-Type: application/json');
echo json_encode($dataset);

