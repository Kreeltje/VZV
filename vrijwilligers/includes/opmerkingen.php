<?php
// Groot veld met opmerkingen bij een taak of subtaak; slaat vanzelf op (zie assets/js/assignments.js).
// Verwacht $soort ('task' of 'subtask'), $id en $notities.
?>
<div class="card m-3">
    <div class="card-header d-flex justify-content-between align-items-center">
        <strong><i class="bi bi-chat-left-text"></i> Opmerkingen</strong>
        <span class="small text-body-secondary" id="opmerkingenStatus" aria-live="polite"></span>
    </div>
    <div class="card-body">
        <textarea
            id="opmerkingen"
            class="form-control"
            rows="8"
            maxlength="5000"
            data-soort="<?= e($soort) ?>"
            data-id="<?= (int) $id ?>"
            placeholder="Bijvoorbeeld afspraken, wie de sleutel heeft, wat er mee moet…"
        ><?= e((string) ($notities ?? '')) ?></textarea>
        <div class="form-text">Wordt vanzelf opgeslagen.</div>
    </div>
</div>
