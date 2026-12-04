<?php

declare(strict_types=1);

namespace Infrastructure;

use Application\TransactionRunner;

final class Database implements TransactionRunner
{
    /**
     * Kolejne zmiany schematu. Baza zapamiętuje numer ostatniej wykonanej (PRAGMA user_version);
     * nowe zmiany dopisuje się na końcu, nigdy nie edytuje się istniejących.
     */
    public const MIGRATIONS = [
        1 => <<<'SQL'
        CREATE TABLE players (
            id         INTEGER PRIMARY KEY,
            name       TEXT    NOT NULL,
            name_key   TEXT    NOT NULL UNIQUE,
            created_at TEXT    NOT NULL
        );

        CREATE TABLE seasons (
            id         INTEGER PRIMARY KEY,
            name       TEXT    NOT NULL,
            started_at TEXT    NOT NULL,
            ended_at   TEXT    NULL
        );

        CREATE UNIQUE INDEX seasons_single_active ON seasons ((ended_at IS NULL)) WHERE ended_at IS NULL;

        CREATE TABLE season_start_ratings (
            season_id INTEGER NOT NULL REFERENCES seasons (id),
            player_id INTEGER NOT NULL REFERENCES players (id),
            rating    INTEGER NOT NULL,
            PRIMARY KEY (season_id, player_id)
        );

        CREATE TABLE matches (
            id        INTEGER PRIMARY KEY,
            season_id INTEGER NOT NULL REFERENCES seasons (id),
            winner_id INTEGER NOT NULL REFERENCES players (id),
            loser_id  INTEGER NOT NULL REFERENCES players (id),
            played_at TEXT    NOT NULL,
            CHECK (winner_id <> loser_id)
        );

        CREATE INDEX matches_by_season ON matches (season_id, id);

        CREATE TABLE login_attempts (
            ip           TEXT    NOT NULL,
            attempted_at INTEGER NOT NULL
        );

        CREATE INDEX login_attempts_by_ip ON login_attempts (ip, attempted_at);
        SQL,
        // Ukryty gracz nie występuje w rankingu ani w formularzach, ale jego mecze zostają w historii.
        2 => 'ALTER TABLE players ADD COLUMN hidden_at TEXT NULL',
        // Sekrety aplikacji, np. klucz do podpisywania ciasteczka dostępu.
        3 => 'CREATE TABLE settings (name TEXT PRIMARY KEY, value TEXT NOT NULL)',
    ];

    public const SCHEMA_VERSION = 3;

    private int $transactionDepth = 0;

    public function __construct(public readonly \PDO $pdo)
    {
        $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(\PDO::ATTR_DEFAULT_FETCH_MODE, \PDO::FETCH_ASSOC);
        $pdo->exec('PRAGMA foreign_keys = ON');
    }

    public static function open(string $path): self
    {
        $dir = dirname($path);
        if (!is_dir($dir) && !@mkdir($dir, 0770, true) && !is_dir($dir)) {
            throw new \RuntimeException(sprintf('Nie można utworzyć katalogu na dane: %s', $dir));
        }
        if (!is_writable($dir)) {
            throw new \RuntimeException(sprintf('Katalog na dane musi być zapisywalny przez serwer WWW: %s', $dir));
        }

        // Czekaj do 5 s, gdy inna transakcja trzyma blokadę zapisu.
        return new self(new \PDO('sqlite:' . $path, null, null, [\PDO::ATTR_TIMEOUT => 5]));
    }

    public static function inMemory(): self
    {
        return new self(new \PDO('sqlite::memory:'));
    }

    public function transactional(callable $operation): mixed
    {
        if ($this->transactionDepth > 0) {
            return $operation();
        }

        // IMMEDIATE od razu bierze blokadę zapisu, więc dwa równoległe żądania
        // nie przeplatają odczytu i zapisu.
        $this->pdo->exec('BEGIN IMMEDIATE');
        $this->transactionDepth++;
        try {
            $result = $operation();
            $this->pdo->exec('COMMIT');

            return $result;
        } catch (\Throwable $e) {
            $this->pdo->exec('ROLLBACK');
            throw $e;
        } finally {
            $this->transactionDepth--;
        }
    }

    /**
     * Doprowadza schemat do aktualnej wersji. Dla nowej bazy $seed wykonuje się
     * w tej samej transakcji zaraz po utworzeniu tabel (np. import starych danych);
     * jeśli rzuci wyjątek, baza zostaje bez zmian i następne żądanie spróbuje ponownie.
     *
     * @param callable(): void $seed
     */
    public function migrate(callable $seed): void
    {
        if ($this->schemaVersion() >= self::SCHEMA_VERSION) {
            return;
        }

        $this->transactional(function () use ($seed): void {
            // Ponowne sprawdzenie pod blokadą: równoległe żądanie mogło już zaktualizować schemat.
            $version = $this->schemaVersion();
            foreach (self::MIGRATIONS as $target => $sql) {
                if ($target > $version) {
                    $this->pdo->exec($sql);
                }
            }
            if ($version === 0) {
                $seed();
            }
            $this->pdo->exec('PRAGMA user_version = ' . self::SCHEMA_VERSION);
        });
    }

    private function schemaVersion(): int
    {
        $statement = $this->pdo->query('PRAGMA user_version');

        return $statement === false ? 0 : (int) $statement->fetchColumn();
    }
}
