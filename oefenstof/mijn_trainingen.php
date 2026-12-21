<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/helpers.php';
$trainer = vereistLogin();
$db = getDB();

// Extern deelbaar aan/uit zetten
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['actie'] ?? '') === 'toggle_extern') {
    checkCsrf();
    $trainingId = (int)($_POST['training_id'] ?? 0);
    $stmt = $db->prepare('SELECT * FROM trainingen WHERE id = ?');
    $stmt->execute([$trainingId]);
    $training = $stmt->fetch();
    if ($training && (!empty($trainer['is_admin']) || (int)$training['trainer_id'] === (int)$trainer['id'])) {
        $nieuweStand = $training['extern_deelbaar'] ? 0 : 1;
        $db->prepare('UPDATE trainingen SET extern_deelbaar = ? WHERE id = ?')->execute([$nieuweStand, $trainingId]);
    }
    header('Location: /mijn_trainingen.php');
    exit;
}

// Verwijderen
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['actie'] ?? '') === 'verwijderen') {
    checkCsrf();
    $trainingId = (int)($_POST['training_id'] ?? 0);
    $stmt = $db->prepare('SELECT * FROM trainingen WHERE id = ?');
    $stmt->execute([$trainingId]);
    $training = $stmt->fetch();
    if ($training && (!empty($trainer['is_admin']) || (int)$training['trainer_id'] === (int)$trainer['id'])) {
        $db->prepare('DELETE FROM trainingen WHERE id = ?')->execute([$trainingId]);
        redirectMetMelding('/mijn_trainingen.php', 'succes', 'Training verwijderd.');
    }
    header('Location: /mijn_trainingen.php');
    exit;
}

// Beheerders zien alle trainingen, trainers alleen hun eigen. Meest recente
// datum bovenaan (nog-geen-datum onderaan), zodat dit ook als geschiedenis
// werkt: "wat hebben we wanneer gedaan?".
$select = "SELECT t.*, tr.naam AS trainer_naam,
        (SELECT COUNT(*) FROM training_oefeningen tof WHERE tof.training_id = t.id) AS aantal_oefeningen
    FROM trainingen t
    JOIN trainers tr ON tr.id = t.trainer_id";

if (!empty($trainer['is_admin'])) {
    $trainingen = $db->query($select . ' ORDER BY t.datum IS NULL, t.datum DESC, t.aangemaakt_op DESC')->fetchAll();
} else {
    $stmt = $db->prepare($select . ' WHERE t.trainer_id = ? ORDER BY t.datum IS NULL, t.datum DESC, t.aangemaakt_op DESC');
    $stmt->execute([$trainer['id']]);
    $trainingen = $stmt->fetchAll();
}

$paginaTitel = 'Mijn trainingen';
require_once __DIR__ . '/includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3">
  <h3 class="mb-0"><i class="bi bi-share"></i> Mijn trainingen</h3>
  <a href="/index.php" class="btn btn-outline-success"><i class="bi bi-plus-lg"></i> Nieuwe training samenstellen</a>
</div>

<?php if (!$trainingen): ?>
  <div class="alert alert-light border text-center py-5">
    <i class="bi bi-share fs-1 text-muted d-block mb-2"></i>
    Nog geen trainingen gedeeld. Kies op het <a href="/index.php">overzicht</a> een paar oefeningen en deel ze als training.
  </div>
<?php else: ?>
  <div class="card shadow-sm">
    <div class="list-group list-group-flush">
      <?php foreach ($trainingen as $t): ?>
        <?php $link = SITE_URL . '/training_bekijken.php?token=' . $t['share_token']; ?>
        <div class="list-group-item">
          <div class="d-flex justify-content-between align-items-start flex-wrap gap-2">
            <div>
              <strong><?= h($t['naam']) ?></strong>
              <?php if ($t['datum']): ?>
                <span class="badge bg-success-subtle text-success-emphasis border border-success-subtle">
                  <i class="bi bi-calendar-event"></i> <?= date('d-m-Y', strtotime($t['datum'])) ?>
                </span>
              <?php endif; ?>
              <div class="small text-muted">
                <?= (int)$t['aantal_oefeningen'] ?> oefening(en) &middot;
                <?php if (!empty($trainer['is_admin'])): ?>door <?= h($t['trainer_naam']) ?> &middot; <?php endif; ?>
                gedeeld <?= tijdGeleden($t['aangemaakt_op']) ?>
                &middot;
                <?= $t['extern_deelbaar'] ? 'Ook zonder inloggen te openen' : 'Alleen voor ingelogde trainers' ?>
              </div>
            </div>
            <div class="d-flex gap-2 flex-wrap">
              <a href="/training_bekijken.php?token=<?= h($t['share_token']) ?>" class="btn btn-sm btn-outline-success">
                <i class="bi bi-eye"></i> Bekijken
              </a>
              <?php if (!empty($trainer['is_admin']) || (int)$t['trainer_id'] === (int)$trainer['id']): ?>
                <a href="/training_samenstellen.php?bewerk=<?= $t['id'] ?>" class="btn btn-sm btn-outline-secondary">
                  <i class="bi bi-pencil"></i> Bewerken
                </a>
                <form method="post">
                  <?= csrfVeld() ?>
                  <input type="hidden" name="actie" value="toggle_extern">
                  <input type="hidden" name="training_id" value="<?= $t['id'] ?>">
                  <button type="submit" class="btn btn-sm btn-outline-secondary">
                    <?= $t['extern_deelbaar'] ? 'Zet op alleen-trainers' : 'Zet extern deelbaar' ?>
                  </button>
                </form>
                <form method="post" onsubmit="return confirm('Deze training verwijderen? De deel-link stopt dan met werken.');">
                  <?= csrfVeld() ?>
                  <input type="hidden" name="actie" value="verwijderen">
                  <input type="hidden" name="training_id" value="<?= $t['id'] ?>">
                  <button type="submit" class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button>
                </form>
              <?php endif; ?>
            </div>
          </div>
          <div class="input-group input-group-sm mt-2" style="max-width:500px">
            <input type="text" class="form-control kopieer-link" readonly value="<?= h($link) ?>">
            <button type="button" class="btn btn-outline-secondary knop-kopieren"><i class="bi bi-clipboard"></i> Kopiëren</button>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
<?php endif; ?>

<script>
document.querySelectorAll('.knop-kopieren').forEach(knop => {
  knop.addEventListener('click', () => {
    const veld = knop.closest('.input-group').querySelector('.kopieer-link');
    veld.select();
    navigator.clipboard?.writeText(veld.value).then(() => {
      const oudeTekst = knop.innerHTML;
      knop.innerHTML = '<i class="bi bi-check2"></i> Gekopieerd!';
      setTimeout(() => { knop.innerHTML = oudeTekst; }, 1500);
    });
  });
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
