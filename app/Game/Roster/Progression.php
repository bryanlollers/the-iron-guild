<?php

namespace App\Game\Roster;

final class Progression
{
    public const MAX_LEVEL = 60;

    public static function xpForLevel(int $level): int
    {
        return 20 * ($level - 1) * $level;
    }

    public static function levelForXp(int $xp): int
    {
        return min(self::MAX_LEVEL, (int) floor((1 + sqrt(1 + max(0, $xp) / 5)) / 2));
    }
}
