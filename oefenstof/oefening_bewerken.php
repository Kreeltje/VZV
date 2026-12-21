<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/bijlagen.php';
$trainer = vereistLogin();
$db = getDB();
zorgVoorBijlagenTabel($db);

$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);

$stmt = $db->prepare('SELECT * FROM oefeningen WHERE id = ?');
$stmt->execute([$id]);
$oef = $stmt->fetch();

if (!$oef) {
    http_response_code(404);
    die('Oefening niet gevonden.');
}

if (!magBeheren($oef, $trainer)) {
    http_response_code(403);
    die('Je mag deze oefening niet bewerken.');
}

$huidigeTeamIds = $db->prepare('SELECT team_id FROM oefening_teams WHERE oefening_id = ?');
$huidigeTeamIds->execute([$id]);
$huidigeTeamIds = $huidigeTeamIds->fetchAll(PDO::FETCH_COLUMN);

$huidigeTags = $db->prepare('SELECT tg.naam FROM oefening_tags otg JOIN tags tg ON tg.id = otg.tag_id WHERE otg.oefening_id = ?');
$huidigeTags->execute([$id]);
$huidigeTagsTekst = implode(', ', $huidigeTags->fetchAll(PDO::FETCH_COLUMN));

$huidigeBijlagen = bijlagenVan($db, [$id])[$id] ?? [];

$fouten = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['actie'] ?? '') === 'verwijderen') {
    checkCsrf();
    verwijderBijlagenVanOefening($db, $id);
    if ($oef['bestand_pad']) {
        $pad = UPLOAD_DIR . '/' . $oef['bestand_pad'];
        if (file_exists($pad)) unlink($pad);
    }
    if ($oef['bron_thumbnail_pad']) {
        $thumbPad = UPLOAD_DIR . '/' . $oef['bron_thumbnail_pad'];
        if (file_exists($thumbPad)) unlink($thumbPad);
    }
    $db->prepare('DELETE FROM oefeningen WHERE id = ?')->execute([$id]);
    redirectMetMelding('/index.php', 'succes', 'Oefening verwijderd.');
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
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
    $vervangVideo = isset($_POST['vervang_video']);

    if ($titel === '') $fouten[] = 'Titel is verplicht.';
    if (!$teamIds) $fouten[] = 'Kies minstens één team.';

    // Standaard: bestaande bronwaarden behouden
    $nieuweBestandPad = $oef['bestand_pad'];
    $nieuweBronUrl = $oef['bron_url'];
    $archief = [
        'bron_platform' => $oef['bron_platform'],
        'bron_titel' => $oef['bron_titel'],
        'bron_auteur' => $oef['bron_auteur'],
        'bron_thumbnail_pad' => $oef['bron_thumbnail_pad'],
        'bron_opgehaald_op' => $oef['bron_opgehaald_op'],
    ];
    $oudBestandOmTeVerwijderen = null;
    $oudeThumbnailOmTeVerwijderen = null;

    if ($bronType === 'link') {
        if ($bronUrl === '' || !filter_var($bronUrl, FILTER_VALIDATE_URL)) {
            $fouten[] = 'Geef een geldige link op (TikTok, Instagram, YouTube of Facebook).';
        } else {
            $nieuweBronUrl = $bronUrl;

            // Kwam de oefening net van 'upload' af? Dan verliest die video zijn
            // rol als primaire bron.
            if ($oef['bron_type'] === 'upload' && $oef['bestand_pad']) {
                $oudBestandOmTeVerwijderen = $oef['bestand_pad'];
                $nieuweBestandPad = null;
            }

            // Link gewijzigd -> bron opnieuw archiveren (titel/auteur/thumbnail).
            if ($bronUrl !== $oef['bron_url']) {
                if ($oef['bron_thumbnail_pad']) $oudeThumbnailOmTeVerwijderen = $oef['bron_thumbnail_pad'];
                $archief = archiveerBron($bronUrl);
            }

            // Optionele (nieuwe) eigen back-up video.
            if (!empty($_FILES['backup_video']) && $_FILES['backup_video']['error'] !== UPLOAD_ERR_NO_FILE) {
                if ($_FILES['backup_video']['error'] !== UPLOAD_ERR_OK) {
                    $fouten[] = uploadFoutmelding($_FILES['backup_video']['error']);
                } else {
                    [$pad, $fout] = verwerkVideoUpload($_FILES['backup_video']);
                    if ($fout) {
                        $fouten[] = $fout;
                    } else {
                        if ($nieuweBestandPad) $oudBestandOmTeVerwijderen = $nieuweBestandPad;
                        $nieuweBestandPad = $pad;
                    }
                }
            }
        }
    } elseif ($bronType === 'geen') {
        // Video (en link-archief) vervallen; bestanden worden na het opslaan opgeruimd.
        if ($oef['bestand_pad']) $oudBestandOmTeVerwijderen = $oef['bestand_pad'];
        if ($oef['bron_thumbnail_pad']) $oudeThumbnailOmTeVerwijderen = $oef['bron_thumbnail_pad'];
        $nieuweBestandPad = null;
        $nieuweBronUrl = null;
        $archief = ['bron_platform' => null, 'bron_titel' => null, 'bron_auteur' => null, 'bron_thumbnail_pad' => null, 'bron_opgehaald_op' => null];
    } else {
        // bron_type === 'upload': archief-velden horen alleen bij 'link', dus die vervallen.
        if ($oef['bron_type'] === 'link' && $oef['bron_thumbnail_pad']) {
            $oudeThumbnailOmTeVerwijderen = $oef['bron_thumbnail_pad'];
        }
        $archief = ['bron_platform' => null, 'bron_titel' => null, 'bron_auteur' => null, 'bron_thumbnail_pad' => null, 'bron_opgehaald_op' => null];

        if ($vervangVideo || $oef['bron_type'] !== 'upload') {
            if (empty($_FILES['video']) || $_FILES['video']['error'] === UPLOAD_ERR_NO_FILE) {
                $fouten[] = 'Kies een videobestand om te uploaden.';
            } elseif ($_FILES['video']['error'] !== UPLOAD_ERR_OK) {
                $fouten[] = uploadFoutmelding($_FILES['video']['error']);
            } else {
                [$pad, $fout] = verwerkVideoUpload($_FILES['video']);
                if ($fout) {
                    $fouten[] = $fout;
                } else {
                    if ($oef['bestand_pad']) $oudBestandOmTeVerwijderen = $oef['bestand_pad'];
                    $nieuweBestandPad = $pad;
                    $nieuweBronUrl = null;
                }
            }
        }
        // Als bron al 'upload' was en er geen vervanging is aangevraagd: gewoon huidige bestand behouden.
    }

    // Bijlagen: nieuwe controleren, aangevinkte bestaande weghalen (alleen die van deze oefening)
    [$nieuweBijlagen, $bijlageFouten] = controleerBijlagen($_FILES['bijlagen'] ?? null);
    $fouten = array_merge($fouten, $bijlageFouten);
    $teVerwijderenIds = array_map('intval', $_POST['verwijder_bijlagen'] ?? []);
    $teVerwijderenBijlagen = array_values(array_filter($huidigeBijlagen, fn($b) => in_array((int)$b['id'], $teVerwijderenIds, true)));
    $opgeslagenBijlagen = [];

    $bijlagenNaOpslaan = count($huidigeBijlagen) - count($teVerwijderenBijlagen) + count($nieuweBijlagen);
    if ($bronType === 'geen' && $beschrijving === '' && $bijlagenNaOpslaan === 0 && !$bijlageFouten) {
        $fouten[] = 'Zonder video: voeg een beschrijving of bijlage toe.';
    }

    if (!$fouten) {
        $db->beginTransaction();
        try {
            $upd = $db->prepare('UPDATE oefeningen SET
                titel = ?, beschrijving = ?, materiaal = ?, aantal_spelers = ?, categorie_id = ?,
                bron_type = ?, bron_url = ?, bestand_pad = ?,
                bron_platform = ?, bron_titel = ?, bron_auteur = ?, bron_thumbnail_pad = ?, bron_opgehaald_op = ?
                WHERE id = ?');
            $upd->execute([
                $titel, $beschrijving ?: null, $materiaal ?: null, $aantalSpelers ?: null,
                $categorieId, $bronType, $nieuweBronUrl, $nieuweBestandPad,
                $archief['bron_platform'], $archief['bron_titel'], $archief['bron_auteur'],
                $archief['bron_thumbnail_pad'], $archief['bron_opgehaald_op'], $id,
            ]);

            $db->prepare('DELETE FROM oefening_teams WHERE oefening_id = ?')->execute([$id]);
            $teamStmt = $db->prepare('INSERT INTO oefening_teams (oefening_id, team_id) VALUES (?, ?)');
            foreach ($teamIds as $teamId) {
                $teamStmt->execute([$id, (int)$teamId]);
            }

            $db->prepare('DELETE FROM oefening_tags WHERE oefening_id = ?')->execute([$id]);
            if ($tagsRuw !== '') {
                $tagNamen = array_filter(array_map('trim', explode(',', $tagsRuw)));
                foreach ($tagNamen as $tagNaam) {
                    $tagNaam = mb_substr(mb_strtolower($tagNaam), 0, 40);
                    $db->prepare('INSERT IGNORE INTO tags (naam) VALUES (?)')->execute([$tagNaam]);
                    $tagId = $db->query('SELECT id FROM tags WHERE naam = ' . $db->quote($tagNaam))->fetchColumn();
                    $db->prepare('INSERT IGNORE INTO oefening_tags (oefening_id, tag_id) VALUES (?, ?)')->execute([$id, $tagId]);
                }
            }

            $verwijderBijlage = $db->prepare('DELETE FROM oefening_bijlagen WHERE id = ? AND oefening_id = ?');
            foreach ($teVerwijderenBijlagen as $b) {
                $verwijderBijlage->execute([$b['id'], $id]);
            }
            $opgeslagenBijlagen = slaBijlagenOp($nieuweBijlagen, $id, (int)$trainer['id'], $db);

            $db->commit();

            verwijderBijlageBestanden(array_column($teVerwijderenBijlagen, 'bestand_pad'));

            if ($oudBestandOmTeVerwijderen && file_exists(UPLOAD_DIR . '/' . $oudBestandOmTeVerwijderen)) {
                unlink(UPLOAD_DIR . '/' . $oudBestandOmTeVerwijderen);
            }
            if ($oudeThumbnailOmTeVerwijderen && file_exists(UPLOAD_DIR . '/' . $oudeThumbnailOmTeVerwijderen)) {
                unlink(UPLOAD_DIR . '/' . $oudeThumbnailOmTeVerwijderen);
            }

            redirectMetMelding('/oefening_bekijken.php?id=' . $id, 'succes', 'Oefening bijgewerkt.');
        } catch (Throwable $e) {
            $db->rollBack();
            verwijderBijlageBestanden($opgeslagenBijlagen);
            if ($nieuweBestandPad && $nieuweBestandPad !== $oef['bestand_pad'] && file_exists(UPLOAD_DIR . '/' . $nieuweBestandPad)) {
                unlink(UPLOAD_DIR . '/' . $nieuweBestandPad);
            }
            if ($archief['bron_thumbnail_pad'] && $archief['bron_thumbnail_pad'] !== $oef['bron_thumbnail_pad'] && file_exists(UPLOAD_DIR . '/' . $archief['bron_thumbnail_pad'])) {
                unlink(UPLOAD_DIR . '/' . $archief['bron_thumbnail_pad']);
            }
            $fouten[] = 'Er ging iets mis bij het opslaan. Probeer het opnieuw.';
        }
    }

    // Bij fouten: formulier opnieuw tonen met ingevoerde waarden
    $oef['titel'] = $titel;
    $oef['beschrijving'] = $beschrijving;
    $oef['materiaal'] = $materiaal;
    $oef['aantal_spelers'] = $aantalSpelers;
    $oef['categorie_id'] = $categorieId;
    $oef['bron_type'] = $bronType;
    $oef['bron_url'] = $bronUrl;
    $huidigeTeamIds = $teamIds;
    $huidigeTagsTekst = $tagsRuw;
}

$teams = $db->query('SELECT * FROM teams ORDER BY volgorde')->fetchAll();
$categorieen = $db->query('SELECT * FROM categorieen ORDER BY volgorde')->fetchAll();

$paginaTitel = 'Oefening bewerken';
require_once __DIR__ . '/includes/header.php';
?>

<h3 class="mb-4">Oefening bewerken</h3>

<?php if ($fouten): ?>
  <div class="alert alert-danger">
    <ul class="mb-0">
      <?php foreach ($fouten as $f): ?><li><?= h($f) ?></li><?php endforeach; ?>
    </ul>
  </div>
<?php endif; ?>

<form method="post" enctype="multipart/form-data" class="card card-body shadow-sm">
  <?= csrfVeld() ?>
  <input type="hidden" name="id" value="<?= $oef['id'] ?>">

  <div class="mb-3">
    <label class="form-label">Titel *</label>
    <input type="text" name="titel" class="form-control" maxlength="150" required value="<?= h($oef['titel']) ?>">
  </div>

  <div class="mb-3">
    <label class="form-label">Beschrijving</label>
    <textarea name="beschrijving" class="form-control" rows="3"><?= h($oef['beschrijving']) ?></textarea>
  </div>

  <div class="row">
    <div class="col-md-6 mb-3">
      <label class="form-label">Benodigd materiaal</label>
      <input type="text" name="materiaal" class="form-control" maxlength="255" value="<?= h($oef['materiaal']) ?>">
    </div>
    <div class="col-md-6 mb-3">
      <label class="form-label">Aantal spelers</label>
      <input type="text" name="aantal_spelers" class="form-control" maxlength="50" value="<?= h($oef['aantal_spelers']) ?>">
    </div>
  </div>

  <div class="mb-3">
    <label class="form-label">Categorie</label>
    <select name="categorie_id" class="form-select">
      <option value="">Kies een categorie...</option>
      <?php foreach ($categorieen as $cat): ?>
        <option value="<?= $cat['id'] ?>" <?= (string)$cat['id'] === (string)$oef['categorie_id'] ? 'selected' : '' ?>>
          <?= h($cat['naam']) ?>
        </option>
      <?php endforeach; ?>
    </select>
  </div>

  <div class="mb-3">
    <label class="form-label">Team(s) *</label>
    <div class="row">
      <?php foreach ($teams as $team): ?>
        <div class="col-6 col-md-3">
          <div class="form-check">
            <input class="form-check-input" type="checkbox" name="teams[]" value="<?= $team['id'] ?>"
                   id="team<?= $team['id'] ?>" <?= in_array($team['id'], $huidigeTeamIds) ? 'checked' : '' ?>>
            <label class="form-check-label" for="team<?= $team['id'] ?>"><?= h($team['naam']) ?></label>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  </div>

  <div class="mb-3">
    <label class="form-label">Tags</label>
    <input type="text" name="tags" class="form-control" value="<?= h($huidigeTagsTekst) ?>" placeholder="bijv. 1v1, afronden, conditie (komma-gescheiden)">
  </div>

  <hr>

  <div class="mb-3">
    <label class="form-label d-block">Video</label>
    <div class="btn-group flex-wrap" role="group">
      <input type="radio" class="btn-check" name="bron_type" id="bronLink" value="link" <?= $oef['bron_type'] === 'link' ? 'checked' : '' ?>>
      <label class="btn btn-outline-success" for="bronLink"><i class="bi bi-link-45deg"></i> Link plakken</label>

      <input type="radio" class="btn-check" name="bron_type" id="bronUpload" value="upload" <?= $oef['bron_type'] === 'upload' ? 'checked' : '' ?>>
      <label class="btn btn-outline-success" for="bronUpload"><i class="bi bi-upload"></i> Video uploaden</label>

      <input type="radio" class="btn-check" name="bron_type" id="bronGeen" value="geen" <?= $oef['bron_type'] === 'geen' ? 'checked' : '' ?>>
      <label class="btn btn-outline-success" for="bronGeen"><i class="bi bi-camera-video-off"></i> Geen video</label>
    </div>
    <div id="geenVeld" class="form-text <?= $oef['bron_type'] === 'geen' ? '' : 'd-none' ?>">
      Zonder video heeft de oefening een beschrijving of een bijlage nodig.
      <?php if ($oef['bron_type'] !== 'geen' && ($oef['bestand_pad'] || $oef['bron_url'])): ?>
        <strong class="text-danger">Let op: de huidige video<?= $oef['bron_url'] ? '-link' : '' ?> wordt dan verwijderd.</strong>
      <?php endif; ?>
    </div>
  </div>

  <div id="linkVeld" class="mb-3 <?= $oef['bron_type'] === 'link' ? '' : 'd-none' ?>">
    <label class="form-label">Link (TikTok, Instagram, YouTube of Facebook)</label>
    <input type="url" name="bron_url" class="form-control" placeholder="https://..."
           value="<?= h($oef['bron_type'] === 'link' ? $oef['bron_url'] : '') ?>">
    <div class="form-text">
      Verander je de link, dan wordt de bron automatisch opnieuw gearchiveerd
      (titel/auteur/thumbnail waar mogelijk).
    </div>

    <?php if ($oef['bron_type'] === 'link' && $oef['bestand_pad']): ?>
      <div class="mt-3">
        <label class="form-label">Huidige eigen back-up video</label>
        <video controls class="w-100 rounded d-block mb-2" style="max-height:250px;background:#000">
          <source src="<?= h(UPLOAD_URL . '/' . $oef['bestand_pad']) ?>">
        </video>
      </div>
    <?php endif; ?>
    <label class="form-label mt-2">
      <?= ($oef['bron_type'] === 'link' && $oef['bestand_pad']) ? 'Back-up video vervangen (optioneel)' : 'Eigen back-up video toevoegen (optioneel)' ?>
    </label>
    <input type="file" name="backup_video" class="form-control" accept="video/mp4,video/quicktime,video/webm">
    <div class="form-text">Max <?= MAX_UPLOAD_MB ?> MB. Laat leeg om de huidige back-up (indien aanwezig) te behouden.</div>
  </div>

  <div id="uploadVeld" class="mb-3 <?= $oef['bron_type'] === 'upload' ? '' : 'd-none' ?>">
    <?php if ($oef['bron_type'] === 'upload' && $oef['bestand_pad']): ?>
      <div class="mb-2">
        <video controls class="w-100 rounded" style="max-height:300px;background:#000">
          <source src="<?= h(UPLOAD_URL . '/' . $oef['bestand_pad']) ?>">
        </video>
      </div>
      <div class="form-check mb-2">
        <input class="form-check-input" type="checkbox" name="vervang_video" id="vervangVideo" value="1">
        <label class="form-check-label" for="vervangVideo">Deze video vervangen door een nieuwe</label>
      </div>
      <div id="nieuwBestandVeld" class="d-none">
        <input type="file" name="video" class="form-control" accept="video/mp4,video/quicktime,video/webm">
      </div>
    <?php else: ?>
      <label class="form-label">Videobestand (max <?= MAX_UPLOAD_MB ?> MB, mp4/mov/webm)</label>
      <input type="file" name="video" class="form-control" accept="video/mp4,video/quicktime,video/webm">
    <?php endif; ?>
  </div>

  <hr>

  <div class="mb-3">
    <label class="form-label">Bijlagen</label>
    <?php if ($huidigeBijlagen): ?>
      <div class="list-group mb-2">
        <?php foreach ($huidigeBijlagen as $b): ?>
          <div class="list-group-item d-flex align-items-center gap-2 flex-wrap">
            <i class="bi <?= BIJLAGE_ICOON[BIJLAGE_SOORTEN[$b['extensie']] ?? ''] ?? 'bi-file-earmark' ?> fs-5"></i>
            <a href="<?= h(bijlageUrl($b)) ?>" target="_blank" rel="noopener" class="text-truncate"><?= h($b['naam']) ?></a>
            <span class="small text-muted"><?= grootteTekst((int)$b['grootte']) ?></span>
            <div class="form-check ms-auto mb-0">
              <input class="form-check-input" type="checkbox" name="verwijder_bijlagen[]" value="<?= (int)$b['id'] ?>" id="verwijderBijlage<?= (int)$b['id'] ?>">
              <label class="form-check-label small text-danger" for="verwijderBijlage<?= (int)$b['id'] ?>">verwijderen</label>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
    <input type="file" name="bijlagen[]" class="form-control" multiple accept="<?= BIJLAGE_ACCEPT ?>">
    <div class="form-text">
      <?= $huidigeBijlagen ? 'Bijlagen toevoegen (optioneel). ' : '' ?>Foto's (jpg, png), pdf, Word, Excel en PowerPoint;
      max <?= BIJLAGE_MAX_MB ?> MB per bestand, <?= BIJLAGEN_PER_KEER ?> tegelijk.
    </div>
  </div>

  <div class="d-flex gap-2">
    <button type="submit" class="btn btn-success">Wijzigingen opslaan</button>
    <a href="/oefening_bekijken.php?id=<?= $oef['id'] ?>" class="btn btn-outline-secondary">Annuleren</a>
  </div>
</form>

<form method="post" class="mt-3" onsubmit="return confirm('Deze oefening definitief verwijderen?');">
  <?= csrfVeld() ?>
  <input type="hidden" name="actie" value="verwijderen">
  <input type="hidden" name="id" value="<?= $oef['id'] ?>">
  <button type="submit" class="btn btn-outline-danger btn-sm"><i class="bi bi-trash"></i> Oefening verwijderen</button>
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

const vervangCheckbox = document.getElementById('vervangVideo');
if (vervangCheckbox) {
  vervangCheckbox.addEventListener('change', () => {
    document.getElementById('nieuwBestandVeld').classList.toggle('d-none', !vervangCheckbox.checked);
  });
}
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
