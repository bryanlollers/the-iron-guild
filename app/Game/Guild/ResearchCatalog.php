<?php

namespace App\Game\Guild;

final class ResearchCatalog
{
    public const UNLOCK_HALL_LEVEL = 5;

    public const RANK_II_HALL_LEVEL = 15;

    private const ATTRIBUTE_PROJECTS = ['str', 'vit', 'dex', 'int', 'agi'];

    private const RANK_TERMS = [
        1 => ['gold' => 2200, 'seconds' => 21600],
        2 => ['gold' => 11500, 'seconds' => 43200],
        3 => ['gold' => 32000, 'seconds' => 86400],
    ];

    private const RETIRED_BASE_GOLD = [
        'hall_gold' => 7000,
        'capacity' => 14000,
        'hard_gold' => 20400,
    ];

    public const PROJECTS = [
        'recovery' => ['Field Medicine', '% shorter expedition recovery', [5, 10, 15]],
        'xp' => ['Veteran Instructors', '% more expedition XP', [5, 10, 15]],
        'gold' => ['Guild Contracting', '% more victory gold', [5, 10, 15]],
        'workshop_queue' => ['Workshop Scheduling', 'additional Workshop queue capacity', [1, 2, 3]],
        'attributes' => ['Attribute Drills', 'to all attributes', [1, 2, 3]],
        'forge_gold' => ['Quartermaster’s Ledger', '% less gold to craft equipment', [5, 10, 15]],
        'process_time' => ['Efficient Workshops', '% shorter material processing', [5, 10, 15]],
        'quest_salvage' => ['Expedition Salvage', '% chance of one extra quest material', [25, 50, 100]],
        'recruit_gold' => ['Recruiting Network', 'percentage points to special recruit chance per slot', [5, 10, 15]],
        'recruit_count' => ['Recruitment Outreach', 'Additional candidates per refresh', [1, 2, 3]],
        'max_hp' => ['Fortified Banners', '% more maximum HP', [3, 6, 10]],
        'forge_time' => ['Forge Discipline', '% shorter equipment crafting', [5, 10, 15]],
        'defense' => ['Shield Drills', '% more Defense', [3, 6, 10]],
        'magic_defense' => ['Wardcraft', '% more Magic Defense', [3, 6, 10]],
        'raid_appraisal' => ['Raid Appraisal', '% chance to roll dungeon equipment rarity twice and keep the higher result', [5, 10, 15]],
        'quest_time' => ['Field Logistics', '% shorter quest expeditions', [5, 10, 15]],
        'raid_salvage' => ['Relic Recovery', '% chance of one extra ordinary raid material', [10, 20, 30]],
        'catalyst' => ['Catalyst Recovery', '% chance of one extra raid catalyst', [10, 20, 30]],
        'speed' => ['Formation Drills', 'Unlocks a formation for parties and raids', [0, 0, 0]],
        'raid_time' => ['Siege Logistics', '% shorter dungeon raids', [5, 10, 15]],
    ];

    public static function rank(string $code, int $rank): array
    {
        [, , $effects] = self::PROJECTS[$code];

        return [
            'rank' => $rank,
            'hall_level' => match ($rank) {
                1 => self::UNLOCK_HALL_LEVEL,
                2 => self::RANK_II_HALL_LEVEL,
                3 => GuildHall::MAX_LEVEL,
            },
            ...self::RANK_TERMS[$rank],
            'effect' => $effects[$rank - 1],
        ];
    }

    public static function currentCode(string $code): string
    {
        return in_array($code, self::ATTRIBUTE_PROJECTS, true) ? 'attributes' : $code;
    }

    public static function currentRanks(array $ranks): array
    {
        $current = [];
        foreach ($ranks as $code => $rank) {
            $code = self::currentCode($code);
            if (isset(self::PROJECTS[$code])) {
                $current[$code] = max($current[$code] ?? 0, $rank);
            }
        }

        return $current;
    }

    public static function retiredRefund(string $code, int $rank): int
    {
        return intdiv((self::RETIRED_BASE_GOLD[$code] ?? 0) * ($rank + 1), 2);
    }

    public static function adjust(int $value, int $percent): int
    {
        return intdiv($value * (100 + $percent), 100);
    }
}
