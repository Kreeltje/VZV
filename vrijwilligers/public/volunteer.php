<?php
require '../includes/auth.php';
require '../includes/config.php';
require '../includes/schema.php';
include '../includes/header.php';

$id = (int)($_GET['id'] ?? 0);

$stmt = $pdo->prepare("
    SELECT *
    FROM volunteers
    WHERE id = ?
");

$stmt->execute([$id]);

$volunteer = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$volunteer) {
    die('Vrijwilliger niet gevonden');
}

// Taken waarvoor deze vrijwilliger is ingepland (alleen bij taken plan je mensen in)
$stmt = $pdo->prepare("
    SELECT
        t.name AS task_name,
        t.id AS task_id,
        m.name AS main_task_name
    FROM task_assignments ta

    INNER JOIN tasks t
        ON t.id = ta.task_id

    LEFT JOIN main_tasks m
        ON m.id = t.main_task_id

    WHERE ta.volunteer_id = ?

    ORDER BY m.id IS NULL, m.sort_order, m.name, t.name
");

$stmt->execute([$id]);

$assignments = $stmt->fetchAll(PDO::FETCH_ASSOC);

?>

<div class="mx-3 mt-3">
    <a href="volunteers.php" class="btn btn-sm btn-outline-secondary">
        <i class="bi bi-arrow-left"></i> Terug naar vrijwilligers
    </a>
</div>

<?php $problemen = gegevensProblemen($volunteer); ?>
<?php if ($problemen): ?>
    <div class="alert alert-warning mx-3 mt-3 mb-0 small">
        <i class="bi bi-exclamation-triangle"></i>
        Controleer: <?= e(implode('; ', $problemen)) ?>.
        <a href="volunteer-edit.php?id=<?= (int) $volunteer['id'] ?>" class="alert-link">Aanpassen</a>
    </div>
<?php endif; ?>

<div class="d-flex justify-content-between align-items-center m-3">

    <div>
        <h3 class="mb-1">
			<?= e(vrijwilligerNaam($volunteer)) ?>
		</h3>
        <?php if ($functies = functieLijst($volunteer['job_title'] ?? '')): ?>
            <div class="d-flex flex-wrap gap-1">
                <?php foreach ($functies as $functie): ?>
                    <span class="badge bg-secondary-subtle text-secondary-emphasis"><?= e($functie) ?></span>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <div class="btn-group">
        <a
            href="volunteer-edit.php?id=<?= $volunteer['id'] ?>"
            class="btn btn-outline-primary"
            title="Bewerken"
        >
            <i class="bi bi-pencil"></i>
        </a>

        <button
			id="deleteVolunteer"
			data-id="<?= $volunteer['id'] ?>"
			class="btn btn-outline-danger"
			title="Verwijderen"
		>
			<i class="bi bi-trash"></i>
		</button>

    </div>

</div>


<div class="card m-3">
    <div class="card-body">
		
        <strong>Telefoon:</strong>
        <?= htmlspecialchars($volunteer['phone']) ?>
        <br>

        <strong>Email:</strong>
        <?= htmlspecialchars($volunteer['email']) ?>

        <?php if (!empty($volunteer['birth_date'])): ?>
            <br>
            <strong>Geboortedatum:</strong>
            <?php $geboren = new DateTime($volunteer['birth_date']); ?>
            <?= $geboren->format('d-m-Y') ?>
            <span class="text-body-secondary">(<?= $geboren->diff(new DateTime('today'))->y ?> jaar)</span>
        <?php endif; ?>

        <?php
        $straatregel = trim(($volunteer['street'] ?? '') . ' ' . ($volunteer['house_number'] ?? ''));
        $plaatsregel = trim(($volunteer['postal_code'] ?? '') . '  ' . ($volunteer['city'] ?? ''));
        ?>
        <?php if ($straatregel !== '' || $plaatsregel !== ''): ?>
            <br>
            <strong>Adres:</strong>
            <?= e(implode(', ', array_filter([$straatregel, $plaatsregel]))) ?>
        <?php endif; ?>

        <br>
        <strong>VOG:</strong>
        <?php if (!empty($volunteer['vog'])): ?>
            <span class="badge bg-success-subtle text-success-emphasis"><i class="bi bi-shield-check"></i> Ja</span>
            <?php if (!empty($volunteer['vog_kenmerk'])): ?>
                <span class="ms-2 text-body-secondary">Ons kenmerk:</span> <?= e($volunteer['vog_kenmerk']) ?>
            <?php endif; ?>
            <?php if (!empty($volunteer['vog_certificaat'])): ?>
                <span class="ms-2 text-body-secondary">Certificaatnummer:</span> <?= e($volunteer['vog_certificaat']) ?>
            <?php endif; ?>
        <?php else: ?>
            <span class="badge bg-secondary-subtle text-secondary-emphasis">Nee</span>
        <?php endif; ?>

    </div>
</div>

<div class="table-responsive">
<table class="table table-striped">

    <thead>
        <tr>
            <th>Hoofdtaak</th>
            <th>Taak</th>
        </tr>
    </thead>

    <tbody>

    <?php foreach ($assignments as $assignment): ?>

        <tr>

            <td class="text-body-secondary"><?= e($assignment['main_task_name'] ?? '') ?></td>

            <td><a href="task.php?id=<?= (int) $assignment['task_id'] ?>"><?= e($assignment['task_name']) ?></a></td>

        </tr>

    <?php endforeach; ?>

    </tbody>

</table>
</div>

<script>

document
    .getElementById('deleteVolunteer')
    .addEventListener('click', function() {

        deleteItem(
            'api/volunteer-delete.php',
            this.dataset.id,
            'Weet je zeker dat je deze vrijwilliger wilt verwijderen?',
            'volunteers.php'
        );

    });

</script>

<?php include '../includes/footer.php'; ?>