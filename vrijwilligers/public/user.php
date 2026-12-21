<?php
require '../includes/admin.php';
require '../includes/auth.php';
require '../includes/config.php';
include '../includes/header.php';

$id = (int)($_GET['id'] ?? 0);

$stmt = $pdo->prepare("
    SELECT *
    FROM users
    WHERE id = ?
");

$stmt->execute([$id]);

$user = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$user) {

    die('Gebruiker niet gevonden');

}

$breadcrumbs = [
    [
        'title' => 'Dashboard',
        'url' => 'index.php'
    ],
    [
        'title' => 'Gebruikers',
        'url' => 'users.php'
    ],
    [
        'title' => $user['name'],
        'url' => '#'
    ]
];

include '../includes/breadcrumbs.php';

?>

<div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center m-3">

    <div>

        <h3 class="mb-1">
            <?= htmlspecialchars($user['name']) ?>
        </h3>

        <div class="text-muted">
            <?= htmlspecialchars($user['email']) ?>
        </div>

    </div>

    <div class="btn-group">

        <a
            href="user-edit.php?id=<?= $user['id'] ?>"
            class="btn btn-outline-primary"
            title="Bewerken"
        >
            <i class="bi bi-pencil"></i>
        </a>
		<?php if (empty($user['password_hash'])): ?>

			<button
				id="sendInvite"
				data-id="<?= $user['id'] ?>"
				data-melding="De uitnodiging is verstuurd."
				class="btn btn-outline-success"
				title="Uitnodiging versturen"
			>
				<i class="bi bi-envelope"></i> Uitnodiging versturen
			</button>

		<?php else: ?>

			<button
				id="sendInvite"
				data-id="<?= $user['id'] ?>"
				data-melding="De mail om een nieuw wachtwoord in te stellen is verstuurd."
				class="btn btn-outline-success"
				title="Mail sturen om een nieuw wachtwoord in te stellen"
			>
				<i class="bi bi-key"></i> Nieuw wachtwoord mailen
			</button>

		<?php endif; ?>
        <?php if ($user['id'] != $_SESSION['user_id']): ?>

			<button
				id="deleteUser"
				data-id="<?= $user['id'] ?>"
				class="btn btn-outline-danger"
				title="Verwijderen"
			>
				<i class="bi bi-trash"></i>
			</button>

		<?php endif; ?>

    </div>

</div>

<div class="card m-3">

    <div class="card-body">

        <div class="row">

            <div class="col-md-4">

                <strong>Rol</strong><br>

                <?php if ($user['role'] === 'admin'): ?>

                    <span class="badge bg-danger">
                        Admin
                    </span>

                <?php else: ?>

                    <span class="badge bg-primary">
                        Planner
                    </span>

                <?php endif; ?>

            </div>

            <div class="col-md-4">

                <strong>Status</strong><br>

                <?php if ($user['active']): ?>

                    <span class="badge bg-success">
                        Actief
                    </span>

                <?php else: ?>

                    <span class="badge bg-secondary">
                        Inactief
                    </span>

                <?php endif; ?>

            </div>

            <div class="col-md-4">

                <strong>Account</strong><br>

                <?php if (!empty($user['password_hash'])): ?>

                    <span class="badge bg-success">
                        Geactiveerd
                    </span>

                <?php else: ?>

                    <span class="badge bg-warning text-dark">
                        Nog niet geactiveerd
                    </span>

                <?php endif; ?>

            </div>

        </div>

    </div>

</div>

<script>

const deleteButton =
    document.getElementById(
        'deleteUser'
    );

if (deleteButton) {

    deleteButton.addEventListener(
        'click',
        function() {

            deleteItem(
                'api/user-delete.php',
                this.dataset.id,
                'Weet je zeker dat je deze gebruiker wilt verwijderen?',
                'users.php'
            );

        }
    );

}

const inviteButton =
    document.getElementById(
        'sendInvite'
    );

if (inviteButton) {

    inviteButton.addEventListener(
        'click',
        async function() {

            this.disabled = true;

            const body = new FormData();
            body.append('id', this.dataset.id);

            if (await apiPost('api/user-send-invite.php', body)) {
                showToast(this.dataset.melding);
            }

            this.disabled = false;

        }
    );

}
</script>

<?php include '../includes/footer.php'; ?>