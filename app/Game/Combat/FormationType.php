<?php

namespace App\Game\Combat;

use App\Game\Roster\PartyKind;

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

    /** Formation bonuses cover the first four slots of a party. */
    public const SLOTS = PartyKind::SLOTS_PER_PARTY;

    /**
     * The bonus this formation grants the adventurer in a party slot.
     *
     * @return array{stat: 'damage_reduction'|'attack', percent: int}|null
     */
    public function slotBonus(int $slot): ?array
    {
        if ($this === self::Standard || $slot < 1 || $slot > self::SLOTS) {
            return null;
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
            return ['stat' => 'damage_reduction', 'percent' => $reduction];
        }

        return ['stat' => 'attack', 'percent' => $this === self::Assault && $slot === 4 ? 10 : 5];
    }

    /** @return list<array{stat: 'damage_reduction'|'attack', percent: int}|null> bonuses for slots 1 through SLOTS */
    public function slotBonuses(): array
    {
        return array_map($this->slotBonus(...), range(1, self::SLOTS));
    }

    public function apply(array $profile, int $slot, int $size): array
    {
        $bonus = $this->slotBonus($slot);
        if ($size < 2 || $slot > min($size, self::SLOTS) || $bonus === null) {
            return $profile;
        }

        if ($bonus['stat'] === 'damage_reduction') {
            $profile['damage_reduction'] = min(30, ($profile['damage_reduction'] ?? 0) + $bonus['percent']);

            return $profile;
        }

        $profile['attack'] = intdiv($profile['attack'] * (100 + $bonus['percent']), 100);

        return $profile;
    }
}
