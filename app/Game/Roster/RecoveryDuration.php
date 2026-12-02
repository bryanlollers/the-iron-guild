<?php

namespace App\Game\Roster;

final class RecoveryDuration
{
    private const MIN_MINUTES = 5;

    private const MAX_MINUTES = 60;

    public static function baseMinutes(int $level): int
    {
        $level = max(1, min(Progression::MAX_LEVEL, $level));

        return (int) round(
            self::MIN_MINUTES
            + ($level - 1) * (self::MAX_MINUTES - self::MIN_MINUTES) / (Progression::MAX_LEVEL - 1)
        );
    }

    public static function minutes(int $level, int $reduction = 0): int
    {
        return (int) round(
            self::baseMinutes($level) * (100 - $reduction) / 100
        );
    }
}
