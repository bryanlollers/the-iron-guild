<?php

namespace App\Http\Resources;

use App\Actions\Guild\TrackAchievements;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class GuildResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $pending = $this->resource->pendingExpeditions()->get(['id', 'quest_code', 'started_at', 'due_at', 'input_snapshot']);
        $next = $pending->first();

        return [
            'id' => (string) $this->id,
            'name' => $this->name,
            'achievement_title' => TrackAchievements::title($this->achievement_title),
            'gold' => $this->gold,
            'roster_count' => $this->adventurers_count ?? $this->resource->adventurers()->count(),
            'active_expedition_id' => $next === null ? null : (string) $next->id,
            'active_expedition_quest_code' => $next?->quest_code,
            'active_expeditions' => $pending->map(static fn ($expedition): array => [
                'id' => (string) $expedition->id,
                'quest_code' => $expedition->quest_code,
                'quest_title' => $expedition->input_snapshot['quest_title'] ?? $expedition->quest_code,
                'party_name' => $expedition->input_snapshot['party_name'] ?? null,
                'is_raid' => isset($expedition->input_snapshot['waves']),
                'started_at' => CarbonImmutable::parse($expedition->started_at, 'UTC')->toISOString(),
                'due_at' => $expedition->due_at->toISOString(),
            ])->all(),
            'hall' => $this->resource->hallSummary(),
        ];
    }
}
