<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/bijlagen.php';
$trainer = vereistLogin();
$db = getDB();
zorgVoorBijlagenTabel($db);

// --- Filters ophalen ---
// Is er via het filterformulier gefilterd (zelfs met lege velden = "Alle...")?
// Dan onthouden we die keuze voor deze trainer. Is dit een gewoon bezoek
// zonder query-string (bijv. via het menu), dan gebruiken we de laatst
// onthouden filters van deze trainer als startpunt.
$heeftGefilterd = isset($_GET['team']) || isset($_GET['categorie']) || isset($_GET['q']);

if ($heeftGefilterd) {
    $teamFilter = $_GET['team'] ?? '';
    $categorieFilter = $_GET['categorie'] ?? '';
    $zoekterm = trim($_GET['q'] ?? '');

    $onthoudStmt = $db->prepare('UPDATE trainers SET laatste_team_id = ?, laatste_categorie_id = ? WHERE id = ?');
    $onthoudStmt->execute([$teamFilter ?: null, $categorieFilter ?: null, $trainer['id']]);
    $_SESSION['trainer']['laatste_team_id'] = $teamFilter ?: null;
    $_SESSION['trainer']['laatste_categorie_id'] = $categorieFilter ?: null;
} else {
    $teamFilter = $trainer['laatste_team_id'] ?? '';
    $categorieFilter = $trainer['laatste_categorie_id'] ?? '';
    $zoekterm = '';
}

// --- Query opbouwen ---
$where = [];
$params = [];

if ($teamFilter !== '') {
    $where[] = 'ot.team_id = ?';
    $params[] = $teamFilter;
}
if ($categorieFilter !== '') {
    $where[] = 'o.categorie_id = ?';
    $params[] = $categorieFilter;
}
if ($zoekterm !== '') {
    $where[] = '(o.titel LIKE ? OR o.beschrijving LIKE ? OR t.naam LIKE ?)';
    $like = '%' . $zoekterm . '%';
    array_push($params, $like, $like, $like);
}

$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

$sql = "SELECT DISTINCT o.*, c.naam AS categorie_naam, tr.naam AS trainer_naam,
               (SELECT COUNT(*) FROM waarderingen w WHERE w.oefening_id = o.id) AS aantal_likes
        FROM oefeningen o
        LEFT JOIN categorieen c ON c.id = o.categorie_id
        LEFT JOIN trainers tr ON tr.id = o.toegevoegd_door
        LEFT JOIN oefening_teams ot ON ot.oefening_id = o.id
        LEFT JOIN oefening_tags otg ON otg.oefening_id = o.id
        LEFT JOIN tags t ON t.id = otg.tag_id
        $whereSql
        ORDER BY o.aangemaakt_op DESC";

$stmt = $db->prepare($sql);
$stmt->execute($params);
$oefeningen = $stmt->fetchAll();

// Teams en per oefening ophalen (voor badges) + tags
$oefeningIds = array_column($oefeningen, 'id');
$teamsPerOefening = [];
$tagsPerOefening = [];
if ($oefeningIds) {
    $in = implode(',', array_fill(0, count($oefeningIds), '?'));

    $q1 = $db->prepare("SELECT ot.oefening_id, te.naam FROM oefening_teams ot
                         JOIN teams te ON te.id = ot.team_id
                         WHERE ot.oefening_id IN ($in) ORDER BY te.volgorde");
    $q1->execute($oefeningIds);
    foreach ($q1->fetchAll() as $r) {
        $teamsPerOefening[$r['oefening_id']][] = $r['naam'];
    }

    $q2 = $db->prepare("SELECT otg.oefening_id, tg.naam FROM oefening_tags otg
                         JOIN tags tg ON tg.id = otg.tag_id
                         WHERE otg.oefening_id IN ($in)");
    $q2->execute($oefeningIds);
    foreach ($q2->fetchAll() as $r) {
        $tagsPerOefening[$r['oefening_id']][] = $r['naam'];
    }
}
$bijlagenPerOefening = bijlagenVan($db, $oefeningIds);

$teams = $db->query('SELECT * FROM teams ORDER BY volgorde')->fetchAll();
$categorieen = $db->query('SELECT * FROM categorieen ORDER BY volgorde')->fetchAll();

$paginaTitel = 'Oefeningen';
require_once __DIR__ . '/includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3">
  <h3 class="mb-0">Oefeningen</h3>
  <a href="/oefening_toevoegen.php" class="btn btn-success"><i class="bi bi-plus-circle"></i> Nieuwe oefening</a>
</div>

<form method="get" class="card card-body mb-4 shadow-sm">
  <div class="row g-2">
    <div class="col-md-3">
      <label class="form-label small text-muted">Team</label>
      <select name="team" class="form-select">
        <option value="">Alle teams</option>
        <?php foreach ($teams as $team): ?>
          <option value="<?= $team['id'] ?>" <?= $teamFilter == $team['id'] ? 'selected' : '' ?>>
            <?= h($team['naam']) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-3">
      <label class="form-label small text-muted">Categorie</label>
      <select name="categorie" class="form-select">
        <option value="">Alle categorieën</option>
        <?php foreach ($categorieen as $cat): ?>
          <option value="<?= $cat['id'] ?>" <?= $categorieFilter == $cat['id'] ? 'selected' : '' ?>>
            <?= h($cat['naam']) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-4">
      <label class="form-label small text-muted">Zoeken</label>
      <input type="text" name="q" class="form-control" placeholder="Titel, beschrijving of tag..." value="<?= h($zoekterm) ?>">
    </div>
    <div class="col-md-2 d-flex align-items-end">
      <button type="submit" class="btn btn-outline-success w-100">Filteren</button>
    </div>
  </div>
</form>

<?php if (!$oefeningen): ?>
  <div class="alert alert-light border text-center py-5">
    <i class="bi bi-inbox fs-1 text-muted d-block mb-2"></i>
    Geen oefeningen gevonden. <a href="/oefening_toevoegen.php">Voeg de eerste oefening toe</a>.
  </div>
<?php endif; ?>

<div class="row row-cols-1 row-cols-md-3 g-4">
  <?php foreach ($oefeningen as $oef): ?>
    <?php
    $bijlagenHier = $bijlagenPerOefening[$oef['id']] ?? [];
    $eersteFoto = null;
    foreach ($bijlagenHier as $b) {
        if ((BIJLAGE_SOORTEN[$b['extensie']] ?? '') === 'afbeelding') { $eersteFoto = $b; break; }
    }
    ?>
    <div class="col">
      <div class="card h-100 vzv-oefening">
        <a href="/oefening_bekijken.php?id=<?= $oef['id'] ?>" class="text-decoration-none text-dark">
          <?php if ($oef['bron_type'] === 'geen'): ?>
            <?php if ($eersteFoto): ?>
              <img src="<?= h(bijlageUrl($eersteFoto)) ?>" class="card-img-top bg-light" style="height:180px;object-fit:cover" alt="" loading="lazy">
            <?php else: ?>
              <div class="card-img-top d-flex align-items-center justify-content-center bg-light" style="height:180px">
                <i class="bi bi-file-earmark-text fs-1 text-success"></i>
              </div>
            <?php endif; ?>
          <?php elseif ($oef['bron_type'] === 'upload' && $oef['bestand_pad']): ?>
            <video class="card-img-top bg-dark" style="height:180px;object-fit:cover" muted preload="metadata">
              <source src="<?= h(UPLOAD_URL . '/' . $oef['bestand_pad']) ?>">
            </video>
          <?php elseif ($oef['bron_thumbnail_pad']): ?>
            <img src="<?= h(UPLOAD_URL . '/' . $oef['bron_thumbnail_pad']) ?>" class="card-img-top bg-dark" style="height:180px;object-fit:cover" alt="">
          <?php else: ?>
            <div class="card-img-top d-flex align-items-center justify-content-center bg-light" style="height:180px">
              <i class="bi bi-play-circle fs-1 text-success"></i>
            </div>
          <?php endif; ?>
          <div class="card-body">
            <h5 class="card-title"><?= h($oef['titel']) ?></h5>
            <p class="card-text small text-muted mb-2"><?= h(mb_strimwidth($oef['beschrijving'] ?? '', 0, 90, '...')) ?></p>
          </div>
        </a>
        <div class="card-body pt-0">
          <?php if (!empty($teamsPerOefening[$oef['id']])): ?>
            <div class="mb-2">
              <?php foreach ($teamsPerOefening[$oef['id']] as $teamNaam): ?>
                <span class="badge bg-success-subtle text-success-emphasis border border-success-subtle"><?= h($teamNaam) ?></span>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
          <div class="d-flex justify-content-between align-items-center small text-muted">
            <span><?php if ($oef['categorie_naam']): ?><i class="bi bi-tag"></i> <?= h($oef['categorie_naam']) ?><?php endif; ?></span>
            <span class="d-flex align-items-center gap-2">
              <?php if ($oef['bron_type'] === 'link' && !$oef['bestand_pad'] && !$oef['bron_thumbnail_pad']): ?>
                <i class="bi bi-exclamation-triangle text-warning" title="Geen back-up: verdwijnt met de originele post"></i>
              <?php endif; ?>
              <?php if ($bijlagenHier): ?>
                <span title="Bijlagen"><i class="bi bi-paperclip"></i> <?= count($bijlagenHier) ?></span>
              <?php endif; ?>
              <i class="bi bi-hand-thumbs-up"></i> <?= (int)$oef['aantal_likes'] ?>
            </span>
          </div>
          <form method="post" action="/mandje.php" class="mt-2">
            <?= csrfVeld() ?>
            <input type="hidden" name="oefening_id" value="<?= $oef['id'] ?>">
            <input type="hidden" name="terug" value="<?= h($_SERVER['REQUEST_URI']) ?>">
            <?php if (!empty($_SESSION['mandje'][$oef['id']])): ?>
              <input type="hidden" name="actie" value="verwijderen">
              <button type="submit" class="btn btn-sm btn-success w-100"><i class="bi bi-check2"></i> In training</button>
            <?php else: ?>
              <input type="hidden" name="actie" value="toevoegen">
              <button type="submit" class="btn btn-sm btn-outline-success w-100"><i class="bi bi-plus-lg"></i> Aan training toevoegen</button>
            <?php endif; ?>
          </form>
        </div>
      </div>
    </div>
  <?php endforeach; ?>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
