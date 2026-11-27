<?php

namespace App\Game\Roster;

use Random\Randomizer;

final class AttributeTraits
{
    private const NAMES = [
        'str' => ['Strong-Armed', 'Iron Grip', 'Heavy-Handed', 'Mighty', 'Titanhand'],
        'vit' => ['Stout', 'Hardy', 'Tireless', 'Unyielding', 'Gianthearted'],
        'int' => ['Studious', 'Keen Mind', 'Deep Focus', 'Spellwise', 'Arcane Savant'],
        'dex' => ['Steady Hand', 'Sure Aim', 'Needlepoint', 'Deadeye', 'Eagle-Eyed'],
        'agi' => ['Lightfoot', 'Nimble', 'Fleetfoot', 'Windstep', 'Stormstride'],
    ];

    private const RARITIES = ['common', 'uncommon', 'rare', 'epic', 'legendary'];

    private const CHANCES = [600, 250, 120, 25, 5];

    private const BONUSES = [2, 4, 6, 9, 12];

    public static function rollSpecial(AdventurerClass $class, ?Randomizer $random = null): array
    {
        $random ??= new Randomizer;
        $roll = $random->getInt(1, 100);
        $rarity = match (true) {
            $roll <= 70 => 'uncommon',
            $roll <= 93 => 'rare',
            $roll <= 99 => 'epic',
            default => 'legendary',
        };

        $primary = CharacterAttributes::primary($class);
        $codes = ["attribute-$primary-$rarity"];
        if ($random->getInt(1, 100) > 95) {
            $codes[] = self::rollTrait($class, [$primary], $random);
        }

        return $codes;
    }

    public static function roll(AdventurerClass $class, ?Randomizer $random = null): array
    {
        $random ??= new Randomizer;
        $chance = $random->getInt(1, 100);
        $count = $chance > 95 ? 2 : (int) ($chance > 65);
        $codes = [];
        $used = [];
        for ($index = 0; $index < $count; $index++) {
            $code = self::rollTrait($class, $used, $random);
            $codes[] = $code;
            $used[] = explode('-', $code)[1];
        }

        return $codes;
    }

    private static function rollTrait(AdventurerClass $class, array $used, Randomizer $random): string
    {
        $preferred = match ($class) {
            AdventurerClass::Warrior => ['str', 'vit'],
            AdventurerClass::Ranger => ['dex', 'agi'],
            AdventurerClass::Mage => ['int', 'agi'],
            AdventurerClass::Cleric => ['int', 'vit'],
        };
        $rarityRoll = $random->getInt(1, 1000);
        $rank = 0;
        while ($rarityRoll > self::CHANCES[$rank]) {
            $rarityRoll -= self::CHANCES[$rank++];
        }
        $pool = [];
        foreach (array_keys(self::NAMES) as $stat) {
            if (! in_array($stat, $used, true)) {
                $pool[] = $stat;
                if (in_array($stat, $preferred, true)) {
                    $pool[] = $stat;
                }
            }
        }
        $stat = $pool[$random->getInt(0, count($pool) - 1)];

        return "attribute-$stat-".self::RARITIES[$rank];
    }

    public static function isNew(string $code): bool
    {
        return str_starts_with($code, 'attribute-');
    }

    public static function describe(string $code, AdventurerClass $class): array
    {
        if (self::isNew($code)) {
            [, $stat, $rarity] = explode('-', $code);
            $rank = array_search($rarity, self::RARITIES, true);
            if ($stat === 'speed') {
                $name = $rank === 3 ? 'Galefoot' : 'Windrunner';
                $stat = 'agi';
            } else {
                $name = self::NAMES[$stat][$rank];
            }
            $bonus = self::BONUSES[$rank];

            return compact('code', 'name', 'rarity', 'stat', 'bonus');
        }

        $trait = AdventurerTraits::describe([$code])[0];
        $trait['stat'] = match ($trait['stat']) {
            'power' => CharacterAttributes::primary($class),
            'speed' => 'agi',
            default => 'vit',
        };
        $trait['bonus'] = self::BONUSES[array_search($trait['rarity'], self::RARITIES, true)];

        return $trait;
    }

    public static function surcharge(string $code, int $baseFee): int
    {
        $rank = array_search(explode('-', $code)[2], self::RARITIES, true);

        return intdiv($baseFee * [20, 40, 60, 100, 160][$rank] + 99, 100);
    }

    public static function legacyBonus(string $code): array
    {
        [, $stat, $rarity] = explode('-', $code);
        $rank = array_search($rarity, self::RARITIES, true);

        return match ($stat) {
            'vit' => ['max_hp', [3, 5, 6, 8, 11][$rank]],
            'speed', 'agi' => ['armor', $rank + 1],
            default => ['power', $rank + 1],
        };
    }
}
