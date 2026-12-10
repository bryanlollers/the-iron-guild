<?php

namespace Tests\Concerns;

use App\Game\Combat\CombatSimulator;
use App\Models\Expedition;
use App\Models\Guild;
use Illuminate\Support\Str;

trait RecordsQuestOutcomes
{
    protected function recordQuestOutcomes(Guild $guild, string $quest, int $count, string $outcome = 'victory', string $status = Expedition::COMPLETED): void
    {
        for ($index = 0; $index < $count; $index++) {
            $expedition = $guild->expeditions()->make();
            $expedition->forceFill([
                'quest_code' => $quest,
                'status' => $status,
                'outcome' => $status === Expedition::COMPLETED ? $outcome : null,
                'started_at' => now()->subMinute()->format('Y-m-d H:i:s.u'),
                'due_at' => now(),
                'completed_at' => $status === Expedition::COMPLETED ? now() : null,
                'ruleset_version' => CombatSimulator::REPLAY_VERSION,
                'seed' => str_repeat('0', 64),
                'input_snapshot' => [],
                'dispatch_key' => (string) Str::uuid(),
                'request_hash' => str_repeat('0', 64),
            ])->save();
        }
    }
}
