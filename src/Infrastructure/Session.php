<?php

declare(strict_types=1);

namespace Infrastructure;

final class Session
{
    private const CSRF_KEY = 'csrf_token';

    private const FLASH_KEY = 'flash';

    public static function start(bool $secureCookie): self
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            ini_set('session.use_strict_mode', '1');
            ini_set('session.use_only_cookies', '1');
            session_set_cookie_params([
                'lifetime' => 0,
                'path' => '/',
                'secure' => $secureCookie,
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
            session_start();
        }

        return new self();
    }

    public function csrfToken(): string
    {
        $token = $_SESSION[self::CSRF_KEY] ?? null;
        if (!is_string($token) || $token === '') {
            $token = bin2hex(random_bytes(32));
            $_SESSION[self::CSRF_KEY] = $token;
        }

        return $token;
    }

    public function isValidCsrfToken(mixed $token): bool
    {
        $expected = $_SESSION[self::CSRF_KEY] ?? null;

        return is_string($token) && is_string($expected) && $expected !== '' && hash_equals($expected, $token);
    }

    /** @param 'success'|'danger'|'warning'|'info' $type */
    public function flash(string $type, string $message): void
    {
        $messages = $_SESSION[self::FLASH_KEY] ?? [];
        $messages = is_array($messages) ? $messages : [];
        $messages[] = ['type' => $type, 'message' => $message];
        $_SESSION[self::FLASH_KEY] = $messages;
    }

    /** @return list<array{type: string, message: string}> */
    public function takeFlashes(): array
    {
        $messages = $_SESSION[self::FLASH_KEY] ?? [];
        unset($_SESSION[self::FLASH_KEY]);

        $result = [];
        foreach (is_array($messages) ? $messages : [] as $message) {
            if (is_array($message) && is_string($message['type'] ?? null) && is_string($message['message'] ?? null)) {
                $result[] = ['type' => $message['type'], 'message' => $message['message']];
            }
        }

        return $result;
    }
}
