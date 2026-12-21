<?php
// Extra velden van een vrijwilliger (geboortedatum en adres), gedeeld door toevoegen en bewerken.
// Verwacht $volunteer (leeg array bij toevoegen).
$v = $volunteer ?? [];
?>
    <div class="mb-3">
        <label class="form-label" for="birth_date">Geboortedatum <span class="fw-normal text-body-secondary">optioneel</span></label>
        <input type="date" name="birth_date" id="birth_date" class="form-control" style="max-width: 220px;" value="<?= e($v['birth_date'] ?? '') ?>">
    </div>

    <fieldset class="mb-3">
        <legend class="form-label fs-6 fw-semibold mb-2">Adres <span class="fw-normal text-body-secondary">optioneel</span></legend>
        <div class="row g-2">
            <div class="col-8 col-md-6">
                <label class="form-label small" for="street">Straat</label>
                <input type="text" name="street" id="street" class="form-control" maxlength="150" value="<?= e($v['street'] ?? '') ?>">
            </div>
            <div class="col-4 col-md-2">
                <label class="form-label small" for="house_number">Huisnummer</label>
                <input type="text" name="house_number" id="house_number" class="form-control" maxlength="20" value="<?= e($v['house_number'] ?? '') ?>">
            </div>
            <div class="col-5 col-md-2">
                <label class="form-label small" for="postal_code">Postcode</label>
                <input type="text" name="postal_code" id="postal_code" class="form-control" maxlength="10" value="<?= e($v['postal_code'] ?? '') ?>">
            </div>
            <div class="col-7 col-md-2">
                <label class="form-label small" for="city">Woonplaats</label>
                <input type="text" name="city" id="city" class="form-control" maxlength="100" value="<?= e($v['city'] ?? '') ?>">
            </div>
        </div>
    </fieldset>

    <?php $heeftVog = !empty($v['vog']); ?>
    <fieldset class="mb-3">
        <legend class="form-label fs-6 fw-semibold mb-2">VOG <span class="fw-normal text-body-secondary">Verklaring Omtrent het Gedrag</span></legend>
        <div class="form-check form-switch mb-2">
            <input class="form-check-input" type="checkbox" role="switch" name="vog" id="vog" value="1" <?= $heeftVog ? 'checked' : '' ?>>
            <label class="form-check-label" for="vog">Heeft een VOG</label>
        </div>
        <div class="row g-2" id="vogNummers" <?= $heeftVog ? '' : 'hidden' ?>>
            <div class="col-12 col-md-4">
                <label class="form-label small" for="vog_kenmerk">Ons kenmerk</label>
                <input type="text" name="vog_kenmerk" id="vog_kenmerk" class="form-control" maxlength="50" autocomplete="off" value="<?= e($v['vog_kenmerk'] ?? '') ?>">
            </div>
            <div class="col-12 col-md-4">
                <label class="form-label small" for="vog_certificaat">Certificaatnummer</label>
                <input type="text" name="vog_certificaat" id="vog_certificaat" class="form-control" maxlength="50" autocomplete="off" value="<?= e($v['vog_certificaat'] ?? '') ?>">
            </div>
        </div>
    </fieldset>
    <script>
    // Nummers alleen tonen als "Heeft een VOG" aan staat
    document.getElementById('vog').addEventListener('change', function () {
        document.getElementById('vogNummers').hidden = !this.checked;
        if (this.checked) document.getElementById('vog_kenmerk').focus();
    });
    </script>
