<?php

namespace App\Game\Roster;

final class AdventurerTraits
{
    private const CATALOG = [
        'stout' => ['Stout', 'common', 'max_hp', 3],
        'strong-armed' => ['Strong-Armed', 'common', 'power', 1],
        'thick-skinned' => ['Thick-Skinned', 'common', 'armor', 1],
        'nimble' => ['Nimble', 'common', 'speed', 1],
        'hardy' => ['Hardy', 'uncommon', 'max_hp', 5],
        'vigorous' => ['Vigorous', 'uncommon', 'power', 2],
        'sureguard' => ['Sureguard', 'uncommon', 'armor', 2],
        'fleetfoot' => ['Fleetfoot', 'uncommon', 'speed', 1],
        'tireless' => ['Tireless', 'rare', 'max_hp', 6],
        'heavy-handed' => ['Heavy-Handed', 'rare', 'power', 3],
        'ironhide' => ['Ironhide', 'rare', 'armor', 3],
        'quickstep' => ['Quickstep', 'rare', 'speed', 1],
        'unyielding' => ['Unyielding', 'epic', 'max_hp', 8],
        'mighty' => ['Mighty', 'epic', 'power', 4],
        'stoneborn' => ['Stoneborn', 'epic', 'armor', 4],
        'galefoot' => ['Galefoot', 'epic', 'speed', 1],
        'gianthearted' => ['Gianthearted', 'legendary', 'max_hp', 11],
        'titanhand' => ['Titanhand', 'legendary', 'power', 5],
        'adamant' => ['Adamant', 'legendary', 'armor', 5],
        'windrunner' => ['Windrunner', 'legendary', 'speed', 2],
    ];

    private const RECRUITMENT_SURCHARGES = ['common' => 5, 'uncommon' => 10, 'rare' => 15, 'epic' => 25, 'legendary' => 40];

    public static function recruitmentSurcharge(array $codes, int $baseFee = 25): int
    {
        $surcharge = 0;
        foreach ($codes as $code) {
            $surcharge += AttributeTraits::isNew($code)
                ? AttributeTraits::surcharge($code, $baseFee)
                : self::RECRUITMENT_SURCHARGES[self::CATALOG[$code][1]];
        }

        return $surcharge;
    }

    public static function describe(array $codes): array
    {
        return array_map(static function (string $code): array {
            [$name, $rarity, $stat, $bonus] = self::CATALOG[$code];

            return compact('code', 'name', 'rarity', 'stat', 'bonus');
        }, $codes);
    }

    public static function apply(array $stats, array $codes): array
    {
        foreach ($codes as $code) {
            [$stat, $bonus] = AttributeTraits::isNew($code)
                ? AttributeTraits::legacyBonus($code)
                : array_slice(self::CATALOG[$code], 2);
            if ($stat === 'speed') {
                [$stat, $bonus] = AttributeTraits::legacyBonus('attribute-agi-'.self::CATALOG[$code][1]);
            }
            $stats[$stat] += $bonus;
        }

        return $stats;
    }
}
