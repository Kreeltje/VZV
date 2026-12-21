<?php

require '../includes/bootstrap.php';

if (isset($_SESSION['user_id'])) {

    header('Location: index.php');
    exit;
}

require '../includes/config.php';

$error = '';
$success = '';

if (isset($_GET['activated'])) {

    $success = 'Je wachtwoord is ingesteld. Je kunt nu inloggen.';

}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (teVeelInlogPogingen()) {

        $error = 'Te veel mislukte pogingen. Probeer het over een kwartier opnieuw.';

    } else {

        $stmt = $pdo->prepare("
            SELECT *
            FROM users
            WHERE email = ?
              AND active = 1
        ");

        $stmt->execute([
            trim($_POST['email'] ?? '')
        ]);

        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if (
            $user &&
            !empty($user['password_hash']) &&
            password_verify(
                $_POST['password'] ?? '',
                $user['password_hash']
            )
        ) {

            wisInlogPogingen();

            // Nieuwe sessie-id na inloggen (tegen het overnemen van een sessie)
            session_regenerate_id(true);

            $_SESSION['user_id'] = $user['id'];
            $_SESSION['user_name'] = $user['name'];
            $_SESSION['user_role'] = $user['role'];

            header('Location: index.php');
            exit;
        }

        registreerMislukteInlog();
        $error = 'Onbekend e-mailadres of verkeerd wachtwoord.';
    }
}

$paginaTitel = 'Inloggen';
include '../includes/los-kop.php';

?>

<?php if ($success): ?>
    <div class="alert alert-success"><?= e($success) ?></div>
<?php endif; ?>

<?php if ($error): ?>
    <div class="alert alert-danger"><?= e($error) ?></div>
<?php endif; ?>

<form method="post">

    <div class="mb-3">
        <label class="form-label" for="email">E-mailadres</label>
        <input type="email" name="email" id="email" class="form-control form-control-lg" autocomplete="username" value="<?= e($_POST['email'] ?? '') ?>" required autofocus>
    </div>

    <div class="mb-3">
        <label class="form-label" for="password">Wachtwoord</label>
        <input type="password" name="password" id="password" class="form-control form-control-lg" autocomplete="current-password" required>
    </div>

    <button class="btn btn-danger btn-lg w-100">Inloggen</button>

    <div class="text-center mt-3">
        <a href="forgot-password.php">Wachtwoord vergeten?</a>
    </div>

</form>

<?php include '../includes/los-voet.php'; ?>
