<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/helpers.php';
$trainer = huidigeTrainer();

// Met $losScherm = true (bijv. inloggen) komt er geen menu, maar één kaart midden op een donkere achtergrond.
$losScherm = $losScherm ?? false;
$huidigePagina = basename($_SERVER['SCRIPT_NAME'] ?? '');
$menuLink = fn(array $paginas) => 'nav-link' . (in_array($huidigePagina, $paginas, true) ? ' active' : '');
?>
<!DOCTYPE html>
<html lang="nl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
<meta name="robots" content="noindex">
<title><?= isset($paginaTitel) ? h($paginaTitel) . ' · ' : '' ?>Oefenstof VZV</title>

<!-- Installeerbaar als app (PWA) op Android/Chrome -->
<link rel="manifest" href="/manifest.json">
<meta name="theme-color" content="#ffffff">

<!-- iOS behandelt "installeren als app" grotendeels los van de manifest,
     via deze losse Apple-specifieke tags. -->
<link rel="apple-touch-icon" href="/assets/img/apple-touch-icon.png">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="default">
<meta name="apple-mobile-web-app-title" content="Oefenstof">

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Barlow+Condensed:ital,wght@1,800&family=Barlow:wght@400;600;700&display=swap" rel="stylesheet">

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
<link href="/assets/css/style.css?v=2" rel="stylesheet">
</head>
<body>
<script>
if ('serviceWorker' in navigator) {
  window.addEventListener('load', () => {
    navigator.serviceWorker.register('/sw.js').catch(() => {});
  });
}
</script>

<?php if ($losScherm): ?>
<div class="vzv-los">
  <div class="vzv-los-kaart">
    <div class="vzv-los-kop">
      <img src="/assets/img/logo.png" alt="VZV">
      <h1><?= h($paginaTitel ?? 'Oefenstof') ?></h1>
      <p>Oefenstof voor trainers</p>
    </div>
    <div class="vzv-los-body">
      <?= toonMelding() ?>
<?php else: ?>
<nav class="navbar navbar-expand-lg sticky-top vzv-balk">
  <div class="container">
    <a class="navbar-brand vzv-merk" href="/index.php">
      <img src="/assets/img/logo.png" alt="Voetbalvereniging VZV">
      <span>Oefenstof</span>
    </a>
    <?php if ($trainer): ?>
      <?php $aantalInMandje = count($_SESSION['mandje'] ?? []); ?>
      <?php if ($aantalInMandje > 0): ?>
        <a class="vzv-mandje d-lg-none ms-auto me-2" href="/training_samenstellen.php" aria-label="Training in opbouw">
          <i class="bi bi-cone-striped"></i> <span><?= $aantalInMandje ?></span>
        </a>
      <?php endif; ?>
      <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navMenu" aria-controls="navMenu" aria-expanded="false" aria-label="Menu">
        <i class="bi bi-list"></i>
      </button>
      <div class="collapse navbar-collapse" id="navMenu">
        <ul class="navbar-nav ms-auto align-items-lg-center">
          <li class="nav-item"><a class="<?= $menuLink(['index.php', 'oefening_bekijken.php', 'oefening_bewerken.php']) ?>" href="/index.php"><i class="bi bi-collection-play"></i> Oefeningen</a></li>
          <li class="nav-item"><a class="<?= $menuLink(['oefening_toevoegen.php']) ?>" href="/oefening_toevoegen.php"><i class="bi bi-plus-circle"></i> Toevoegen</a></li>
          <li class="nav-item"><a class="<?= $menuLink(['mijn_trainingen.php', 'training_bekijken.php']) ?>" href="/mijn_trainingen.php"><i class="bi bi-calendar-week"></i> Mijn trainingen</a></li>
          <?php if ($aantalInMandje > 0): ?>
            <li class="nav-item">
              <a class="<?= $menuLink(['training_samenstellen.php']) ?>" href="/training_samenstellen.php">
                <i class="bi bi-cone-striped"></i> Training <span class="badge vzv-teller"><?= $aantalInMandje ?></span>
              </a>
            </li>
          <?php endif; ?>
          <?php if (!empty($trainer['is_admin'])): ?>
            <li class="nav-item"><a class="<?= $menuLink(['beheer.php']) ?>" href="/admin/beheer.php"><i class="bi bi-gear"></i> Beheer</a></li>
          <?php endif; ?>
          <li class="nav-item vzv-wie">
            <span class="vzv-wie-naam"><i class="bi bi-person-circle"></i> <?= h($trainer['naam']) ?></span>
            <a class="btn btn-sm btn-outline-secondary" href="/logout.php"><i class="bi bi-box-arrow-right"></i> Uitloggen</a>
          </li>
        </ul>
      </div>
    <?php else: ?>
      <a class="btn btn-sm btn-outline-secondary ms-auto" href="/login.php">Inloggen</a>
    <?php endif; ?>
  </div>
</nav>

<main class="container py-4">
<?= toonMelding() ?>
<?php endif; ?>
