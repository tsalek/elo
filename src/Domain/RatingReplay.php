<?php

declare(strict_types=1);

namespace Domain;

/**
 * Wylicza rankingi, odtwarzając mecze sezonu od rankingów startowych.
 * Dzięki temu usunięcie meczu albo zmiana współczynnika K zawsze daje spójny wynik.
 */
final class RatingReplay
{
    public function __construct(private readonly EloCalculator $elo = new EloCalculator())
    {
    }

    /**
     * @param list<Player> $players
     * @param list<GameMatch> $matches chronologicznie
     * @param array<int, int> $startRatings id gracza => ranking startowy
     */
    public function run(array $players, array $matches, array $startRatings = []): SeasonTable
    {
        $startOf = static fn (int $id): int => $startRatings[$id] ?? EloCalculator::INITIAL_RATING;

        /** @var array<int, int> $rating */
        $rating = [];
        /** @var array<int, int> $peak */
        $peak = [];
        /** @var array<int, int> $played */
        $played = [];
        /** @var array<int, int> $wins */
        $wins = [];
        $rated = [];

        foreach ($matches as $match) {
            $winner = $match->winnerId;
            $loser = $match->loserId;
            $winnerBefore = $rating[$winner] ?? $startOf($winner);
            $loserBefore = $rating[$loser] ?? $startOf($loser);
            $delta = $this->elo->delta($winnerBefore, $loserBefore);

            $rated[] = new RatedMatch($match, $winnerBefore, $loserBefore, $delta);

            $rating[$winner] = $winnerBefore + $delta;
            $rating[$loser] = $loserBefore - $delta;
            $peak[$winner] = max($peak[$winner] ?? $winnerBefore, $rating[$winner]);
            $peak[$loser] ??= $loserBefore;
            $played[$winner] = ($played[$winner] ?? 0) + 1;
            $played[$loser] = ($played[$loser] ?? 0) + 1;
            $wins[$winner] = ($wins[$winner] ?? 0) + 1;
        }

        $standings = [];
        foreach ($players as $player) {
            $id = $player->id;
            $standings[] = new PlayerStanding(
                $player,
                $startOf($id),
                $rating[$id] ?? $startOf($id),
                $peak[$id] ?? $startOf($id),
                $played[$id] ?? 0,
                $wins[$id] ?? 0,
            );
        }
        usort(
            $standings,
            static fn (PlayerStanding $a, PlayerStanding $b): int => ($b->rating <=> $a->rating)
                ?: Names::compare($a->player->name, $b->player->name),
        );

        return new SeasonTable($standings, $rated);
    }
}
