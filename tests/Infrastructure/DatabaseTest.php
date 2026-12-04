<?php

declare(strict_types=1);

namespace Tests\Infrastructure;

use Infrastructure\Database;
use Infrastructure\SqlitePlayerRepository;
use PHPUnit\Framework\TestCase;

final class DatabaseTest extends TestCase
{
    public function testNewDatabaseGetsLatestSchemaAndSeed(): void
    {
        $db = Database::inMemory();
        $seeded = 0;

        $db->migrate(function () use (&$seeded): void {
            $seeded++;
        });
        $db->migrate(function () use (&$seeded): void {
            $seeded++;
        });

        self::assertSame(1, $seeded);
        self::assertSame(Database::SCHEMA_VERSION, $this->version($db));
    }

    public function testUpgradesExistingDatabaseWithoutSeeding(): void
    {
        $db = Database::inMemory();
        $db->pdo->exec(Database::MIGRATIONS[1]);
        $db->pdo->exec('PRAGMA user_version = 1');
        $db->pdo->exec("INSERT INTO players (name, name_key, created_at) VALUES ('Ala', 'ala', '2025-01-01 12:00:00')");

        $db->migrate(static fn () => self::fail('Existing database must not be seeded again.'));

        self::assertSame(Database::SCHEMA_VERSION, $this->version($db));
        $players = (new SqlitePlayerRepository($db->pdo))->all();
        self::assertCount(1, $players);
        self::assertFalse($players[0]->hidden);
    }

    private function version(Database $db): int
    {
        $statement = $db->pdo->query('PRAGMA user_version');
        self::assertNotFalse($statement);

        return (int) $statement->fetchColumn();
    }
}
