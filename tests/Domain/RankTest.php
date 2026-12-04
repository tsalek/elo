<?php

declare(strict_types=1);

namespace Tests\Domain;

use Domain\Rank;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RankTest extends TestCase
{
    /** @return iterable<array{int, Rank}> */
    public static function thresholds(): iterable
    {
        yield [2000, Rank::Imperatory];
        yield [1801, Rank::Imperatory];
        yield [1800, Rank::Cesarzowie];
        yield [1501, Rank::Krole];
        yield [1401, Rank::Magiki];
        yield [1301, Rank::Miszcze];
        yield [1300, Rank::Leszcze];
        yield [1101, Rank::Olaboga];
        yield [1001, Rank::Lamusy];
        yield [1000, Rank::Andrzeje];
        yield [500, Rank::Andrzeje];
    }

    #[DataProvider('thresholds')]
    public function testFromRating(int $rating, Rank $expected): void
    {
        self::assertSame($expected, Rank::fromRating($rating));
    }

    public function testEveryRankHasLabelAndBadge(): void
    {
        foreach (Rank::cases() as $rank) {
            self::assertStringContainsString($rank->value, $rank->label());
            self::assertStringStartsWith('bg-', $rank->badgeClass());
        }
    }
}
