<?php
require '../includes/auth.php';
require '../includes/config.php';
require '../includes/schema.php';

$id = (int)($_GET['id'] ?? 0);

$stmt = $pdo->prepare("
    SELECT *
    FROM subtasks
    WHERE id = ?
");

$stmt->execute([$id]);

$subtask = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$subtask) {
    die('Subtaak niet gevonden');
}

include '../includes/header.php';
?>
<div class="m-3">
<h1>Subtaak bewerken</h1>

<form method="post" id="subtaskForm">
<input
    type="hidden"
    name="id"
    value="<?= $subtask['id'] ?>"
>
<div class="mb-3">
    <label class="form-label">Naam</label>

    <input type="text"
           name="name"
           class="form-control"
           value="<?= htmlspecialchars($subtask['name']) ?>">
</div>

<div class="mb-3">
    <label class="form-label" for="stap">Stap</label>
    <input type="number" id="stap" name="sort_order" class="form-control" value="<?= (int) $subtask['sort_order'] ?>" min="1" style="max-width: 8rem;">
    <div class="form-text">Volgorde binnen de taak: 1, 2, 3, …</div>
</div>

<div class="mb-3">
    <label class="form-label">Opmerkingen</label>

    <textarea name="notes"
              class="form-control"><?= htmlspecialchars($subtask['notes']) ?></textarea>

</div>

<button class="btn btn-success">
    Opslaan
</button>

</form>
</div>
<?php include '../includes/footer.php'; ?>
<script>

saveForm(
    'subtaskForm',
    'api/subtask-save.php',
    'Subtaak opgeslagen'
);

</script>