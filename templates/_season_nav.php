<?php
/**
 * Przełącznik sezonów. Oczekuje: $seasons, $season, $seasonLink (callable(Season): string).
 *
 * @var list<Domain\Season> $seasons
 * @var Domain\Season $season
 * @var callable(Domain\Season): string $seasonLink
 */
?>
<?php if (count($seasons) > 1): ?>
    <nav class="mb-3" aria-label="Sezony">
        <ul class="nav nav-pills flex-wrap gap-1">
            <?php foreach ($seasons as $item): ?>
                <li class="nav-item">
                    <a class="nav-link py-1 px-2<?= $item->id === $season->id ? ' active' : '' ?>"
                       href="<?= e($seasonLink($item)) ?>"
                        <?= $item->id === $season->id ? 'aria-current="page"' : '' ?>>
                        <?= e($item->name) ?><?= $item->isActive() ? ' (trwa)' : '' ?>
                    </a>
                </li>
            <?php endforeach; ?>
        </ul>
    </nav>
<?php endif; ?>

<?php if (!$season->isActive()): ?>
    <div class="alert alert-secondary">
        Archiwalny sezon <strong><?= e($season->name) ?></strong>
        (<?= e(format_date($season->startedAt)) ?> – <?= e($season->endedAt !== null ? format_date($season->endedAt) : '') ?>).
        Wyniki tylko do odczytu.
    </div>
<?php endif; ?>
