<?php

namespace App\Http\Resources;

use App\Game\Combat\CombatPower;
use App\Game\Roster\PartyRoleScores;
use App\Game\Roster\Progression;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AdventurerResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $level = $this->resource->level();
        $cap = $this->resource->levelCap();

        $profile = $this->resource->combatProfile();

        return [
            'id' => (string) $this->id,
            'name' => $this->name,
            'class_code' => $this->class_code->value,
            'special_recruit' => (bool) $this->special_recruit,
            'xp' => $this->xp,
            'level' => $level,
            'level_cap' => $cap,
            'next_level_xp' => $level < $cap ? Progression::xpForLevel($level + 1) : null,
            'traits' => $profile['traits'],
            'combat_profile' => $profile,
            ...$this->resource->combatPowerBreakdown($profile),
            'durability' => CombatPower::durability($profile['derived'], $level),
            'party_role_scores' => PartyRoleScores::fromStats($profile['derived']),
            'stats' => $this->resource->effectiveStats(),
            'busy' => (bool) $this->busy,
            'recovering_until' => $this->resource->recoveryDeadline()?->toISOString(),
            'equipment' => InventoryItemResource::collection($this->equipment),
        ];
    }
}
