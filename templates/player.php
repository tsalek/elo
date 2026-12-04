<?php
/**
 * @var Domain\Player $player
 * @var Domain\Season $season
 * @var list<Domain\Season> $seasons
 * @var Domain\SeasonTable $table
 * @var Domain\PlayerStanding|null $standing
 * @var list<Domain\HeadToHead> $headToHead
 * @var list<Domain\RatedMatch> $matches
 * @var array<string, mixed>|null $chart
 * @var bool $isAdmin
 * @var string $csrfToken
 */
$seasonParam = $season->isActive() ? null : $season->id;
$seasonLink = static fn (Domain\Season $s): string => url(['player' => $player->id, 'season' => $s->isActive() ? null : $s->id]);
?>
<div class="container page-container">
    <p class="mb-2"><a href="<?= e(url(['season' => $seasonParam])) ?>">← Ranking</a></p>

    <h2 class="d-flex flex-wrap align-items-center gap-2 mb-3">
        <?= e($player->name) ?>
        <?php if ($standing !== null): ?>
            <span class="badge fs-6 <?= e($standing->rank()->badgeClass()) ?>"><?= e($standing->rank()->label()) ?></span>
        <?php endif; ?>
    </h2>

    <?php if ($player->hidden || $isAdmin): ?>
        <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
            <?php if ($player->hidden): ?>
                <span class="text-body-secondary">
                    Gracz ukryty: nie ma go w rankingu ani w formularzach, jego mecze zostają w historii.
                </span>
            <?php endif; ?>
            <?php if ($isAdmin): ?>
                <form method="post" class="ms-auto">
                    <?= csrf_field($csrfToken) ?>
                    <input type="hidden" name="player_id" value="<?= $player->id ?>">
                    <?php if ($player->hidden): ?>
                        <input type="hidden" name="action" value="show_player">
                        <button type="submit" class="btn btn-sm btn-outline-primary">Przywróć gracza</button>
                    <?php else: ?>
                        <input type="hidden" name="action" value="hide_player">
                        <button type="submit" class="btn btn-sm btn-outline-secondary"
                                data-confirm="Ukryć gracza „<?= e($player->name) ?>”? Zniknie z rankingu i formularzy, jego mecze zostaną w historii. Możesz go później przywrócić.">
                            Ukryj gracza
                        </button>
                    <?php endif; ?>
                </form>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <?php require __DIR__ . '/_season_nav.php'; ?>

    <?php if ($standing === null || $standing->played === 0): ?>
        <p class="text-body-secondary">
            Brak meczów w sezonie „<?= e($season->name) ?>”.
            <?php if ($standing !== null): ?>Ranking: <strong><?= $standing->rating ?></strong>.<?php endif; ?>
        </p>
    <?php else: ?>
        <div class="row row-cols-2 row-cols-sm-5 g-2 mb-4 text-center">
            <div class="col"><dl class="stat-tile"><dt>Ranking</dt><dd><?= $standing->rating ?></dd></dl></div>
            <div class="col"><dl class="stat-tile"><dt>Najwyższy</dt><dd><?= $standing->peakRating ?></dd></dl></div>
            <div class="col"><dl class="stat-tile"><dt>Mecze</dt><dd><?= $standing->played ?></dd></dl></div>
            <div class="col"><dl class="stat-tile"><dt>Bilans W–P</dt><dd><?= $standing->wins ?>–<?= $standing->losses() ?></dd></dl></div>
            <div class="col"><dl class="stat-tile"><dt>Win%</dt><dd><?= e(format_percent($standing->winRate())) ?></dd></dl></div>
        </div>

        <?php if ($chart !== null): ?>
            <section class="mb-5" aria-label="Wykres rankingu">
                <div class="chart-box chart-box-sm">
                    <canvas id="elo-chart" role="img"
                            aria-label="Wykres rankingu gracza <?= e($player->name) ?> w kolejnych meczach. Te same dane są w liście meczów poniżej."></canvas>
                </div>
                <script type="application/json" id="elo-chart-data"><?= json_for_html($chart) ?></script>
            </section>
        <?php endif; ?>

        <section class="mb-5" aria-labelledby="h2h-title">
            <h3 id="h2h-title" class="h4">Bilans z rywalami</h3>
            <div class="table-responsive">
                <table class="table table-bordered table-striped align-middle">
                    <thead>
                    <tr>
                        <th scope="col">Rywal</th>
                        <th scope="col" class="text-end">Mecze</th>
                        <th scope="col" class="text-end">Wygrane</th>
                        <th scope="col" class="text-end">Przegrane</th>
                        <th scope="col" class="text-end" title="Suma zmian rankingu w meczach z tym rywalem">Punkty</th>
                    </tr>
                    </thead>
                    <tbody class="tabular">
                    <?php foreach ($headToHead as $row): ?>
                        <tr>
                            <td>
                                <a href="<?= e(url(['player' => $row->opponent->id, 'season' => $seasonParam])) ?>"><?= e($row->opponent->name) ?></a>
                                <?php if ($row->opponent->hidden): ?><span class="small text-body-secondary">(ukryty)</span><?php endif; ?>
                            </td>
                            <td class="text-end"><?= $row->played ?></td>
                            <td class="text-end"><?= $row->wins ?></td>
                            <td class="text-end"><?= $row->losses() ?></td>
                            <td class="text-end <?= $row->pointsBalance >= 0 ? 'text-success' : 'text-danger' ?>">
                                <?= e(format_delta($row->pointsBalance)) ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <section class="mb-5" aria-labelledby="matches-title">
            <h3 id="matches-title" class="h4">Mecze w sezonie</h3>
            <ul class="list-group">
                <?php foreach ($matches as $rated): ?>
                    <li class="list-group-item d-flex flex-wrap align-items-center column-gap-2">
                        <span class="badge <?= $rated->isWonBy($player->id) ? 'text-bg-success' : 'text-bg-danger' ?>">
                            <?= $rated->isWonBy($player->id) ? 'W' : 'P' ?>
                        </span>
                        <?php require __DIR__ . '/_rated_match.php'; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        </section>
    <?php endif; ?>
</div>
