<?php
require '../includes/auth.php';
require '../includes/config.php';
require '../includes/schema.php';

$id = (int)($_GET['id'] ?? 0);

$stmt = $pdo->prepare("
    SELECT *
    FROM volunteers
    WHERE id = ?
");

$stmt->execute([$id]);

$volunteer = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$volunteer) {
    die('Vrijwilliger niet gevonden');
}

include '../includes/header.php';
?>
<div class="m-3">
<h1>Vrijwilliger bewerken</h1>

<form method="post" id="volunteerForm">
<input
    type="hidden"
    name="id"
    value="<?= $volunteer['id'] ?>"
>
<?php include '../includes/naam-velden.php'; ?>

<?php include '../includes/functie-veld.php'; ?>

    <div class="mb-3">
        <label class="form-label" for="phone">Telefoon</label>
        <input type="tel" name="phone" id="phone" class="form-control" value="<?= e($volunteer['phone']) ?>">
    </div>

    <div class="mb-3">
        <label class="form-label" for="email">Email</label>
        <input type="email" name="email" id="email" class="form-control" value="<?= e($volunteer['email']) ?>">
    </div>

<?php include '../includes/vrijwilliger-velden.php'; ?>

    <div class="mb-3">
        <label class="form-label" for="active">Actief</label>
        <select name="active" id="active" class="form-select">
            <option value="1" <?= $volunteer['active'] ? 'selected' : '' ?>>Ja</option>
            <option value="0" <?= !$volunteer['active'] ? 'selected' : '' ?>>Nee</option>
        </select>
    </div>

    <button class="btn btn-success">
        <i class="bi bi-check-lg"></i>
        Opslaan
    </button>

</form>
</div>
<?php include '../includes/footer.php'; ?>
<script>

saveForm(
    'volunteerForm',
    'api/volunteer-save.php',
    'Vrijwilliger opgeslagen'
);

</script>
