<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';
$trainer = vereistAdmin();
$db = getDB();

$fouten = [];
$succes = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    checkCsrf();

    if (($_POST['actie'] ?? '') === 'trainer_toevoegen') {
        $naam = trim($_POST['naam'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $wachtwoord = $_POST['wachtwoord'] ?? '';
        $isAdmin = isset($_POST['is_admin']) ? 1 : 0;

        if ($naam === '' || $email === '' || strlen($wachtwoord) < 8) {
            $fouten[] = 'Vul naam, geldig e-mailadres en een wachtwoord van minstens 8 tekens in.';
        } else {
            try {
                $stmt = $db->prepare('INSERT INTO trainers (naam, email, wachtwoord_hash, is_admin) VALUES (?, ?, ?, ?)');
                $stmt->execute([$naam, $email, password_hash($wachtwoord, PASSWORD_DEFAULT), $isAdmin]);
                $succes = 'Trainer "' . $naam . '" toegevoegd.';
            } catch (PDOException $e) {
                $fouten[] = 'Kon trainer niet toevoegen (bestaat het e-mailadres al?).';
            }
        }
    }

    if (($_POST['actie'] ?? '') === 'trainer_verwijderen') {
        $trainerId = (int)$_POST['trainer_id'];
        if ($trainerId !== (int)$trainer['id']) {
            $stmt = $db->prepare('UPDATE trainers SET actief = 0 WHERE id = ?');
            $stmt->execute([$trainerId]);
            $succes = 'Trainer gedeactiveerd.';
        } else {
            $fouten[] = 'Je kunt jezelf niet deactiveren.';
        }
    }

    if (($_POST['actie'] ?? '') === 'categorie_toevoegen') {
        $naam = trim($_POST['naam'] ?? '');
        $volgorde = trim($_POST['volgorde'] ?? '');

        if ($naam === '') {
            $fouten[] = 'Geef de categorie een naam.';
        } else {
            if ($volgorde === '' || !ctype_digit($volgorde)) {
                $volgorde = (int)$db->query('SELECT COALESCE(MAX(volgorde), 0) FROM categorieen')->fetchColumn() + 1;
            } else {
                $volgorde = (int)$volgorde;
            }
            try {
                $stmt = $db->prepare('INSERT INTO categorieen (naam, volgorde) VALUES (?, ?)');
                $stmt->execute([$naam, $volgorde]);
                $succes = 'Categorie "' . $naam . '" toegevoegd.';
            } catch (PDOException $e) {
                $fouten[] = 'Kon categorie niet toevoegen (bestaat de naam al?).';
            }
        }
    }

    if (($_POST['actie'] ?? '') === 'categorie_bijwerken') {
        $categorieId = (int)($_POST['categorie_id'] ?? 0);
        $naam = trim($_POST['naam'] ?? '');
        $volgorde = (int)($_POST['volgorde'] ?? 0);

        if ($naam === '') {
            $fouten[] = 'Naam van de categorie mag niet leeg zijn.';
        } else {
            try {
                $stmt = $db->prepare('UPDATE categorieen SET naam = ?, volgorde = ? WHERE id = ?');
                $stmt->execute([$naam, $volgorde, $categorieId]);
                $succes = 'Categorie bijgewerkt.';
            } catch (PDOException $e) {
                $fouten[] = 'Kon categorie niet bijwerken (bestaat de naam al?).';
            }
        }
    }

    if (($_POST['actie'] ?? '') === 'categorie_verwijderen') {
        $categorieId = (int)($_POST['categorie_id'] ?? 0);
        $db->prepare('DELETE FROM categorieen WHERE id = ?')->execute([$categorieId]);
        $succes = 'Categorie verwijderd.';
    }
}

$trainers = $db->query('SELECT * FROM trainers ORDER BY actief DESC, naam')->fetchAll();

$categorieen = $db->query("SELECT c.*, (SELECT COUNT(*) FROM oefeningen o WHERE o.categorie_id = c.id) AS aantal_oefeningen
                            FROM categorieen c ORDER BY c.volgorde, c.naam")->fetchAll();

$paginaTitel = 'Beheer';
require_once __DIR__ . '/../includes/header.php';
?>

<h3 class="mb-4"><i class="bi bi-gear"></i> Beheer</h3>

<?php foreach ($fouten as $f): ?>
  <div class="alert alert-danger"><?= h($f) ?></div>
<?php endforeach; ?>
<?php if ($succes): ?>
  <div class="alert alert-success"><?= h($succes) ?></div>
<?php endif; ?>

<div class="row">
  <div class="col-md-5">
    <div class="card card-body shadow-sm mb-4">
      <h5>Nieuwe trainer toevoegen</h5>
      <form method="post">
        <?= csrfVeld() ?>
        <input type="hidden" name="actie" value="trainer_toevoegen">
        <div class="mb-2">
          <label class="form-label">Naam</label>
          <input type="text" name="naam" class="form-control" required>
        </div>
        <div class="mb-2">
          <label class="form-label">E-mailadres</label>
          <input type="email" name="email" class="form-control" required>
        </div>
        <div class="mb-2">
          <label class="form-label">Tijdelijk wachtwoord</label>
          <input type="text" name="wachtwoord" class="form-control" required minlength="8">
          <div class="form-text">Minstens 8 tekens. Geef dit door aan de trainer.</div>
        </div>
        <div class="form-check mb-3">
          <input class="form-check-input" type="checkbox" name="is_admin" id="isAdmin">
          <label class="form-check-label" for="isAdmin">Ook beheerder</label>
        </div>
        <button type="submit" class="btn btn-success">Toevoegen</button>
      </form>
    </div>
  </div>

  <div class="col-md-7">
    <div class="card card-body shadow-sm">
      <h5>Trainers</h5>
      <div class="table-responsive">
        <table class="table table-sm align-middle">
          <thead><tr><th>Naam</th><th>E-mail</th><th>Rol</th><th>Status</th><th></th></tr></thead>
          <tbody>
          <?php foreach ($trainers as $t): ?>
            <tr class="<?= $t['actief'] ? '' : 'text-muted' ?>">
              <td><?= h($t['naam']) ?></td>
              <td><?= h($t['email']) ?></td>
              <td><?= $t['is_admin'] ? 'Beheerder' : 'Trainer' ?></td>
              <td><?= $t['actief'] ? 'Actief' : 'Gedeactiveerd' ?></td>
              <td>
                <?php if ($t['actief'] && (int)$t['id'] !== (int)$trainer['id']): ?>
                  <form method="post" onsubmit="return confirm('Trainer deactiveren?');">
                    <?= csrfVeld() ?>
                    <input type="hidden" name="actie" value="trainer_verwijderen">
                    <input type="hidden" name="trainer_id" value="<?= $t['id'] ?>">
                    <button class="btn btn-sm btn-outline-danger">Deactiveren</button>
                  </form>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>

<div class="card card-body shadow-sm mt-4">
  <h5><i class="bi bi-tags"></i> Categorieën</h5>
  <p class="text-muted small mb-3">Bijv. Warming-up, Techniek, Partijvorm — gebruikt als filter bij oefeningen.</p>

  <form method="post" class="row g-2 align-items-end mb-4">
    <?= csrfVeld() ?>
    <input type="hidden" name="actie" value="categorie_toevoegen">
    <div class="col-sm-6 col-md-5">
      <label class="form-label small text-muted">Nieuwe categorie</label>
      <input type="text" name="naam" class="form-control" placeholder="bijv. Keeperstraining" required>
    </div>
    <div class="col-sm-3 col-md-3">
      <label class="form-label small text-muted">Volgorde</label>
      <input type="number" name="volgorde" class="form-control" placeholder="onderaan">
    </div>
    <div class="col-sm-3 col-md-2">
      <button type="submit" class="btn btn-success w-100">Toevoegen</button>
    </div>
  </form>

  <div class="table-responsive">
    <table class="table table-sm align-middle">
      <thead><tr><th>Naam</th><th style="width:100px">Volgorde</th><th class="text-center">Oefeningen</th><th style="width:90px"></th></tr></thead>
      <tbody>
        <?php if (!$categorieen): ?>
          <tr><td colspan="4" class="text-muted text-center py-3">Nog geen categorieën.</td></tr>
        <?php endif; ?>
        <?php foreach ($categorieen as $cat): $formId = 'catForm' . $cat['id']; ?>
          <tr>
            <td><input type="text" name="naam" form="<?= $formId ?>" class="form-control form-control-sm" value="<?= h($cat['naam']) ?>" required></td>
            <td><input type="number" name="volgorde" form="<?= $formId ?>" class="form-control form-control-sm" value="<?= (int)$cat['volgorde'] ?>"></td>
            <td class="text-muted text-center"><?= (int)$cat['aantal_oefeningen'] ?></td>
            <td class="d-flex gap-1">
              <button type="submit" form="<?= $formId ?>" class="btn btn-sm btn-outline-secondary" title="Opslaan"><i class="bi bi-check2"></i></button>
              <form method="post" onsubmit="return confirm('Categorie verwijderen? Oefeningen met deze categorie blijven bestaan, maar verliezen deze indeling.');" class="d-inline">
                <?= csrfVeld() ?>
                <input type="hidden" name="actie" value="categorie_verwijderen">
                <input type="hidden" name="categorie_id" value="<?= $cat['id'] ?>">
                <button type="submit" class="btn btn-sm btn-outline-danger" title="Verwijderen"><i class="bi bi-trash"></i></button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>

  <?php foreach ($categorieen as $cat): ?>
    <form method="post" id="catForm<?= $cat['id'] ?>">
      <?= csrfVeld() ?>
      <input type="hidden" name="actie" value="categorie_bijwerken">
      <input type="hidden" name="categorie_id" value="<?= $cat['id'] ?>">
    </form>
  <?php endforeach; ?>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
