<?php

require '../includes/auth.php';
require '../includes/config.php';
require '../includes/schema.php';
include '../includes/header.php';

$id = (int)($_GET['id'] ?? 0);

$stmt = $pdo->prepare("
    SELECT *
    FROM tasks
    WHERE id = ?
");

$stmt->execute([$id]);

$task = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$task) {
    die('Taak niet gevonden');
}

// Subtaken: genummerde stappen, zonder vrijwilligers
$stmt = $pdo->prepare("
    SELECT
        s.*,
        (SELECT COUNT(*) FROM attachments b WHERE b.subtask_id = s.id) AS attachment_count
    FROM subtasks s
    WHERE s.task_id = ?
    ORDER BY s.sort_order, s.name
");

$stmt->execute([$id]);

$subtasks = $stmt->fetchAll(PDO::FETCH_ASSOC);

$hoofdtaak = null;
if (!empty($task['main_task_id'])) {
    $stmt = $pdo->prepare("SELECT * FROM main_tasks WHERE id = ?");
    $stmt->execute([(int) $task['main_task_id']]);
    $hoofdtaak = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

// Vrijwilligers plan je in bij de taak zelf
{

    $stmt = $pdo->prepare("
		SELECT
			v.*,
			CASE
				WHEN ta.volunteer_id IS NULL
				THEN 0
				ELSE 1
			END AS assigned

		FROM volunteers v

		LEFT JOIN task_assignments ta
			ON ta.volunteer_id = v.id
		   AND ta.task_id = ?

		WHERE v.active = 1

		ORDER BY
			assigned DESC,
			" . vrijwilligerSortering('v.') . "
	");

	$stmt->execute([$id]);

	$volunteers =
		$stmt->fetchAll(PDO::FETCH_ASSOC);

	// Naam om te tonen, samengesteld uit voornaam, tussenvoegsel en achternaam
	foreach ($volunteers as &$v) $v['name'] = vrijwilligerNaam($v);
	unset($v);

    $stmt = $pdo->prepare("
        SELECT volunteer_id
        FROM task_assignments
        WHERE task_id = ?
    ");

    $stmt->execute([$id]);

    $assignedTaskVolunteers =
        $stmt->fetchAll(PDO::FETCH_COLUMN);

}

$breadcrumbs = [
    [
        'title' => 'Dashboard',
        'url' => 'index.php'
    ],
    [
        'title' => 'Taken',
        'url' => 'tasks.php'
    ],
    ...($hoofdtaak ? [[
        'title' => $hoofdtaak['name'],
        'url' => 'tasks.php#hoofdtaak-' . (int) $hoofdtaak['id']
    ]] : []),
    [
        'title' => $task['name'],
        'url' => '#'
    ]
];

$ingepland = count($assignedTaskVolunteers);
$nodig = (int) ($task['required_volunteers'] ?? 0);
[$statusKleur, , $statusTekst] = bezetting($ingepland, $nodig);

$stmt = $pdo->prepare("
    SELECT *
    FROM attachments
    WHERE task_id = ?
    ORDER BY filename
");

$stmt->execute([$id]);

$attachments =
    $stmt->fetchAll(PDO::FETCH_ASSOC);

include '../includes/breadcrumbs.php';

?>
<?php if (!empty($_GET['fout'])): ?>
<div class="alert alert-danger m-3"><?= e($_GET['fout']) ?></div>
<?php endif; ?>

<div class="d-flex justify-content-between align-items-center m-3">

    <div>
        <h3 class="mb-1">
			<?= htmlspecialchars($task['name']) ?>
		</h3>
		
		<?php if (!empty($task['description'])): ?>

			<div class="text-body-secondary mb-1">
				<?= nl2br(htmlspecialchars($task['description'])) ?>
			</div>

		<?php endif; ?>
		
		<div class="text-muted">

			
			<?php if (!empty($task['start_date'])): ?>

				<i class="bi bi-calendar-event"></i>
				<?= date(
					'd-m-Y',
					strtotime(
						$task['start_date']
					)
				) ?>

			<?php endif; ?>

			&nbsp;&nbsp;

			<i class="bi bi-arrow-repeat"></i>
			<?= frequencyLabel($task['frequency']) ?>
			<?php if (!empty($task['location'])): ?>

        &nbsp;&nbsp;

        <i class="bi bi-geo-alt"></i>
        <?= htmlspecialchars($task['location']) ?>

    <?php endif; ?>

		</div>
    </div>

    <div class="btn-group">
		<div class="btn-group">

    <button
        class="btn btn-outline-secondary dropdown-toggle"
        type="button"
        data-bs-toggle="dropdown"
    >
        <i class="bi bi-paperclip"></i>
        <?= count($attachments) ?>
    </button>

    <ul class="dropdown-menu small">

        <li>
            <h6 class="dropdown-header">
                Bijlagen
            </h6>
        </li>

        <?php if (empty($attachments)): ?>

            <li>
                <span class="dropdown-item-text text-muted">
                    Geen bijlagen
                </span>
            </li>

        <?php else: ?>
		
            <?php foreach ($attachments as $attachment): ?>

				<li>

					<div
						class="dropdown-item d-flex justify-content-between align-items-center"
					>

						<a
							href="view-file.php?id=<?= $attachment['id'] ?>"
							target="_blank"
							class="text-decoration-none text-secondary flex-grow-1"
						>

							<i class="bi <?= attachmentIcon($attachment['mime_type']) ?>"></i>

							<?= htmlspecialchars(
								$attachment['filename']
							) ?>

						</a>

						<button
							class="btn btn-sm btn-link text-danger p-0 deleteAttachment"
							data-id="<?= $attachment['id'] ?>"
						>
							<i class="bi bi-trash"></i>
						</button>

					</div>

				</li>

			<?php endforeach; ?>

        <?php endif; ?>
		<li><hr class="dropdown-divider"></li>
			<li>

			<form
				action="api/attachment-upload.php"
				method="post"
				enctype="multipart/form-data"
				class="px-3 py-2"
			>

				<input
					type="hidden"
					name="task_id"
					value="<?= $task['id'] ?>"
				>

				<input
					type="file"
					name="attachment" accept=".pdf,.jpg,.jpeg,.png,.gif,.webp,.heic,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.odt,.ods,.txt,.csv"
					class="form-control form-control-sm mb-2"
					required
				>

				<button
					class="btn btn-sm btn-primary w-100"
				>
					Uploaden
				</button>

			</form>

		</li>
    </ul>

</div>
		
		
        <a
            href="print.php?id=<?= $task['id'] ?>"
            class="btn btn-outline-secondary"
            title="Printen of PDF"
        >
            <i class="bi bi-printer"></i>
        </a>

        <a
            href="subtask-create.php?task_id=<?= $task['id'] ?>"
            class="btn btn-success"
            title="Subtaak toevoegen"
        >
            <i class="bi bi-plus-lg"></i>
        </a>

        <a
            href="task-edit.php?id=<?= $task['id'] ?>"
            class="btn btn-outline-primary"
            title="Bewerken"
        >
            <i class="bi bi-pencil"></i>
        </a>
		
		<button
			id="deleteTask"
			data-id="<?= $task['id'] ?>"
			class="btn btn-outline-danger"
			title="Verwijderen"
		>
			<i class="bi bi-trash"></i>
		</button>

    </div>


</div>

<div
    id="assignmentConfig"
    data-task="<?= $id ?>"
    data-required="<?= $nodig ?>"
></div>
<div class="card m-3">

    <div class="card-header d-flex justify-content-between align-items-center">

        <strong id="assignmentCounter">
			<?= $nodig ? "$ingepland van $nodig" : "$ingepland ingepland" ?>
		</strong>

        <span
			id="assignmentStatus"
			class="badge bg-<?= $statusKleur ?><?= $statusKleur === 'warning' ? ' text-dark' : '' ?>"
		>
            <?= e($statusTekst) ?>
        </span>

    </div>

<?php include '../includes/inplannen.php'; ?>

</div>

<?php
$soort = 'task';
$notities = $task['notes'] ?? '';
include '../includes/opmerkingen.php';
?>

<div class="card m-3">

    <div class="card-header d-flex justify-content-between align-items-center">
        <strong>Subtaken</strong>
        <a href="subtask-create.php?task_id=<?= $id ?>" class="btn btn-sm btn-outline-success" title="Subtaak toevoegen">
            <i class="bi bi-plus-lg"></i> Subtaak
        </a>
    </div>

    <?php if (!$subtasks): ?>
        <div class="card-body text-body-secondary small">
            Nog geen subtaken. Subtaken zijn de stappen van deze taak, bijvoorbeeld "1. loten bestellen, 2. communicatie, 3. einde actie".
        </div>
    <?php else: ?>
        <ol class="list-group list-group-flush">
        <?php foreach ($subtasks as $nr => $subtask): ?>
            <li class="list-group-item d-flex gap-3 align-items-start">
                <span class="fw-bold text-body-secondary" style="min-width: 1.5rem;"><?= $nr + 1 ?>.</span>
                <div class="flex-grow-1">
                    <a href="subtask.php?id=<?= (int) $subtask['id'] ?>"><?= e($subtask['name']) ?></a>
                    <?php if (!empty($subtask['notes'])): ?>
                        <div class="small text-body-secondary"><?= e(mb_strimwidth((string) $subtask['notes'], 0, 140, '…')) ?></div>
                    <?php endif; ?>
                </div>
                <?php if ((int) $subtask['attachment_count']): ?>
                    <span class="text-body-secondary small text-nowrap" title="Bijlagen"><i class="bi bi-paperclip"></i> <?= (int) $subtask['attachment_count'] ?></span>
                <?php endif; ?>
            </li>
        <?php endforeach; ?>
        </ol>
    <?php endif; ?>

</div>
<script>

document
    .getElementById('deleteTask')
    .addEventListener('click', function() {

        deleteItem(
            'api/task-delete.php',
            this.dataset.id,
            'Weet je zeker dat je deze taak wilt verwijderen? Alle subtaken worden ook verwijderd.',
            'tasks.php'
        );

    });

document
.querySelectorAll('.deleteAttachment')
.forEach(button => {

    button.addEventListener('click', function(e) {

        e.preventDefault();

        deleteItem(
            'api/attachment-delete.php',
            this.dataset.id,
            'Weet je zeker dat je deze bijlage wilt verwijderen?',
            window.location.href
        );

    });

});

</script>
<?php include '../includes/footer.php'; ?>
