<?php if (!empty($breadcrumbs)): ?>

<nav aria-label="breadcrumb">

    <ol class="breadcrumb m-3">

        <?php foreach ($breadcrumbs as $index => $crumb): ?>

            <?php if ($index === count($breadcrumbs) - 1): ?>

                <li class="breadcrumb-item active">
                    <?= htmlspecialchars($crumb['title']) ?>
                </li>

            <?php else: ?>

                <li class="breadcrumb-item">

                    <a href="<?= $crumb['url'] ?>">
                        <?= htmlspecialchars($crumb['title']) ?>
                    </a>

                </li>

            <?php endif; ?>

        <?php endforeach; ?>

    </ol>

</nav>

<?php endif; ?>