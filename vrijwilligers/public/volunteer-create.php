<?php
require '../includes/auth.php';
require '../includes/config.php';
require '../includes/schema.php';

include '../includes/header.php';
?>
<div class="m-3">
<h1>Vrijwilliger toevoegen</h1>

<form method="post" id="volunteerCreateForm">

<?php include '../includes/naam-velden.php'; ?>

<?php $volunteer = []; include '../includes/functie-veld.php'; ?>

    <div class="mb-3">
        <label class="form-label" for="phone">Telefoon</label>
        <input type="tel" name="phone" id="phone" class="form-control">
    </div>

    <div class="mb-3">
        <label class="form-label" for="email">Email</label>
        <input type="email" name="email" id="email" class="form-control">
    </div>

<?php $volunteer = []; include '../includes/vrijwilliger-velden.php'; ?>

    <button class="btn btn-success">
        Opslaan
    </button>

</form>
</div>
<?php include '../includes/footer.php'; ?>
<script>

saveForm(
    'volunteerCreateForm',
    'api/volunteer-create.php',
    'Vrijwilliger toegevoegd'
);

</script>
