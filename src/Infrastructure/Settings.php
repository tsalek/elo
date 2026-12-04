<?php

declare(strict_types=1);

namespace Infrastructure;

final class Settings
{
    public function __construct(private readonly \PDO $pdo)
    {
    }

    /**
     * Losowy sekret o podanej nazwie, tworzony przy pierwszym użyciu i trzymany w bazie.
     */
    public function secret(string $name): string
    {
        $value = $this->read($name);
        if ($value === null) {
            $this->pdo->prepare('INSERT OR IGNORE INTO settings (name, value) VALUES (?, ?)')
                ->execute([$name, bin2hex(random_bytes(32))]);
            $value = $this->read($name) ?? throw new \LogicException(sprintf('Secret "%s" was not stored.', $name));
        }

        return $value;
    }

    private function read(string $name): ?string
    {
        $statement = $this->pdo->prepare('SELECT value FROM settings WHERE name = ?');
        $statement->execute([$name]);
        $value = $statement->fetchColumn();

        return is_string($value) ? $value : null;
    }
}
