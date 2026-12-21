<?php
/**
 * Herbruikbaar stukje: toont de video van een oefening (upload, embed of
 * back-up) plus het gearchiveerde bron-blokje. Verwacht $oef (een rij uit
 * de oefeningen-tabel) al gezet in de aanroepende pagina.
 */
if ($oef['bron_type'] === 'geen') return; // oefening zonder video
?>
<div class="mb-4">
  <?php if ($oef['bron_type'] === 'upload' && $oef['bestand_pad']): ?>
    <video controls class="w-100 rounded" style="max-height:500px;background:#000">
      <source src="<?= h(UPLOAD_URL . '/' . $oef['bestand_pad']) ?>">
      Je browser ondersteunt deze video niet.
    </video>
  <?php elseif ($oef['bron_type'] === 'link' && $oef['bron_url']): ?>
    <?php
    $platform = herkenPlatform($oef['bron_url']);
    $youtubeEmbed = youtubeEmbedUrl($oef['bron_url']);
    $tiktokEmbed = $platform['platform'] === 'TikTok' ? tiktokEmbedUrl($oef['bron_url']) : null;
    $facebookEmbed = $platform['platform'] === 'Facebook' ? facebookEmbedUrl($oef['bron_url']) : null;
    $instagramEmbed = $platform['platform'] === 'Instagram' && isInstagramUrl($oef['bron_url']);
    ?>
    <?php if ($youtubeEmbed): ?>
      <div class="ratio ratio-16x9">
        <iframe src="<?= h($youtubeEmbed) ?>" allowfullscreen></iframe>
      </div>
    <?php elseif ($tiktokEmbed): ?>
      <div class="ratio ratio-9x16 mx-auto" style="max-width: 340px;">
        <iframe src="<?= h($tiktokEmbed) ?>" allowfullscreen allow="encrypted-media"></iframe>
      </div>
    <?php elseif ($facebookEmbed): ?>
      <div class="ratio ratio-16x9">
        <iframe src="<?= h($facebookEmbed) ?>" allowfullscreen scrolling="no" style="border:none;overflow:hidden"></iframe>
      </div>
    <?php elseif ($instagramEmbed): ?>
      <div class="d-flex justify-content-center">
        <blockquote class="instagram-media" data-instgrm-permalink="<?= h($oef['bron_url']) ?>" data-instgrm-version="14" style="max-width:400px;width:100%;"></blockquote>
      </div>
      <script async src="https://www.instagram.com/embed.js"></script>
    <?php else: ?>
      <a href="<?= h($oef['bron_url']) ?>" target="_blank" rel="noopener" class="btn btn-lg btn-outline-success w-100 py-4">
        <i class="bi bi-box-arrow-up-right"></i> Bekijk op <?= h($platform['platform']) ?>
      </a>
    <?php endif; ?>

    <?php if ($oef['bestand_pad']): ?>
      <div class="mt-3">
        <button class="btn btn-sm btn-outline-secondary" type="button" data-bs-toggle="collapse" data-bs-target="#backupVideo<?= (int)$oef['id'] ?>">
          <i class="bi bi-shield-check"></i> Eigen back-up video bekijken
        </button>
        <div class="collapse mt-2" id="backupVideo<?= (int)$oef['id'] ?>">
          <video controls class="w-100 rounded" style="max-height:500px;background:#000">
            <source src="<?= h(UPLOAD_URL . '/' . $oef['bestand_pad']) ?>">
          </video>
        </div>
      </div>
    <?php endif; ?>

    <?php if ($oef['bron_titel'] || $oef['bron_auteur'] || $oef['bron_thumbnail_pad']): ?>
      <div class="mt-3 small text-muted border-top pt-2 d-flex gap-2 align-items-start">
        <?php if ($oef['bron_thumbnail_pad']): ?>
          <img src="<?= h(UPLOAD_URL . '/' . $oef['bron_thumbnail_pad']) ?>" alt="" style="width:60px;height:60px;object-fit:cover;border-radius:4px">
        <?php endif; ?>
        <div>
          <i class="bi bi-archive"></i> Gearchiveerd van <?= h($oef['bron_platform'] ?? $platform['platform']) ?>:
          <?php if ($oef['bron_titel']): ?><strong><?= h($oef['bron_titel']) ?></strong><?php endif; ?>
          <?php if ($oef['bron_auteur']): ?> &middot; door <?= h($oef['bron_auteur']) ?><?php endif; ?>
          <?php if ($oef['bron_opgehaald_op']): ?> &middot; opgehaald <?= tijdGeleden($oef['bron_opgehaald_op']) ?><?php endif; ?>
          <br>Deze info blijft bewaard, ook als de originele post verdwijnt.
        </div>
      </div>
    <?php elseif (!$oef['bestand_pad']): ?>
      <div class="mt-3 small text-warning-emphasis">
        <i class="bi bi-exclamation-triangle"></i> Geen automatische back-up beschikbaar voor dit platform
        (<?= h($platform['platform']) ?>) — voeg via "Bewerken" eventueel zelf een back-up video toe.
      </div>
    <?php endif; ?>
  <?php endif; ?>
</div>
