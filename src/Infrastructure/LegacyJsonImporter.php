<?php

declare(strict_types=1);

namespace Infrastructure;

use Domain\EloCalculator;
use Domain\MatchRepository;
use Domain\PlayerName;
use Domain\PlayerRepository;
use Domain\SeasonRepository;

/**
 * Jednorazowy import danych z plików players.json / matches.json zapisywanych przez starą wersję aplikacji.
 *
 * Log meczów w tych plikach nie musi zaczynać się od czystej karty (starsze wpisy mogły zostać usunięte),
 * dlatego ranking każdego gracza sprzed jego pierwszego meczu w logu jest wyliczany z zapisanych
 * rankingów po meczu. Import kończy się błędem, jeśli odtworzona historia nie daje dokładnie
 * tych samych rankingów, które są zapisane w plikach.
 *
 * Gracze, którzy mają mecze, ale zostali usunięci z players.json, są importowani jako ukryci:
 * nie ma ich w rankingu, ale ich mecze zostają w historii i liczą się rywalom.
 *
 * @phpstan-type LegacyMatch array{winner: string, loser: string, date: \DateTimeImmutable, winnerAfter: int, loserAfter: int}
 */
final class LegacyJsonImporter
{
    public const SEASON_NAME = 'Sezon 1';

    public function __construct(
        private readonly PlayerRepository $players,
        private readonly MatchRepository $matches,
        private readonly SeasonRepository $seasons,
        private readonly EloCalculator $elo = new EloCalculator(),
    ) {
    }

    /**
     * @return bool true, jeśli znaleziono stare dane i je zaimportowano
     */
    public function import(string $playersFile, string $matchesFile, \DateTimeImmutable $now): bool
    {
        $legacyPlayers = self::readJsonList($playersFile);
        $legacyMatches = self::readJsonList($matchesFile);
        if ($legacyPlayers === [] && $legacyMatches === []) {
            return false;
        }

        /** @var array<string, int> $storedRatings */
        $storedRatings = [];
        foreach ($legacyPlayers as $row) {
            $storedRatings[self::string($row, 'name')] = self::int($row, 'rating');
        }

        $matches = array_map(static fn (array $row): array => [
            'winner' => self::string($row, 'winner'),
            'loser' => self::string($row, 'loser'),
            'date' => SqlDate::parse(self::string($row, 'date')),
            'winnerAfter' => self::int($row, 'winner_rating'),
            'loserAfter' => self::int($row, 'loser_rating'),
        ], $legacyMatches);

        [$startRatings, $finalRatings] = $this->replayLog($matches);

        foreach ($storedRatings as $name => $rating) {
            $startRatings[$name] ??= $rating;
            $final = $finalRatings[$name] ?? $startRatings[$name];
            if ($final !== $rating) {
                throw new \UnexpectedValueException(sprintf(
                    'Import przerwany: ranking gracza „%s” w players.json (%d) nie zgadza się z historią meczów (%d).',
                    $name,
                    $rating,
                    $final,
                ));
            }
        }

        // Kolejność jak w players.json, potem gracze występujący tylko w meczach.
        $names = array_keys($storedRatings + $startRatings);
        $season = $this->seasons->start(self::SEASON_NAME, $matches[0]['date'] ?? $now);

        $ids = [];
        foreach ($names as $name) {
            $name = (string) $name;
            $player = $this->players->add(PlayerName::fromInput($name), $now);
            $ids[$name] = $player->id;
            $this->seasons->setStartRating($season->id, $player->id, $startRatings[$name]);
            if (!array_key_exists($name, $storedRatings)) {
                $this->players->setHidden($player->id, true, $now);
            }
        }
        foreach ($matches as $match) {
            $this->matches->add($season->id, $ids[$match['winner']], $ids[$match['loser']], $match['date']);
        }

        return true;
    }

    /**
     * @param list<LegacyMatch> $matches
     * @return array{array<string, int>, array<string, int>} [ranking przed pierwszym meczem, ranking po ostatnim meczu]
     */
    private function replayLog(array $matches): array
    {
        $start = [];
        $current = [];
        foreach ($matches as $index => $match) {
            $winner = $match['winner'];
            $loser = $match['loser'];
            if ($winner === $loser) {
                throw new \UnexpectedValueException(sprintf('Import przerwany: w meczu nr %d gracz gra sam ze sobą.', $index + 1));
            }

            $before = $this->solveRatingsBefore(
                $current[$winner] ?? null,
                $current[$loser] ?? null,
                $match['winnerAfter'],
                $match['loserAfter'],
            );
            if ($before === null) {
                throw new \UnexpectedValueException(sprintf(
                    'Import przerwany: mecz nr %d (%s – %s) nie zgadza się z wcześniejszymi rankingami.',
                    $index + 1,
                    $winner,
                    $loser,
                ));
            }

            $start[$winner] ??= $before[0];
            $start[$loser] ??= $before[1];
            $current[$winner] = $match['winnerAfter'];
            $current[$loser] = $match['loserAfter'];
        }

        return [$start, $current];
    }

    /**
     * Szuka rankingów sprzed meczu, z których wynikają zapisane rankingi po meczu.
     * Znane wartości (z poprzednich meczów) muszą się zgadzać.
     *
     * @return array{int, int}|null
     */
    private function solveRatingsBefore(?int $winnerBefore, ?int $loserBefore, int $winnerAfter, int $loserAfter): ?array
    {
        for ($delta = 0; $delta <= $this->elo->kFactor(); $delta++) {
            $winner = $winnerAfter - $delta;
            $loser = $loserAfter + $delta;
            if (($winnerBefore !== null && $winner !== $winnerBefore) || ($loserBefore !== null && $loser !== $loserBefore)) {
                continue;
            }
            if ($this->elo->delta($winner, $loser) === $delta) {
                return [$winner, $loser];
            }
        }

        return null;
    }

    /** @return list<array<mixed>> */
    private static function readJsonList(string $file): array
    {
        if (!is_file($file)) {
            return [];
        }
        $contents = file_get_contents($file);
        if ($contents === false) {
            throw new \RuntimeException(sprintf('Nie można odczytać pliku %s.', $file));
        }
        if (trim($contents) === '') {
            return [];
        }

        $data = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($data)) {
            throw new \UnexpectedValueException(sprintf('Plik %s nie zawiera listy.', $file));
        }

        // Stara wersja potrafiła zapisać listę jako obiekt {"4": {...}, "5": {...}}.
        $rows = [];
        foreach ($data as $row) {
            if (!is_array($row)) {
                throw new \UnexpectedValueException(sprintf('Nieprawidłowy wpis w pliku %s.', $file));
            }
            $rows[] = $row;
        }

        return $rows;
    }

    /** @param array<mixed> $row */
    private static function string(array $row, string $key): string
    {
        if (!isset($row[$key]) || !is_string($row[$key])) {
            throw new \UnexpectedValueException(sprintf('Brak pola „%s” w starych danych.', $key));
        }

        return $row[$key];
    }

    /** @param array<mixed> $row */
    private static function int(array $row, string $key): int
    {
        $value = $row[$key] ?? null;
        if (is_float($value) && floor($value) === $value) {
            $value = (int) $value;
        }
        if (!is_int($value)) {
            throw new \UnexpectedValueException(sprintf('Brak pola „%s” w starych danych.', $key));
        }

        return $value;
    }
}
