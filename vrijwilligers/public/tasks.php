<?php
// Overzicht van alle taken, gegroepeerd per hoofdtaak (bijv. Acties, Evenementen, Hoofdbestuur).
require '../includes/auth.php';
require '../includes/config.php';
require '../includes/schema.php';
require '../includes/voorstel-indeling.php';
include '../includes/header.php';

$hoofdtaken = hoofdtaken($pdo);
$voorstel = voorstelIndeling($pdo);

$tasks = $pdo->query("
    SELECT
        t.*,
        (SELECT COUNT(*) FROM task_assignments ta WHERE ta.task_id = t.id) AS assigned_count,
        (SELECT COUNT(*) FROM subtasks s WHERE s.task_id = t.id) AS subtask_count
    FROM tasks t
    ORDER BY t.name
")->fetchAll(PDO::FETCH_ASSOC);

$perHoofdtaak = [];
foreach ($tasks as $task) {
    $perHoofdtaak[(int) ($task['main_task_id'] ?? 0)][] = $task;
}

// Groepen om te tonen: eerst taken zonder (bestaande) hoofdtaak, zodat die opvallen; dan de hoofdtaken
$groepen = array_map(fn($h) => ['id' => (int) $h['id'], 'naam' => $h['name'], 'taken' => $perHoofdtaak[(int) $h['id']] ?? []], $hoofdtaken);
$bekend = array_column($groepen, 'id');
$los = [];
foreach ($perHoofdtaak as $hid => $lijst) {
    if (!in_array($hid, $bekend, true)) $los = array_merge($los, $lijst);
}
if ($los) {
    usort($los, fn($a, $b) => strcasecmp($a['name'], $b['name']));
    array_unshift($groepen, ['id' => 0, 'naam' => 'Nog indelen', 'taken' => $los]);
}

// Voorstel per hoofdtaak, voor de uitleg bij de knop
$namen = array_column($tasks, 'name', 'id');
$voorstelPerHoofdtaak = [];
foreach ($voorstel as $tid => $h) $voorstelPerHoofdtaak[$h][] = $namen[$tid] ?? '';

// Kleine regel onder de taaknaam: type · datum · locatie · stappen
function taakMeta(array $t): string
{
    $delen = [frequencyLabel($t['frequency'])];
    if (!empty($t['start_date'])) $delen[] = date('d-m-Y', strtotime($t['start_date']));
    if (!empty($t['location'])) $delen[] = $t['location'];
    $stappen = (int) $t['subtask_count'];
    if ($stappen) $delen[] = $stappen . ($stappen === 1 ? ' stap' : ' stappen');
    return implode(' · ', array_map('e', array_filter($delen)));
}

?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 m-3">
    <h3 class="mb-0">Taken</h3>
    <div class="d-flex flex-wrap gap-2">
        <a href="print.php?alle=1" class="btn btn-outline-secondary" title="Alle taken printen of als PDF opslaan">
            <i class="bi bi-printer"></i><span class="d-none d-sm-inline"> Printen</span>
        </a>
        <a href="main-task-edit.php" class="btn btn-outline-secondary">
            <i class="bi bi-folder-plus"></i> Hoofdtaak
        </a>
        <a href="task-create.php" class="btn btn-success">
            <i class="bi bi-plus-lg"></i> Taak
        </a>
    </div>
</div>

<?php if ($voorstel): ?>
<div class="vzv-voorstel mx-3">
    <div class="d-flex flex-wrap align-items-center gap-2">
        <div class="flex-grow-1">
            <strong><?= count($voorstel) ?> taken kunnen in één keer ingedeeld worden.</strong>
            <a class="small ms-1" data-bs-toggle="collapse" href="#voorstelDetails" role="button" aria-expanded="false">Bekijk voorstel</a>
        </div>
        <button type="button" class="btn btn-success btn-sm" id="voorstelToepassen">
            <i class="bi bi-magic"></i> Indeling toepassen
        </button>
    </div>
    <div class="collapse" id="voorstelDetails">
        <dl class="vzv-voorstel-lijst mb-0 mt-2">
            <?php foreach ($voorstelPerHoofdtaak as $h => $lijst): ?>
                <dt><?= e($h) ?></dt>
                <dd><?= e(implode(', ', $lijst)) ?></dd>
            <?php endforeach; ?>
        </dl>
    </div>
</div>
<?php endif; ?>

<?php if (!$groepen): ?>
    <p class="m-3 text-body-secondary">Er zijn nog geen taken. Begin met een hoofdtaak, bijvoorbeeld "Acties" of "Evenementen".</p>
<?php endif; ?>

<?php if (count($groepen) > 1): ?>
<div class="mx-3 mt-3 small">
    <a href="#" id="allesOpen">Alles openklappen</a> · <a href="#" id="allesDicht">Alles inklappen</a>
</div>
<?php endif; ?>

<?php foreach ($groepen as $groep):
    // Taken met een tekort (vast aantal, nog niet vol): zichtbaar als de groep is ingeklapt
    $tekorten = count(array_filter($groep['taken'], fn($t) => (int) ($t['required_volunteers'] ?? 0) > (int) $t['assigned_count']));
?>

<section class="vzv-groep<?= $groep['id'] ? ' dicht' : ' los' ?>" id="hoofdtaak-<?= $groep['id'] ?>" data-groep="<?= $groep['id'] ?>">

    <div class="vzv-groep-kop">
        <?php if ($groep['id']): ?>
        <button type="button" class="vzv-groep-knop" aria-expanded="false" aria-controls="taken-<?= $groep['id'] ?>">
            <i class="bi bi-chevron-right vzv-groep-pijl" aria-hidden="true"></i>
            <span class="vzv-kop vzv-groep-titel" role="heading" aria-level="2"><?= e($groep['naam']) ?></span>
            <span class="vzv-groep-aantal"><?= count($groep['taken']) ?> <?= count($groep['taken']) === 1 ? 'taak' : 'taken' ?></span>
            <?php if ($tekorten): ?><span class="vzv-pil danger vzv-groep-tekort"><?= $tekorten ?> met tekort</span><?php endif; ?>
        </button>
        <?php else: ?>
        <h2><?= e($groep['naam']) ?></h2>
        <span class="vzv-groep-aantal"><?= count($groep['taken']) ?></span>
        <?php endif; ?>
        <?php if ($groep['id']): ?>
            <div class="ms-auto d-flex gap-1">
                <a href="task-create.php?main_task_id=<?= $groep['id'] ?>" class="btn btn-sm btn-light" title="Taak toevoegen aan <?= e($groep['naam']) ?>"><i class="bi bi-plus-lg"></i><span class="d-none d-sm-inline"> Taak</span></a>
                <a href="main-task-edit.php?id=<?= $groep['id'] ?>" class="btn btn-sm btn-light" title="Hoofdtaak bewerken"><i class="bi bi-pencil"></i></a>
                <button type="button" class="btn btn-sm btn-light deleteMainTask" data-id="<?= $groep['id'] ?>" title="Hoofdtaak verwijderen"><i class="bi bi-trash"></i></button>
            </div>
        <?php endif; ?>
    </div>

    <div class="vzv-groep-inhoud" id="taken-<?= $groep['id'] ?>">
    <?php if (!$groep['taken']): ?>
        <div class="vzv-taken leeg">Nog geen taken. <a href="task-create.php?main_task_id=<?= $groep['id'] ?>">Taak toevoegen</a></div>
    <?php else: ?>
    <div class="vzv-taken">
        <?php foreach ($groep['taken'] as $task):
            $ingepland = (int) $task['assigned_count'];
            $nodig = (int) ($task['required_volunteers'] ?? 0);
            [$kleur, , $tekst] = bezetting($ingepland, $nodig);
        ?>
        <div class="vzv-taak">
            <div class="vzv-taak-tekst">
                <a class="vzv-taak-naam stretched-link" href="task.php?id=<?= (int) $task['id'] ?>"><?= e($task['name']) ?></a>
                <div class="vzv-taak-meta"><?= taakMeta($task) ?></div>
            </div>
            <?php if (!$groep['id'] && $hoofdtaken): ?>
                <select class="form-select form-select-sm kiesHoofdtaak" data-id="<?= (int) $task['id'] ?>" aria-label="Hoofdtaak voor <?= e($task['name']) ?>">
                    <option value="0">Indelen bij…</option>
                    <?php foreach ($hoofdtaken as $h): ?>
                        <option value="<?= (int) $h['id'] ?>"><?= e($h['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            <?php endif; ?>
            <div class="vzv-bezet">
                <span class="vzv-bezet-getal"><?= $ingepland ?><?php if ($nodig): ?><small>/<?= $nodig ?></small><?php endif; ?></span>
                <span class="vzv-pil <?= $kleur ?>"><?= e($tekst) ?></span>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
    </div>

</section>

<?php endforeach; ?>

<?php include '../includes/footer.php'; ?>
<script>
// Hoofdtaken in- en uitklappen. Standaard ingeklapt; wat je openklapt blijft open zolang de
// browser open is (sessionStorage), zodat je na het bekijken van een taak terugkomt waar je was.
(() => {
    const SLEUTEL = 'vzv-open-hoofdtaken';
    const open = new Set(JSON.parse(sessionStorage.getItem(SLEUTEL) || '[]'));
    // Via een link naar een hoofdtaak (kruimelpad): die groep open
    // Daarna het #-deel uit de adresbalk halen, anders gaat die groep bij elke keer verversen weer open
    const uitLink = (location.hash.match(/^#hoofdtaak-(\d+)$/) || [])[1];
    if (uitLink) {
        open.add(uitLink);
        history.replaceState(null, '', location.pathname + location.search);
    }

    const groepen = [...document.querySelectorAll('.vzv-groep[data-groep]:not(.los)')];
    const zet = (groep, aan) => {
        groep.classList.toggle('dicht', !aan);
        groep.querySelector('.vzv-groep-knop')?.setAttribute('aria-expanded', aan ? 'true' : 'false');
        if (aan) open.add(groep.dataset.groep); else open.delete(groep.dataset.groep);
    };
    const bewaar = () => sessionStorage.setItem(SLEUTEL, JSON.stringify([...open]));

    groepen.forEach((groep) => {
        zet(groep, open.has(groep.dataset.groep));
        groep.querySelector('.vzv-groep-knop')?.addEventListener('click', () => {
            zet(groep, groep.classList.contains('dicht'));
            bewaar();
        });
    });
    bewaar();

    document.getElementById('allesOpen')?.addEventListener('click', (e) => { e.preventDefault(); groepen.forEach((g) => zet(g, true)); bewaar(); });
    document.getElementById('allesDicht')?.addEventListener('click', (e) => { e.preventDefault(); groepen.forEach((g) => zet(g, false)); bewaar(); });
})();

document.getElementById('voorstelToepassen')?.addEventListener('click', async function () {
    this.disabled = true;
    const resultaat = await apiPost('api/indeling-toepassen.php', new FormData());
    if (resultaat) {
        showToast(resultaat.aantal + ' taken ingedeeld');
        setTimeout(() => location.reload(), 800);
    } else {
        this.disabled = false;
    }
});

// Snel indelen: hoofdtaak kiezen en meteen opslaan; daarna (als er even niets gekozen wordt) herladen
document.querySelectorAll('.kiesHoofdtaak').forEach((keuze) => {
    keuze.addEventListener('change', async function () {
        if (this.value === '0') return;
        this.disabled = true;
        const body = new FormData();
        body.append('id', this.dataset.id);
        body.append('main_task_id', this.value);
        if (await apiPost('api/task-main-save.php', body)) {
            this.closest('.vzv-taak').classList.add('verplaatst');
            showToast('Ingedeeld bij ' + this.options[this.selectedIndex].text);
            clearTimeout(window.herlaadNaIndelen);
            window.herlaadNaIndelen = setTimeout(() => location.reload(), 2500);
        } else {
            this.disabled = false;
        }
    });
});

document.querySelectorAll('.deleteMainTask').forEach((knop) => {
    knop.addEventListener('click', function () {
        deleteItem(
            'api/main-task-delete.php',
            this.dataset.id,
            'Weet je zeker dat je deze hoofdtaak wilt verwijderen? De taken erin blijven bestaan, maar komen bij "Nog indelen" te staan.',
            'tasks.php'
        );
    });
});
</script>
