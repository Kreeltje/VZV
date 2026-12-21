<?php
require '../includes/auth.php';
require '../includes/config.php';
require '../includes/schema.php';

$paginaTitel = 'Vrijwilligers importeren';
include '../includes/header.php';

$breadcrumbs = [
    ['title' => 'Dashboard', 'url' => 'index.php'],
    ['title' => 'Vrijwilligers', 'url' => 'volunteers.php'],
    ['title' => 'Importeren', 'url' => '#'],
];

include '../includes/breadcrumbs.php';
?>

<div class="m-3">

    <h1>Vrijwilligers importeren</h1>

    <p class="text-body-secondary" style="max-width: 760px;">
        Kopieer de rijen uit Excel (of Google Spreadsheets) en plak ze hieronder, of kies een CSV-bestand.
        Zet bij voorkeur een kopregel bovenaan met <strong>Naam</strong>, <strong>Functie</strong>, <strong>Telefoon</strong> en <strong>E-mail</strong>.
        Losse kolommen <em>Voornaam</em>, <em>Tussenvoegsel</em> en <em>Achternaam</em> worden ook herkend,
        net als <em>Geboortedatum</em>, <em>Straat</em>, <em>Huisnummer</em>, <em>Toevoeging</em>, <em>Postcode</em> en <em>Plaats</em>
        (zoals in een export uit Sportlink).
        Je ziet eerst een voorbeeld; er wordt pas iets opgeslagen als je op Importeren klikt.
    </p>

    <div class="card mb-3">
        <div class="card-body">
            <label class="form-label" for="plakveld">Plak hier je lijst</label>
            <textarea id="plakveld" class="form-control font-monospace" rows="8" placeholder="Naam&#9;Functie&#9;Telefoon&#9;E-mail&#10;Jan Jansen&#9;Trainer O10-1&#9;06 12345678&#9;jan@voorbeeld.nl"></textarea>

            <div class="d-flex flex-wrap align-items-center gap-2 mt-3">
                <span class="text-body-secondary">of</span>
                <label class="btn btn-outline-secondary mb-0">
                    <i class="bi bi-filetype-csv"></i> CSV-bestand kiezen
                    <input type="file" id="bestand" accept=".csv,.txt,text/csv" hidden>
                </label>
                <span id="bestandsnaam" class="small text-body-secondary"></span>
            </div>
        </div>
    </div>

    <div id="voorbeeld" hidden>

        <h2 class="h3 mb-3">Voorbeeld <span id="aantal" class="text-body-secondary fs-5"></span></h2>

        <div class="table-responsive mx-0">
            <table class="table table-sm align-middle">
                <thead>
                    <tr><th>Naam</th><th>Functie</th><th>Telefoon</th><th>E-mail</th><th>Geboortedatum</th><th>Adres</th></tr>
                </thead>
                <tbody id="voorbeeldRijen"></tbody>
            </table>
        </div>

        <div class="form-check mt-3">
            <input class="form-check-input" type="checkbox" id="aanvullen" checked>
            <label class="form-check-label" for="aanvullen">
                Bestaande vrijwilligers aanvullen <span class="text-body-secondary">(lege velden zoals functie, telefoon, geboortedatum of adres invullen; niets overschrijven)</span>
            </label>
        </div>
        <div class="form-check mb-3">
            <input class="form-check-input" type="checkbox" id="toevoegen">
            <label class="form-check-label" for="toevoegen">
                Ook nieuwe vrijwilligers toevoegen <span class="text-body-secondary">(wie nog niet in de lijst staat; laat uit als je alleen wilt aanvullen, bijvoorbeeld met een ledenlijst uit Sportlink)</span>
            </label>
        </div>

        <button type="button" id="importeer" class="btn btn-success btn-lg">
            <i class="bi bi-upload"></i> Importeren
        </button>

    </div>

    <div id="resultaat" class="alert alert-success mt-3" hidden></div>

</div>

<?php include '../includes/footer.php'; ?>
<script>
(() => {
    const plakveld = document.getElementById('plakveld');
    let rijen = [];

    // Eén regel CSV/TSV splitsen, met "aanhalingstekens" rond velden
    function splits(regel, scheiding) {
        const velden = [];
        let veld = '', tussenQuotes = false;
        for (let i = 0; i < regel.length; i++) {
            const t = regel[i];
            if (tussenQuotes) {
                if (t === '"' && regel[i + 1] === '"') { veld += '"'; i++; }
                else if (t === '"') tussenQuotes = false;
                else veld += t;
            } else if (t === '"') tussenQuotes = true;
            else if (t === scheiding) { velden.push(veld.trim()); veld = ''; }
            else veld += t;
        }
        velden.push(veld.trim());
        return velden;
    }

    // Welke kolom is wat, op basis van de kopregel
    function kolommen(kop) {
        const k = { naam: -1, voornaam: -1, tussen: -1, achternaam: -1, functie: -1, telefoon: -1, email: -1,
                    geboren: -1, straat: -1, huisnummer: -1, toevoeging: -1, postcode: -1, plaats: -1 };
        kop.forEach((cel, i) => {
            const c = cel.toLowerCase().replace(/[^a-z]/g, '');
            // Eerst de adresvelden: "Straatnaam" mag niet als naam worden gezien
            if (/^geb|geboorte|birth/.test(c)) k.geboren = i;
            else if (/^straat|^adres|^street/.test(c)) k.straat = i;
            else if (/^huisn|^nummer|^nr$/.test(c)) k.huisnummer = i;
            else if (/^toev/.test(c)) k.toevoeging = i;
            else if (/^postc|^zip/.test(c)) k.postcode = i;
            else if (/^plaats|^woonplaats|^city/.test(c)) k.plaats = i;
            else if (/^voornaam|^roepnaam|^firstname/.test(c)) k.voornaam = i;
            else if (/^tussenvoegsel|^tussen|^voorvoegsel/.test(c)) k.tussen = i;
            else if (/^achternaam|^lastname|^familienaam/.test(c)) k.achternaam = i;
            else if (/^naam|^name|^volledigenaam/.test(c)) k.naam = i;
            else if (/functie|rol|taak|function/.test(c)) k.functie = i;
            else if (/tel|mobiel|gsm|phone/.test(c)) k.telefoon = i;
            else if (/mail/.test(c)) k.email = i;
        });
        return k;
    }

    function lees(tekst) {
        const regels = tekst.replace(/\r/g, '').split('\n').filter((r) => r.trim() !== '');
        if (!regels.length) return [];

        const eerste = regels[0];
        const scheiding = eerste.includes('\t') ? '\t'
            : (eerste.split(';').length >= eerste.split(',').length ? ';' : ',');
        const tabel = regels.map((r) => splits(r, scheiding));

        let k = kolommen(tabel[0]);
        const heeftKop = Object.values(k).some((v) => v >= 0);
        if (heeftKop) tabel.shift();

        return tabel.map((cellen) => {
            if (!heeftKop) {
                // Geen kopregel: e-mail herkennen aan @, telefoon aan cijfers, de rest is naam en functie
                const r = { name: '', job_title: '', phone: '', email: '' };
                cellen.forEach((c) => {
                    if (!c) return;
                    if (c.includes('@')) r.email = c;
                    else if (/^[+\d][\d\s\-()]{7,}$/.test(c)) r.phone = c;
                    else if (!r.name) r.name = c;
                    else if (!r.job_title) r.job_title = c;
                });
                return r;
            }
            const cel = (i) => (i >= 0 ? (cellen[i] ?? '') : '');
            const naam = cel(k.naam) || [cel(k.voornaam), cel(k.tussen), cel(k.achternaam)].filter(Boolean).join(' ');
            return {
                name: naam, job_title: cel(k.functie), phone: cel(k.telefoon), email: cel(k.email),
                // Losse naamdelen (Sportlink) gaan ook mee, dan hoeft de app niet te gokken
                first_name: cel(k.naam) ? '' : cel(k.voornaam),
                infix: cel(k.naam) ? '' : cel(k.tussen),
                last_name: cel(k.naam) ? '' : cel(k.achternaam),
                birth_date: datum(cel(k.geboren)),
                street: cel(k.straat),
                house_number: [cel(k.huisnummer), cel(k.toevoeging)].filter(Boolean).join(' '),
                postal_code: cel(k.postcode).replace(/\s+/g, '').toUpperCase(),
                city: cel(k.plaats),
            };
        }).filter((r) => r.name);
    }

    // "1-2-1990" of "01-02-1990" (dag-maand-jaar) → "1990-02-01"; al "1990-02-01" blijft zo; anders leeg
    function datum(tekst) {
        let m = /^(\d{1,2})[-\/.](\d{1,2})[-\/.](\d{4})$/.exec(tekst.trim());
        if (m) return `${m[3]}-${m[2].padStart(2, '0')}-${m[1].padStart(2, '0')}`;
        m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(tekst.trim());
        return m ? tekst.trim() : '';
    }

    const toonDatum = (d) => (d ? d.split('-').reverse().join('-') : '');
    const toonAdres = (r) => [[r.street, r.house_number].filter(Boolean).join(' '), [r.postal_code, r.city].filter(Boolean).join(' ')].filter(Boolean).join(', ');

    function toonVoorbeeld() {
        rijen = lees(plakveld.value);
        document.getElementById('voorbeeld').hidden = rijen.length === 0;
        document.getElementById('resultaat').hidden = true;
        document.getElementById('aantal').textContent = `(${rijen.length} ${rijen.length === 1 ? 'vrijwilliger' : 'vrijwilligers'})`;
        document.getElementById('voorbeeldRijen').innerHTML = rijen.map((r) => `
            <tr>
                <td>${escapeHtml(r.name)}</td>
                <td>${escapeHtml(r.job_title)}</td>
                <td>${escapeHtml(r.phone)}</td>
                <td>${escapeHtml(r.email)}</td>
                <td>${escapeHtml(toonDatum(r.birth_date))}</td>
                <td>${escapeHtml(toonAdres(r))}</td>
            </tr>`).join('');
    }

    plakveld.addEventListener('input', toonVoorbeeld);

    document.getElementById('bestand').addEventListener('change', async (e) => {
        const bestand = e.target.files[0];
        if (!bestand) return;
        document.getElementById('bestandsnaam').textContent = bestand.name;
        // Excel bewaart CSV vaak als Windows-1252; als UTF-8 niet lukt, dat proberen
        const buffer = await bestand.arrayBuffer();
        let tekst = new TextDecoder('utf-8').decode(buffer);
        if (tekst.includes('�')) tekst = new TextDecoder('windows-1252').decode(buffer);
        plakveld.value = tekst.replace(/^﻿/, '');
        toonVoorbeeld();
    });

    document.getElementById('importeer').addEventListener('click', async function () {
        this.disabled = true;
        const body = new FormData();
        body.append('rijen', JSON.stringify(rijen));
        body.append('aanvullen', document.getElementById('aanvullen').checked ? '1' : '0');
        body.append('toevoegen', document.getElementById('toevoegen').checked ? '1' : '0');

        const r = await apiPost('api/volunteer-import.php', body);
        this.disabled = false;
        if (!r) return;

        const resultaat = document.getElementById('resultaat');
        resultaat.innerHTML = `
            <strong>Klaar!</strong> ${r.toegevoegd} toegevoegd, ${r.aangevuld} aangevuld, ${r.overgeslagen} al aanwezig (niets aan te vullen)${r.nietGevonden ? `, ${r.nietGevonden} niet gevonden in de vrijwilligerslijst (niet toegevoegd)` : ''}.
            <a href="volunteers.php" class="alert-link ms-2">Naar de vrijwilligers</a>`;
        resultaat.hidden = false;
        document.getElementById('voorbeeld').hidden = true;
        plakveld.value = '';
    });
})();
</script>
