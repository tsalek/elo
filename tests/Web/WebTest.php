<?php

declare(strict_types=1);

namespace Tests\Web;

use Domain\GameMatch;
use Domain\Player;
use Domain\RatingReplay;
use PHPUnit\Framework\TestCase;
use Web\ChartData;
use Web\View;

final class WebTest extends TestCase
{
    public function testEscapesHtml(): void
    {
        self::assertSame('&lt;script&gt;alert(&quot;x&quot;)&lt;/script&gt;&apos;', e('<script>alert("x")</script>\''));
    }

    public function testJsonForHtmlCannotCloseScriptTag(): void
    {
        $json = json_for_html(['name' => '</script><script>alert(1)</script>']);

        self::assertStringNotContainsString('<', $json);
        self::assertSame(['name' => '</script><script>alert(1)</script>'], json_decode($json, true));
    }

    public function testFormatting(): void
    {
        self::assertSame('+14', format_delta(14));
        self::assertSame('−14', format_delta(-14));
        self::assertSame('66,7%', format_percent(66.7));
        self::assertSame('?player=3', url(['player' => 3, 'season' => null]));
        self::assertSame('./', url());
    }

    public function testChartDataCarriesRatingsForward(): void
    {
        $players = [new Player(1, 'Ala'), new Player(2, 'Bartek'), new Player(3, 'Celina')];
        $at = new \DateTimeImmutable('2025-06-23 10:00:00');
        $table = (new RatingReplay())->run($players, [new GameMatch(1, 1, 1, 2, $at), new GameMatch(2, 1, 3, 1, $at)]);

        $chart = ChartData::forSeason($table, [1]);

        self::assertSame(['Start', '23.06', '23.06'], $chart['labels']);
        self::assertSame('Mecz 1 · 23.06.2025 10:00 · Ala pokonał Bartek', $chart['titles'][1]);
        $bartek = array_values(array_filter($chart['series'], static fn (array $s): bool => $s['id'] === 2))[0];
        self::assertSame([1300, 1280, 1280], $bartek['data']);
        self::assertFalse($bartek['selected']);

        $single = ChartData::forPlayer($table, 2);
        self::assertNotNull($single);
        self::assertSame([1300, 1280], $single['series'][0]['data']);
        self::assertNull(ChartData::forPlayer((new RatingReplay())->run($players, []), 1));
    }

    public function testViewEscapesPlayerNames(): void
    {
        $dir = sys_get_temp_dir() . '/elo-view-' . bin2hex(random_bytes(4));
        mkdir($dir);
        file_put_contents($dir . '/t.php', '<p><?= e($name) ?></p>');
        try {
            self::assertSame('<p>&lt;b&gt;X&lt;/b&gt;</p>', (new View($dir))->render('t', ['name' => '<b>X</b>']));
        } finally {
            unlink($dir . '/t.php');
            rmdir($dir);
        }
    }
}
