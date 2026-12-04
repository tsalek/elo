<?php

declare(strict_types=1);

namespace Infrastructure;

use Domain\Player;
use Domain\PlayerName;
use Domain\PlayerRepository;

final class SqlitePlayerRepository implements PlayerRepository
{
    private const COLUMNS = 'id, name, hidden_at IS NOT NULL AS hidden';

    public function __construct(private readonly \PDO $pdo)
    {
    }

    public function all(): array
    {
        $statement = $this->pdo->prepare('SELECT ' . self::COLUMNS . ' FROM players ORDER BY id');
        $statement->execute();

        return array_values(array_map(self::hydrate(...), $statement->fetchAll()));
    }

    public function get(int $id): ?Player
    {
        $statement = $this->pdo->prepare('SELECT ' . self::COLUMNS . ' FROM players WHERE id = ?');
        $statement->execute([$id]);
        $row = $statement->fetch();

        return is_array($row) ? self::hydrate($row) : null;
    }

    public function findByName(PlayerName $name): ?Player
    {
        $statement = $this->pdo->prepare('SELECT ' . self::COLUMNS . ' FROM players WHERE name_key = ?');
        $statement->execute([$name->key()]);
        $row = $statement->fetch();

        return is_array($row) ? self::hydrate($row) : null;
    }

    public function add(PlayerName $name, \DateTimeImmutable $createdAt): Player
    {
        $statement = $this->pdo->prepare('INSERT INTO players (name, name_key, created_at) VALUES (?, ?, ?)');
        $statement->execute([$name->value, $name->key(), SqlDate::format($createdAt)]);

        return new Player((int) $this->pdo->lastInsertId(), $name->value);
    }

    public function setHidden(int $id, bool $hidden, \DateTimeImmutable $at): void
    {
        $this->pdo->prepare('UPDATE players SET hidden_at = ? WHERE id = ?')
            ->execute([$hidden ? SqlDate::format($at) : null, $id]);
    }

    /** @param array<string, mixed> $row */
    private static function hydrate(array $row): Player
    {
        return new Player((int) $row['id'], (string) $row['name'], (bool) $row['hidden']);
    }
}
