<?php

declare(strict_types=1);

namespace Tests\Infrastructure;

use Infrastructure\Auth;
use Infrastructure\LoginResult;
use Infrastructure\LoginThrottle;
use PHPUnit\Framework\TestCase;
use Tests\Support\TestDatabase;

final class AuthTest extends TestCase
{
    private string $configFile;

    private int $time = 1_750_000_000;

    private LoginThrottle $throttle;

    protected function setUp(): void
    {
        $_SESSION = [];
        $this->configFile = tempnam(sys_get_temp_dir(), 'elo-auth') ?: throw new \RuntimeException('tempnam failed');
        $this->throttle = new LoginThrottle((new TestDatabase())->db->pdo, fn (): int => $this->time);
    }

    protected function tearDown(): void
    {
        @unlink($this->configFile);
        $_SESSION = [];
    }

    private function auth(mixed $config): Auth
    {
        file_put_contents($this->configFile, json_encode($config));

        return new Auth($this->configFile, $this->throttle);
    }

    public function testLogsInWithHashedPassword(): void
    {
        $auth = $this->auth(['password_hash' => password_hash('tajne-haslo', PASSWORD_DEFAULT)]);

        self::assertSame(LoginResult::InvalidPassword, $auth->login('zle', '10.0.0.1'));
        self::assertFalse($auth->isLoggedIn());

        self::assertSame(LoginResult::Success, $auth->login('tajne-haslo', '10.0.0.1'));
        self::assertTrue($auth->isLoggedIn());

        $auth->logout();
        self::assertFalse($auth->isLoggedIn());
    }

    public function testSupportsLegacyPlainTextFormat(): void
    {
        $auth = $this->auth([['password' => 'stare']]);

        self::assertSame(LoginResult::InvalidPassword, $auth->login('STARE', '10.0.0.1'));
        self::assertSame(LoginResult::SuccessWithPlainTextPassword, $auth->login('stare', '10.0.0.1'));
        self::assertTrue($auth->isLoggedIn());
    }

    public function testMissingOrBrokenConfigDisablesLogin(): void
    {
        $missing = new Auth($this->configFile . '.missing', $this->throttle);

        $previous = ini_set('error_log', '/dev/null');
        try {
            self::assertSame(LoginResult::NotConfigured, $missing->login('x', '10.0.0.1'));
            self::assertSame(LoginResult::NotConfigured, $this->auth(['user' => 'x'])->login('x', '10.0.0.1'));
            file_put_contents($this->configFile, '{not json');
            self::assertSame(LoginResult::NotConfigured, (new Auth($this->configFile, $this->throttle))->login('x', '10.0.0.1'));
        } finally {
            ini_set('error_log', (string) $previous);
        }
        self::assertFalse($missing->isLoggedIn());
    }

    public function testBlocksIpAfterTooManyFailures(): void
    {
        $auth = $this->auth(['password_hash' => password_hash('tajne-haslo', PASSWORD_DEFAULT)]);

        for ($i = 0; $i < LoginThrottle::MAX_FAILURES; $i++) {
            self::assertSame(LoginResult::InvalidPassword, $auth->login('zle', '10.0.0.1'));
        }

        // Nawet poprawne hasło jest odrzucane, ale inne IP może się logować.
        self::assertSame(LoginResult::TooManyAttempts, $auth->login('tajne-haslo', '10.0.0.1'));
        self::assertSame(LoginResult::Success, $auth->login('tajne-haslo', '10.0.0.2'));

        // Po upływie okna blokada znika.
        $this->time += LoginThrottle::WINDOW_SECONDS + 1;
        self::assertSame(LoginResult::Success, $auth->login('tajne-haslo', '10.0.0.1'));
    }

    public function testSuccessfulLoginClearsFailures(): void
    {
        $auth = $this->auth(['password_hash' => password_hash('tajne-haslo', PASSWORD_DEFAULT)]);

        for ($i = 0; $i < LoginThrottle::MAX_FAILURES - 1; $i++) {
            $auth->login('zle', '10.0.0.1');
        }
        $auth->login('tajne-haslo', '10.0.0.1');

        self::assertFalse($this->throttle->isBlocked('10.0.0.1'));
        self::assertSame(LoginResult::InvalidPassword, $auth->login('zle', '10.0.0.1'));
    }
}
