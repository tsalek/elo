<?php

declare(strict_types=1);

namespace Infrastructure;

/**
 * Logowanie admina hasłem z pliku auth.json (poza katalogiem publicznym).
 *
 * Zalecany format:     {"password_hash": "<wynik bin/hash-password.php>"}
 * Obsługiwany stary:   [{"password": "<hasło jawnym tekstem>"}]
 */
final class Auth
{
    private const SESSION_KEY = 'is_admin';

    public function __construct(
        private readonly string $configFile,
        private readonly LoginThrottle $throttle,
    ) {
    }

    public function login(string $password, string $clientIp): LoginResult
    {
        if ($this->throttle->isBlocked($clientIp)) {
            return LoginResult::TooManyAttempts;
        }

        $config = $this->readConfig();
        if ($config === null) {
            return LoginResult::NotConfigured;
        }

        $valid = isset($config['password_hash'])
            ? password_verify($password, $config['password_hash'])
            : hash_equals($config['password'] ?? '', $password);

        if (!$valid) {
            $this->throttle->recordFailure($clientIp);

            return LoginResult::InvalidPassword;
        }

        $this->throttle->clear($clientIp);
        // Nowy identyfikator sesji po zalogowaniu chroni przed session fixation.
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        $_SESSION[self::SESSION_KEY] = true;

        return isset($config['password_hash']) ? LoginResult::Success : LoginResult::SuccessWithPlainTextPassword;
    }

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

    /**
     * @return array{password_hash?: string, password?: string}|null
     */
    private function readConfig(): ?array
    {
        if (!is_file($this->configFile)) {
            error_log(sprintf('elo: brak pliku %s, logowanie wyłączone', $this->configFile));

            return null;
        }

        try {
            $data = json_decode((string) file_get_contents($this->configFile), true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            error_log(sprintf('elo: nieprawidłowy JSON w %s: %s', $this->configFile, $e->getMessage()));

            return null;
        }

        // Stary format to lista z jednym obiektem.
        if (is_array($data) && array_is_list($data)) {
            $data = $data[0] ?? null;
        }

        if (is_array($data) && isset($data['password_hash']) && is_string($data['password_hash']) && $data['password_hash'] !== '') {
            return ['password_hash' => $data['password_hash']];
        }
        if (is_array($data) && isset($data['password']) && is_string($data['password']) && $data['password'] !== '') {
            return ['password' => $data['password']];
        }

        error_log(sprintf('elo: %s nie zawiera pola password_hash', $this->configFile));

        return null;
    }
}
