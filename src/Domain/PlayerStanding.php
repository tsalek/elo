<?php

declare(strict_types=1);

namespace Domain;

final class PlayerStanding
{
    /** Poniżej tej liczby meczów w sezonie ranking gracza jest oznaczany jako niepewny. */
    public const PROVISIONAL_GAMES = 5;

    public function __construct(
        public readonly Player $player,
        public readonly int $startRating,
        public readonly int $rating,
        public readonly int $peakRating,
        public readonly int $played,
        public readonly int $wins,
    ) {
    }

    public function losses(): int
    {
        return $this->played - $this->wins;
    }

    /** Procent wygranych, 0–100, z dokładnością do 0,1. */
    public function winRate(): float
    {
        return $this->played > 0 ? round(100 * $this->wins / $this->played, 1) : 0.0;
    }

    public function rank(): Rank
    {
        return Rank::fromRating($this->rating);
    }

    public function isProvisional(): bool
    {
        return $this->played < self::PROVISIONAL_GAMES;
    }
}
