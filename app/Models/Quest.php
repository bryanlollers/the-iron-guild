<?php

namespace App\Models;

use App\Game\Guild\GuildHall;
use App\Game\Guild\ResearchCatalog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Quest extends Model
{
    public $incrementing = false;

    public $timestamps = false;

    protected $primaryKey = 'code';

    protected $keyType = 'string';

    protected function casts(): array
    {
        return ['enemy_formation' => 'array', 'loot_table' => 'array'];
    }

    public function requiredHallLevel(): int
    {
        if ($this->normalRaidCode() !== null) {
            return GuildHall::MAX_LEVEL;
        }

        return $this->raid_hall_level ?? GuildHall::requiredLevelForQuest($this->suggested_level);
    }

    /** @return array{gold: int, adventurer_pay: int} */
    public function victoryGold(?Guild $guild): array
    {
        $gold = ResearchCatalog::adjust($this->victory_gold, $guild?->researchEffect('gold') ?? 0);
        $pay = ($guild?->hall_level ?? 0) >= 4 ? intdiv($gold * 5, 100) : 0;

        return ['gold' => $gold, 'adventurer_pay' => $pay];
    }

    public function normalRaidCode(): ?string
    {
        return $this->raid_hall_level !== null && str_ends_with($this->code, '-hard')
            ? substr($this->code, 0, -5)
            : null;
    }

    public function rewardItem(): BelongsTo
    {
        return $this->belongsTo(ItemDefinition::class, 'reward_item_code');
    }
}
