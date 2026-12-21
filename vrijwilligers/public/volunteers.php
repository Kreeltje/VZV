<?php
require '../includes/auth.php';
require '../includes/config.php';
require '../includes/schema.php';
require '../includes/vrijwilliger-kolommen.php';
include '../includes/header.php';

$stmt = $pdo->query("
    SELECT *
    FROM volunteers
    ORDER BY " . vrijwilligerSortering() . "
");

$volunteers = $stmt->fetchAll(PDO::FETCH_ASSOC);

$kolommen = kolomInstelling($pdo); // [sleutel => zichtbaar], in de volgorde van de gebruiker
$vandaag = new DateTime('today');

// Vrijwilligers waarvan gegevens niet lijken te kloppen (telefoon, e-mail, postcode, ...)
$metProblemen = [];
$namenSplitsen = count(array_filter($volunteers, fn($v) => trim((string) $v['first_name']) === '' && trim((string) $v['last_name']) === ''));
foreach ($volunteers as $v) {
    $problemen = gegevensProblemen($v);
    if ($problemen) $metProblemen[] = [$v, $problemen];
}
?>

<div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center gap-2 m-3">

    <div>
        <h3 class="mb-1">
			Vrijwilligers
		</h3>
    </div>

    <div class="d-flex flex-wrap gap-2">

        <div class="dropdown">
            <button
                type="button"
                class="btn btn-outline-secondary dropdown-toggle"
                data-bs-toggle="dropdown"
                data-bs-auto-close="outside"
                aria-expanded="false"
                title="Kies welke kolommen je ziet"
            >
                <i class="bi bi-layout-three-columns"></i>
                Kolommen
            </button>
            <div class="dropdown-menu dropdown-menu-end p-2" style="min-width: 260px;">
                <div id="kolomLijst">
                    <?php foreach ($kolommen as $sleutel => $zichtbaar): ?>
                        <div class="d-flex align-items-center gap-1 rounded" data-kolom="<?= $sleutel ?>">
                            <label class="dropdown-item d-flex align-items-center gap-2 rounded flex-grow-1 py-1">
                                <input class="form-check-input m-0" type="checkbox" <?= $zichtbaar ? 'checked' : '' ?>>
                                <?= e(VRIJWILLIGER_KOLOMMEN[$sleutel]) ?>
                            </label>
                            <button type="button" class="btn btn-sm btn-link text-body-secondary px-1" data-schuif="-1" title="Naar boven" aria-label="<?= e(VRIJWILLIGER_KOLOMMEN[$sleutel]) ?> naar boven">
                                <i class="bi bi-arrow-up"></i>
                            </button>
                            <button type="button" class="btn btn-sm btn-link text-body-secondary px-1" data-schuif="1" title="Naar beneden" aria-label="<?= e(VRIJWILLIGER_KOLOMMEN[$sleutel]) ?> naar beneden">
                                <i class="bi bi-arrow-down"></i>
                            </button>
                        </div>
                    <?php endforeach; ?>
                </div>
                <div class="dropdown-divider"></div>
                <button type="button" id="volgordeToepassen" class="btn btn-sm btn-success w-100 mb-2" hidden>
                    <i class="bi bi-check-lg"></i> Volgorde toepassen
                </button>
                <div class="small text-body-secondary px-2">Volgorde met de pijltjes. Je keuze wordt onthouden.</div>
            </div>
        </div>

        <form method="post" action="volunteers-export.php" id="exportFormulier" class="d-none">
            <input type="hidden" name="kolommen">
            <input type="hidden" name="ids">
        </form>

        <div class="btn-group">
            <button
                type="submit"
                form="exportFormulier"
                class="btn btn-outline-secondary"
                title="Wat je nu ziet downloaden als Excel-bestand: dezelfde kolommen, volgorde en zoekresultaten"
            >
                <i class="bi bi-download"></i>
                Exporteren
            </button>
            <a
                href="volunteer-import.php"
                class="btn btn-outline-secondary"
                title="Vrijwilligers importeren"
            >
                <i class="bi bi-upload"></i>
                Importeren
            </a>
            <a
                href="volunteer-create.php"
                class="btn btn-success"
                title="Vrijwilliger toevoegen"
            >
                <i class="bi bi-plus-lg"></i>
            </a>
        </div>

    </div>

</div>

<?php if ($namenSplitsen): ?>
    <div class="alert alert-info mx-3">
        <i class="bi bi-person-vcard"></i>
        <?= $namenSplitsen ?> <?= $namenSplitsen === 1 ? 'naam is' : 'namen zijn' ?> nog niet gesplitst in voornaam, tussenvoegsel en achternaam.
        <a href="volunteer-name-split.php" class="alert-link">Bekijken en splitsen</a>
    </div>
<?php endif; ?>

<?php if ($metProblemen): ?>
    <div class="alert alert-warning mx-3">
        <button class="btn btn-link alert-link p-0 text-start text-decoration-none" type="button" data-bs-toggle="collapse" data-bs-target="#gegevensControle" aria-expanded="false">
            <i class="bi bi-exclamation-triangle"></i>
            Bij <?= count($metProblemen) ?> <?= count($metProblemen) === 1 ? 'vrijwilliger klopt' : 'vrijwilligers klopt' ?> iets niet aan de gegevens
            <i class="bi bi-chevron-down small"></i>
        </button>
        <div class="collapse" id="gegevensControle">
            <ul class="mb-0 mt-2 small">
                <?php foreach ($metProblemen as [$v, $problemen]): ?>
                    <li>
                        <a href="volunteer-edit.php?id=<?= (int) $v['id'] ?>" class="alert-link"><?= e(vrijwilligerNaam($v)) ?></a>:
                        <?= e(implode('; ', $problemen)) ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
<?php endif; ?>

<div class="table-responsive">
<table id="volunteersTable" class="table table-striped">
    <thead>
        <tr>
            <th>Naam</th>
            <?php foreach ($kolommen as $sleutel => $zichtbaar): ?>
                <th><?= e(VRIJWILLIGER_KOLOMMEN[$sleutel]) ?></th>
            <?php endforeach; ?>
        </tr>
    </thead>

    <tbody>

    <?php foreach ($volunteers as $volunteer): ?>

        <tr data-id="<?= (int) $volunteer['id'] ?>">
            <td data-order="<?= e(mb_strtolower(trim(($volunteer['last_name'] ?? '') . ' ' . ($volunteer['first_name'] ?? '')))) ?>">
				<a href="volunteer.php?id=<?= $volunteer['id'] ?>">
					<?= e(vrijwilligerNaam($volunteer)) ?>
				</a>
			</td>
            <?php foreach ($kolommen as $sleutel => $zichtbaar): ?>
                <?php $waarde = kolomWaarde($volunteer, $sleutel, $vandaag); ?>
                <?php if ($sleutel === 'active'): ?>
                    <td><span class="badge <?= $volunteer['active'] ? 'bg-success' : 'bg-secondary' ?>"><?= $waarde ?></span></td>
                <?php elseif ($sleutel === 'vog'): ?>
                    <td data-order="<?= !empty($volunteer['vog']) ? 1 : 0 ?>"><span class="badge <?= !empty($volunteer['vog']) ? 'bg-success-subtle text-success-emphasis' : 'bg-secondary-subtle text-secondary-emphasis' ?>"><?= $waarde ?></span></td>
                <?php elseif ($sleutel === 'birth_date'): ?>
                    <td data-order="<?= e($volunteer['birth_date'] ?? '') ?>"><?= e($waarde) ?></td>
                <?php else: ?>
                    <td><?= e($waarde) ?></td>
                <?php endif; ?>
            <?php endforeach; ?>
        </tr>

    <?php endforeach; ?>

    </tbody>
</table>
</div>

<?php include '../includes/footer.php'; ?>
<script>
(() => {
    const lijst = document.getElementById('kolomLijst');
    const regels = () => [...lijst.querySelectorAll('[data-kolom]')];
    const aan = (regel) => regel.querySelector('input').checked;

    // Kolom 0 is Naam (altijd zichtbaar); daarna de kolommen in de volgorde waarin de pagina ze toont
    const startVolgorde = regels().map((r) => r.dataset.kolom);
    const kolomNummer = Object.fromEntries(startVolgorde.map((k, i) => [k, i + 1]));

    const tabel = new DataTable('#volunteersTable', {
        pageLength: 25,
        language: {
            url: 'assets/vendor/datatables/nl-NL.json'
        },
        columnDefs: regels().map((r, i) => ({ targets: i + 1, visible: aan(r) })),
        // Zoeken, sorteren en pagina onthouden (zo kom je terug waar je was);
        // welke kolommen zichtbaar zijn komt uit je eigen instelling
        stateSave: true,
        stateDuration: -1,
        stateSaveParams: (instellingen, data) => (data.columns || []).forEach((c) => delete c.visible)
    });

    const instelling = () => regels().map((r) => (aan(r) ? '' : '-') + r.dataset.kolom).join(',');
    const opslaan = () => {
        const body = new FormData();
        body.append('kolommen', instelling());
        return apiPost('api/user-columns-save.php', body);
    };

    // Even wachten, zodat meerdere wijzigingen achter elkaar één keer worden opgeslagen
    let wacht;
    const straksOpslaan = () => {
        clearTimeout(wacht);
        wacht = setTimeout(opslaan, 500);
    };

    const toepassen = document.getElementById('volgordeToepassen');

    lijst.addEventListener('change', (e) => {
        const regel = e.target.closest('[data-kolom]');
        tabel.column(kolomNummer[regel.dataset.kolom]).visible(e.target.checked);
        straksOpslaan();
    });

    lijst.addEventListener('click', (e) => {
        const knop = e.target.closest('[data-schuif]');
        if (!knop) return;
        const regel = knop.closest('[data-kolom]');
        if (knop.dataset.schuif === '-1' && regel.previousElementSibling) {
            lijst.insertBefore(regel, regel.previousElementSibling);
        } else if (knop.dataset.schuif === '1' && regel.nextElementSibling) {
            lijst.insertBefore(regel.nextElementSibling, regel);
        }
        knop.focus();
        toepassen.hidden = regels().map((r) => r.dataset.kolom).join() === startVolgorde.join();
        straksOpslaan();
    });

    // Nieuwe volgorde: opslaan en de tabel opnieuw opbouwen (zoekterm blijft staan)
    toepassen.addEventListener('click', async () => {
        clearTimeout(wacht);
        toepassen.disabled = true;
        if (await opslaan()) {
            tabel.order([0, 'asc']).draw(); // sortering hoort bij de oude kolomnummers
            location.reload();
        } else {
            toepassen.disabled = false;
        }
    });

    // Exporteren: de zichtbare kolommen in deze volgorde, en de rijen zoals ze nu gefilterd en gesorteerd zijn
    document.getElementById('exportFormulier').addEventListener('submit', function () {
        this.kolommen.value = regels().filter(aan).map((r) => r.dataset.kolom).join(',');
        this.ids.value = tabel.rows({ search: 'applied', order: 'applied' }).nodes().toArray()
            .map((tr) => tr.dataset.id).join(',');
    });
})();
</script>
