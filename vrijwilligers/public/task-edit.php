<?php
require '../includes/auth.php';
require '../includes/config.php';
require '../includes/schema.php';

$id = (int)($_GET['id'] ?? 0);

$stmt = $pdo->prepare("
    SELECT *
    FROM tasks
    WHERE id = ?
");

$stmt->execute([$id]);

$task = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$task) {
    die('Taak niet gevonden');
}

include '../includes/header.php';
?>
<div class="m-3">
<h1>Taak bewerken</h1>

<form method="post" id="taskForm">
<input
    type="hidden"
    name="id"
    value="<?= $task['id'] ?>"
>
<div class="mb-3">
    <label class="form-label">Naam</label>
    <input type="text"
           name="name"
           class="form-control"
           value="<?= htmlspecialchars($task['name']) ?>"
           required>
</div>

<?php
$gekozenHoofdtaak = (int) ($task['main_task_id'] ?? 0);
$nodig = (int) ($task['required_volunteers'] ?? 0);
include '../includes/taak-velden.php';
?>

<div class="mb-3">
    <label class="form-label">Type</label>

    <select name="frequency" class="form-select">

        <option value="once" <?= $task['frequency'] == 'once' ? 'selected' : '' ?>>Eenmalig</option>
        <option value="weekly" <?= $task['frequency'] == 'weekly' ? 'selected' : '' ?>>Wekelijks</option>
        <option value="biweekly" <?= $task['frequency'] == 'biweekly' ? 'selected' : '' ?>>2-wekelijks</option>
        <option value="monthly" <?= $task['frequency'] == 'monthly' ? 'selected' : '' ?>>Maandelijks</option>
        <option value="quarterly" <?= $task['frequency'] == 'quarterly' ? 'selected' : '' ?>>Per kwartaal</option>
        <option value="yearly" <?= $task['frequency'] == 'yearly' ? 'selected' : '' ?>>Jaarlijks</option>

    </select>

</div>

<div class="mb-3">
    <label class="form-label">Startdatum</label>
    <input type="date"
           name="start_date"
           class="form-control"
           value="<?= $task['start_date'] ?>">
</div>

<div class="mb-3">
    <label class="form-label">Locatie</label>
    <input type="text"
           name="location"
           class="form-control"
           value="<?= htmlspecialchars($task['location']) ?>">
</div>

<div class="mb-3">
    <label class="form-label">Omschrijving</label>

    <textarea name="description"
              class="form-control"><?= htmlspecialchars($task['description']) ?></textarea>

</div>

<button class="btn btn-success">
    Opslaan
</button>


</form>
</div>
<?php include '../includes/footer.php'; ?>
<script>

saveForm(
    'taskForm',
    'api/task-save.php',
    'Taak opgeslagen'
);

</script>
