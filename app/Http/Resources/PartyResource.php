<?php

namespace App\Http\Resources;

use App\Game\Roster\PartyKind;
use App\Models\Adventurer;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PartyResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $members = $this->members->map(fn (Adventurer $member): array => [
            'slot' => (int) $member->pivot->slot,
            'adventurer_id' => (string) $member->getKey(),
            'name' => $member->name,
            'class_code' => $member->class_code->value,
            'level' => $member->level(),
            ...$member->combatPowerBreakdown(),
            'recovering_until' => $member->recoveryDeadline()?->toISOString(),
            'busy' => (bool) $member->busy,
        ]);

        return [
            'id' => (string) $this->id,
            'name' => $this->name,
            'kind' => $this->kind->value,
            'formation_type' => $this->formation_type->value,
            'second_formation_type' => $this->second_formation_type?->value,
            ...($this->kind === PartyKind::Siege ? ['siege_formations' => $this->siege_formations] : []),
            'members' => $members->all(),
            'total_combat_power' => $members->sum('combat_power'),
            'locked' => (bool) $this->locked,
        ];
    }
}
