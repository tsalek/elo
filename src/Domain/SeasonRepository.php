<?php

declare(strict_types=1);

namespace Domain;

interface SeasonRepository
{
    /** @return list<Season> od najnowszego */
    public function all(): array;

    public function get(int $id): ?Season;

    /** Trwający sezon; zawsze istnieje dokładnie jeden. */
    public function active(): Season;

    public function start(string $name, \DateTimeImmutable $startedAt): Season;

    public function end(int $id, \DateTimeImmutable $endedAt): void;

    /**
     * Rankingi graczy na początku sezonu. Gracz, którego tu nie ma,
     * zaczyna od EloCalculator::INITIAL_RATING.
     *
     * @return array<int, int> id gracza => ranking
     */
    public function startRatings(int $seasonId): array;

    public function setStartRating(int $seasonId, int $playerId, int $rating): void;
}
