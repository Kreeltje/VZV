<?php
// Velden "Hoofdtaak" en "Benodigd aantal vrijwilligers" in het formulier van een taak.
// Verwacht $pdo en $gekozenHoofdtaak (id of 0) en $nodig (aantal).
$keuzeHoofdtaken = hoofdtaken($pdo);
?>
<div class="mb-3">
    <label class="form-label" for="hoofdtaak">Hoofdtaak</label>
    <select name="main_task_id" id="hoofdtaak" class="form-select">
        <option value="0">Nog geen hoofdtaak</option>
        <?php foreach ($keuzeHoofdtaken as $h): ?>
            <option value="<?= (int) $h['id'] ?>" <?= (int) $h['id'] === (int) $gekozenHoofdtaak ? 'selected' : '' ?>><?= e($h['name']) ?></option>
        <?php endforeach; ?>
    </select>
    <?php if (!$keuzeHoofdtaken): ?>
        <div class="form-text">Er zijn nog geen hoofdtaken. <a href="main-task-edit.php">Maak er eerst een aan</a>, bijvoorbeeld "Acties".</div>
    <?php endif; ?>
</div>

<div class="mb-3">
    <label class="form-label" for="nodig">Benodigd aantal vrijwilligers</label>
    <input type="number" id="nodig" name="required_volunteers" class="form-control" value="<?= (int) $nodig ?>" min="0" style="max-width: 8rem;">
    <div class="form-text">0 = geen vast aantal (dan zie je geen tekort).</div>
</div>
