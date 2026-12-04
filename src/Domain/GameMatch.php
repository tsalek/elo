<?php

declare(strict_types=1);

namespace Domain;

final class GameMatch
{
    public function __construct(
        public readonly int $id,
        public readonly int $seasonId,
        public readonly int $winnerId,
        public readonly int $loserId,
        public readonly \DateTimeImmutable $playedAt,
    ) {
        if ($winnerId === $loserId) {
            throw new \InvalidArgumentException('A player cannot play against themselves.');
        }
    }
}
