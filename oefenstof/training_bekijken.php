<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/bijlagen.php';
$db = getDB();
zorgVoorBijlagenTabel($db);

$token = $_GET['token'] ?? '';

$stmt = $db->prepare('SELECT t.*, tr.naam AS trainer_naam FROM trainingen t
                       JOIN trainers tr ON tr.id = t.trainer_id
                       WHERE t.share_token = ?');
$stmt->execute([$token]);
$training = $stmt->fetch();

if (!$training) {
    http_response_code(404);
    die('Training niet gevonden.');
}

// Alleen verplicht inloggen als deze training niet extern gedeeld is.
$trainer = $training['extern_deelbaar'] ? huidigeTrainer() : vereistLogin();

$stmt = $db->prepare('SELECT o.*, c.naam AS categorie_naam, tof.toegewezen_trainer_naam AS station_trainer_naam
                       FROM training_oefeningen tof
                       JOIN oefeningen o ON o.id = tof.oefening_id
                       LEFT JOIN categorieen c ON c.id = o.categorie_id
                       WHERE tof.training_id = ?
                       ORDER BY tof.volgorde');
$stmt->execute([$training['id']]);
$oefeningen = $stmt->fetchAll();

// Teams per oefening ophalen voor badges
$oefeningIds = array_column($oefeningen, 'id');
$teamsPerOefening = [];
if ($oefeningIds) {
    $in = implode(',', array_fill(0, count($oefeningIds), '?'));
    $q1 = $db->prepare("SELECT ot.oefening_id, te.naam FROM oefening_teams ot
                         JOIN teams te ON te.id = ot.team_id
                         WHERE ot.oefening_id IN ($in) ORDER BY te.volgorde");
    $q1->execute($oefeningIds);
    foreach ($q1->fetchAll() as $r) {
        $teamsPerOefening[$r['oefening_id']][] = $r['naam'];
    }
}
$bijlagenPerOefening = bijlagenVan($db, $oefeningIds);
// Bezoekers zonder inlog openen de bijlagen via de deellink van deze training
$deelToken = $trainer ? null : $training['share_token'];

$paginaTitel = $training['naam'];
require_once __DIR__ . '/includes/header.php';
?>

<?php if ($trainer): ?>
  <a href="/mijn_trainingen.php" class="text-decoration-none">&larr; Mijn trainingen</a>
<?php endif; ?>

<div class="card shadow-sm mt-3 mb-4">
  <div class="card-body">
    <h3 class="mb-1">
      <?= h($training['naam']) ?>
      <?php if ($training['datum']): ?>
        <span class="badge bg-success-subtle text-success-emphasis border border-success-subtle fs-6 align-middle">
          <i class="bi bi-calendar-event"></i> <?= date('d-m-Y', strtotime($training['datum'])) ?>
        </span>
      <?php endif; ?>
    </h3>
    <p class="text-muted small mb-0">
      Samengesteld door <?= h($training['trainer_naam']) ?> &middot; gedeeld <?= tijdGeleden($training['aangemaakt_op']) ?>
      &middot; <?= count($oefeningen) ?> oefening(en)
    </p>

    <?php if ($trainer && (!empty($trainer['is_admin']) || (int)$trainer['id'] === (int)$training['trainer_id'])): ?>
      <div class="d-flex gap-2 mt-3 flex-wrap">
        <a href="/training_samenstellen.php?bewerk=<?= $training['id'] ?>" class="btn btn-sm btn-outline-secondary">
          <i class="bi bi-pencil"></i> Bewerken
        </a>
      </div>
      <div class="input-group input-group-sm mt-2" style="max-width:500px">
        <input type="text" class="form-control" id="deelLink" readonly value="<?= h(SITE_URL . '/training_bekijken.php?token=' . $training['share_token']) ?>">
        <button type="button" class="btn btn-outline-secondary" id="knopKopieren"><i class="bi bi-clipboard"></i> Kopiëren</button>
      </div>
      <script>
        document.getElementById('knopKopieren').addEventListener('click', () => {
          const veld = document.getElementById('deelLink');
          veld.select();
          navigator.clipboard?.writeText(veld.value);
        });
      </script>
    <?php endif; ?>
  </div>
</div>

<?php if (!$oefeningen): ?>
  <div class="alert alert-light border text-center py-5">
    <i class="bi bi-inbox fs-1 text-muted d-block mb-2"></i>
    Deze training bevat (nog) geen oefeningen.
  </div>
<?php endif; ?>

<?php foreach ($oefeningen as $i => $oef): ?>
  <div class="card shadow-sm mb-4">
    <div class="card-body">
      <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-2">
        <h5 class="mb-0"><span class="text-muted">#<?= $i + 1 ?></span> <?= h($oef['titel']) ?></h5>
        <?php if ($oef['station_trainer_naam']): ?>
          <span class="badge bg-primary-subtle text-primary-emphasis border border-primary-subtle">
            <i class="bi bi-person-badge"></i> Station: <?= h($oef['station_trainer_naam']) ?>
          </span>
        <?php endif; ?>
        <?php if ($trainer): ?>
          <a href="/oefening_bekijken.php?id=<?= $oef['id'] ?>" class="btn btn-sm btn-outline-secondary">
            <i class="bi bi-box-arrow-up-right"></i> Open oefening
          </a>
        <?php endif; ?>
      </div>

      <div class="mb-3">
        <?php foreach ($teamsPerOefening[$oef['id']] ?? [] as $t): ?>
          <span class="badge bg-success-subtle text-success-emphasis border border-success-subtle"><?= h($t) ?></span>
        <?php endforeach; ?>
        <?php if ($oef['categorie_naam']): ?>
          <span class="badge bg-secondary-subtle text-secondary-emphasis border"><?= h($oef['categorie_naam']) ?></span>
        <?php endif; ?>
      </div>

      <?php require __DIR__ . '/includes/video_weergave.php'; ?>

      <?php if ($oef['beschrijving']): ?>
        <p><?= nl2br(h($oef['beschrijving'])) ?></p>
      <?php endif; ?>

      <div class="row small text-muted mb-0">
        <?php if ($oef['materiaal']): ?>
          <div class="col-md-6"><i class="bi bi-bag"></i> <strong>Materiaal:</strong> <?= h($oef['materiaal']) ?></div>
        <?php endif; ?>
        <?php if ($oef['aantal_spelers']): ?>
          <div class="col-md-6"><i class="bi bi-people"></i> <strong>Aantal spelers:</strong> <?= h($oef['aantal_spelers']) ?></div>
        <?php endif; ?>
      </div>

      <?php $bijlagenLijst = $bijlagenPerOefening[$oef['id']] ?? []; ?>
      <?php if ($bijlagenLijst): ?><div class="mt-3"><?php require __DIR__ . '/includes/bijlagen_weergave.php'; ?></div><?php endif; ?>
    </div>
  </div>
<?php endforeach; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
