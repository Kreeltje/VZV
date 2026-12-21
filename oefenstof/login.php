<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/helpers.php';

if (huidigeTrainer()) {
    header('Location: /index.php');
    exit;
}

$fout = '';
$email = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    checkCsrf();
    $email = trim($_POST['email'] ?? '');
    $wachtwoord = $_POST['wachtwoord'] ?? '';

    if (teVeelInlogPogingen()) {
        $fout = 'Te veel mislukte pogingen. Probeer het over een kwartier opnieuw.';
    } elseif (inloggen($email, $wachtwoord)) {
        header('Location: /index.php');
        exit;
    } else {
        $fout = 'E-mailadres of wachtwoord is onjuist.';
    }
}

$paginaTitel = 'Inloggen';
$losScherm = true;
require_once __DIR__ . '/includes/header.php';
?>

<?php if ($fout): ?>
  <div class="alert alert-danger"><?= h($fout) ?></div>
<?php endif; ?>
<form method="post">
  <?= csrfVeld() ?>
  <div class="mb-3">
    <label class="form-label" for="email">E-mailadres</label>
    <input type="email" name="email" id="email" class="form-control form-control-lg" required autofocus autocomplete="username" value="<?= h($email) ?>">
  </div>
  <div class="mb-4">
    <label class="form-label" for="wachtwoord">Wachtwoord</label>
    <input type="password" name="wachtwoord" id="wachtwoord" class="form-control form-control-lg" required autocomplete="current-password">
  </div>
  <button type="submit" class="btn btn-success btn-lg w-100">Inloggen</button>
</form>
<p class="small text-muted text-center mt-3 mb-0">Nog geen account of wachtwoord kwijt? Vraag het de beheerder.</p>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
