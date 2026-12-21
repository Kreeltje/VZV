<?php

require '../includes/bootstrap.php';

if (isset($_SESSION['user_id'])) {

    header('Location: index.php');
    exit;

}

$success = isset($_GET['sent'])
    ? 'Als het e-mailadres bij ons bekend is, krijg je zo een mail met een link om een nieuw wachtwoord in te stellen.'
    : '';

$paginaTitel = 'Wachtwoord vergeten';
$paginaUitleg = 'Vul je e-mailadres in, dan sturen we je een link.';
include '../includes/los-kop.php';

?>

<?php if ($success): ?>
    <div class="alert alert-success"><?= e($success) ?></div>
<?php endif; ?>

<form method="post" action="api/forgot-password.php">

    <div class="mb-3">
        <label class="form-label" for="email">E-mailadres</label>
        <input type="email" name="email" id="email" class="form-control form-control-lg" autocomplete="username" required autofocus>
    </div>

    <button class="btn btn-danger btn-lg w-100">Verstuur link</button>

    <div class="text-center mt-3">
        <a href="login.php">Terug naar inloggen</a>
    </div>

</form>

<?php include '../includes/los-voet.php'; ?>
