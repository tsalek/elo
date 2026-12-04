<?php

declare(strict_types=1);

namespace Tests\Application;

use Application\RankingService;
use Domain\EloCalculator;
use Domain\ValidationException;
use PHPUnit\Framework\TestCase;
use Tests\Support\TestDatabase;

final class RankingServiceTest extends TestCase
{
    private TestDatabase $data;

    private RankingService $service;

    private \DateTimeImmutable $now;

    protected function setUp(): void
    {
        $this->data = new TestDatabase();
        $this->now = new \DateTimeImmutable('2025-06-01 18:00:00');
        $this->service = new RankingService(
            $this->data->players,
            $this->data->matches,
            $this->data->seasons,
            $this->data->db,
            clock: fn (): \DateTimeImmutable => $this->now,
        );
    }

    public function testAddsPlayerWithNormalisedName(): void
    {
        $player = $this->service->addPlayer('  Jan   Kowalski ');

        self::assertSame('Jan Kowalski', $player->name);
        self::assertSame($player->id, $this->service->player($player->id)?->id);
    }

    public function testRejectsDuplicateNameIgnoringCase(): void
    {
        $this->service->addPlayer('Tomek');

        $this->expectException(ValidationException::class);
        $this->service->addPlayer('TOMEK');
    }

    public function testRecordsMatchAndReturnsRatingChange(): void
    {
        $ala = $this->service->addPlayer('Ala');
        $bartek = $this->service->addPlayer('Bartek');

        $rated = $this->service->recordMatch($ala->id, $bartek->id);

        self::assertSame(20, $rated->delta);
        $table = $this->service->table($this->data->seasons->active());
        self::assertSame(1320, $table->standingOf($ala->id)?->rating);
        self::assertSame(1280, $table->standingOf($bartek->id)?->rating);
    }

    public function testRejectsMatchAgainstYourself(): void
    {
        $ala = $this->service->addPlayer('Ala');

        $this->expectException(ValidationException::class);
        $this->service->recordMatch($ala->id, $ala->id);
    }

    public function testRejectsUnknownPlayer(): void
    {
        $ala = $this->service->addPlayer('Ala');

        $this->expectException(ValidationException::class);
        $this->service->recordMatch($ala->id, 999);
    }

    public function testDeletingMatchRecalculatesLaterMatches(): void
    {
        $ala = $this->service->addPlayer('Ala');
        $bartek = $this->service->addPlayer('Bartek');
        $first = $this->service->recordMatch($ala->id, $bartek->id);
        $this->service->recordMatch($ala->id, $bartek->id);

        $this->service->deleteMatch($first->match->id);

        $table = $this->service->table($this->data->seasons->active());
        self::assertCount(1, $table->matches);
        self::assertSame(1320, $table->standingOf($ala->id)?->rating);
    }

    public function testNewSeasonArchivesOldOneAndResetsRatings(): void
    {
        $ala = $this->service->addPlayer('Ala');
        $bartek = $this->service->addPlayer('Bartek');
        $this->service->addPlayer('Celina');
        $oldMatch = $this->service->recordMatch($ala->id, $bartek->id);
        $oldSeason = $this->data->seasons->active();

        $newSeason = $this->service->startNewSeason('');

        self::assertSame('Sezon 2', $newSeason->name);
        self::assertTrue($newSeason->isActive());
        self::assertFalse($this->service->season($oldSeason->id)?->isActive());

        $newTable = $this->service->table($newSeason);
        self::assertCount(3, $newTable->standings);
        self::assertSame(EloCalculator::INITIAL_RATING, $newTable->standingOf($ala->id)?->rating);

        // Archiwum pokazuje tylko graczy, którzy grali, i nie pozwala usuwać meczów.
        $oldSeasonNow = $this->service->season($oldSeason->id);
        self::assertNotNull($oldSeasonNow);
        $oldTable = $this->service->table($oldSeasonNow);
        self::assertCount(2, $oldTable->standings);
        self::assertSame(1320, $oldTable->standingOf($ala->id)?->rating);

        $this->expectException(ValidationException::class);
        $this->service->deleteMatch($oldMatch->match->id);
    }

    public function testCustomSeasonNameIsValidated(): void
    {
        self::assertSame('Lato 2025', $this->service->startNewSeason('  Lato   2025 ')->name);

        $this->expectException(ValidationException::class);
        $this->service->startNewSeason(str_repeat('x', 61));
    }

    public function testSeasonsAreListedNewestFirst(): void
    {
        $this->service->startNewSeason('Drugi');

        self::assertSame(['Drugi', 'Sezon 1'], array_map(static fn ($s): string => $s->name, $this->service->seasons()));
        self::assertNull($this->service->season(999));
    }

    public function testHiddenPlayerLeavesRankingButKeepsMatches(): void
    {
        $ala = $this->service->addPlayer('Ala');
        $bartek = $this->service->addPlayer('Bartek');
        $celina = $this->service->addPlayer('Celina');
        $this->service->recordMatch($bartek->id, $ala->id);
        $this->service->recordMatch($ala->id, $celina->id);
        $season = $this->data->seasons->active();
        $ratingBefore = $this->service->table($season)->standingOf($ala->id)?->rating;

        $hidden = $this->service->setPlayerHidden($bartek->id, true);

        self::assertTrue($hidden->hidden);
        $table = $this->service->table($season);
        self::assertNull($table->standingOf($bartek->id));
        self::assertCount(2, $table->standings);
        self::assertCount(2, $table->matches);
        self::assertSame('Bartek', $table->playerName($bartek->id));
        // Mecz z ukrytym graczem nadal liczy się rywalowi.
        self::assertSame($ratingBefore, $table->standingOf($ala->id)?->rating);
        self::assertSame('Bartek', $table->headToHead($ala->id)[0]->opponent->name);
        self::assertNotNull($this->service->table($season, includeHidden: true)->standingOf($bartek->id));

        try {
            $this->service->recordMatch($bartek->id, $celina->id);
            self::fail('Hidden player cannot play.');
        } catch (ValidationException $e) {
            self::assertStringContainsString('ukryty', $e->getMessage());
        }
        try {
            $this->service->addPlayer('BARTEK');
            self::fail('Hidden player name is taken.');
        } catch (ValidationException $e) {
            self::assertStringContainsString('ukryty', $e->getMessage());
        }

        self::assertFalse($this->service->setPlayerHidden($bartek->id, false)->hidden);
        self::assertNotNull($this->service->table($season)->standingOf($bartek->id));
    }

    public function testHidingUnknownPlayerFails(): void
    {
        $this->expectException(ValidationException::class);

        $this->service->setPlayerHidden(999, true);
    }

    public function testFailedTransactionLeavesNoTrace(): void
    {
        try {
            $this->data->db->transactional(function (): void {
                $this->service->addPlayer('Ala');
                throw new \RuntimeException('boom');
            });
        } catch (\RuntimeException) {
        }

        self::assertSame([], $this->service->players());
    }
}
