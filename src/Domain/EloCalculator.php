<?php

declare(strict_types=1);

namespace Domain;

final class EloCalculator
{
    public const INITIAL_RATING = 1300;

    public const DEFAULT_K_FACTOR = 40;

    public function __construct(private readonly int $kFactor = self::DEFAULT_K_FACTOR)
    {
        if ($kFactor <= 0) {
            throw new \InvalidArgumentException('K-factor must be positive.');
        }
    }

    public function kFactor(): int
    {
        return $this->kFactor;
    }

    /**
     * Punkty, które zyskuje zwycięzca i traci przegrany. Jedna zaokrąglona
     * wartość dla obu stron sprawia, że suma rankingów się nie zmienia.
     */
    public function delta(int $winnerRating, int $loserRating): int
    {
        $expectedWin = 1 / (1 + 10 ** (($loserRating - $winnerRating) / 400));

        return (int) round($this->kFactor * (1 - $expectedWin));
    }
}
