<?php

namespace App\Models;

use App\Game\Combat\CombatResult;
use App\Game\Combat\CombatSimulator;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Hidden(['seed', 'input_snapshot', 'dispatch_key', 'request_hash'])]
class Expedition extends Model
{
    public const PENDING = 'pending';

    public const COMPLETED = 'completed';

    public $timestamps = false;

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected function casts(): array
    {
        return [
            'due_at' => 'immutable_datetime',
            'completed_at' => 'immutable_datetime',
            'input_snapshot' => 'array',
            'reward_summary' => 'array',
        ];
    }

    public function scopeCurrentRuleset(Builder $query): Builder
    {
        return $query->whereIn('ruleset_version', CombatSimulator::CURRENT_RULESETS);
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->currentRuleset()->where('status', self::PENDING);
    }

    public function scopeVictorious(Builder $query): Builder
    {
        return $query->currentRuleset()->where('status', self::COMPLETED)->where('outcome', CombatResult::VICTORY);
    }

    /** @return list<string> item codes granted by this expedition's rewards */
    public function rewardItemCodes(): array
    {
        $rewards = $this->reward_summary ?? [];

        return array_values(array_unique([
            ...(isset($rewards['loot']['item_code']) ? [$rewards['loot']['item_code']] : []),
            ...array_column($rewards['siege_loot'] ?? [], 'item_code'),
        ]));
    }

    public function journal(): HasOne
    {
        return $this->hasOne(ExpeditionJournal::class);
    }
}
