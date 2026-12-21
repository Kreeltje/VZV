<?php
require '../includes/admin.php';
require '../includes/auth.php';
require '../includes/config.php';
include '../includes/header.php';

$stmt = $pdo->query("
    SELECT *
    FROM users
    ORDER BY name
");

$users = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center m-3">

    <div>
        <h3 class="mb-1">
			Gebruikers
		</h3>
    </div>

    <div class="btn-group">
	<a
            href="user-edit.php"
            class="btn btn-success"
            title="Gebruiker toevoegen"
        >
            <i class="bi bi-plus-lg"></i>
        </a>
        </div>

</div>

<div class="table-responsive">
<table
    id="usersTable"
    class="table table-striped align-middle"
>
    <thead>
        <tr>
            <th>Naam</th>
            <th>Rol</th>
            <th>Email</th>
            <th>Actief</th>
			<th>Status</th>
        </tr>
    </thead>

    <tbody>

    <?php foreach ($users as $user): ?>

        <tr>
            <td>
				<a href="user.php?id=<?= $user['id'] ?>">
					<?= htmlspecialchars($user['name']) ?>
				</a>
			</td>
            <td>

				<?php if ($user['role'] === 'admin'): ?>

					<span class="badge bg-danger">
						Admin
					</span>

				<?php else: ?>

					<span class="badge bg-primary">
						Planner
					</span>

				<?php endif; ?>

			</td>
            <td><?= htmlspecialchars($user['email']) ?></td>
            <td>
				<?php if ($user['active']): ?>

					<span class="badge bg-success">
						Actief
					</span>

				<?php else: ?>

					<span class="badge bg-secondary">
						Inactief
					</span>

				<?php endif; ?>
			</td>
			<td>

				<?php if (!empty($user['password_hash'])): ?>

					<span class="badge bg-success">
						Geactiveerd
					</span>

				<?php else: ?>

					<span class="badge bg-warning text-dark">
						Uitnodigen
					</span>

				<?php endif; ?>

			</td>
        </tr>

    <?php endforeach; ?>

    </tbody>
</table>
</div>

<?php include '../includes/footer.php'; ?>
<script>
new DataTable('#usersTable', {
    pageLength: 25,
    language: {
        url: 'assets/vendor/datatables/nl-NL.json'
    }
});
</script>