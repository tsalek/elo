<?php

declare(strict_types=1);

namespace Tests\Infrastructure;

use Application\RankingService;
use Infrastructure\Database;
use Infrastructure\LegacyJsonImporter;
use PHPUnit\Framework\TestCase;
use Tests\Support\TestDatabase;

final class LegacyJsonImporterTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/elo-import-' . bin2hex(random_bytes(4));
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->dir . '/*') ?: []);
        rmdir($this->dir);
    }

    /**
     * Symuluje starą aplikację: ranking liczony od 1300, każdy wynik zaokrąglany osobno,
     * a potem z matches.json usunięto pierwsze mecze (jak w prawdziwych danych).
     *
     * @return array{list<array<string, mixed>>, list<array<string, mixed>>}
     */
    private static function legacyData(): array
    {
        $ratings = ['Ala' => 1300, 'Bartek' => 1300, 'Celina' => 1300, 'Darek' => 1300, 'Ewa' => 1300];
        $pairs = [
            ['Ala', 'Bartek'], ['Celina', 'Ala'], ['Darek', 'Bartek'], ['Ala', 'Darek'], ['Bartek', 'Celina'],
            ['Celina', 'Darek'], ['Ala', 'Celina'], ['Darek', 'Ala'], ['Bartek', 'Ala'], ['Celina', 'Bartek'],
            ['Ewa', 'Ala'], ['Ala', 'Bartek'],
        ];
        $matches = [];
        $time = new \DateTimeImmutable('2025-06-23 10:00:00');
        foreach ($pairs as $i => [$winner, $loser]) {
            $expected = 1 / (1 + 10 ** (($ratings[$loser] - $ratings[$winner]) / 400));
            $ratings[$winner] = (int) round($ratings[$winner] + 40 * (1 - $expected));
            $ratings[$loser] = (int) round($ratings[$loser] + 40 * (0 - (1 - $expected)));
            $matches[] = [
                'winner' => $winner,
                'loser' => $loser,
                'date' => $time->modify("+{$i} hours")->format('Y-m-d H:i:s'),
                'winner_rating' => $ratings[$winner],
                'loser_rating' => $ratings[$loser],
            ];
        }
        $ratings['Franek'] = 1342; // gracz bez meczów w logu, z rankingiem z usuniętej historii

        $players = [];
        foreach ($ratings as $name => $rating) {
            $players[] = ['name' => $name, 'rating' => $rating];
        }

        return [$players, array_slice($matches, 4)];
    }

    /** @param list<array<string, mixed>> $players */
    private function writeFiles(array $players, mixed $matches): void
    {
        // Stara wersja zapisywała graczy jako obiekt z numerycznymi kluczami.
        $playersObject = [];
        foreach ($players as $i => $player) {
            $playersObject[(string) ($i * 3 + 4)] = $player;
        }
        file_put_contents($this->dir . '/players.json', json_encode($playersObject, JSON_PRETTY_PRINT | JSON_FORCE_OBJECT));
        file_put_contents($this->dir . '/matches.json', json_encode($matches, JSON_PRETTY_PRINT));
    }

    private function import(TestDatabase $data): bool
    {
        return (new LegacyJsonImporter($data->players, $data->matches, $data->seasons))
            ->import($this->dir . '/players.json', $this->dir . '/matches.json', new \DateTimeImmutable('2025-07-11 09:00:00'));
    }

    public function testImportReproducesStoredRatingsExactly(): void
    {
        [$players, $matches] = self::legacyData();
        $this->writeFiles($players, $matches);

        $data = new TestDatabase(seed: fn (TestDatabase $d) => self::assertTrue($this->import($d)));
        $service = new RankingService($data->players, $data->matches, $data->seasons, $data->db);
        $season = $data->seasons->active();
        $table = $service->table($season);

        self::assertSame('Sezon 1', $season->name);
        self::assertSame('2025-06-23 14:00:00', $season->startedAt->format('Y-m-d H:i:s'));
        self::assertCount(count($matches), $table->matches);
        self::assertCount(count($players), $table->standings);

        foreach ($players as $legacy) {
            $standing = null;
            foreach ($table->standings as $s) {
                if ($s->player->name === $legacy['name']) {
                    $standing = $s;
                }
            }
            self::assertNotNull($standing, $legacy['name']);
            self::assertSame($legacy['rating'], $standing->rating, $legacy['name']);
        }
        foreach ($table->matches as $i => $rated) {
            self::assertSame($matches[$i]['winner_rating'], $rated->winnerAfter());
            self::assertSame($matches[$i]['loser_rating'], $rated->loserAfter());
        }
    }

    public function testPlayersMissingFromPlayersFileAreImportedAsHidden(): void
    {
        [$players, $matches] = self::legacyData();
        $ewa = array_values(array_filter($players, static fn (array $p): bool => $p['name'] === 'Ewa'))[0];
        $players = array_values(array_filter($players, static fn (array $p): bool => $p['name'] !== 'Ewa'));
        $this->writeFiles($players, $matches);

        $data = new TestDatabase(seed: fn (TestDatabase $d) => self::assertTrue($this->import($d)));
        $service = new RankingService($data->players, $data->matches, $data->seasons, $data->db);
        $season = $data->seasons->active();

        $hidden = array_values(array_filter($data->players->all(), static fn ($p): bool => $p->hidden));
        self::assertSame(['Ewa'], array_map(static fn ($p): string => $p->name, $hidden));
        self::assertCount(count($players), $service->table($season)->standings);
        self::assertSame($ewa['rating'], $service->table($season, includeHidden: true)->standingOf($hidden[0]->id)?->rating);
    }

    public function testReturnsFalseWithoutLegacyFiles(): void
    {
        $data = new TestDatabase(seed: function (TestDatabase $d): void {
            self::assertFalse($this->import($d));
            $d->seasons->start('Sezon 1', new \DateTimeImmutable());
        });

        self::assertSame([], $data->players->all());
    }

    public function testRejectsInconsistentHistory(): void
    {
        [$players, $matches] = self::legacyData();
        $matches[3]['winner_rating'] += 5;
        $this->writeFiles($players, $matches);

        $this->expectException(\UnexpectedValueException::class);
        new TestDatabase(seed: function (TestDatabase $d): void {
            $this->import($d);
        });
    }

    public function testRejectsPlayersFileThatDisagreesWithMatches(): void
    {
        [$players, $matches] = self::legacyData();
        $players[0]['rating'] += 1;
        $this->writeFiles($players, $matches);

        $this->expectException(\UnexpectedValueException::class);
        new TestDatabase(seed: function (TestDatabase $d): void {
            $this->import($d);
        });
    }

    public function testFailedImportRollsBackEverything(): void
    {
        [$players, $matches] = self::legacyData();
        $players[0]['rating'] += 1;
        $this->writeFiles($players, $matches);
        $pdo = new \PDO('sqlite::memory:');

        try {
            new TestDatabase(new Database($pdo), function (TestDatabase $d): void {
                $this->import($d);
            });
            self::fail('Import should fail.');
        } catch (\UnexpectedValueException) {
        }

        $version = $pdo->query('PRAGMA user_version');
        $tables = $pdo->query("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table'");
        self::assertNotFalse($version);
        self::assertNotFalse($tables);
        self::assertSame(0, (int) $version->fetchColumn());
        self::assertSame(0, (int) $tables->fetchColumn());
    }
}
