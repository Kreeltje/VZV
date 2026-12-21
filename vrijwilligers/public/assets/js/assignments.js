// Vrijwilligers in- en uitplannen op een taak (alleen daar, niet bij hoofdtaken of subtaken),
// zoals ontvangers in een e-mail: typ een naam en kies uit de voorstellen.
// Plus het veld met opmerkingen, dat vanzelf wordt opgeslagen.

const config = document.getElementById('assignmentConfig');

if (config) {

    const assignmentId = config.dataset.task;
    const requiredCount = parseInt(config.dataset.required) || 0;
    const veld = 'task';

    const vrijwilligers = JSON.parse(document.getElementById('vrijwilligersData').textContent);
    const ingepland = new Set(vrijwilligers.filter((v) => v.ingepland).map((v) => String(v.id)));
    const perId = new Map(vrijwilligers.map((v) => [String(v.id), v]));

    const labels = document.getElementById('assignedVolunteers');
    const zoek = document.getElementById('zoekVrijwilliger');
    const keuzes = document.getElementById('vrijwilligerKeuzes');

    function toonAantal() {

        const aantal = ingepland.size;
        const counter = document.getElementById('assignmentCounter');
        counter.textContent = requiredCount ? `${aantal} van ${requiredCount}` : `${aantal} ingepland`;

        // Zelfde teksten als bezetting() in includes/helpers.php
        const status = document.getElementById('assignmentStatus');
        status.classList.remove('bg-success', 'bg-warning', 'bg-danger', 'text-dark');

        if (requiredCount && aantal >= requiredCount) {
            status.textContent = 'Volledig bezet';
            status.classList.add('bg-success');
        } else if (aantal > 0 && !requiredCount) {
            status.textContent = 'Ingepland';
            status.classList.add('bg-success');
        } else if (aantal > 0) {
            status.textContent = `Nog ${requiredCount - aantal} nodig`;
            status.classList.add('bg-warning', 'text-dark');
        } else {
            status.textContent = 'Niemand ingepland';
            status.classList.add('bg-danger');
        }
    }

    async function zetIngepland(volunteerId, aan) {
        const body = new FormData();
        body.append(veld + '_id', assignmentId);
        body.append('volunteer_id', volunteerId);
        body.append('checked', aan ? '1' : '0');
        return (await apiPost('ajax-toggle-assignment.php', body)) !== null;
    }

    function label(v) {
        return `<span class="badge bg-success-subtle text-success-emphasis assignedBadge">${escapeHtml(v.naam)}<button type="button" class="btn btn-link p-0 ms-1 align-baseline removeVolunteer" data-volunteer="${v.id}" aria-label="${escapeHtml(v.naam)} uitplannen" title="Uitplannen"><i class="bi bi-x-lg" style="font-size:.7rem;"></i></button></span>`;
    }

    // ---------- Voorstellen tijdens het typen ----------

    // Zonder hoofdletters en accenten vergelijken ("jose" vindt ook "José")
    const normaal = (tekst) => tekst.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();
    let getoond = [];
    let actief = 0;

    function sluit() {
        keuzes.hidden = true;
        zoek.setAttribute('aria-expanded', 'false');
        getoond = [];
    }

    function toonKeuzes() {
        const woorden = normaal(zoek.value.trim()).split(/\s+/).filter(Boolean);
        if (!woorden.length) {
            sluit();
            return;
        }

        // Elk getypt woord moet in de naam of functie voorkomen; namen die ermee beginnen eerst
        const begintMet = (v) => normaal(v.naam).split(/\s+/).some((w) => w.startsWith(woorden[0])) ? 0 : 1;
        getoond = vrijwilligers
            .filter((v) => !ingepland.has(String(v.id)))
            .filter((v) => woorden.every((w) => normaal(`${v.naam} ${v.functie}`).includes(w)))
            .sort((a, b) => begintMet(a) - begintMet(b))
            .slice(0, 8);
        actief = 0;

        keuzes.innerHTML = getoond.length
            ? getoond.map((v, i) => `
                <button type="button" class="list-group-item list-group-item-action${i === actief ? ' active' : ''}" role="option" data-index="${i}">
                    ${escapeHtml(v.naam)}${v.functie ? ` <span class="small opacity-75">· ${escapeHtml(v.functie)}</span>` : ''}
                </button>`).join('')
            : '<div class="list-group-item small text-body-secondary">Geen vrijwilliger gevonden (of al ingepland)</div>';
        keuzes.hidden = false;
        zoek.setAttribute('aria-expanded', 'true');
    }

    function markeer(nieuw) {
        if (!getoond.length) return;
        actief = (nieuw + getoond.length) % getoond.length;
        keuzes.querySelectorAll('[data-index]').forEach((knop) => {
            const aan = Number(knop.dataset.index) === actief;
            knop.classList.toggle('active', aan);
            if (aan) knop.scrollIntoView({ block: 'nearest' });
        });
    }

    async function kies(v) {
        zoek.disabled = true;
        const gelukt = await zetIngepland(v.id, true);
        zoek.disabled = false;
        zoek.focus();
        if (!gelukt) return;

        ingepland.add(String(v.id));
        labels.insertAdjacentHTML('beforeend', label(v));
        toonAantal();
        zoek.value = '';
        sluit();
    }

    zoek.addEventListener('input', toonKeuzes);
    zoek.addEventListener('focus', toonKeuzes);
    zoek.addEventListener('blur', () => setTimeout(sluit, 150));

    zoek.addEventListener('keydown', (e) => {
        if (e.key === 'ArrowDown') { e.preventDefault(); markeer(actief + 1); }
        else if (e.key === 'ArrowUp') { e.preventDefault(); markeer(actief - 1); }
        else if (e.key === 'Enter') { e.preventDefault(); if (getoond[actief]) kies(getoond[actief]); }
        else if (e.key === 'Escape') { sluit(); }
    });

    // mousedown i.p.v. click, zodat het veld de focus houdt
    keuzes.addEventListener('mousedown', (e) => {
        const knop = e.target.closest('[data-index]');
        if (!knop) return;
        e.preventDefault();
        kies(getoond[Number(knop.dataset.index)]);
    });

    // Klik ergens in het veld (naast de labeltjes): meteen typen
    document.getElementById('inplanVeld').addEventListener('click', (e) => {
        if (!e.target.closest('.removeVolunteer')) zoek.focus();
    });

    // Uitplannen met het kruisje op een labeltje
    labels.addEventListener('click', async (e) => {
        const knop = e.target.closest('.removeVolunteer');
        if (!knop) return;
        knop.disabled = true;
        if (!(await zetIngepland(knop.dataset.volunteer, false))) {
            knop.disabled = false;
            return;
        }
        ingepland.delete(String(knop.dataset.volunteer));
        knop.closest('.assignedBadge').remove();
        toonAantal();
        if (perId.has(knop.dataset.volunteer) && zoek.value) toonKeuzes();
    });
}

// ---------- Opmerkingen: vanzelf opslaan (na even niet typen, en bij verlaten van het veld) ----------

const opmerkingen = document.getElementById('opmerkingen');

if (opmerkingen) {

    const status = document.getElementById('opmerkingenStatus');
    let opgeslagen = opmerkingen.value;
    let wacht;

    async function bewaar() {
        clearTimeout(wacht);
        const tekst = opmerkingen.value;
        if (tekst === opgeslagen) return;

        status.textContent = 'Opslaan…';
        const body = new FormData();
        body.append('soort', opmerkingen.dataset.soort);
        body.append('id', opmerkingen.dataset.id);
        body.append('notes', tekst);

        if (await apiPost('api/notes-save.php', body)) {
            opgeslagen = tekst;
            status.textContent = opmerkingen.value === tekst ? 'Opgeslagen' : '';
        } else {
            status.textContent = 'Niet opgeslagen';
        }
    }

    opmerkingen.addEventListener('input', () => {
        status.textContent = '';
        clearTimeout(wacht);
        wacht = setTimeout(bewaar, 1000);
    });
    opmerkingen.addEventListener('blur', bewaar);

    // Niet wegnavigeren met niet-opgeslagen tekst
    window.addEventListener('beforeunload', (e) => {
        if (opmerkingen.value !== opgeslagen) {
            bewaar();
            e.preventDefault();
        }
    });
}
