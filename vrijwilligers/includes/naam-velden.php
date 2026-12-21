<?php
// Formulierblok voor de naam in delen. Verwacht $volunteer (of niets bij een nieuwe vrijwilliger).
$delen = naamDelen($volunteer ?? null);
?>
    <div class="row g-2 mb-3">
        <div class="col-sm-5">
            <label class="form-label" for="first_name">Voornaam</label>
            <input type="text" name="first_name" id="first_name" class="form-control" maxlength="100" value="<?= e($delen['voornaam']) ?>" autocomplete="off">
        </div>
        <div class="col-sm-2">
            <label class="form-label" for="infix">Tussenv.</label>
            <input type="text" name="infix" id="infix" class="form-control" maxlength="30" value="<?= e($delen['tussenvoegsel']) ?>" placeholder="van der" autocomplete="off">
        </div>
        <div class="col-sm-5">
            <label class="form-label" for="last_name">Achternaam</label>
            <input type="text" name="last_name" id="last_name" class="form-control" maxlength="150" value="<?= e($delen['achternaam']) ?>" autocomplete="off">
        </div>
        <?php if (!empty($volunteer) && !$delen['zeker']): ?>
            <div class="col-12 form-text text-warning-emphasis">
                <i class="bi bi-exclamation-triangle"></i> Automatisch gesplitst uit "<?= e($volunteer['name'] ?? '') ?>"; controleer even of het klopt.
            </div>
        <?php endif; ?>
    </div>
