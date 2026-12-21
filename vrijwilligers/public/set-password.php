<?php

require '../includes/bootstrap.php';
require '../includes/config.php';

$token = $_GET['token'] ?? '';

$stmt = $pdo->prepare("
    SELECT
        ut.*,
        u.name,
        u.email
    FROM user_tokens ut

    INNER JOIN users u
        ON u.id = ut.user_id

    WHERE ut.token = ?
");

$stmt->execute([
    $token
]);

$invite =
    $stmt->fetch(PDO::FETCH_ASSOC);

$geldig = $invite && strtotime($invite['expires_at']) >= time();

$paginaTitel = 'Wachtwoord instellen';
$paginaUitleg = $geldig ? 'Welkom ' . $invite['name'] . '! Kies een wachtwoord.' : 'Vrijwilligersplanning';
include '../includes/los-kop.php';

?>

<?php if (!$geldig): ?>

    <div class="alert alert-warning">Deze link is ongeldig of verlopen. Vraag een nieuwe aan.</div>
    <a href="forgot-password.php" class="btn btn-danger w-100">Nieuwe link aanvragen</a>

<?php else: ?>

<form method="post" action="api/set-password-save.php" id="passwordForm">

    <input type="hidden" name="token" value="<?= e($token) ?>">
    <input type="email" class="d-none" autocomplete="username" value="<?= e($invite['email']) ?>" readonly>

    <div class="mb-3">
        <label class="form-label" for="password">Wachtwoord <span class="fw-normal text-body-secondary">minimaal 10 tekens</span></label>
        <input type="password" name="password" id="password" class="form-control form-control-lg" minlength="10" autocomplete="new-password" required>
    </div>

    <div class="mb-3">
        <label class="form-label" for="passwordConfirm">Herhaal wachtwoord</label>
        <input type="password" name="password_confirm" id="passwordConfirm" class="form-control form-control-lg" minlength="10" autocomplete="new-password" required>
    </div>

    <div class="alert alert-danger d-none" id="passwordFout">De wachtwoorden zijn niet hetzelfde.</div>

    <button class="btn btn-danger btn-lg w-100">Wachtwoord opslaan</button>

</form>

<script>
document.getElementById('passwordForm').addEventListener('submit', function (e) {
    const gelijk = document.getElementById('password').value === document.getElementById('passwordConfirm').value;
    document.getElementById('passwordFout').classList.toggle('d-none', gelijk);
    if (!gelijk) e.preventDefault();
});
</script>

<?php endif; ?>

<?php include '../includes/los-voet.php'; ?>
