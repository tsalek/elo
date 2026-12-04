<?php

declare(strict_types=1);

namespace Tests\Domain;

use Domain\PlayerName;
use Domain\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PlayerNameTest extends TestCase
{
    public function testTrimsAndCollapsesWhitespace(): void
    {
        self::assertSame('Jan Kowalski', PlayerName::fromInput("  Jan \t  Kowalski \n")->value);
    }

    public function testKeyIgnoresCaseIncludingPolishLetters(): void
    {
        self::assertSame(PlayerName::fromInput('ŁUKASZ Żak')->key(), PlayerName::fromInput('łukasz żak')->key());
    }

    /** @return iterable<string, array{string}> */
    public static function invalidNames(): iterable
    {
        yield 'pusta' => [''];
        yield 'same spacje' => ['   '];
        yield 'za długa' => [str_repeat('a', PlayerName::MAX_LENGTH + 1)];
        yield 'znak sterujący' => ["Jan\u{0007}"];
        yield 'niepoprawne UTF-8' => ["Jan\xC3"];
    }

    #[DataProvider('invalidNames')]
    public function testRejectsInvalidNames(string $input): void
    {
        $this->expectException(ValidationException::class);

        PlayerName::fromInput($input);
    }

    public function testAcceptsMaximumLength(): void
    {
        $name = str_repeat('ą', PlayerName::MAX_LENGTH);

        self::assertSame($name, PlayerName::fromInput($name)->value);
    }
}
