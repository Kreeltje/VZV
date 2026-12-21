<?php
require '../includes/admin.php';
require '../includes/auth.php';
require '../includes/config.php';
include '../includes/header.php';

$id = (int)($_GET['id'] ?? 0);

if ($id) {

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

} else {

    $user = [
        'id' => 0,
        'name' => '',
        'email' => '',
        'role' => 'planner',
        'active' => 1
    ];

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
        'title' => $id
            ? $user['name']
            : 'Nieuwe gebruiker',
        'url' => '#'
    ]
];

include '../includes/breadcrumbs.php';

?>

<form
    method="post"
    action="api/user-save.php"
>

<input
    type="hidden"
    name="id"
    value="<?= $user['id'] ?>"
>

<div class="card m-3">

    <div class="card-body">

        <div class="mb-3">

            <label class="form-label">
                Naam
            </label>

            <input
                type="text"
                name="name"
                class="form-control"
                value="<?= htmlspecialchars($user['name']) ?>"
                required
            >

        </div>

        <div class="mb-3">

            <label class="form-label">
                E-mail
            </label>

            <input
                type="email"
                name="email"
                class="form-control"
                value="<?= htmlspecialchars($user['email']) ?>"
                required
            >

        </div>

        <div class="mb-3">

            <label class="form-label">
                Rol
            </label>

            <select
                name="role"
                class="form-select"
            >

                <option
                    value="planner"
                    <?= $user['role'] === 'planner' ? 'selected' : '' ?>
                >
                    Planner
                </option>

                <option
                    value="admin"
                    <?= $user['role'] === 'admin' ? 'selected' : '' ?>
                >
                    Admin
                </option>

            </select>

        </div>

        <div class="form-check">

            <input
                type="checkbox"
                name="active"
                value="1"
                class="form-check-input"
                id="active"
                <?= $user['active'] ? 'checked' : '' ?>
            >

            <label
                class="form-check-label"
                for="active"
            >
                Actief
            </label>

        </div>

    </div>

    <div class="card-footer">

        <button
            type="submit"
            class="btn btn-success"
        >
            Opslaan
        </button>

    </div>

</div>

</form>

<?php include '../includes/footer.php'; ?>