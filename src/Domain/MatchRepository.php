<?php

declare(strict_types=1);

namespace Domain;

interface MatchRepository
{
    /** @return list<GameMatch> chronologicznie */
    public function forSeason(int $seasonId): array;

    public function get(int $id): ?GameMatch;

    public function add(int $seasonId, int $winnerId, int $loserId, \DateTimeImmutable $playedAt): GameMatch;

    public function delete(int $id): void;
}
