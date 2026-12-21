<?php
// Vrijwilligers inplannen zoals ontvangers in een e-mail: de ingeplande mensen staan als
// labeltjes in het veld; typ een naam en kies uit de voorstellen (zie assets/js/assignments.js).
// Verwacht $volunteers: actieve vrijwilligers met name (om te tonen), job_title en assigned (0/1).

$keuzes = array_map(fn($v) => [
    'id'        => (int) $v['id'],
    'naam'      => (string) $v['name'],
    'functie'   => (string) ($v['job_title'] ?? ''),
    'ingepland' => (bool) $v['assigned'],
], $volunteers);
?>
<div class="card-body">
    <div class="form-control d-flex flex-wrap align-items-center gap-1 vzv-inplanveld" id="inplanVeld">
        <span id="assignedVolunteers" style="display: contents;">
            <?php foreach ($volunteers as $volunteer): ?>
                <?php if ($volunteer['assigned']): ?>
                    <span class="badge bg-success-subtle text-success-emphasis assignedBadge"><?= e($volunteer['name']) ?><button type="button" class="btn btn-link p-0 ms-1 align-baseline removeVolunteer" data-volunteer="<?= (int) $volunteer['id'] ?>" aria-label="<?= e($volunteer['name']) ?> uitplannen" title="Uitplannen"><i class="bi bi-x-lg" style="font-size:.7rem;"></i></button></span>
                <?php endif; ?>
            <?php endforeach; ?>
        </span>
        <div class="flex-grow-1" style="min-width: 10rem;">
            <input
                type="text"
                id="zoekVrijwilliger"
                class="border-0 w-100 py-1 bg-transparent"
                style="outline: none;"
                placeholder="Typ een naam om iemand in te plannen…"
                autocomplete="off"
                role="combobox"
                aria-autocomplete="list"
                aria-expanded="false"
                aria-controls="vrijwilligerKeuzes"
            >
            <div id="vrijwilligerKeuzes" class="list-group position-absolute shadow vzv-keuzes" role="listbox" hidden></div>
        </div>
    </div>
</div>
<script type="application/json" id="vrijwilligersData"><?= json_encode($keuzes, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?></script>
