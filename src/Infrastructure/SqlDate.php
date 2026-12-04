<?php

declare(strict_types=1);

namespace Infrastructure;

/**
 * Daty w bazie są tekstem „Y-m-d H:i:s” w lokalnej strefie czasowej (jak w starych plikach JSON).
 */
final class SqlDate
{
    public const FORMAT = 'Y-m-d H:i:s';

    public static function format(\DateTimeImmutable $date): string
    {
        return $date->setTimezone(new \DateTimeZone(date_default_timezone_get()))->format(self::FORMAT);
    }

    public static function parse(string $value): \DateTimeImmutable
    {
        $date = \DateTimeImmutable::createFromFormat('!' . self::FORMAT, $value);
        if ($date === false) {
            throw new \UnexpectedValueException(sprintf('Invalid date "%s".', $value));
        }

        return $date;
    }

    public static function parseNullable(mixed $value): ?\DateTimeImmutable
    {
        return $value === null ? null : self::parse((string) $value);
    }
}
