<?php

declare(strict_types=1);

namespace Domain;

enum Rank: string
{
    case Imperatory = 'IMPERATORY';
    case Cesarzowie = 'CESARZOWIE';
    case Krole = 'KRÓLE';
    case Magiki = 'MAGIKI';
    case Miszcze = 'MISZCZE';
    case Leszcze = 'LESZCZE';
    case Olaboga = 'OLABOGA';
    case Lamusy = 'LAMUSY';
    case Andrzeje = 'ANDRZEJE';

    public static function fromRating(int $rating): self
    {
        return match (true) {
            $rating > 1800 => self::Imperatory,
            $rating > 1600 => self::Cesarzowie,
            $rating > 1500 => self::Krole,
            $rating > 1400 => self::Magiki,
            $rating > 1300 => self::Miszcze,
            $rating > 1200 => self::Leszcze,
            $rating > 1100 => self::Olaboga,
            $rating > 1000 => self::Lamusy,
            default => self::Andrzeje,
        };
    }

    public function label(): string
    {
        $icon = match ($this) {
            self::Imperatory => '👑',
            self::Cesarzowie => '🦅',
            self::Krole => '🤴',
            self::Magiki => '🪄',
            self::Miszcze => '🥋',
            self::Leszcze => '🐟',
            self::Olaboga => '😱',
            self::Lamusy => '🧢',
            self::Andrzeje => '🫥',
        };

        return $icon . ' ' . $this->value;
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Imperatory => 'bg-warning text-dark',
            self::Cesarzowie => 'bg-danger text-light',
            self::Krole => 'bg-success text-light',
            self::Magiki => 'bg-info text-dark',
            self::Miszcze => 'bg-purple text-light',
            self::Leszcze => 'bg-dark text-light border',
            self::Olaboga => 'bg-pink text-dark',
            self::Lamusy => 'bg-light text-dark border',
            self::Andrzeje => 'bg-secondary text-light',
        };
    }
}
