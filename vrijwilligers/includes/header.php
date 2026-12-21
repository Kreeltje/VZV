<?php

function renderMenu($currentPage, $taskPages, $volunteerPages, $userPages)
{
    $link = fn($actief) => 'nav-link' . ($actief ? ' active' : '');
?>
    <nav class="vzv-menu nav flex-column">

        <a class="<?= $link($currentPage == 'index.php') ?>" href="index.php">
            <i class="bi bi-speedometer2"></i>
            Dashboard
        </a>

        <a class="<?= $link(in_array($currentPage, $taskPages)) ?>" href="tasks.php">
            <i class="bi bi-list-task"></i>
            Taken
        </a>

        <a class="<?= $link(in_array($currentPage, $volunteerPages)) ?>" href="volunteers.php">
            <i class="bi bi-people-fill"></i>
            Vrijwilligers
        </a>

        <?php if ($_SESSION['user_role'] === 'admin'): ?>
        <a class="<?= $link(in_array($currentPage, $userPages)) ?>" href="users.php">
            <i class="bi bi-person-gear"></i>
            Gebruikers
        </a>
        <?php endif; ?>

    </nav>

    <div class="vzv-wie">

        <hr>

        <div class="small text-white-50">Ingelogd als</div>
        <div class="fw-bold text-white"><?= e($_SESSION['user_name']) ?></div>
        <div class="small text-white-50 mb-3"><?= $_SESSION['user_role'] === 'admin' ? 'Beheerder' : 'Planner' ?></div>

        <a href="logout.php" class="btn btn-outline-light btn-sm w-100">
            <i class="bi bi-box-arrow-right"></i>
            Uitloggen
        </a>

    </div>
<?php
}

$currentPage = basename($_SERVER['PHP_SELF']);

$taskPages = ['tasks.php', 'task.php', 'task-create.php', 'task-edit.php', 'subtask.php', 'subtask-create.php', 'subtask-edit.php', 'main-task-edit.php'];
$volunteerPages = ['volunteers.php', 'volunteer.php', 'volunteer-create.php', 'volunteer-edit.php', 'volunteer-import.php'];
$userPages = ['user.php', 'users.php', 'user-create.php', 'user-edit.php'];

?>
<!DOCTYPE html>
<html lang="nl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#ffffff">
    <title><?= isset($paginaTitel) ? e($paginaTitel) . ' · ' : '' ?>Vrijwilligersplanning VZV</title>
    <link rel="icon" href="favicon.ico">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Barlow+Condensed:ital,wght@1,800&family=Barlow:wght@400;600;700&display=swap" rel="stylesheet">

    <link href="assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="assets/vendor/bootstrap-icons/bootstrap-icons.min.css" rel="stylesheet">
    <link href="assets/vendor/datatables/datatables.min.css" rel="stylesheet">
    <link href="assets/css/vzv.css?v=6" rel="stylesheet">
</head>
<body>

<div class="vzv-mobielbalk d-md-none">
    <button class="btn btn-sm btn-outline-secondary" type="button" data-bs-toggle="offcanvas" data-bs-target="#mobileMenu" aria-label="Menu">
        <i class="bi bi-list fs-5"></i>
    </button>
    <a href="index.php"><img src="assets/img/logo.png" alt="VZV"></a>
    <span class="vzv-kop" style="font-size: 20px;">Planning</span>
</div>

<div class="offcanvas offcanvas-start vzv-zijbalk" tabindex="-1" id="mobileMenu" aria-label="Menu">
    <div class="d-flex justify-content-end p-2">
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="offcanvas" aria-label="Sluiten"></button>
    </div>
    <?php renderMenu($currentPage, $taskPages, $volunteerPages, $userPages); ?>
</div>

<div class="container-fluid">

    <div class="row">

        <aside class="col-md-3 col-lg-2 vzv-zijbalk d-none d-md-block">

            <a class="vzv-merk" href="index.php">
                <img src="assets/img/logo.png" alt="VZV">
                <span>Vrijwilligersplanning</span>
            </a>

            <?php renderMenu($currentPage, $taskPages, $volunteerPages, $userPages); ?>

        </aside>

        <main class="col-12 col-md-9 col-lg-10 p-0 vzv-inhoud">
