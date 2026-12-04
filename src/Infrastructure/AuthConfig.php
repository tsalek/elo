<?php

declare(strict_types=1);

namespace Infrastructure;

/**
 * Hasła z auth.json (plik leży poza public_html):
 *
 *     {
 *         "password_hash": "...",        hasło admina (bin/set-password.php admin)
 *         "viewer_password_hash": "..."  hasło dla znajomych (bin/set-password.php viewer)
 *     }
 *
 * Bez viewer_password_hash strona jest publiczna. Obsługiwany jest też stary format
 * z hasłem admina jawnym tekstem: [{"password": "..."}].
 */
final class AuthConfig
{
    private function __construct(
        /** false, gdy plik istnieje, ale jest uszkodzony; wtedy strona jest zablokowana. */
        public readonly bool $valid,
        private readonly ?string $adminHash = null,
        private readonly ?string $adminPlainPassword = null,
        public readonly ?string $viewerHash = null,
    ) {
    }

    public static function load(string $file): self
    {
        if (!is_file($file)) {
            return new self(true);
        }

        try {
            $data = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            error_log(sprintf('elo: nieprawidłowy JSON w %s: %s', $file, $e->getMessage()));

            return new self(false);
        }

        // Stary format to lista z jednym obiektem.
        if (is_array($data) && array_is_list($data)) {
            $data = $data[0] ?? null;
        }
        if (!is_array($data)) {
            error_log(sprintf('elo: %s nie zawiera obiektu z hasłami', $file));

            return new self(false);
        }

        $string = static fn (string $key): ?string => isset($data[$key]) && is_string($data[$key]) && $data[$key] !== ''
            ? $data[$key]
            : null;
        $config = new self(true, $string('password_hash'), $string('password'), $string('viewer_password_hash'));
        if (!$config->hasAnyPassword()) {
            error_log(sprintf('elo: %s nie zawiera żadnego hasła', $file));

            return new self(false);
        }

        return $config;
    }

    public function hasAnyPassword(): bool
    {
        return $this->adminHash !== null || $this->adminPlainPassword !== null || $this->viewerHash !== null;
    }

    /** Czy wejście na stronę wymaga hasła (także gdy auth.json jest uszkodzony). */
    public function requiresViewerPassword(): bool
    {
        return !$this->valid || $this->viewerHash !== null;
    }

    public function isAdminPassword(string $password): bool
    {
        if ($this->adminHash !== null) {
            return password_verify($password, $this->adminHash);
        }

        return $this->adminPlainPassword !== null && hash_equals($this->adminPlainPassword, $password);
    }

    public function isViewerPassword(string $password): bool
    {
        return $this->viewerHash !== null && password_verify($password, $this->viewerHash);
    }

    public function usesPlainTextAdminPassword(): bool
    {
        return $this->adminHash === null && $this->adminPlainPassword !== null;
    }
}
