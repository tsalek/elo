<?php

declare(strict_types=1);

namespace Domain;

/**
 * Porównywanie nazw graczy zgodnie z polskim alfabetem (gdy dostępne jest rozszerzenie intl).
 */
final class Names
{
    private static ?\Collator $collator = null;

    public static function compare(string $a, string $b): int
    {
        if (class_exists(\Collator::class)) {
            self::$collator ??= new \Collator('pl_PL');
            $result = self::$collator->compare($a, $b);
            if ($result !== false) {
                return $result;
            }
        }

        return strcmp(mb_strtolower($a, 'UTF-8'), mb_strtolower($b, 'UTF-8'));
    }

    /**
     * @param list<Player> $players
     * @return list<Player>
     */
    public static function sortPlayers(array $players): array
    {
        usort($players, static fn (Player $a, Player $b): int => self::compare($a->name, $b->name));

        return $players;
    }
}
