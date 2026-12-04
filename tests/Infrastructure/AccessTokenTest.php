<?php

declare(strict_types=1);

namespace Tests\Infrastructure;

use Infrastructure\AccessToken;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AccessTokenTest extends TestCase
{
    public function testValidTokenReturnsExpiry(): void
    {
        $token = AccessToken::issue('klucz', 2000);

        self::assertSame(2000, AccessToken::expiresAt('klucz', $token, 1000));
    }

    public function testExpiredTokenIsRejected(): void
    {
        self::assertNull(AccessToken::expiresAt('klucz', AccessToken::issue('klucz', 2000), 2000));
    }

    public function testTokenSignedWithOtherKeyIsRejected(): void
    {
        self::assertNull(AccessToken::expiresAt('klucz', AccessToken::issue('inny', 2000), 1000));
    }

    public function testExtendingExpiryBreaksSignature(): void
    {
        [, $signature] = explode('.', AccessToken::issue('klucz', 2000));

        self::assertNull(AccessToken::expiresAt('klucz', '999999.' . $signature, 1000));
    }

    /** @return iterable<array{string}> */
    public static function malformed(): iterable
    {
        yield [''];
        yield ['2000'];
        yield ['abc.def'];
        yield ['2000.' . str_repeat('a', 42)];
        yield ["2000.\n"];
    }

    #[DataProvider('malformed')]
    public function testMalformedTokensAreRejected(string $token): void
    {
        self::assertNull(AccessToken::expiresAt('klucz', $token, 1000));
    }
}
