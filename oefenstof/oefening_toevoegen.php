<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/bijlagen.php';
$trainer = vereistLogin();
$db = getDB();
zorgVoorBijlagenTabel($db);

$fouten = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    checkCsrf();

    $titel = trim($_POST['titel'] ?? '');
    $beschrijving = trim($_POST['beschrijving'] ?? '');
    $materiaal = trim($_POST['materiaal'] ?? '');
    $aantalSpelers = trim($_POST['aantal_spelers'] ?? '');
    $categorieId = $_POST['categorie_id'] ?: null;
    $bronType = gekozenBronType();
    $bronUrl = trim($_POST['bron_url'] ?? '');
    $teamIds = $_POST['teams'] ?? [];
    $tagsRuw = trim($_POST['tags'] ?? '');

    if ($titel === '') $fouten[] = 'Titel is verplicht.';
    if (!$teamIds) $fouten[] = 'Kies minstens één team.';

    $bestandPad = null;
    $archief = ['bron_platform' => null, 'bron_titel' => null, 'bron_auteur' => null, 'bron_thumbnail_pad' => null, 'bron_opgehaald_op' => null];

    if ($bronType === 'link') {
        if ($bronUrl === '' || !filter_var($bronUrl, FILTER_VALIDATE_URL)) {
            $fouten[] = 'Geef een geldige link op (TikTok, Instagram, YouTube of Facebook).';
        } else {
            // Bron zoveel mogelijk archiveren (titel/auteur/thumbnail), zodat
            // de oefening bruikbaar blijft als de post later verdwijnt.
            $archief = archiveerBron($bronUrl);

            // Optionele eigen back-up video (los van het live plaatje/embed).
            if (!empty($_FILES['backup_video']) && $_FILES['backup_video']['error'] !== UPLOAD_ERR_NO_FILE) {
                if ($_FILES['backup_video']['error'] !== UPLOAD_ERR_OK) {
                    $fouten[] = uploadFoutmelding($_FILES['backup_video']['error']);
                } else {
                    [$bestandPad, $fout] = verwerkVideoUpload($_FILES['backup_video']);
                    if ($fout) $fouten[] = $fout;
                }
            }
        }
    } elseif ($bronType === 'upload') {
        // Upload verwerken
        if (empty($_FILES['video']) || $_FILES['video']['error'] === UPLOAD_ERR_NO_FILE) {
            $fouten[] = 'Kies een videobestand om te uploaden.';
        } elseif ($_FILES['video']['error'] !== UPLOAD_ERR_OK) {
            $fouten[] = uploadFoutmelding($_FILES['video']['error']);
        } else {
            [$bestandPad, $fout] = verwerkVideoUpload($_FILES['video']);
            if ($fout) $fouten[] = $fout;
        }
    }

    [$bijlagen, $bijlageFouten] = controleerBijlagen($_FILES['bijlagen'] ?? null);
    $fouten = array_merge($fouten, $bijlageFouten);
    $opgeslagenBijlagen = [];

    if ($bronType === 'geen' && $beschrijving === '' && !$bijlagen && !$bijlageFouten) {
        $fouten[] = 'Zonder video: voeg een beschrijving of bijlage toe.';
    }

    // Afgekeurd: een al opgeslagen video niet laten slingeren (die moet toch opnieuw gekozen worden)
    if ($fouten && $bestandPad && file_exists(UPLOAD_DIR . '/' . $bestandPad)) {
        unlink(UPLOAD_DIR . '/' . $bestandPad);
    }

    if (!$fouten) {
        $db->beginTransaction();
        try {
            $stmt = $db->prepare('INSERT INTO oefeningen
                (titel, beschrijving, materiaal, aantal_spelers, categorie_id, bron_type, bron_url, bestand_pad,
                 bron_platform, bron_titel, bron_auteur, bron_thumbnail_pad, bron_opgehaald_op, toegevoegd_door)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
            $stmt->execute([
                $titel, $beschrijving ?: null, $materiaal ?: null, $aantalSpelers ?: null,
                $categorieId, $bronType,
                $bronType === 'link' ? $bronUrl : null,
                $bestandPad,
                $archief['bron_platform'], $archief['bron_titel'], $archief['bron_auteur'],
                $archief['bron_thumbnail_pad'], $archief['bron_opgehaald_op'],
                $trainer['id'],
            ]);
            $oefeningId = $db->lastInsertId();

            $teamStmt = $db->prepare('INSERT INTO oefening_teams (oefening_id, team_id) VALUES (?, ?)');
            foreach ($teamIds as $teamId) {
                $teamStmt->execute([$oefeningId, (int)$teamId]);
            }

            if ($tagsRuw !== '') {
                $tagNamen = array_filter(array_map('trim', explode(',', $tagsRuw)));
                foreach ($tagNamen as $tagNaam) {
                    $tagNaam = mb_substr(mb_strtolower($tagNaam), 0, 40);
                    $insertTag = $db->prepare('INSERT IGNORE INTO tags (naam) VALUES (?)');
                    $insertTag->execute([$tagNaam]);
                    $tagId = $db->query('SELECT id FROM tags WHERE naam = ' . $db->quote($tagNaam))->fetchColumn();
                    $koppel = $db->prepare('INSERT IGNORE INTO oefening_tags (oefening_id, tag_id) VALUES (?, ?)');
                    $koppel->execute([$oefeningId, $tagId]);
                }
            }

            $opgeslagenBijlagen = slaBijlagenOp($bijlagen, (int)$oefeningId, (int)$trainer['id'], $db);

            $db->commit();
            redirectMetMelding('/oefening_bekijken.php?id=' . $oefeningId, 'succes', 'Oefening toegevoegd!');
        } catch (Throwable $e) {
            $db->rollBack();
            verwijderBijlageBestanden($opgeslagenBijlagen);
            if ($bestandPad && file_exists(UPLOAD_DIR . '/' . $bestandPad)) unlink(UPLOAD_DIR . '/' . $bestandPad);
            if ($archief['bron_thumbnail_pad'] && file_exists(UPLOAD_DIR . '/' . $archief['bron_thumbnail_pad'])) unlink(UPLOAD_DIR . '/' . $archief['bron_thumbnail_pad']);
            $fouten[] = 'Er ging iets mis bij het opslaan. Probeer het opnieuw.';
        }
    }
}

$teams = $db->query('SELECT * FROM teams ORDER BY volgorde')->fetchAll();
$categorieen = $db->query('SELECT * FROM categorieen ORDER BY volgorde')->fetchAll();

$paginaTitel = 'Oefening toevoegen';
require_once __DIR__ . '/includes/header.php';
?>

<h3 class="mb-4">Nieuwe oefening toevoegen</h3>

<?php if ($fouten): ?>
  <div class="alert alert-danger">
    <ul class="mb-0">
      <?php foreach ($fouten as $f): ?><li><?= h($f) ?></li><?php endforeach; ?>
    </ul>
  </div>
<?php endif; ?>

<form method="post" enctype="multipart/form-data" class="card card-body shadow-sm">
  <?= csrfVeld() ?>

  <div class="mb-3">
    <label class="form-label">Titel *</label>
    <input type="text" name="titel" class="form-control" maxlength="150" required value="<?= h($_POST['titel'] ?? '') ?>">
  </div>

  <div class="mb-3">
    <label class="form-label">Beschrijving</label>
    <textarea name="beschrijving" class="form-control" rows="3"><?= h($_POST['beschrijving'] ?? '') ?></textarea>
  </div>

  <div class="row">
    <div class="col-md-6 mb-3">
      <label class="form-label">Benodigd materiaal</label>
      <input type="text" name="materiaal" class="form-control" maxlength="255" placeholder="bijv. 8 pionnen, 4 hesjes" value="<?= h($_POST['materiaal'] ?? '') ?>">
    </div>
    <div class="col-md-6 mb-3">
      <label class="form-label">Aantal spelers</label>
      <input type="text" name="aantal_spelers" class="form-control" maxlength="50" placeholder="bijv. 6-10" value="<?= h($_POST['aantal_spelers'] ?? '') ?>">
    </div>
  </div>

  <div class="mb-3">
    <label class="form-label">Categorie</label>
    <select name="categorie_id" class="form-select">
      <option value="">Kies een categorie...</option>
      <?php foreach ($categorieen as $cat): ?>
        <option value="<?= $cat['id'] ?>"><?= h($cat['naam']) ?></option>
      <?php endforeach; ?>
    </select>
  </div>

  <div class="mb-3">
    <label class="form-label">Team(s) *</label>
    <div class="row">
      <?php foreach ($teams as $team): ?>
        <div class="col-6 col-md-3">
          <div class="form-check">
            <input class="form-check-input" type="checkbox" name="teams[]" value="<?= $team['id'] ?>" id="team<?= $team['id'] ?>">
            <label class="form-check-label" for="team<?= $team['id'] ?>"><?= h($team['naam']) ?></label>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  </div>

  <div class="mb-3">
    <label class="form-label">Tags</label>
    <input type="text" name="tags" class="form-control" placeholder="bijv. 1v1, afronden, conditie (komma-gescheiden)">
  </div>

  <hr>

  <div class="mb-3">
    <?php $gekozen = $_SERVER['REQUEST_METHOD'] === 'POST' ? $bronType : 'link'; ?>
    <label class="form-label d-block">Video</label>
    <div class="btn-group flex-wrap" role="group">
      <input type="radio" class="btn-check" name="bron_type" id="bronLink" value="link" <?= $gekozen === 'link' ? 'checked' : '' ?>>
      <label class="btn btn-outline-success" for="bronLink"><i class="bi bi-link-45deg"></i> Link plakken</label>

      <input type="radio" class="btn-check" name="bron_type" id="bronUpload" value="upload" <?= $gekozen === 'upload' ? 'checked' : '' ?>>
      <label class="btn btn-outline-success" for="bronUpload"><i class="bi bi-upload"></i> Video uploaden</label>

      <input type="radio" class="btn-check" name="bron_type" id="bronGeen" value="geen" <?= $gekozen === 'geen' ? 'checked' : '' ?>>
      <label class="btn btn-outline-success" for="bronGeen"><i class="bi bi-camera-video-off"></i> Geen video</label>
    </div>
    <div id="geenVeld" class="form-text <?= $gekozen === 'geen' ? '' : 'd-none' ?>">
      Zonder video heeft de oefening een beschrijving of een bijlage nodig (bijv. een tekening of pdf, hieronder).
    </div>
  </div>

  <div id="linkVeld" class="mb-3 <?= $gekozen === 'link' ? '' : 'd-none' ?>">
    <label class="form-label">Link (TikTok, Instagram, YouTube of Facebook)</label>
    <input type="url" name="bron_url" class="form-control" placeholder="https://...">
    <div class="form-text">
      Titel, maker en een thumbnail worden waar mogelijk automatisch bewaard
      (werkt betrouwbaar voor YouTube en TikTok). Zo blijft de oefening ook
      terug te vinden als de post zelf ooit verdwijnt.
    </div>
    <label class="form-label mt-3">Eigen back-up video (optioneel)</label>
    <input type="file" name="backup_video" class="form-control" accept="video/mp4,video/quicktime,video/webm">
    <div class="form-text">
      Voor je beste oefeningen: voeg zelf een videobestand toe (bijv.
      gedownload of opgenomen) als extra zekerheid — dan blijft de video zelf
      ook bekijkbaar als de link niet meer werkt. Max <?= MAX_UPLOAD_MB ?> MB.
    </div>
  </div>

  <div id="uploadVeld" class="mb-3 <?= $gekozen === 'upload' ? '' : 'd-none' ?>">
    <label class="form-label">Videobestand (max <?= MAX_UPLOAD_MB ?> MB, mp4/mov/webm)</label>
    <input type="file" name="video" class="form-control" accept="video/mp4,video/quicktime,video/webm">
  </div>

  <hr>

  <div class="mb-3">
    <label class="form-label" for="bijlagen">Bijlagen (optioneel)</label>
    <input type="file" name="bijlagen[]" id="bijlagen" class="form-control" multiple accept="<?= BIJLAGE_ACCEPT ?>">
    <div class="form-text">
      Bijvoorbeeld een tekening van de oefening, een foto of een uitleg. Foto's (jpg, png), pdf,
      Word, Excel en PowerPoint; max <?= BIJLAGE_MAX_MB ?> MB per bestand, <?= BIJLAGEN_PER_KEER ?> tegelijk.
    </div>
  </div>

  <button type="submit" class="btn btn-success">Oefening opslaan</button>
</form>

<script>
document.querySelectorAll('input[name="bron_type"]').forEach(radio => {
  radio.addEventListener('change', () => {
    const keuze = document.querySelector('input[name="bron_type"]:checked').value;
    document.getElementById('linkVeld').classList.toggle('d-none', keuze !== 'link');
    document.getElementById('uploadVeld').classList.toggle('d-none', keuze !== 'upload');
    document.getElementById('geenVeld').classList.toggle('d-none', keuze !== 'geen');
  });
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
