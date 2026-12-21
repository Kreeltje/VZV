<?php
/**
 * Toont de bijlagen van een oefening: foto's als kleine afbeeldingen, de rest
 * als lijst. Verwacht $bijlagenLijst (array) en optioneel $deelToken (bij een
 * extern gedeelde training, voor bezoekers zonder inlog).
 */
$deelToken = $deelToken ?? null;
if (!empty($bijlagenLijst)):
    $fotos = array_filter($bijlagenLijst, fn($b) => (BIJLAGE_SOORTEN[$b['extensie']] ?? '') === 'afbeelding');
    $documenten = array_filter($bijlagenLijst, fn($b) => (BIJLAGE_SOORTEN[$b['extensie']] ?? '') !== 'afbeelding');
?>
  <div class="vzv-bijlagen mb-3">
    <h6 class="mb-2"><i class="bi bi-paperclip"></i> Bijlagen</h6>

    <?php if ($fotos): ?>
      <div class="d-flex flex-wrap gap-2 mb-2">
        <?php foreach ($fotos as $b): ?>
          <a href="<?= h(bijlageUrl($b, $deelToken)) ?>" target="_blank" rel="noopener" title="<?= h($b['naam']) ?>">
            <img src="<?= h(bijlageUrl($b, $deelToken)) ?>" alt="<?= h($b['naam']) ?>" loading="lazy"
                 class="rounded border" style="width:140px;height:105px;object-fit:cover">
          </a>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

    <?php if ($documenten): ?>
      <div class="list-group">
        <?php foreach ($documenten as $b): ?>
          <?php $soort = BIJLAGE_SOORTEN[$b['extensie']] ?? ''; ?>
          <a href="<?= h(bijlageUrl($b, $deelToken, $soort !== 'pdf')) ?>" <?= $soort === 'pdf' ? 'target="_blank" rel="noopener"' : '' ?>
             class="list-group-item list-group-item-action d-flex align-items-center gap-2">
            <i class="bi <?= BIJLAGE_ICOON[$soort] ?? 'bi-file-earmark' ?> fs-5"></i>
            <span class="text-truncate"><?= h($b['naam']) ?></span>
            <span class="ms-auto small text-muted text-nowrap"><?= grootteTekst((int) $b['grootte']) ?></span>
          </a>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
<?php endif; ?>
