<?php
/**
 * @var Domain\Season $season
 * @var list<Domain\Season> $seasons
 * @var Domain\SeasonTable $table
 * @var list<Domain\RatedMatch> $latestMatches
 * @var list<Domain\Player> $playersAlphabetical
 * @var list<Domain\Player> $hiddenPlayers
 * @var array<string, mixed>|null $chart
 * @var bool $isAdmin
 * @var string $csrfToken
 */
$seasonParam = $season->isActive() ? null : $season->id;
$seasonLink = static fn (Domain\Season $s): string => url(['season' => $s->isActive() ? null : $s->id]);
$canEdit = $isAdmin && $season->isActive();
?>
<div class="container page-container">
    <?php require __DIR__ . '/_season_nav.php'; ?>

    <?php if ($canEdit): ?>
        <section class="card mb-4" aria-labelledby="admin-title">
            <div class="card-body">
                <h2 id="admin-title" class="visually-hidden">Panel admina</h2>

                <form method="post" class="mb-4">
                    <?= csrf_field($csrfToken) ?>
                    <input type="hidden" name="action" value="add_player">
                    <label for="new-player" class="form-label h5">Dodaj gracza</label>
                    <div class="input-group">
                        <input id="new-player" type="text" name="name" class="form-control" required
                               maxlength="<?= Domain\PlayerName::MAX_LENGTH ?>" autocomplete="off">
                        <button type="submit" class="btn btn-primary">Dodaj</button>
                    </div>
                </form>

                <form method="post">
                    <?= csrf_field($csrfToken) ?>
                    <input type="hidden" name="action" value="record_match">
                    <fieldset>
                        <legend class="h5">Dodaj mecz</legend>
                        <div class="row g-2 align-items-center">
                            <div class="col-12 col-sm">
                                <label for="winner" class="visually-hidden">Zwycięzca</label>
                                <select id="winner" name="winner" class="form-select" required>
                                    <option value="" selected disabled>— zwycięzca —</option>
                                    <?php foreach ($playersAlphabetical as $player): ?>
                                        <option value="<?= $player->id ?>"><?= e($player->name) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-12 col-sm-auto text-center fw-semibold">WYGRAŁ Z</div>
                            <div class="col-12 col-sm">
                                <label for="loser" class="visually-hidden">Przegrany</label>
                                <select id="loser" name="loser" class="form-select" required>
                                    <option value="" selected disabled>— przegrany —</option>
                                    <?php foreach ($playersAlphabetical as $player): ?>
                                        <option value="<?= $player->id ?>"><?= e($player->name) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-12 col-sm-auto">
                                <button type="submit" class="btn btn-primary w-100">Zapisz</button>
                            </div>
                        </div>
                    </fieldset>
                </form>

                <?php if ($hiddenPlayers !== []): ?>
                    <p class="small text-body-secondary mt-4 mb-0">
                        Ukryci gracze (bez miejsca w rankingu, mecze zostają w historii):
                        <?php foreach ($hiddenPlayers as $i => $hidden): ?><?= $i > 0 ? ', ' : '' ?><a href="<?= e(url(['player' => $hidden->id])) ?>"><?= e($hidden->name) ?></a><?php endforeach; ?>.
                        Gracza ukrywasz i przywracasz na jego stronie.
                    </p>
                <?php endif; ?>

                <details class="mt-4">
                    <summary>Zakończ sezon i zacznij nowy</summary>
                    <form method="post" class="mt-2">
                        <?= csrf_field($csrfToken) ?>
                        <input type="hidden" name="action" value="new_season">
                        <p class="small text-body-secondary mb-2">
                            Sezon „<?= e($season->name) ?>” trafi do archiwum (zostanie dostępny do przeglądania),
                            a w nowym sezonie wszyscy gracze zaczną od <?= Domain\EloCalculator::INITIAL_RATING ?> pkt.
                        </p>
                        <label for="season-name" class="form-label">Nazwa nowego sezonu (opcjonalnie)</label>
                        <div class="input-group">
                            <input id="season-name" type="text" name="season_name" class="form-control"
                                   maxlength="<?= Domain\Season::MAX_NAME_LENGTH ?>" autocomplete="off"
                                   placeholder="Sezon <?= count($seasons) + 1 ?>">
                            <button type="submit" class="btn btn-danger"
                                    data-confirm="Zakończyć sezon „<?= e($season->name) ?>” i zacząć nowy? Wszyscy gracze wrócą do <?= Domain\EloCalculator::INITIAL_RATING ?> pkt.">
                                Zakończ sezon
                            </button>
                        </div>
                    </form>
                </details>
            </div>
        </section>
    <?php endif; ?>

    <section class="mb-5" aria-labelledby="ranking-title">
        <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
            <h2 id="ranking-title" class="h4 mb-0 me-auto">Ranking</h2>
            <?php if ($isAdmin): ?>
                <a href="<?= e(url(['export' => 1, 'season' => $season->id])) ?>" class="btn btn-sm btn-outline-success">📥 Eksport CSV</a>
            <?php endif; ?>
        </div>

        <?php if ($table->standings === []): ?>
            <p class="text-body-secondary">
                <?= $season->isActive() ? 'Nie ma jeszcze graczy.' : 'W tym sezonie nie rozegrano żadnego meczu.' ?>
            </p>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-bordered table-striped align-middle">
                    <thead>
                    <tr>
                        <th scope="col" class="text-end">#</th>
                        <th scope="col">Gracz</th>
                        <th scope="col" class="text-end">Ranking</th>
                        <th scope="col">Ranga</th>
                        <th scope="col" class="text-end">Mecze</th>
                        <th scope="col" class="text-end">Wygrane</th>
                        <th scope="col" class="text-end">Win%</th>
                    </tr>
                    </thead>
                    <tbody class="tabular">
                    <?php foreach ($table->standings as $position => $standing): ?>
                        <tr>
                            <td class="text-end"><?= $position + 1 ?></td>
                            <td class="text-nowrap">
                                <a href="<?= e(url(['player' => $standing->player->id, 'season' => $seasonParam])) ?>">
                                    <?= e($standing->player->name) ?>
                                </a>
                                <?php if ($standing->isProvisional()): ?>
                                    <span class="badge rounded-pill text-bg-secondary fw-normal"
                                          title="Mniej niż <?= Domain\PlayerStanding::PROVISIONAL_GAMES ?> meczów w sezonie: ranking jeszcze niepewny">mało meczów</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end"><?= $standing->rating ?></td>
                            <td><span class="badge <?= e($standing->rank()->badgeClass()) ?>"><?= e($standing->rank()->label()) ?></span></td>
                            <td class="text-end"><?= $standing->played ?></td>
                            <td class="text-end"><?= $standing->wins ?></td>
                            <td class="text-end"><?= e(format_percent($standing->winRate())) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <section class="mb-5" aria-labelledby="history-title">
        <h2 id="history-title" class="h4">
            <?= count($latestMatches) < count($table->matches)
                ? 'Historia ostatnich ' . count($latestMatches) . ' meczów'
                : 'Historia meczów' ?>
        </h2>
        <?php if ($latestMatches === []): ?>
            <p class="text-body-secondary">Brak meczów w tym sezonie.</p>
        <?php else: ?>
            <ul class="list-group">
                <?php foreach ($latestMatches as $rated): ?>
                    <li class="list-group-item d-flex flex-wrap align-items-center column-gap-2">
                        <?php require __DIR__ . '/_rated_match.php'; ?>
                        <?php if ($canEdit): ?>
                            <form method="post" class="ms-auto">
                                <?= csrf_field($csrfToken) ?>
                                <input type="hidden" name="action" value="delete_match">
                                <input type="hidden" name="match_id" value="<?= $rated->match->id ?>">
                                <button type="submit" class="btn btn-sm btn-outline-danger"
                                        data-confirm="Usunąć mecz z <?= e(format_datetime($rated->match->playedAt)) ?>: <?= e($table->playerName($rated->match->winnerId)) ?> pokonał <?= e($table->playerName($rated->match->loserId)) ?>? Rankingi zostaną przeliczone.">
                                    Usuń
                                </button>
                            </form>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>
</div>

<?php if ($chart !== null): ?>
    <section class="container-fluid pb-5" aria-labelledby="chart-title">
        <h2 id="chart-title" class="h4">📈 Historia rankingów graczy</h2>
        <fieldset class="mb-3">
            <legend class="small text-body-secondary mb-1">
                Gracze na wykresie (maks. <?= Web\ChartData::MAX_SERIES ?> naraz)
            </legend>
            <?php foreach ($table->standings as $standing): ?>
                <div class="form-check form-check-inline">
                    <input class="form-check-input js-series-toggle" type="checkbox"
                           id="series-<?= $standing->player->id ?>" value="<?= $standing->player->id ?>">
                    <label class="form-check-label" for="series-<?= $standing->player->id ?>"><?= e($standing->player->name) ?></label>
                </div>
            <?php endforeach; ?>
        </fieldset>
        <div class="chart-box">
            <canvas id="elo-chart" role="img"
                    aria-label="Wykres zmian rankingu wybranych graczy w sezonie. Te same dane są w tabeli i historii meczów powyżej."></canvas>
        </div>
        <script type="application/json" id="elo-chart-data"><?= json_for_html($chart) ?></script>
    </section>
<?php endif; ?>
