<?php

declare(strict_types=1);

namespace Web;

use Domain\RatedMatch;
use Domain\SeasonTable;

/**
 * Dane dla wykresu historii rankingu (assets/app.js). Punkt 0 to początek sezonu,
 * każdy kolejny to stan po meczu.
 *
 * @phpstan-type Series array{id: int, name: string, data: list<int>, selected: bool}
 * @phpstan-type Chart array{labels: list<string>, titles: list<string>, series: list<Series>, maxSelected: int}
 */
final class ChartData
{
    /** Tyle jest kolorów w palecie wykresu; więcej linii naraz byłoby nieczytelne. */
    public const MAX_SERIES = 8;

    /**
     * Wszyscy gracze sezonu na wspólnej osi meczów.
     *
     * @param list<int> $selectedPlayerIds gracze zaznaczeni po wczytaniu strony
     * @return Chart
     */
    public static function forSeason(SeasonTable $table, array $selectedPlayerIds): array
    {
        $current = [];
        $series = [];
        foreach ($table->standings as $standing) {
            $current[$standing->player->id] = $standing->startRating;
            $series[$standing->player->id] = [$standing->startRating];
        }

        $labels = ['Start'];
        $titles = ['Początek sezonu'];
        foreach ($table->matches as $index => $rated) {
            $labels[] = $rated->match->playedAt->format('d.m');
            $titles[] = self::title($table, $rated, $index + 1);
            $current[$rated->match->winnerId] = $rated->winnerAfter();
            $current[$rated->match->loserId] = $rated->loserAfter();
            foreach ($series as $playerId => $points) {
                $series[$playerId][] = $current[$playerId];
            }
        }

        $result = [];
        foreach ($table->standings as $standing) {
            $id = $standing->player->id;
            $result[] = [
                'id' => $id,
                'name' => $standing->player->name,
                'data' => $series[$id],
                'selected' => in_array($id, $selectedPlayerIds, true),
            ];
        }

        return ['labels' => $labels, 'titles' => $titles, 'series' => $result, 'maxSelected' => self::MAX_SERIES];
    }

    /**
     * Jeden gracz; oś to tylko jego mecze.
     *
     * @return Chart|null null, gdy gracz nie ma meczów w sezonie
     */
    public static function forPlayer(SeasonTable $table, int $playerId): ?array
    {
        $standing = $table->standingOf($playerId);
        $matches = array_reverse($table->matchesOf($playerId));
        if ($standing === null || $matches === []) {
            return null;
        }

        $labels = ['Start'];
        $titles = ['Początek sezonu'];
        $data = [$standing->startRating];
        foreach ($matches as $index => $rated) {
            $labels[] = $rated->match->playedAt->format('d.m');
            $titles[] = self::title($table, $rated, $index + 1);
            $data[] = $rated->ratingAfterFor($playerId);
        }

        return [
            'labels' => $labels,
            'titles' => $titles,
            'series' => [['id' => $playerId, 'name' => $standing->player->name, 'data' => $data, 'selected' => true]],
            'maxSelected' => 1,
        ];
    }

    private static function title(SeasonTable $table, RatedMatch $rated, int $number): string
    {
        return sprintf(
            'Mecz %d · %s · %s pokonał %s',
            $number,
            format_datetime($rated->match->playedAt),
            $table->playerName($rated->match->winnerId),
            $table->playerName($rated->match->loserId),
        );
    }
}
