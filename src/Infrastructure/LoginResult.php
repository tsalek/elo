<?php

declare(strict_types=1);

namespace Infrastructure;

enum LoginResult
{
    case Success;
    /** Zalogowano, ale auth.json wciąż trzyma hasło jawnym tekstem. */
    case SuccessWithPlainTextPassword;
    case InvalidPassword;
    case TooManyAttempts;
    case NotConfigured;

    public function isSuccess(): bool
    {
        return $this === self::Success || $this === self::SuccessWithPlainTextPassword;
    }
}
