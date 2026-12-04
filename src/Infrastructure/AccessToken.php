<?php

declare(strict_types=1);

namespace Infrastructure;

/**
 * Podpisana wartość ciasteczka dostępu do strony: „<czas wygaśnięcia>.<HMAC>”.
 */
final class AccessToken
{
    public static function issue(string $key, int $expiresAt): string
    {
        return $expiresAt . '.' . self::sign($key, $expiresAt);
    }

    /** Czas wygaśnięcia poprawnego, ważnego tokenu; null dla podrobionego lub przeterminowanego. */
    public static function expiresAt(string $key, string $token, int $now): ?int
    {
        if (preg_match('/^(\d{1,12})\.([A-Za-z0-9_-]{43})$/', $token, $parts) !== 1) {
            return null;
        }
        $expiresAt = (int) $parts[1];
        if ($expiresAt <= $now || !hash_equals(self::sign($key, $expiresAt), $parts[2])) {
            return null;
        }

        return $expiresAt;
    }

    private static function sign(string $key, int $expiresAt): string
    {
        $mac = hash_hmac('sha256', 'site-access|' . $expiresAt, $key, true);

        return rtrim(strtr(base64_encode($mac), '+/', '-_'), '=');
    }
}
