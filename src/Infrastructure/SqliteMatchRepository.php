<?php

declare(strict_types=1);

namespace Infrastructure;

use Domain\GameMatch;
use Domain\MatchRepository;

final class SqliteMatchRepository implements MatchRepository
{
    private const COLUMNS = 'id, season_id, winner_id, loser_id, played_at';

    public function __construct(private readonly \PDO $pdo)
    {
    }

    public function forSeason(int $seasonId): array
    {
        // Kolejność zapisu (id) jest kolejnością, w jakiej liczy się ranking.
        $statement = $this->pdo->prepare('SELECT ' . self::COLUMNS . ' FROM matches WHERE season_id = ? ORDER BY id');
        $statement->execute([$seasonId]);

        return array_values(array_map(self::hydrate(...), $statement->fetchAll()));
    }

    public function get(int $id): ?GameMatch
    {
        $statement = $this->pdo->prepare('SELECT ' . self::COLUMNS . ' FROM matches WHERE id = ?');
        $statement->execute([$id]);
        $row = $statement->fetch();

        return is_array($row) ? self::hydrate($row) : null;
    }

    public function add(int $seasonId, int $winnerId, int $loserId, \DateTimeImmutable $playedAt): GameMatch
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO matches (season_id, winner_id, loser_id, played_at) VALUES (?, ?, ?, ?)',
        );
        $statement->execute([$seasonId, $winnerId, $loserId, SqlDate::format($playedAt)]);

        return new GameMatch((int) $this->pdo->lastInsertId(), $seasonId, $winnerId, $loserId, $playedAt);
    }

    public function delete(int $id): void
    {
        $this->pdo->prepare('DELETE FROM matches WHERE id = ?')->execute([$id]);
    }

    /** @param array<string, mixed> $row */
    private static function hydrate(array $row): GameMatch
    {
        return new GameMatch(
            (int) $row['id'],
            (int) $row['season_id'],
            (int) $row['winner_id'],
            (int) $row['loser_id'],
            SqlDate::parse((string) $row['played_at']),
        );
    }
}
