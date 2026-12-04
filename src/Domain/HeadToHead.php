<?php

declare(strict_types=1);

namespace Domain;

/**
 * Bilans gracza przeciwko jednemu rywalowi w sezonie.
 */
final class HeadToHead
{
    public function __construct(
        public readonly Player $opponent,
        public readonly int $played,
        public readonly int $wins,
        public readonly int $pointsBalance,
    ) {
    }

    public function losses(): int
    {
        return $this->played - $this->wins;
    }
}
