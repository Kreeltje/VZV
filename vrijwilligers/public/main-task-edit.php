<?php
// Hoofdtaak toevoegen (zonder id) of bewerken (?id=..). Een hoofdtaak is alleen een groep
// taken, bijvoorbeeld "Acties" of "Hoofdbestuur"; er worden geen vrijwilligers op ingepland.
require '../includes/auth.php';
require '../includes/config.php';
require '../includes/schema.php';

$id = (int) ($_GET['id'] ?? 0);
$hoofdtaak = ['id' => 0, 'name' => '', 'sort_order' => ''];

if ($id) {
    $stmt = $pdo->prepare("SELECT * FROM main_tasks WHERE id = ?");
    $stmt->execute([$id]);
    $hoofdtaak = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$hoofdtaak) {
        die('Hoofdtaak niet gevonden');
    }
} else {
    $hoofdtaak['sort_order'] = (int) $pdo->query("SELECT COALESCE(MAX(sort_order), 0) + 1 FROM main_tasks")->fetchColumn();
}

include '../includes/header.php';
?>
<div class="m-3">
<h1><?= $id ? 'Hoofdtaak bewerken' : 'Nieuwe hoofdtaak' ?></h1>
<p class="text-body-secondary">Een hoofdtaak is een groep taken, bijvoorbeeld "Acties", "Evenementen" of "Hoofdbestuur".</p>

<form method="post" id="mainTaskForm">
    <input type="hidden" name="id" value="<?= (int) $hoofdtaak['id'] ?>">

    <div class="mb-3">
        <label class="form-label" for="naam">Naam</label>
        <input type="text" id="naam" name="name" class="form-control" value="<?= e($hoofdtaak['name']) ?>" required>
    </div>

    <div class="mb-3">
        <label class="form-label" for="volgorde">Volgorde</label>
        <input type="number" id="volgorde" name="sort_order" class="form-control" value="<?= (int) $hoofdtaak['sort_order'] ?>" min="0" style="max-width: 8rem;">
        <div class="form-text">Laag nummer staat bovenaan in het overzicht.</div>
    </div>

    <button class="btn btn-success">Opslaan</button>
    <a href="tasks.php" class="btn btn-outline-secondary">Annuleren</a>
</form>
</div>
<?php include '../includes/footer.php'; ?>
<script>
saveForm('mainTaskForm', 'api/main-task-save.php', 'Hoofdtaak opgeslagen');
</script>
