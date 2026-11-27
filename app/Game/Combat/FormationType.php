<?php

namespace App\Game\Combat;

enum FormationType: string
{
    case Standard = 'standard';
    case ShieldWall = 'shield_wall';
    case Spearhead = 'spearhead';
    case Assault = 'assault';

    public function requiredRank(): int
    {
        return match ($this) {
            self::Standard => 0,
            self::ShieldWall => 1,
            self::Spearhead => 2,
            self::Assault => 3,
        };
    }

    public function apply(array $profile, int $slot, int $size): array
    {
        if ($size < 2 || $slot < 1 || $slot > min($size, 4) || $this === self::Standard) {
            return $profile;
        }

        $reduction = match ($this) {
            self::ShieldWall => match ($slot) {
                1 => 10,
                2 => 5,
                default => 0,
            },
            self::Spearhead => $slot === 1 ? 10 : 0,
            default => 0,
        };
        if ($reduction > 0) {
            $profile['damage_reduction'] = min(30, ($profile['damage_reduction'] ?? 0) + $reduction);

            return $profile;
        }

        $attackBonus = $this === self::Assault && $slot === 4 ? 10 : 5;
        $profile['attack'] = intdiv($profile['attack'] * (100 + $attackBonus), 100);

        return $profile;
    }
}
