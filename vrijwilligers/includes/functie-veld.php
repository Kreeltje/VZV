<?php
// Veld "Functies": een vrijwilliger kan meerdere functies hebben. Ze staan als labeltjes in het
// veld; typ een functie en druk op Enter (of komma), of kies een functie die al bij andere
// vrijwilligers staat. Opgeslagen als één tekst in job_title: "Trainer O10-1, Kantine".
// Verwacht $pdo en $volunteer (leeg array bij een nieuwe vrijwilliger).

$eigenFuncties = functieLijst($volunteer['job_title'] ?? '');

// Alle functies die al gebruikt worden, voor de voorstellen (meest gebruikte eerst)
$telling = [];
foreach ($pdo->query("SELECT job_title FROM volunteers WHERE job_title IS NOT NULL AND job_title <> ''")->fetchAll(PDO::FETCH_COLUMN) as $tekst) {
    foreach (functieLijst($tekst) as $f) {
        $sleutel = mb_strtolower($f);
        $telling[$sleutel] ??= ['naam' => $f, 'aantal' => 0];
        $telling[$sleutel]['aantal']++;
    }
}
usort($telling, fn($a, $b) => [$b['aantal'], $a['naam']] <=> [$a['aantal'], $b['naam']]);
$alleFuncties = array_column($telling, 'naam');
?>
<div class="mb-3">
    <label class="form-label" for="functieInvoer">Functies <span class="fw-normal text-body-secondary">optioneel, meerdere mogelijk</span></label>
    <input type="hidden" name="job_title" id="job_title" value="<?= e(implode(', ', $eigenFuncties)) ?>">
    <div class="form-control d-flex flex-wrap align-items-center gap-1 vzv-inplanveld" id="functieVeld">
        <span id="functieLabels" style="display: contents;"></span>
        <div class="flex-grow-1 position-relative" style="min-width: 12rem;">
            <input
                type="text"
                id="functieInvoer"
                class="border-0 w-100 py-1 bg-transparent"
                style="outline: none;"
                placeholder="Typ een functie, bijv. trainer O10-1, en druk op Enter"
                autocomplete="off"
                maxlength="100"
                role="combobox"
                aria-autocomplete="list"
                aria-expanded="false"
                aria-controls="functieKeuzes"
            >
            <div id="functieKeuzes" class="list-group position-absolute shadow vzv-keuzes" role="listbox" hidden></div>
        </div>
    </div>
</div>
<script type="application/json" id="functieData"><?= json_encode(['eigen' => $eigenFuncties, 'alle' => $alleFuncties], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?></script>
<script>
(() => {
    const data = JSON.parse(document.getElementById('functieData').textContent);
    const verborgen = document.getElementById('job_title');
    const veld = document.getElementById('functieVeld');
    const labels = document.getElementById('functieLabels');
    const invoer = document.getElementById('functieInvoer');
    const keuzes = document.getElementById('functieKeuzes');
    const html = (s) => String(s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const klein = (s) => s.toLocaleLowerCase('nl');
    let functies = [...data.eigen];
    let getoond = [];
    let actief = -1;

    function teken() {
        labels.innerHTML = functies.map((f, i) =>
            `<span class="badge bg-secondary-subtle text-secondary-emphasis assignedBadge">${html(f)}<button type="button" class="btn btn-link p-0 ms-1 align-baseline removeVolunteer" data-index="${i}" aria-label="${html(f)} verwijderen" title="Verwijderen"><i class="bi bi-x-lg" style="font-size:.7rem;"></i></button></span>`
        ).join('');
        verborgen.value = functies.join(', ');
    }

    function voegToe(tekst) {
        const f = tekst.replace(/,/g, ' ').replace(/\s+/g, ' ').trim();
        if (!f) return;
        // Zelfde functie in een andere schrijfwijze: die van de bestaande lijst aanhouden
        const bestaand = data.alle.find((a) => klein(a) === klein(f)) ?? f;
        if (!functies.some((a) => klein(a) === klein(bestaand))) functies.push(bestaand);
        invoer.value = '';
        teken();
        toonKeuzes();
    }

    function toonKeuzes() {
        const woorden = klein(invoer.value).split(/\s+/).filter(Boolean);
        getoond = data.alle
            .filter((a) => !functies.some((f) => klein(f) === klein(a)))
            .filter((a) => woorden.every((w) => klein(a).includes(w)))
            .slice(0, 8);
        actief = woorden.length && getoond.length ? 0 : -1;
        if (!getoond.length || document.activeElement !== invoer) {
            keuzes.hidden = true;
            invoer.setAttribute('aria-expanded', 'false');
            return;
        }
        keuzes.innerHTML = getoond.map((a, i) =>
            `<button type="button" class="list-group-item list-group-item-action${i === actief ? ' active' : ''}" role="option" data-index="${i}">${html(a)}</button>`
        ).join('');
        keuzes.hidden = false;
        invoer.setAttribute('aria-expanded', 'true');
    }

    invoer.addEventListener('input', () => {
        if (invoer.value.includes(',')) { invoer.value.split(',').forEach(voegToe); return; }
        toonKeuzes();
    });
    invoer.addEventListener('focus', toonKeuzes);
    invoer.addEventListener('blur', () => setTimeout(() => {
        // Getypt maar niet bevestigd: toch toevoegen, zodat het niet verloren gaat bij opslaan
        if (invoer.value.trim()) voegToe(invoer.value);
        keuzes.hidden = true;
    }, 150));
    invoer.addEventListener('keydown', (e) => {
        if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
            if (!getoond.length) return;
            e.preventDefault();
            actief = (actief + (e.key === 'ArrowDown' ? 1 : -1) + getoond.length) % getoond.length;
            keuzes.querySelectorAll('.list-group-item').forEach((b, i) => b.classList.toggle('active', i === actief));
        } else if (e.key === 'Enter') {
            e.preventDefault(); // niet meteen het formulier opslaan
            if (actief >= 0 && !keuzes.hidden) voegToe(getoond[actief]);
            else voegToe(invoer.value);
        } else if (e.key === 'Backspace' && invoer.value === '' && functies.length) {
            functies.pop();
            teken();
            toonKeuzes();
        } else if (e.key === 'Escape') {
            keuzes.hidden = true;
        }
    });
    keuzes.addEventListener('mousedown', (e) => e.preventDefault()); // focus in het veld houden
    keuzes.addEventListener('click', (e) => {
        const knop = e.target.closest('[data-index]');
        if (knop) voegToe(getoond[Number(knop.dataset.index)]);
    });
    labels.addEventListener('click', (e) => {
        const knop = e.target.closest('[data-index]');
        if (!knop) return;
        functies.splice(Number(knop.dataset.index), 1);
        teken();
        invoer.focus();
    });
    veld.addEventListener('click', (e) => { if (e.target === veld) invoer.focus(); });
    // Vlak voor opslaan: wat nog in het invoerveld staat ook meenemen
    verborgen.form?.addEventListener('submit', () => { if (invoer.value.trim()) voegToe(invoer.value); }, true);

    teken();
})();
</script>
