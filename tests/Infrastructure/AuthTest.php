<?php

declare(strict_types=1);

namespace Tests\Infrastructure;

use Infrastructure\AccessToken;
use Infrastructure\Auth;
use Infrastructure\LoginResult;
use Infrastructure\LoginThrottle;
use Infrastructure\Settings;
use PHPUnit\Framework\TestCase;
use Tests\Support\TestDatabase;

final class AuthTest extends TestCase
{
    private string $configFile;

    private int $time = 1_750_000_000;

    private TestDatabase $data;

    private LoginThrottle $throttle;

    /** @var array<string, array{value: string, expires: int}> */
    private array $cookies = [];

    private string $previousErrorLog;

    protected function setUp(): void
    {
        $_SESSION = [];
        $_COOKIE = [];
        $this->configFile = tempnam(sys_get_temp_dir(), 'elo-auth') ?: throw new \RuntimeException('tempnam failed');
        $this->data = new TestDatabase();
        $this->throttle = new LoginThrottle($this->data->db->pdo, fn (): int => $this->time);
        // Błędne konfiguracje są logowane przez error_log; w testach nie zaśmiecają wyjścia.
        $this->previousErrorLog = (string) ini_set('error_log', '/dev/null');
    }

    protected function tearDown(): void
    {
        @unlink($this->configFile);
        $_SESSION = [];
        $_COOKIE = [];
        ini_set('error_log', $this->previousErrorLog);
    }

    private function auth(mixed $config = null): Auth
    {
        if ($config !== null) {
            file_put_contents($this->configFile, is_string($config) ? $config : json_encode($config));
        }

        return new Auth(
            $this->configFile,
            $this->throttle,
            new Settings($this->data->db->pdo),
            function (string $name, string $value, int $expires): void {
                $this->cookies[$name] = ['value' => $value, 'expires' => $expires];
            },
            fn (): int => $this->time,
        );
    }

    /** Symuluje kolejne żądanie przeglądarki z zapisanymi ciasteczkami. */
    private function nextRequest(): void
    {
        $_COOKIE = array_map(static fn (array $cookie): string => $cookie['value'], $this->cookies);
    }

    /** @return array{password_hash: string, viewer_password_hash: string} */
    private static function hashes(): array
    {
        return [
            'password_hash' => password_hash('haslo-admina', PASSWORD_DEFAULT),
            'viewer_password_hash' => password_hash('haslo-znajomych', PASSWORD_DEFAULT),
        ];
    }

    public function testAdminLoginWithHashedPassword(): void
    {
        $auth = $this->auth(['password_hash' => password_hash('haslo-admina', PASSWORD_DEFAULT)]);

        self::assertSame(LoginResult::InvalidPassword, $auth->login('zle', '10.0.0.1'));
        self::assertFalse($auth->isLoggedIn());

        self::assertSame(LoginResult::Success, $auth->login('haslo-admina', '10.0.0.1'));
        self::assertTrue($auth->isLoggedIn());

        $auth->logout();
        self::assertFalse($auth->isLoggedIn());
    }

    public function testSupportsLegacyPlainTextAdminPassword(): void
    {
        $auth = $this->auth([['password' => 'stare']]);

        self::assertSame(LoginResult::InvalidPassword, $auth->login('STARE', '10.0.0.1'));
        self::assertSame(LoginResult::SuccessWithPlainTextPassword, $auth->login('stare', '10.0.0.1'));
        self::assertTrue($auth->isLoggedIn());
    }

    public function testSiteIsPublicWithoutViewerPassword(): void
    {
        self::assertTrue($this->auth(['password_hash' => password_hash('haslo-admina', PASSWORD_DEFAULT)])->hasAccess());

        @unlink($this->configFile);
        $missing = $this->auth();
        self::assertTrue($missing->hasAccess());
        self::assertSame(LoginResult::NotConfigured, $missing->login('cokolwiek', '10.0.0.1'));
    }

    public function testBrokenConfigLocksTheSite(): void
    {
        foreach (['{not json', json_encode(['user' => 'x']), '"text"'] as $broken) {
            $auth = $this->auth((string) $broken);
            self::assertFalse($auth->hasAccess(), (string) $broken);
            self::assertSame(LoginResult::NotConfigured, $auth->login('cokolwiek', '10.0.0.1'));
        }
    }

    public function testViewerPasswordGrantsRememberedAccess(): void
    {
        $auth = $this->auth(self::hashes());
        self::assertFalse($auth->hasAccess());

        self::assertSame(LoginResult::InvalidPassword, $auth->login('zle', '10.0.0.1'));
        self::assertArrayNotHasKey(Auth::ACCESS_COOKIE, $this->cookies);

        self::assertSame(LoginResult::ViewerSuccess, $auth->login('haslo-znajomych', '10.0.0.1'));
        self::assertTrue($auth->hasAccess());
        self::assertFalse($auth->isLoggedIn());
        self::assertSame($this->time + Auth::ACCESS_LIFETIME, $this->cookies[Auth::ACCESS_COOKIE]['expires']);

        // Kolejne żądanie: dostęp z ciasteczka, bez sesji.
        $_SESSION = [];
        $this->nextRequest();
        self::assertTrue($this->auth()->hasAccess());

        // Po roku ciasteczko wygasa.
        $this->time += Auth::ACCESS_LIFETIME + 1;
        self::assertFalse($this->auth()->hasAccess());
    }

    public function testAccessCookieIsRenewedForActiveVisitors(): void
    {
        $this->auth(self::hashes())->login('haslo-znajomych', '10.0.0.1');
        $this->nextRequest();
        $firstExpiry = $this->cookies[Auth::ACCESS_COOKIE]['expires'];

        $this->time += 60 * 24 * 60 * 60; // dwa miesiące później
        self::assertTrue($this->auth()->hasAccess());
        self::assertSame($this->time + Auth::ACCESS_LIFETIME, $this->cookies[Auth::ACCESS_COOKIE]['expires']);
        self::assertGreaterThan($firstExpiry, $this->cookies[Auth::ACCESS_COOKIE]['expires']);
    }

    public function testForgedOrOldCookiesAreRejected(): void
    {
        $this->auth(self::hashes())->login('haslo-znajomych', '10.0.0.1');
        $this->nextRequest();

        $_COOKIE[Auth::ACCESS_COOKIE] = AccessToken::issue('zgadniety-klucz', $this->time + 1000);
        self::assertFalse($this->auth()->hasAccess());

        // Zmiana hasła dla znajomych unieważnia wcześniej wydane ciasteczka.
        $this->nextRequest();
        $hashes = self::hashes();
        $hashes['viewer_password_hash'] = password_hash('nowe-haslo', PASSWORD_DEFAULT);
        self::assertFalse($this->auth($hashes)->hasAccess());
    }

    public function testAdminLoginAlsoGrantsAccessAndLogoutKeepsIt(): void
    {
        $auth = $this->auth(self::hashes());

        self::assertSame(LoginResult::Success, $auth->login('haslo-admina', '10.0.0.1'));
        self::assertTrue($auth->hasAccess());
        self::assertArrayHasKey(Auth::ACCESS_COOKIE, $this->cookies);

        $auth->logout();
        $this->nextRequest();
        $next = $this->auth();
        self::assertFalse($next->isLoggedIn());
        self::assertTrue($next->hasAccess());
    }

    public function testBlocksIpAfterTooManyFailures(): void
    {
        $auth = $this->auth(self::hashes());

        for ($i = 0; $i < LoginThrottle::MAX_FAILURES; $i++) {
            self::assertSame(LoginResult::InvalidPassword, $auth->login('zle', '10.0.0.1'));
        }

        // Nawet poprawne hasło jest odrzucane, ale inne IP może się logować.
        self::assertSame(LoginResult::TooManyAttempts, $auth->login('haslo-znajomych', '10.0.0.1'));
        self::assertSame(LoginResult::ViewerSuccess, $auth->login('haslo-znajomych', '10.0.0.2'));

        // Po upływie okna blokada znika.
        $this->time += LoginThrottle::WINDOW_SECONDS + 1;
        self::assertSame(LoginResult::Success, $auth->login('haslo-admina', '10.0.0.1'));
    }

    public function testSuccessfulLoginClearsFailures(): void
    {
        $auth = $this->auth(self::hashes());

        for ($i = 0; $i < LoginThrottle::MAX_FAILURES - 1; $i++) {
            $auth->login('zle', '10.0.0.1');
        }
        $auth->login('haslo-znajomych', '10.0.0.1');

        self::assertFalse($this->throttle->isBlocked('10.0.0.1'));
    }

    public function testSecretIsGeneratedOnceAndKept(): void
    {
        $settings = new Settings($this->data->db->pdo);
        $secret = $settings->secret('test');

        self::assertSame(64, strlen($secret));
        self::assertSame($secret, (new Settings($this->data->db->pdo))->secret('test'));
        self::assertNotSame($secret, $settings->secret('other'));
    }
}
