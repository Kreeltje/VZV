<?php

require '../../includes/auth.php';
require '../../includes/config.php';

const MAX_GROOTTE = 20 * 1024 * 1024; // 20 MB
const TOEGESTAAN = ['pdf', 'jpg', 'jpeg', 'png', 'gif', 'webp', 'heic', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'odt', 'ods', 'txt', 'csv'];

$taskId =
    (int)($_POST['task_id'] ?? 0);

$subtaskId =
    (int)($_POST['subtask_id'] ?? 0);

// Na een fout terug naar de taak of subtaak, met een melding
function terug(int $taskId, int $subtaskId, string $fout = ''): void
{
    $doel = $taskId ? "../task.php?id=$taskId" : "../subtask.php?id=$subtaskId";
    header('Location: ' . $doel . ($fout ? '&fout=' . rawurlencode($fout) : ''));
    exit;
}

if (
    !$taskId &&
    !$subtaskId
) {

    die('Geen taak of subtaak opgegeven');

}

$file = $_FILES['attachment'] ?? null;

if (!$file || $file['error'] !== UPLOAD_ERR_OK) {

    $teGroot = $file && in_array($file['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true);
    terug($taskId, $subtaskId, $teGroot ? 'Het bestand is te groot.' : 'Uploaden is mislukt.');

}

if ($file['size'] > MAX_GROOTTE) {

    terug($taskId, $subtaskId, 'Het bestand is te groot (maximaal 20 MB).');

}

$originalFilename =
    basename(
        $file['name']
    );

$extensie = strtolower(pathinfo($originalFilename, PATHINFO_EXTENSION));

if (!in_array($extensie, TOEGESTAAN, true)) {

    terug($taskId, $subtaskId, 'Dit soort bestand kan niet worden toegevoegd. Gebruik bijvoorbeeld pdf, Word, Excel of een foto.');

}

$uploadDir =
    __DIR__ . '/../../uploads/';

if (
    !is_dir($uploadDir)
) {

    mkdir(
        $uploadDir,
        0755,
        true
    );

}

$storedFilename =
    uniqid('', true) .
    '_' .
    preg_replace(
        '/[^A-Za-z0-9._-]/',
        '_',
        $originalFilename
    );

$targetFile =
    $uploadDir .
    $storedFilename;

if (
    !move_uploaded_file(
        $file['tmp_name'],
        $targetFile
    )
) {

    terug($taskId, $subtaskId, 'Het bestand kon niet worden opgeslagen.');

}

$mimeType =
    mime_content_type(
        $targetFile
    );

$stmt = $pdo->prepare("
    INSERT INTO attachments
    (
        task_id,
        subtask_id,
        filename,
        stored_filename,
        mime_type
    )
    VALUES
    (
        ?,
        ?,
        ?,
        ?,
        ?
    )
");

$stmt->execute([
    $taskId ?: null,
    $subtaskId ?: null,
    $originalFilename,
    $storedFilename,
    $mimeType
]);

terug($taskId, $subtaskId);
