<?php

namespace App\Game\Inventory;

final class EquipmentNames
{
    private const REGIONS = ['Lantern', 'Fenward', 'Glassmere', 'Ember', 'Frostgate', 'Starfall'];

    private const MARKS = ['Dawn', 'Wayfarer', 'Sentinel', 'Sentry', 'Marshal', 'Warden', 'Banner', 'Citadel', 'Oathkeeper', 'Crown'];

    private const STARTER_MARKS = [
        'common' => ['Plain', 'Basic', 'Worn', 'Field', 'Travel', 'Spare', 'Trail', 'Sturdy', 'Reinforced', 'Workhorse'],
        'uncommon' => ['Guard', 'Patrol', 'Watch', 'Militia', 'Garrison', 'Company', 'Border', 'Outpost', 'Veteran', 'Captain'],
    ];

    public static function starter(int $level, string $rarity): ?string
    {
        return self::STARTER_MARKS[$rarity][$level - 1] ?? null;
    }

    public static function pattern(int $level, bool $includeMark = true): string
    {
        return self::REGIONS[intdiv($level - 1, 10)].($includeMark ? ' '.self::mark($level) : '');
    }

    public static function mark(int $level): string
    {
        return self::MARKS[($level - 1) % 10];
    }
}
