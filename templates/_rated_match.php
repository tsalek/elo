<?php
/**
 * Jeden mecz w historii: data, gracze ze zmianą punktów, rankingi po meczu.
 *
 * @var Domain\RatedMatch $rated
 * @var Domain\SeasonTable $table
 */
$match = $rated->match;
?>
<time class="text-body-secondary small tabular" datetime="<?= e($match->playedAt->format('c')) ?>">
    <?= e(format_datetime($match->playedAt)) ?>
</time>
<span>
    <strong><?= e($table->playerName($match->winnerId)) ?></strong>
    <span class="text-success tabular" title="Zmiana rankingu"><?= e(format_delta($rated->delta)) ?></span>
    pokonał
    <?= e($table->playerName($match->loserId)) ?>
    <span class="text-danger tabular" title="Zmiana rankingu"><?= e(format_delta(-$rated->delta)) ?></span>
</span>
<span class="text-body-secondary small tabular" title="Rankingi po meczu">
    (<?= $rated->winnerAfter() ?> : <?= $rated->loserAfter() ?>)
</span>
