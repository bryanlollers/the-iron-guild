<?php

namespace App\Game\Inventory;

use App\Game\Roster\Progression;
use App\Game\WorldCatalog;
use App\Models\ItemDefinition;
use Random\Engine\Xoshiro256StarStar;
use Random\Randomizer;

final class SiegeEquipment
{
    public const ITEM_LEVEL = 75;

    public const SIGIL_CODE = 'iron-crown-sigil';

    public const SIGIL_NAME = 'Iron Crown Sigil';

    private const EXCHANGE_PREFIX = 'sigil-';

    private const WAVE_POOLS = [
        1 => ['siege-heart-of-the-iron-crown'],
        2 => ['siege-gatekeepers-signet', 'siege-forgebinders-focus'],
        3 => ['siege-last-watch-brooch', 'siege-twin-regents-reliquary'],
        4 => ['siege-sovereigns-bulwark'],
        5 => ['siege-forgebinders-vestments'],
        6 => ['siege-mantle-of-the-silent-bastion'],
        7 => ['siege-mail-of-the-unbroken-oath'],
        8 => [
            'siege-crowncleaver', 'siege-crownbreaker', 'siege-oath-of-the-last-watch', 'siege-ironwatch',
            'siege-scepter-of-the-hollow-throne', 'siege-cinderpoint', 'siege-mercy-of-the-fallen-crown', 'siege-iron-benediction',
        ],
    ];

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
        if (str_starts_with($code, self::EXCHANGE_PREFIX)) {
            $code = substr($code, strlen(self::EXCHANGE_PREFIX));
        }
        $bonuses = self::catalog()[$code]['bonuses'] ?? null;

        return $bonuses === null ? null : $bonuses + ['weapon_damage' => 0, 'defense' => 0, 'magic_defense' => 0, 'max_hp' => 0];
    }

    public static function exchangeDefinitions(): array
    {
        return array_map(static function (array $item): array {
            $label = match ($item['equipment_type']) {
                'heavy' => 'Heavy Plate',
                'leather' => 'Leather Armor',
                'cloth' => 'Cloth Robes',
                'mail' => 'Mail Armor',
                'charm' => 'Pendant',
                default => ucfirst($item['equipment_type']),
            };

            return [...$item, 'code' => self::EXCHANGE_PREFIX.$item['code'], 'name' => "Battle-Tested Iron Guild $label"];
        }, self::definitions());
    }

    /** The most sigils one Siege can award: one per wave that drops no equipment, plus one for clearing every wave. */
    public static function maxSigils(): int
    {
        return count(self::WAVE_POOLS) + 1;
    }

    /**
     * @param  list<int>  $clearedWaves
     * @return array{equipment: list<array{wave: int, code: string, name: string, slot: string}>, sigils: int}
     */
    public static function rollRewards(array $clearedWaves, bool $victory, string $seed): array
    {
        $equipment = [];
        $sigils = (int) (count($clearedWaves) === count(self::WAVE_POOLS));
        $dropChance = $victory ? 25 : 10;

        foreach ($clearedWaves as $wave) {
            $waveSeed = hash('sha256', $seed."\0iron-guild:siege-loot:v1:".pack('N', $wave), true);
            $random = new Randomizer(new Xoshiro256StarStar($waveSeed));
            if ($random->getInt(1, 100) > $dropChance) {
                $sigils++;

                continue;
            }

            $pool = self::WAVE_POOLS[$wave];
            $item = self::catalog()[$pool[$random->getInt(0, count($pool) - 1)]];
            $equipment[] = ['wave' => $wave, 'code' => $item['code'], 'name' => $item['name'], 'slot' => $item['slot']];
        }

        return ['equipment' => $equipment, 'sigils' => $sigils];
    }

    private static function catalog(): array
    {
        return self::$catalog ??= array_column(WorldCatalog::read('siege_equipment'), null, 'code');
    }

    public static function lootCodes(): array
    {
        return array_values(array_unique(
            array_merge(...array_values(self::WAVE_POOLS))
        ));
    }

    public static function possibleLoot(): array
    {
        $definitions = array_column(
            self::definitions(),
            null,
            'code'
        );

        return array_map(static function (string $code) use ($definitions): array {
            $item = (new ItemDefinition)->forceFill($definitions[$code]);

            return [
                'code' => $item->code,
                'slot' => $item->slot,
                'equipment_type' => $item->equipment_type?->value,
                ...$item->equipmentDetails(),
            ];
        }, self::lootCodes());
    }
}
