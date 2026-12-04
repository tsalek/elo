<?php

declare(strict_types=1);

namespace Infrastructure;

/**
 * Dwa poziomy dostępu z hasłami z auth.json (patrz AuthConfig):
 * - znajomi: hasło otwiera stronę, dostęp jest zapamiętywany w podpisanym ciasteczku na rok;
 * - admin: sesja z uprawnieniami do zmian; logowanie admina daje też dostęp do strony.
 */
final class Auth
{
    public const ACCESS_COOKIE = 'elo_access';

    public const ACCESS_LIFETIME = 365 * 24 * 60 * 60;

    /** Ciasteczko starsze niż tyle jest odnawiane, więc aktywni znajomi nie muszą logować się co rok. */
    private const ACCESS_RENEW_AFTER = 30 * 24 * 60 * 60;

    private const SESSION_KEY = 'is_admin';

    private ?AuthConfig $config = null;

    private bool $accessGrantedNow = false;

    /** @var \Closure(): int */
    private readonly \Closure $clock;

    /**
     * @param \Closure(string, string, int): void $setCookie zapisuje ciasteczko (nazwa, wartość, czas wygaśnięcia)
     * @param (\Closure(): int)|null $clock
     */
    public function __construct(
        private readonly string $configFile,
        private readonly LoginThrottle $throttle,
        private readonly Settings $settings,
        private readonly \Closure $setCookie,
        ?\Closure $clock = null,
    ) {
        $this->clock = $clock ?? static fn (): int => time();
    }

    public function login(string $password, string $clientIp): LoginResult
    {
        if ($this->throttle->isBlocked($clientIp)) {
            return LoginResult::TooManyAttempts;
        }

        $config = $this->config();
        if (!$config->valid || !$config->hasAnyPassword()) {
            return LoginResult::NotConfigured;
        }

        if ($config->isAdminPassword($password)) {
            $this->throttle->clear($clientIp);
            // Nowy identyfikator sesji po zalogowaniu chroni przed session fixation.
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_regenerate_id(true);
            }
            $_SESSION[self::SESSION_KEY] = true;
            $this->grantAccess($config);

            return $config->usesPlainTextAdminPassword() ? LoginResult::SuccessWithPlainTextPassword : LoginResult::Success;
        }

        if ($config->isViewerPassword($password)) {
            $this->throttle->clear($clientIp);
            $this->grantAccess($config);

            return LoginResult::ViewerSuccess;
        }

        $this->throttle->recordFailure($clientIp);

        return LoginResult::InvalidPassword;
    }

    /** Wylogowuje admina; dostęp do strony zostaje. */
    public function logout(): void
    {
        unset($_SESSION[self::SESSION_KEY]);
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
    }

    public function isLoggedIn(): bool
    {
        return ($_SESSION[self::SESSION_KEY] ?? false) === true;
    }

    /** Czy bieżący użytkownik może oglądać stronę. */
    public function hasAccess(): bool
    {
        $config = $this->config();
        if (!$config->requiresViewerPassword() || $this->accessGrantedNow || $this->isLoggedIn()) {
            return true;
        }
        if (!$config->valid) {
            return false;
        }

        $token = $_COOKIE[self::ACCESS_COOKIE] ?? null;
        $expiresAt = is_string($token) ? AccessToken::expiresAt($this->accessKey($config), $token, $this->now()) : null;
        if ($expiresAt === null) {
            return false;
        }
        if ($expiresAt - $this->now() < self::ACCESS_LIFETIME - self::ACCESS_RENEW_AFTER) {
            $this->grantAccess($config);
        }

        return true;
    }

    private function grantAccess(AuthConfig $config): void
    {
        $this->accessGrantedNow = true;
        if ($config->viewerHash === null) {
            return;
        }

        $expiresAt = $this->now() + self::ACCESS_LIFETIME;
        ($this->setCookie)(self::ACCESS_COOKIE, AccessToken::issue($this->accessKey($config), $expiresAt), $expiresAt);
    }

    /**
     * Klucz zależy od hasła dla znajomych: po jego zmianie wszystkie wydane ciasteczka przestają działać.
     */
    private function accessKey(AuthConfig $config): string
    {
        return hash_hmac('sha256', (string) $config->viewerHash, $this->settings->secret('access_cookie_key'));
    }

    private function config(): AuthConfig
    {
        return $this->config ??= AuthConfig::load($this->configFile);
    }

    private function now(): int
    {
        return ($this->clock)();
    }
}
