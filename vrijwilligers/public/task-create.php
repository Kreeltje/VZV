<?php
require '../includes/auth.php';
require '../includes/config.php';
require '../includes/schema.php';

include '../includes/header.php';
$gekozenHoofdtaak = (int) ($_GET['main_task_id'] ?? 0);
$nodig = 1;
?>
<div class="m-3">
<h1>Nieuwe taak</h1>

<form method="post" id="taskCreateForm">

    <div class="mb-3">
        <label class="form-label">Naam</label>
        <input type="text" name="name" class="form-control" required>
    </div>

    <?php include '../includes/taak-velden.php'; ?>

    <div class="mb-3">
        <label class="form-label">Type</label>

        <select name="frequency" class="form-select">

            <option value="once">Eenmalig</option>
            <option value="weekly">Wekelijks</option>
            <option value="biweekly">2-wekelijks</option>
            <option value="monthly">Maandelijks</option>
            <option value="quarterly">Per kwartaal</option>
            <option value="yearly">Jaarlijks</option>

        </select>

    </div>

    <div class="mb-3">
        <label class="form-label">Startdatum</label>
        <input type="date" name="start_date" class="form-control">
    </div>

    <div class="mb-3">
        <label class="form-label">Locatie</label>
        <input type="text" name="location" class="form-control">
    </div>

    <div class="mb-3">
        <label class="form-label">Omschrijving</label>
        <textarea name="description" class="form-control"></textarea>
    </div>

    <button class="btn btn-success">
        Opslaan
    </button>

</form>
</div>
<?php include '../includes/footer.php'; ?>
<script>

saveForm(
    'taskCreateForm',
    'api/task-create.php',
    'Taak toegevoegd'
);

</script>