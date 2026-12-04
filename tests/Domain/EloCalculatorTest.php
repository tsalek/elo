<?php

declare(strict_types=1);

namespace Tests\Domain;

use Domain\EloCalculator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class EloCalculatorTest extends TestCase
{
    public function testEqualRatingsExchangeHalfOfK(): void
    {
        self::assertSame(20, (new EloCalculator())->delta(1300, 1300));
    }

    /** @return iterable<string, array{int, int, int}> */
    public static function knownResults(): iterable
    {
        yield 'faworyt wygrywa' => [1400, 1300, 14];
        yield 'niespodzianka' => [1300, 1400, 26];
        yield 'duża różnica' => [1800, 1000, 0];
        yield 'duża niespodzianka' => [1000, 1800, 40];
    }

    #[DataProvider('knownResults')]
    public function testKnownResults(int $winner, int $loser, int $expected): void
    {
        self::assertSame($expected, (new EloCalculator())->delta($winner, $loser));
    }

    public function testUnderdogGainsMoreThanFavourite(): void
    {
        $elo = new EloCalculator();

        self::assertGreaterThan($elo->delta(1400, 1300), $elo->delta(1300, 1400));
    }

    public function testKFactorScalesDelta(): void
    {
        self::assertSame(10, (new EloCalculator(20))->delta(1300, 1300));
    }

    public function testRejectsNonPositiveKFactor(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new EloCalculator(0);
    }
}
