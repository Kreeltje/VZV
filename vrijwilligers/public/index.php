<?php

require '../includes/auth.php';
require '../includes/config.php';
require '../includes/schema.php';

$totalVolunteers =
    $pdo->query("
        SELECT COUNT(*)
        FROM volunteers
        WHERE active = 1
    ")->fetchColumn();

$totalMainTasks =
    $pdo->query("
        SELECT COUNT(*)
        FROM main_tasks
    ")->fetchColumn();

$totalTasks =
    $pdo->query("
        SELECT COUNT(*)
        FROM tasks
    ")->fetchColumn();

// Tekorten per taak: minder mensen ingepland dan nodig (alleen taken met een vast aantal)
$shortages = $pdo->query("
    SELECT
        t.id,
        t.name AS task_name,
        m.name AS main_task_name,
        t.required_volunteers,
        COUNT(ta.volunteer_id) AS assigned_count
    FROM tasks t

    LEFT JOIN main_tasks m
        ON m.id = t.main_task_id

    LEFT JOIN task_assignments ta
        ON ta.task_id = t.id

    WHERE t.required_volunteers > 0

    GROUP BY
        t.id,
        t.name,
        m.name,
        t.required_volunteers

    HAVING COUNT(ta.volunteer_id) < t.required_volunteers

    ORDER BY
        (t.required_volunteers - COUNT(ta.volunteer_id)) DESC,
        t.name
")->fetchAll(PDO::FETCH_ASSOC);

$totalShortages = count($shortages);

include '../includes/header.php';


?>


<div class="m-3 mt-4">
    <h1 class="mb-1">Hoi <?= e(strtok($_SESSION['user_name'], ' ')) ?></h1>
    <p class="text-body-secondary mb-0">
        <?= $totalShortages > 0
            ? 'Er zijn nog plekken waar vrijwilligers nodig zijn.'
            : 'Alles is bezet. Top!' ?>
    </p>
</div>

<div class="row g-3 mx-0 px-2 mb-3">

    <div class="col-6 col-xl-3">
        <a class="vzv-stat" href="volunteers.php">
            <i class="bi bi-people-fill"></i>
            <div class="getal"><?= $totalVolunteers ?></div>
            <div class="label">Actieve vrijwilligers</div>
        </a>
    </div>

    <div class="col-6 col-xl-3">
        <a class="vzv-stat" href="tasks.php">
            <i class="bi bi-list-task"></i>
            <div class="getal"><?= $totalTasks ?></div>
            <div class="label">Taken</div>
        </a>
    </div>

    <div class="col-6 col-xl-3">
        <a class="vzv-stat" href="tasks.php">
            <i class="bi bi-folder2-open"></i>
            <div class="getal"><?= $totalMainTasks ?></div>
            <div class="label">Hoofdtaken</div>
        </a>
    </div>

    <div class="col-6 col-xl-3">
        <div class="vzv-stat <?= $totalShortages > 0 ? 'tekort' : 'goed' ?>">
            <i class="bi <?= $totalShortages > 0 ? 'bi-exclamation-triangle-fill' : 'bi-check-circle-fill' ?>"></i>
            <div class="getal"><?= $totalShortages ?></div>
            <div class="label">Tekorten</div>
        </div>
    </div>

</div>

<?php
if (!empty($shortages)): ?>

<h2 class="h3 mx-3 mt-4 mb-3">Openstaande tekorten</h2>

<div>
<div class="table-responsive">
        <table class="table align-middle">

            <thead>
                <tr>
                    <th>Hoofdtaak</th>
                    <th>Taak</th>
                    <th>Bezetting</th>
                    <th>Tekort</th>
                </tr>
            </thead>

            <tbody>

            <?php foreach ($shortages as $item): ?>

                <tr>

                    <td class="text-body-secondary">
                        <?= e($item['main_task_name'] ?? '') ?>
                    </td>

                    <td>

                        <a href="task.php?id=<?= (int) $item['id'] ?>">
                            <?= e($item['task_name']) ?>
                        </a>

                    </td>

                    <td>
                        <?= $item['assigned_count'] ?>
                        /
                        <?= $item['required_volunteers'] ?>
                    </td>

                    <td>

                        <span class="badge bg-danger">

                            <?= $item['required_volunteers'] - $item['assigned_count'] ?>

                        </span>

                    </td>

                </tr>

            <?php endforeach; ?>

            </tbody>

        </table>
		</div>
</div>

<?php endif; 
include '../includes/footer.php';
?>