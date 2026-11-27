<?php

namespace App\Http\Resources;

use App\Game\Roster\CharacterAttributes;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class RecruitmentOfferResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $traits = $this->trait_codes ?? [];
        $guild = $request->user()->guild;
        $profile = CharacterAttributes::profile($this->class_code, $this->level, $traits, research: $guild->combatResearch(),
            specialRecruit: (bool) $this->special_recruit, turnBased: true);

        return [
            'id' => (string) $this->id,
            'name' => $this->name,
            'class_code' => $this->class_code->value,
            'locked' => $this->lock_slot !== null,
            'special_recruit' => (bool) $this->special_recruit,
            'level' => $this->level,
            'cost_gold' => $this->resource->hiringFee(),
            'traits' => $profile['traits'],
            'combat_profile' => $profile,
            'stats' => $this->class_code->statsAtLevel($this->level, $traits),
        ];
    }
}
