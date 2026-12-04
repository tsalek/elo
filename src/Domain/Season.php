<?php

declare(strict_types=1);

namespace Domain;

final class Season
{
    public const MAX_NAME_LENGTH = 60;

    public function __construct(
        public readonly int $id,
        public readonly string $name,
        public readonly \DateTimeImmutable $startedAt,
        public readonly ?\DateTimeImmutable $endedAt = null,
    ) {
    }

    public function isActive(): bool
    {
        return $this->endedAt === null;
    }
}
