<?php

declare(strict_types=1);

namespace Tests\Domain;

use Domain\EloCalculator;
use Domain\GameMatch;
use Domain\Player;
use Domain\RatingReplay;
use PHPUnit\Framework\TestCase;

final class RatingReplayTest extends TestCase
{
    private Player $ala;

    private Player $bartek;

    private Player $celina;

    protected function setUp(): void
    {
        $this->ala = new Player(1, 'Ala');
        $this->bartek = new Player(2, 'Bartek');
        $this->celina = new Player(3, 'Celina');
    }

    private static function match(int $id, int $winner, int $loser): GameMatch
    {
        return new GameMatch($id, 1, $winner, $loser, new \DateTimeImmutable('2025-01-01 12:00:00'));
    }

    public function testPlayersWithoutMatchesKeepInitialRating(): void
    {
        $table = (new RatingReplay())->run([$this->ala, $this->bartek], []);

        foreach ($table->standings as $standing) {
            self::assertSame(EloCalculator::INITIAL_RATING, $standing->rating);
            self::assertSame(0, $standing->played);
            self::assertTrue($standing->isProvisional());
        }
    }

    public function testReplaysMatchesInOrderAndKeepsTotalConstant(): void
    {
        $table = (new RatingReplay())->run(
            [$this->ala, $this->bartek, $this->celina],
            [self::match(1, 1, 2), self::match(2, 1, 3), self::match(3, 3, 2)],
        );

        // Ala wygrywa z Bartkiem przy równych rankingach: +20.
        self::assertSame(20, $table->matches[0]->delta);
        self::assertSame(1320, $table->matches[0]->winnerAfter());
        self::assertSame(1280, $table->matches[0]->loserAfter());
        // Drugi mecz liczy się od rankingu Ali po pierwszym.
        self::assertSame(1320, $table->matches[1]->winnerBefore);

        $total = array_sum(array_map(static fn ($s): int => $s->rating, $table->standings));
        self::assertSame(3 * EloCalculator::INITIAL_RATING, $total);

        self::assertSame(['Ala', 'Celina', 'Bartek'], array_map(static fn ($s): string => $s->player->name, $table->standings));
        $ala = $table->standingOf(1);
        self::assertNotNull($ala);
        self::assertSame(2, $ala->played);
        self::assertSame(2, $ala->wins);
        self::assertSame(100.0, $ala->winRate());
        self::assertSame($ala->rating, $ala->peakRating);
    }

    public function testUsesStartRatings(): void
    {
        $table = (new RatingReplay())->run([$this->ala, $this->bartek], [self::match(1, 2, 1)], [1 => 1500, 2 => 1300]);

        self::assertSame(1500, $table->matches[0]->loserBefore);
        self::assertSame(1300, $table->matches[0]->winnerBefore);
        $ala = $table->standingOf(1);
        self::assertNotNull($ala);
        self::assertSame(1500, $ala->peakRating);
        self::assertSame(1500, $ala->startRating);
    }

    public function testHeadToHeadAndPlayerMatches(): void
    {
        $table = (new RatingReplay())->run(
            [$this->ala, $this->bartek, $this->celina],
            [self::match(1, 1, 2), self::match(2, 2, 1), self::match(3, 1, 2), self::match(4, 3, 1)],
        );

        $h2h = $table->headToHead(1);
        self::assertCount(2, $h2h);
        self::assertSame('Bartek', $h2h[0]->opponent->name);
        self::assertSame(3, $h2h[0]->played);
        self::assertSame(2, $h2h[0]->wins);
        self::assertSame(1, $h2h[0]->losses());
        self::assertSame(
            $table->matches[0]->delta - $table->matches[1]->delta + $table->matches[2]->delta,
            $h2h[0]->pointsBalance,
        );

        $matches = $table->matchesOf(1);
        self::assertSame([4, 3, 2, 1], array_map(static fn ($m): int => $m->match->id, $matches));
        self::assertSame([4, 3], array_map(static fn ($m): int => $m->match->id, $table->latestMatches(2)));
    }

    public function testWithoutInactivePlayers(): void
    {
        $table = (new RatingReplay())->run([$this->ala, $this->bartek, $this->celina], [self::match(1, 1, 2)]);

        $active = $table->withoutInactivePlayers();
        self::assertCount(2, $active->standings);
        self::assertNull($active->standingOf(3));
    }
}
