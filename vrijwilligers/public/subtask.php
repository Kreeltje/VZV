<?php
require '../includes/auth.php';
require '../includes/config.php';
require '../includes/schema.php';
include '../includes/header.php';

$id = (int)($_GET['id'] ?? 0);

$stmt = $pdo->prepare("
    SELECT
        s.*,
        t.name AS task_name,
        m.id AS main_task_id,
        m.name AS main_task_name
    FROM subtasks s

    INNER JOIN tasks t
        ON t.id = s.task_id

    LEFT JOIN main_tasks m
        ON m.id = t.main_task_id

    WHERE s.id = ?
");

$stmt->execute([$id]);

$subtask = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$subtask) {
    die('Subtaak niet gevonden');
}

// Stapnummer: plaats in de volgorde van de subtaken van deze taak
$stmt = $pdo->prepare("SELECT id FROM subtasks WHERE task_id = ? ORDER BY sort_order, name");
$stmt->execute([(int) $subtask['task_id']]);
$stapNummer = array_search((int) $subtask['id'], array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN)), true) + 1;

$breadcrumbs = [
    [
        'title' => 'Dashboard',
        'url' => 'index.php'
    ],
    [
        'title' => 'Taken',
        'url' => 'tasks.php'
    ],
    ...($subtask['main_task_id'] ? [[
        'title' => $subtask['main_task_name'],
        'url' => 'tasks.php#hoofdtaak-' . (int) $subtask['main_task_id']
    ]] : []),
    [
        'title' => $subtask['task_name'],
        'url' => 'task.php?id=' . $subtask['task_id']
    ],
    [
        'title' => $subtask['name'],
        'url' => '#'
    ]
];

$stmt = $pdo->prepare("
    SELECT *
    FROM attachments
    WHERE subtask_id = ?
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

<div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center m-3">

    <div>
        <div class="text-body-secondary small">Stap <?= $stapNummer ?> van <a href="task.php?id=<?= (int) $subtask['task_id'] ?>"><?= e($subtask['task_name']) ?></a></div>
        <h3 class="mb-1">
			<?= htmlspecialchars($subtask['name']) ?>
		</h3>
		
		<?php if (!empty($subtask['description'])): ?>

        <div class="text-body-secondary mb-1">
            <?= nl2br(htmlspecialchars($subtask['description'])) ?>
        </div>

    <?php endif; ?>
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
					name="subtask_id"
					value="<?= $subtask['id'] ?>"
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
            href="subtask-edit.php?id=<?= $subtask['id'] ?>"
            class="btn btn-outline-primary"
            title="Bewerken"
        >
            <i class="bi bi-pencil"></i>
        </a>
		
		<button
			id="deleteSubtask"
			data-id="<?= $subtask['id'] ?>"
			class="btn btn-outline-danger"
			title="Verwijderen"
		>
			<i class="bi bi-trash"></i>
		</button>

    </div>

</div>

<?php
$soort = 'subtask';
$notities = $subtask['notes'] ?? '';
include '../includes/opmerkingen.php';
?>

<script>

document
    .getElementById('deleteSubtask')
    .addEventListener('click', function() {

        deleteItem(
            'api/subtask-delete.php',
            this.dataset.id,
            'Weet je zeker dat je deze subtaak wilt verwijderen?',
            'task.php?id=<?= $subtask['task_id'] ?>'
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