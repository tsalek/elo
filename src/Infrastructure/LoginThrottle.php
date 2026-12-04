<?php

declare(strict_types=1);

namespace Infrastructure;

/**
 * Ogranicza liczbę nieudanych logowań z jednego adresu IP.
 */
final class LoginThrottle
{
    public const MAX_FAILURES = 5;

    public const WINDOW_SECONDS = 15 * 60;

    /** @var \Closure(): int */
    private readonly \Closure $clock;

    /** @param (\Closure(): int)|null $clock */
    public function __construct(private readonly \PDO $pdo, ?\Closure $clock = null)
    {
        $this->clock = $clock ?? static fn (): int => time();
    }

    public function isBlocked(string $ip): bool
    {
        $statement = $this->pdo->prepare('SELECT COUNT(*) FROM login_attempts WHERE ip = ? AND attempted_at > ?');
        $statement->execute([$ip, $this->windowStart()]);

        return (int) $statement->fetchColumn() >= self::MAX_FAILURES;
    }

    public function recordFailure(string $ip): void
    {
        $this->pdo->prepare('DELETE FROM login_attempts WHERE attempted_at <= ?')->execute([$this->windowStart()]);
        $this->pdo->prepare('INSERT INTO login_attempts (ip, attempted_at) VALUES (?, ?)')->execute([$ip, ($this->clock)()]);
    }

    public function clear(string $ip): void
    {
        $this->pdo->prepare('DELETE FROM login_attempts WHERE ip = ?')->execute([$ip]);
    }

    private function windowStart(): int
    {
        return ($this->clock)() - self::WINDOW_SECONDS;
    }
}
