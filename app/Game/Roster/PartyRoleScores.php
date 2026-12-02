<?php

namespace App\Game\Roster;

final class PartyRoleScores
{
    /**
     * Base Auto-Fill scores before formation and party composition preferences.
     *
     * @return array{healing: float, damage: float}
     */
    public static function fromStats(array $stats): array
    {
        return [
            'healing' => (float) ($stats['healing'] ?? 0)
                * (1 + ($stats['healing_done'] ?? 0) / 100),
            'damage' => (float) ($stats['attack'] ?? 0)
                * (1 + ($stats['damage_boost'] ?? 0) / 100)
                * (1 + (float) ($stats['crit'] ?? 0) * ($stats['crit_damage'] ?? 0) / 10000),
        ];
    }
}
