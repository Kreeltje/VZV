<?php
require '../includes/auth.php';
require '../includes/config.php';
require '../includes/schema.php';

$taskId = (int)($_GET['task_id'] ?? 0);
$stmt = $pdo->prepare("SELECT COALESCE(MAX(sort_order), 0) + 1 FROM subtasks WHERE task_id = ?");
$stmt->execute([$taskId]);
$volgende = (int) $stmt->fetchColumn();

include '../includes/header.php';
?>
<div class="m-3">
<h1>Subtaak toevoegen</h1>

<form method="post" id="subtaskCreateForm">
<input
    type="hidden"
    name="task_id"
    value="<?= $taskId ?>"
>
    <div class="mb-3">
        <label class="form-label">Naam</label>

        <input
            type="text"
            name="name"
            class="form-control"
            required
        >
    </div>

    <div class="mb-3">
    <label class="form-label" for="stap">Stap</label>
    <input type="number" id="stap" name="sort_order" class="form-control" value="<?= $volgende ?>" min="1" style="max-width: 8rem;">
    <div class="form-text">Volgorde binnen de taak: 1, 2, 3, …</div>
</div>

    <div class="mb-3">
        <label class="form-label">Opmerkingen</label>

        <textarea
            name="notes"
            class="form-control"
        ></textarea>
    </div>

    <button class="btn btn-success">
        Opslaan
    </button>

</form>
</div>
<?php include '../includes/footer.php'; ?>
<script>

saveForm(
    'subtaskCreateForm',
    'api/subtask-create.php',
    'Subtaak toegevoegd'
);

</script>