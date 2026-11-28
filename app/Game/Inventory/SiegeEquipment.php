<?php

namespace App\Game\Inventory;

use App\Game\Roster\Progression;
use App\Game\WorldCatalog;

final class SiegeEquipment
{
    public const ITEM_LEVEL = 75;

    private static ?array $catalog = null;

    public static function definitions(): array
    {
        return array_map(static fn (array $item): array => [
            'code' => $item['code'],
            'name' => $item['name'],
            'slot' => $item['slot'],
            'equipment_type' => $item['equipment_type'],
            'item_level' => self::ITEM_LEVEL,
            'minimum_level' => Progression::MAX_LEVEL,
            'rarity' => 'legendary',
            'raid_code' => null,
        ], array_values(self::catalog()));
    }

    public static function bonuses(string $code): ?array
    {
        $bonuses = self::catalog()[$code]['bonuses'] ?? null;

        return $bonuses === null ? null : $bonuses + ['weapon_damage' => 0, 'defense' => 0, 'magic_defense' => 0, 'max_hp' => 0];
    }

    private static function catalog(): array
    {
        return self::$catalog ??= array_column(WorldCatalog::read('siege_equipment'), null, 'code');
    }
}
