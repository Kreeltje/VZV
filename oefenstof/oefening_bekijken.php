<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/bijlagen.php';
$trainer = vereistLogin();
$db = getDB();
zorgVoorBijlagenTabel($db);

$id = (int)($_GET['id'] ?? 0);

$stmt = $db->prepare('SELECT o.*, c.naam AS categorie_naam, tr.naam AS trainer_naam
                       FROM oefeningen o
                       LEFT JOIN categorieen c ON c.id = o.categorie_id
                       LEFT JOIN trainers tr ON tr.id = o.toegevoegd_door
                       WHERE o.id = ?');
$stmt->execute([$id]);
$oef = $stmt->fetch();

if (!$oef) {
    http_response_code(404);
    die('Oefening niet gevonden.');
}

// Like/unlike verwerken
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['actie']) && $_POST['actie'] === 'like') {
    checkCsrf();
    $bestaat = $db->prepare('SELECT 1 FROM waarderingen WHERE oefening_id = ? AND trainer_id = ?');
    $bestaat->execute([$id, $trainer['id']]);
    if ($bestaat->fetch()) {
        $del = $db->prepare('DELETE FROM waarderingen WHERE oefening_id = ? AND trainer_id = ?');
        $del->execute([$id, $trainer['id']]);
    } else {
        $ins = $db->prepare('INSERT INTO waarderingen (oefening_id, trainer_id) VALUES (?, ?)');
        $ins->execute([$id, $trainer['id']]);
    }
    header('Location: /oefening_bekijken.php?id=' . $id);
    exit;
}

// Verwijderen
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['actie']) && $_POST['actie'] === 'verwijderen') {
    checkCsrf();
    if (!magBeheren($oef, $trainer)) {
        http_response_code(403);
        die('Je mag deze oefening niet verwijderen.');
    }
    verwijderBijlagenVanOefening($db, $id);
    if ($oef['bestand_pad']) {
        $pad = UPLOAD_DIR . '/' . $oef['bestand_pad'];
        if (file_exists($pad)) unlink($pad);
    }
    if ($oef['bron_thumbnail_pad']) {
        $thumbPad = UPLOAD_DIR . '/' . $oef['bron_thumbnail_pad'];
        if (file_exists($thumbPad)) unlink($thumbPad);
    }
    $del = $db->prepare('DELETE FROM oefeningen WHERE id = ?');
    $del->execute([$id]);
    redirectMetMelding('/index.php', 'succes', 'Oefening verwijderd.');
}

$teams = $db->prepare('SELECT te.naam FROM oefening_teams ot JOIN teams te ON te.id = ot.team_id
                        WHERE ot.oefening_id = ? ORDER BY te.volgorde');
$teams->execute([$id]);
$teams = $teams->fetchAll(PDO::FETCH_COLUMN);

$tags = $db->prepare('SELECT tg.naam FROM oefening_tags otg JOIN tags tg ON tg.id = otg.tag_id WHERE otg.oefening_id = ?');
$tags->execute([$id]);
$tags = $tags->fetchAll(PDO::FETCH_COLUMN);

$aantalLikes = $db->prepare('SELECT COUNT(*) FROM waarderingen WHERE oefening_id = ?');
$aantalLikes->execute([$id]);
$aantalLikes = $aantalLikes->fetchColumn();

$zelfGeliked = $db->prepare('SELECT 1 FROM waarderingen WHERE oefening_id = ? AND trainer_id = ?');
$zelfGeliked->execute([$id, $trainer['id']]);
$zelfGeliked = (bool)$zelfGeliked->fetch();

$bijlagenLijst = bijlagenVan($db, [$id])[$id] ?? [];

$paginaTitel = $oef['titel'];
require_once __DIR__ . '/includes/header.php';
?>

<a href="/index.php" class="text-decoration-none">&larr; Terug naar overzicht</a>

<div class="card shadow-sm mt-3">
  <div class="card-body">
    <div class="d-flex justify-content-between align-items-start flex-wrap gap-2">
      <h3><?= h($oef['titel']) ?></h3>
      <div class="d-flex gap-2 flex-wrap">
        <?php if (magBeheren($oef, $trainer)): ?>
          <a href="/oefening_bewerken.php?id=<?= $oef['id'] ?>" class="btn btn-outline-secondary">
            <i class="bi bi-pencil"></i> Bewerken
          </a>
          <form method="post" onsubmit="return confirm('Deze oefening definitief verwijderen?');">
            <?= csrfVeld() ?>
            <input type="hidden" name="actie" value="verwijderen">
            <button type="submit" class="btn btn-outline-danger">
              <i class="bi bi-trash"></i>
            </button>
          </form>
        <?php endif; ?>
        <form method="post">
          <?= csrfVeld() ?>
          <input type="hidden" name="actie" value="like">
          <button type="submit" class="btn <?= $zelfGeliked ? 'btn-success' : 'btn-outline-success' ?>">
            <i class="bi bi-hand-thumbs-up"></i> <?= $aantalLikes ?>
          </button>
        </form>
        <form method="post" action="/mandje.php">
          <?= csrfVeld() ?>
          <input type="hidden" name="oefening_id" value="<?= $oef['id'] ?>">
          <input type="hidden" name="terug" value="<?= h($_SERVER['REQUEST_URI']) ?>">
          <?php if (!empty($_SESSION['mandje'][$oef['id']])): ?>
            <input type="hidden" name="actie" value="verwijderen">
            <button type="submit" class="btn btn-success"><i class="bi bi-check2"></i> In training</button>
          <?php else: ?>
            <input type="hidden" name="actie" value="toevoegen">
            <button type="submit" class="btn btn-outline-success"><i class="bi bi-plus-lg"></i> Aan training toevoegen</button>
          <?php endif; ?>
        </form>
      </div>
    </div>

    <div class="mb-3">
      <?php foreach ($teams as $t): ?>
        <span class="badge bg-success-subtle text-success-emphasis border border-success-subtle"><?= h($t) ?></span>
      <?php endforeach; ?>
      <?php if ($oef['categorie_naam']): ?>
        <span class="badge bg-secondary-subtle text-secondary-emphasis border"><?= h($oef['categorie_naam']) ?></span>
      <?php endif; ?>
    </div>

    <!-- Video weergave -->
    <?php require __DIR__ . '/includes/video_weergave.php'; ?>

    <?php if ($oef['beschrijving']): ?>
      <p><?= nl2br(h($oef['beschrijving'])) ?></p>
    <?php endif; ?>

    <div class="row small text-muted mb-3">
      <?php if ($oef['materiaal']): ?>
        <div class="col-md-6"><i class="bi bi-bag"></i> <strong>Materiaal:</strong> <?= h($oef['materiaal']) ?></div>
      <?php endif; ?>
      <?php if ($oef['aantal_spelers']): ?>
        <div class="col-md-6"><i class="bi bi-people"></i> <strong>Aantal spelers:</strong> <?= h($oef['aantal_spelers']) ?></div>
      <?php endif; ?>
    </div>

    <?php require __DIR__ . '/includes/bijlagen_weergave.php'; ?>

    <?php if ($tags): ?>
      <div class="mb-3">
        <?php foreach ($tags as $tag): ?>
          <span class="badge bg-light text-dark border">#<?= h($tag) ?></span>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

    <p class="text-muted small mb-0">
      Toegevoegd door <?= h($oef['trainer_naam']) ?> &middot; <?= tijdGeleden($oef['aangemaakt_op']) ?>
    </p>
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
