<?php

declare(strict_types=1);

namespace Tests\Support;

use Infrastructure\Database;
use Infrastructure\SqliteMatchRepository;
use Infrastructure\SqlitePlayerRepository;
use Infrastructure\SqliteSeasonRepository;

/**
 * Baza SQLite w pamięci ze schematem aplikacji.
 */
final class TestDatabase
{
    public readonly SqlitePlayerRepository $players;

    public readonly SqliteMatchRepository $matches;

    public readonly SqliteSeasonRepository $seasons;

    /** @param (callable(self): void)|null $seed domyślnie tworzy pierwszy sezon */
    public function __construct(public readonly Database $db = new Database(new \PDO('sqlite::memory:')), ?callable $seed = null)
    {
        $this->players = new SqlitePlayerRepository($db->pdo);
        $this->matches = new SqliteMatchRepository($db->pdo);
        $this->seasons = new SqliteSeasonRepository($db->pdo);

        $db->migrate(function () use ($seed): void {
            if ($seed !== null) {
                $seed($this);
            } else {
                $this->seasons->start('Sezon 1', new \DateTimeImmutable('2025-01-01 12:00:00'));
            }
        });
    }
}
