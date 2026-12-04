<?php

declare(strict_types=1);

namespace Domain;

final class PlayerName
{
    public const MAX_LENGTH = 40;

    private function __construct(public readonly string $value)
    {
    }

    public static function fromInput(string $input): self
    {
        if (!mb_check_encoding($input, 'UTF-8')) {
            throw new ValidationException('Nazwa gracza zawiera niedozwolone znaki.');
        }

        $name = trim((string) preg_replace('/\s+/u', ' ', $input));

        if ($name === '') {
            throw new ValidationException('Podaj nazwę gracza.');
        }
        if (mb_strlen($name) > self::MAX_LENGTH) {
            throw new ValidationException(sprintf('Nazwa gracza może mieć maksymalnie %d znaków.', self::MAX_LENGTH));
        }
        if (preg_match('/\p{C}/u', $name) === 1) {
            throw new ValidationException('Nazwa gracza zawiera niedozwolone znaki.');
        }

        return new self($name);
    }

    /**
     * Klucz porównania: „Tomek” i „tomek” to ten sam gracz.
     */
    public function key(): string
    {
        return mb_strtolower($this->value, 'UTF-8');
    }
}
