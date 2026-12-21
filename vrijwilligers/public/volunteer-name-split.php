<?php
// Bestaande namen splitsen in voornaam, tussenvoegsel en achternaam.
// De app doet een voorstel; twijfelgevallen staan bovenaan. Er verandert pas iets bij Opslaan.

require '../includes/auth.php';
require '../includes/config.php';
require '../includes/schema.php';

$paginaTitel = 'Namen splitsen';
include '../includes/header.php';

$breadcrumbs = [
    ['title' => 'Dashboard', 'url' => 'index.php'],
    ['title' => 'Vrijwilligers', 'url' => 'volunteers.php'],
    ['title' => 'Namen splitsen', 'url' => '#'],
];

include '../includes/breadcrumbs.php';

// Zonder de oude kolom name (verdwijnt als alles gesplitst is) valt er niets meer te splitsen
$rijen = $pdo->query("SHOW COLUMNS FROM volunteers LIKE 'name'")->fetch()
    ? $pdo->query("
        SELECT id, name FROM volunteers
        WHERE COALESCE(first_name, '') = '' AND COALESCE(last_name, '') = ''
        ORDER BY name
    ")->fetchAll(PDO::FETCH_ASSOC)
    : [];

foreach ($rijen as &$rij) $rij += splitsNaam($rij['name']);
unset($rij);
usort($rijen, fn($a, $b) => [$a['zeker'], $a['name']] <=> [$b['zeker'], $b['name']]); // twijfel eerst
$twijfel = count(array_filter($rijen, fn($r) => !$r['zeker']));
?>

<div class="m-3" style="max-width: 900px;">

    <h1>Namen splitsen</h1>

    <?php if (!$rijen): ?>
        <div class="alert alert-success">
            <i class="bi bi-check-circle"></i> Alle namen zijn gesplitst in voornaam, tussenvoegsel en achternaam.
        </div>
        <a href="volunteers.php" class="btn btn-outline-secondary"><i class="bi bi-arrow-left"></i> Terug naar vrijwilligers</a>
    <?php else: ?>
        <p class="text-body-secondary">
            Hieronder het voorstel voor <?= count($rijen) ?> <?= count($rijen) === 1 ? 'vrijwilliger' : 'vrijwilligers' ?>.
            <?php if ($twijfel): ?>
                Bij de <strong><?= $twijfel ?> gele</strong> twijfelt de app (bijv. twee voornamen of een dubbele achternaam): kijk die even na.
            <?php endif; ?>
            Pas aan waar nodig en klik op <strong>Opslaan</strong>.
        </p>

        <form id="splitsFormulier">
            <div class="table-responsive">
                <table class="table table-sm align-middle">
                    <thead>
                        <tr>
                            <th>Nu</th>
                            <th>Voornaam</th>
                            <th style="width: 120px;">Tussenvoegsel</th>
                            <th>Achternaam</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rijen as $r): ?>
                            <tr class="<?= $r['zeker'] ? '' : 'table-warning' ?>" data-id="<?= (int) $r['id'] ?>">
                                <td class="small text-body-secondary"><?= e($r['name']) ?></td>
                                <td><input type="text" class="form-control form-control-sm" data-deel="voornaam" maxlength="100" value="<?= e($r['voornaam']) ?>"></td>
                                <td><input type="text" class="form-control form-control-sm" data-deel="tussenvoegsel" maxlength="30" value="<?= e($r['tussenvoegsel']) ?>"></td>
                                <td><input type="text" class="form-control form-control-sm" data-deel="achternaam" maxlength="150" value="<?= e($r['achternaam']) ?>"></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div class="d-flex gap-2">
                <button type="submit" class="btn btn-success"><i class="bi bi-check-lg"></i> Opslaan</button>
                <a href="volunteers.php" class="btn btn-outline-secondary">Annuleren</a>
            </div>
        </form>
    <?php endif; ?>

</div>

<?php include '../includes/footer.php'; ?>
<script>
document.getElementById('splitsFormulier')?.addEventListener('submit', async function (e) {
    e.preventDefault();
    const rijen = [...this.querySelectorAll('tr[data-id]')].map((tr) => {
        const deel = (naam) => tr.querySelector(`[data-deel="${naam}"]`).value;
        return { id: tr.dataset.id, voornaam: deel('voornaam'), tussenvoegsel: deel('tussenvoegsel'), achternaam: deel('achternaam') };
    });
    const body = new FormData();
    body.append('rijen', JSON.stringify(rijen));

    const knop = this.querySelector('[type=submit]');
    knop.disabled = true;
    const r = await apiPost('api/volunteer-name-split-save.php', body);
    knop.disabled = false;
    if (!r) return;
    showToast(`${r.opgeslagen} ${r.opgeslagen === 1 ? 'naam' : 'namen'} opgeslagen.`);
    setTimeout(() => { window.location = 'volunteers.php'; }, 800);
});
</script>
