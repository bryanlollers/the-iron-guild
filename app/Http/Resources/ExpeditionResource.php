<?php

namespace App\Http\Resources;

use App\Game\Combat\CombatPower;
use App\Game\Combat\CombatSimulator;
use App\Game\DungeonCatalog;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ExpeditionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $members = [];
        foreach (array_values($this->input_snapshot['members'] ?? []) as $index => $member) {
            $members[] = [
                'slot' => $index + 1,
                'name' => $member['name'],
                'class_code' => $member['class_code'] ?? null,
                'level' => $member['combat']['level'] ?? null,
                'combat_power' => CombatPower::fromExpeditionSnapshot($member),
            ];
        }

        return [
            'id' => (string) $this->id,
            'party_id' => $this->party_id === null ? null : (string) $this->party_id,
            'party_name' => $this->input_snapshot['party_name'],
            'formation_type' => $this->input_snapshot['formation_type'] ?? 'standard',
            ...array_intersect_key($this->input_snapshot, array_flip(['second_formation_type', 'swapped_lanes', 'siege_formations'])),
            ...isset($this->input_snapshot['lane_plan']) ? ['lanes' => DungeonCatalog::LANE_NAMES] : [],
            'members' => $members,
            'quest_code' => $this->quest_code,
            'quest_title' => $this->input_snapshot['quest_title'],
            'is_raid' => isset($this->input_snapshot['waves']),
            'combat_model' => CombatSimulator::modelName((int) $this->ruleset_version),
            'status' => $this->status,
            'outcome' => $this->outcome,
            'started_at' => CarbonImmutable::parse($this->started_at, 'UTC')->toISOString(),
            'due_at' => $this->due_at->toISOString(),
            'completed_at' => $this->completed_at?->toISOString(),
            'rewards' => $this->reward_summary,
        ];
    }
}
