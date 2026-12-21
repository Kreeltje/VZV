<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/helpers.php';
$trainer = vereistLogin();
$db = getDB();

if (!isset($_SESSION['mandje']) || !is_array($_SESSION['mandje'])) {
    $_SESSION['mandje'] = [];
}

/**
 * Bestaande training openen om te bewerken: laadt zijn oefeningen (in de
 * opgeslagen volgorde) in het mandje en onthoudt in de sessie welke
 * training dit is, zodat "Opslaan" straks bijwerkt in plaats van een
 * nieuwe training aanmaakt. Herlaadt bewust bij elk bezoek aan de link,
 * zodat je opnieuw kunt beginnen door "Bewerken" nog eens aan te klikken.
 */
if (isset($_GET['bewerk'])) {
    $bewerkId = (int)$_GET['bewerk'];
    $stmt = $db->prepare('SELECT * FROM trainingen WHERE id = ?');
    $stmt->execute([$bewerkId]);
    $bestaandeTraining = $stmt->fetch();

    if ($bestaandeTraining && (!empty($trainer['is_admin']) || (int)$bestaandeTraining['trainer_id'] === (int)$trainer['id'])) {
        $idsStmt = $db->prepare('SELECT oefening_id, toegewezen_trainer_naam FROM training_oefeningen WHERE training_id = ? ORDER BY volgorde');
        $idsStmt->execute([$bewerkId]);
        $mandje = [];
        $trainerToewijzingen = [];
        foreach ($idsStmt->fetchAll() as $rij) {
            $mandje[$rij['oefening_id']] = true;
            if ($rij['toegewezen_trainer_naam'] !== null && $rij['toegewezen_trainer_naam'] !== '') {
                $trainerToewijzingen[$rij['oefening_id']] = $rij['toegewezen_trainer_naam'];
            }
        }
        $_SESSION['mandje'] = $mandje;
        $_SESSION['mandje_trainers'] = $trainerToewijzingen;
        $_SESSION['bewerkTrainingId'] = $bewerkId;
    }

    // Redirect zonder ?bewerk=, zodat een herlaad van de pagina niet steeds
    // opnieuw het mandje overschrijft.
    header('Location: /training_samenstellen.php');
    exit;
}

$bewerkTrainingId = $_SESSION['bewerkTrainingId'] ?? null;
$huidigeTraining = null;
if ($bewerkTrainingId) {
    $stmt = $db->prepare('SELECT * FROM trainingen WHERE id = ?');
    $stmt->execute([$bewerkTrainingId]);
    $huidigeTraining = $stmt->fetch();
    if (!$huidigeTraining || (empty($trainer['is_admin']) && (int)$huidigeTraining['trainer_id'] !== (int)$trainer['id'])) {
        // Niet (meer) van deze trainer / bestaat niet meer: gewoon als nieuw behandelen.
        unset($_SESSION['bewerkTrainingId']);
        $bewerkTrainingId = null;
        $huidigeTraining = null;
    }
}

$fouten = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    checkCsrf();

    $naam = mb_substr(trim($_POST['naam'] ?? ''), 0, 150);
    $datum = trim($_POST['datum'] ?? '');
    $externDeelbaar = isset($_POST['extern_deelbaar']) ? 1 : 0;
    $mandjeIds = array_keys($_SESSION['mandje']);

    if ($naam === '') $fouten[] = 'Geef de training een naam (bijv. "Training dinsdag JO10").';
    if (!$mandjeIds) $fouten[] = 'Je mandje is leeg. Voeg eerst oefeningen toe via het overzicht.';
    if ($datum !== '' && !DateTime::createFromFormat('Y-m-d', $datum)) $fouten[] = 'Ongeldige datum.';

    if (!$fouten) {
        $db->beginTransaction();
        try {
            if ($bewerkTrainingId) {
                $db->prepare('UPDATE trainingen SET naam = ?, datum = ?, extern_deelbaar = ? WHERE id = ?')
                   ->execute([$naam, $datum ?: null, $externDeelbaar, $bewerkTrainingId]);
                $db->prepare('DELETE FROM training_oefeningen WHERE training_id = ?')->execute([$bewerkTrainingId]);
                $trainingId = $bewerkTrainingId;
            } else {
                $token = genereerShareToken();
                $db->prepare('INSERT INTO trainingen (naam, datum, trainer_id, share_token, extern_deelbaar) VALUES (?, ?, ?, ?, ?)')
                   ->execute([$naam, $datum ?: null, $trainer['id'], $token, $externDeelbaar]);
                $trainingId = $db->lastInsertId();
            }

            $koppel = $db->prepare('INSERT INTO training_oefeningen (training_id, oefening_id, volgorde, toegewezen_trainer_naam) VALUES (?, ?, ?, ?)');
            foreach (array_values($mandjeIds) as $volgorde => $oefeningId) {
                $toegewezenTrainerNaam = mb_substr(trim((string)($_POST['trainer_voor'][$oefeningId] ?? '')), 0, 100);
                $koppel->execute([$trainingId, $oefeningId, $volgorde, $toegewezenTrainerNaam ?: null]);
            }

            $db->commit();
            $_SESSION['mandje'] = [];
            $_SESSION['mandje_trainers'] = [];
            unset($_SESSION['bewerkTrainingId']);
            $bericht = $bewerkTrainingId ? 'Training "' . $naam . '" bijgewerkt.' : 'Training "' . $naam . '" gedeeld!';
            redirectMetMelding('/mijn_trainingen.php', 'succes', $bericht);
        } catch (Exception $e) {
            $db->rollBack();
            $fouten[] = 'Er ging iets mis bij het opslaan. Probeer het opnieuw.';
        }
    }
}

$mandjeIds = array_keys($_SESSION['mandje']);
$oefeningen = [];
if ($mandjeIds) {
    $in = implode(',', array_fill(0, count($mandjeIds), '?'));
    // FETCH_UNIQUE gebruikt de eerste kolom als sleutel en haalt die uit de rij,
    // daarom staat id er twee keer in: anders ontbreekt $oef['id'] verderop.
    $stmt = $db->prepare("SELECT id AS sleutel, oefeningen.* FROM oefeningen WHERE id IN ($in)");
    $stmt->execute($mandjeIds);
    $gevonden = $stmt->fetchAll(PDO::FETCH_ASSOC | PDO::FETCH_UNIQUE);
    // Volgorde van het mandje aanhouden.
    foreach ($mandjeIds as $id) {
        if (isset($gevonden[$id])) $oefeningen[] = $gevonden[$id];
    }
}

// Voor het (optionele) toewijzen van een station-begeleider per oefening,
// bijv. bij een estafette-/circuittraining. Vrij invulveld: hoeft geen
// bestaande trainer-account te zijn (kan ook een helpende ouder zijn), maar
// de namen van actieve trainers worden als autocomplete-suggestie getoond.
// Prefill: net ingevoerde waarden (bij een validatiefout) > wat er al bij
// deze training hoorde (bewerken) > leeg.
$trainerNamen = $db->query('SELECT naam FROM trainers WHERE actief = 1 ORDER BY naam')->fetchAll(PDO::FETCH_COLUMN);
$trainerToewijzingen = [];
foreach ($oefeningen as $oef) {
    $trainerToewijzingen[$oef['id']] = $_POST['trainer_voor'][$oef['id']]
        ?? ($_SESSION['mandje_trainers'][$oef['id']] ?? '');
}

$paginaTitel = $bewerkTrainingId ? 'Training bewerken' : 'Training samenstellen';
require_once __DIR__ . '/includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
  <h3 class="mb-0">
    <i class="bi bi-cone-striped"></i> <?= $bewerkTrainingId ? 'Training bewerken' : 'Training samenstellen' ?>
  </h3>
  <?php if ($oefeningen): ?>
    <form method="post" action="/mandje.php" onsubmit="return confirm('Training leegmaken en opnieuw beginnen?');">
      <?= csrfVeld() ?>
      <input type="hidden" name="actie" value="legen">
      <input type="hidden" name="terug" value="/training_samenstellen.php">
      <button type="submit" class="btn btn-sm btn-outline-secondary">Leegmaken</button>
    </form>
  <?php endif; ?>
</div>

<?php if ($fouten): ?>
  <div class="alert alert-danger">
    <ul class="mb-0">
      <?php foreach ($fouten as $f): ?><li><?= h($f) ?></li><?php endforeach; ?>
    </ul>
  </div>
<?php endif; ?>

<?php if (!$oefeningen): ?>
  <div class="alert alert-light border text-center py-5">
    <i class="bi bi-cone-striped fs-1 text-muted d-block mb-2"></i>
    Nog geen oefeningen in je training.
    <a href="/index.php">Ga naar het overzicht</a> en klik bij een oefening op "Aan training toevoegen".
  </div>
<?php else: ?>

  <datalist id="trainerSuggesties">
    <?php foreach ($trainerNamen as $naam): ?>
      <option value="<?= h($naam) ?>">
    <?php endforeach; ?>
  </datalist>

  <form method="post" id="trainingForm">
    <?= csrfVeld() ?>

    <div class="card shadow-sm mb-4">
      <ul class="list-group list-group-flush">
        <?php foreach ($oefeningen as $i => $oef): ?>
          <li class="list-group-item d-flex justify-content-between align-items-center gap-2 flex-wrap">
            <div>
              <span class="text-muted">#<?= $i + 1 ?></span>
              <strong><?= h($oef['titel']) ?></strong>
              <?php if ($oef['beschrijving']): ?>
                <div class="small text-muted"><?= h(mb_strimwidth($oef['beschrijving'], 0, 100, '...')) ?></div>
              <?php endif; ?>
            </div>
            <div class="d-flex align-items-center gap-2 flex-wrap">
              <!-- Dit veld staat nu gewoon ín het formulier dat het opslaat
                   (geen form="" koppel-truc meer nodig voor de belangrijkste
                   waarde op deze pagina). -->
              <input type="text" name="trainer_voor[<?= $oef['id'] ?>]" list="trainerSuggesties"
                     class="form-control form-control-sm" style="width:160px"
                     placeholder="Station-begeleider" title="Wie begeleidt dit station? (optioneel, bijv. bij estafettevorm — hoeft geen trainer-account te zijn)"
                     value="<?= h($trainerToewijzingen[$oef['id']]) ?>">
              <div class="d-flex gap-2 flex-shrink-0">
                <button type="submit" form="omhoog<?= $oef['id'] ?>" class="btn btn-outline-secondary btn-icoon" <?= $i === 0 ? 'disabled' : '' ?> title="Omhoog"><i class="bi bi-arrow-up"></i></button>
                <button type="submit" form="omlaag<?= $oef['id'] ?>" class="btn btn-outline-secondary btn-icoon" <?= $i === count($oefeningen) - 1 ? 'disabled' : '' ?> title="Omlaag"><i class="bi bi-arrow-down"></i></button>
                <button type="submit" form="verwijder<?= $oef['id'] ?>" class="btn btn-outline-danger btn-icoon" title="Verwijderen"><i class="bi bi-x-lg"></i></button>
              </div>
            </div>
          </li>
        <?php endforeach; ?>
      </ul>
    </div>

    <div class="card card-body shadow-sm">
      <div class="row">
        <div class="col-md-8 mb-3">
          <label class="form-label">Naam van deze training *</label>
          <input type="text" name="naam" class="form-control" placeholder="bijv. Training dinsdag JO10" required
                 value="<?= h($_POST['naam'] ?? $huidigeTraining['naam'] ?? '') ?>">
        </div>
        <div class="col-md-4 mb-3">
          <label class="form-label">Datum</label>
          <input type="date" name="datum" class="form-control"
                 value="<?= h($_POST['datum'] ?? ($huidigeTraining['datum'] ?? date('Y-m-d'))) ?>">
        </div>
      </div>
      <div class="form-check mb-3">
        <?php $externDeelbaarAan = isset($_POST['extern_deelbaar']) || (!isset($_POST['naam']) && !empty($huidigeTraining['extern_deelbaar'])); ?>
        <input class="form-check-input" type="checkbox" name="extern_deelbaar" id="externDeelbaar" <?= $externDeelbaarAan ? 'checked' : '' ?>>
        <label class="form-check-label" for="externDeelbaar">
          Deel-link werkt ook zonder inloggen (handig om te appen naar een assistent-trainer of ouder)
        </label>
      </div>
      <button type="submit" class="btn btn-success">
        <i class="bi bi-share"></i> <?= $bewerkTrainingId ? 'Wijzigingen opslaan' : 'Training delen' ?>
      </button>
    </div>
  </form>

  <?php foreach ($oefeningen as $oef): ?>
    <form method="post" action="/mandje.php" id="omhoog<?= $oef['id'] ?>">
      <?= csrfVeld() ?>
      <input type="hidden" name="actie" value="omhoog">
      <input type="hidden" name="oefening_id" value="<?= $oef['id'] ?>">
      <input type="hidden" name="terug" value="/training_samenstellen.php">
    </form>
    <form method="post" action="/mandje.php" id="omlaag<?= $oef['id'] ?>">
      <?= csrfVeld() ?>
      <input type="hidden" name="actie" value="omlaag">
      <input type="hidden" name="oefening_id" value="<?= $oef['id'] ?>">
      <input type="hidden" name="terug" value="/training_samenstellen.php">
    </form>
    <form method="post" action="/mandje.php" id="verwijder<?= $oef['id'] ?>">
      <?= csrfVeld() ?>
      <input type="hidden" name="actie" value="verwijderen">
      <input type="hidden" name="oefening_id" value="<?= $oef['id'] ?>">
      <input type="hidden" name="terug" value="/training_samenstellen.php">
    </form>
  <?php endforeach; ?>

<?php endif; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
