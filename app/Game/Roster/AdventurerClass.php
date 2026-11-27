<?php

namespace App\Game\Roster;

enum AdventurerClass: string
{
    case Warrior = 'warrior';
    case Ranger = 'ranger';
    case Mage = 'mage';
    case Cleric = 'cleric';

    public function statsAtLevel(int $level, array $traits = []): array
    {
        [$hp, $power, $armor, $speed] = match ($this) {
            self::Warrior => [36, 9, 5, 4],
            self::Ranger => [26, 10, 2, 8],
            self::Mage => [22, 12, 1, 6],
            self::Cleric => [28, 8, 3, 5],
        };

        $growth = $level - 1;

        return AdventurerTraits::apply([
            'max_hp' => $hp + 4 * $growth,
            'power' => $power + 2 * $growth,
            'armor' => $armor + $growth,
            'speed' => $speed,
        ], $traits);
    }
}
