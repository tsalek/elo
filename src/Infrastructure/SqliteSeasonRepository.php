<?php

declare(strict_types=1);

namespace Infrastructure;

use Domain\Season;
use Domain\SeasonRepository;

final class SqliteSeasonRepository implements SeasonRepository
{
    private const COLUMNS = 'id, name, started_at, ended_at';

    public function __construct(private readonly \PDO $pdo)
    {
    }

    public function all(): array
    {
        $statement = $this->pdo->prepare('SELECT ' . self::COLUMNS . ' FROM seasons ORDER BY id DESC');
        $statement->execute();

        return array_values(array_map(self::hydrate(...), $statement->fetchAll()));
    }

    public function get(int $id): ?Season
    {
        $statement = $this->pdo->prepare('SELECT ' . self::COLUMNS . ' FROM seasons WHERE id = ?');
        $statement->execute([$id]);
        $row = $statement->fetch();

        return is_array($row) ? self::hydrate($row) : null;
    }

    public function active(): Season
    {
        $statement = $this->pdo->prepare('SELECT ' . self::COLUMNS . ' FROM seasons WHERE ended_at IS NULL');
        $statement->execute();
        $row = $statement->fetch();
        if (!is_array($row)) {
            throw new \LogicException('There is no active season.');
        }

        return self::hydrate($row);
    }

    public function start(string $name, \DateTimeImmutable $startedAt): Season
    {
        $statement = $this->pdo->prepare('INSERT INTO seasons (name, started_at) VALUES (?, ?)');
        $statement->execute([$name, SqlDate::format($startedAt)]);

        return new Season((int) $this->pdo->lastInsertId(), $name, $startedAt);
    }

    public function end(int $id, \DateTimeImmutable $endedAt): void
    {
        $this->pdo->prepare('UPDATE seasons SET ended_at = ? WHERE id = ?')
            ->execute([SqlDate::format($endedAt), $id]);
    }

    public function startRatings(int $seasonId): array
    {
        $statement = $this->pdo->prepare('SELECT player_id, rating FROM season_start_ratings WHERE season_id = ?');
        $statement->execute([$seasonId]);

        $ratings = [];
        foreach ($statement->fetchAll() as $row) {
            $ratings[(int) $row['player_id']] = (int) $row['rating'];
        }

        return $ratings;
    }

    public function setStartRating(int $seasonId, int $playerId, int $rating): void
    {
        $this->pdo->prepare(
            'INSERT INTO season_start_ratings (season_id, player_id, rating) VALUES (?, ?, ?)
             ON CONFLICT (season_id, player_id) DO UPDATE SET rating = excluded.rating',
        )->execute([$seasonId, $playerId, $rating]);
    }

    /** @param array<string, mixed> $row */
    private static function hydrate(array $row): Season
    {
        return new Season(
            (int) $row['id'],
            (string) $row['name'],
            SqlDate::parse((string) $row['started_at']),
            SqlDate::parseNullable($row['ended_at']),
        );
    }
}
