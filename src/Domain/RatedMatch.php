<?php

declare(strict_types=1);

namespace Domain;

/**
 * Mecz wraz z rankingami obu graczy przed nim i zmianą punktów.
 */
final class RatedMatch
{
    public function __construct(
        public readonly GameMatch $match,
        public readonly int $winnerBefore,
        public readonly int $loserBefore,
        public readonly int $delta,
    ) {
    }

    public function winnerAfter(): int
    {
        return $this->winnerBefore + $this->delta;
    }

    public function loserAfter(): int
    {
        return $this->loserBefore - $this->delta;
    }

    public function involves(int $playerId): bool
    {
        return $this->match->winnerId === $playerId || $this->match->loserId === $playerId;
    }

    public function isWonBy(int $playerId): bool
    {
        return $this->match->winnerId === $playerId;
    }

    public function opponentOf(int $playerId): int
    {
        return $this->isWonBy($playerId) ? $this->match->loserId : $this->match->winnerId;
    }

    /** Zmiana rankingu z perspektywy gracza: dodatnia dla zwycięzcy, ujemna dla przegranego. */
    public function deltaFor(int $playerId): int
    {
        return $this->isWonBy($playerId) ? $this->delta : -$this->delta;
    }

    public function ratingAfterFor(int $playerId): int
    {
        return $this->isWonBy($playerId) ? $this->winnerAfter() : $this->loserAfter();
    }
}
