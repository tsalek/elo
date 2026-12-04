<?php

declare(strict_types=1);

namespace Domain;

interface PlayerRepository
{
    /** @return list<Player> */
    public function all(): array;

    public function get(int $id): ?Player;

    public function findByName(PlayerName $name): ?Player;

    public function add(PlayerName $name, \DateTimeImmutable $createdAt): Player;

    public function setHidden(int $id, bool $hidden, \DateTimeImmutable $at): void;
}
