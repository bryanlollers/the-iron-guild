<?php

namespace App\Models;

use App\Game\DungeonCatalog;
use App\Game\DungeonMode;
use App\Game\Guild\GuildHall;
use App\Game\Guild\ResearchCatalog;
use App\Game\Roster\PartyKind;
use App\Game\SiegeCatalog;
use Illuminate\Database\Eloquent\Builder;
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

    /** Quests, plus raids at hall levels that still open dispatchable dungeons. */
    public function scopeDispatchable(Builder $query): Builder
    {
        return $query->where(static fn (Builder $quests): Builder => $quests->whereNull('raid_hall_level')
            ->orWhereIn('raid_hall_level', GuildHall::raidUnlockLevels()));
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
        return $this->raid_hall_level !== null && DungeonMode::isHardCode($this->code)
            ? DungeonMode::normalCode($this->code)
            : null;
    }

    /**
     * Why a saved lineup cannot be dispatched to this encounter, or null when its kind and shape fit.
     * Availability (expeditions, recovery) and Hall locks are checked separately at dispatch.
     */
    public function lineupIssue(Party $party): ?string
    {
        return $this->partyKindIssue($party) ?? $this->lineupShapeIssue($party);
    }

    /** @param iterable<Party> $parties @return array<string, string|null> assessed lineup issues keyed by party id */
    public function partyIssues(iterable $parties): array
    {
        $issues = [];
        foreach ($parties as $party) {
            $issues[(string) $party->id] = $this->lineupIssue($party);
        }

        return $issues;
    }

    public function partyKindIssue(Party $party): ?string
    {
        $raid = $this->raid_hall_level !== null;
        $siege = $this->code === SiegeCatalog::CODE;
        if ($party->kind === PartyKind::forEncounter($raid, $siege)) {
            return null;
        }

        return $siege ? 'Choose a Siege Group.' : ($raid ? 'Choose a raid group.' : 'Choose a quest party.');
    }

    public function lineupShapeIssue(Party $party): ?string
    {
        if ($this->code === SiegeCatalog::CODE) {
            $fits = count($party->siege_formations ?? []) === PartyKind::Siege->partyCount()
                && $this->lineupSlots($party) === range(1, SiegeCatalog::SIZE)
                && ! $party->members->contains(fn (Adventurer $member): bool => $member->level() !== $this->suggested_level);

            return $fits ? null : $this->siegeLineupRequirement();
        }
        if ($this->raid_hall_level === null) {
            return null;
        }

        $partySize = DungeonCatalog::RAID_PARTY_SIZE;
        if ($party->second_formation_type === null || $party->members->where('pivot.slot', '<=', $partySize)->count() !== $partySize) {
            return 'Choose a split raid group with four members in each party.';
        }
        if ($party->members->count() === DungeonCatalog::RAID_SIZE
            && $this->lineupSlots($party) !== range(1, DungeonCatalog::RAID_SIZE)) {
            return 'Choose a split raid group with four members in each party.';
        }
        if ($party->members->count() !== DungeonCatalog::RAID_SIZE
            || $party->members->contains(fn (Adventurer $member): bool => $member->level() < $this->suggested_level)) {
            return 'Dungeon raids require exactly '.DungeonCatalog::RAID_SIZE." adventurers at level {$this->suggested_level} or higher.";
        }

        return null;
    }

    /** @return list<int> */
    private function lineupSlots(Party $party): array
    {
        return $party->members->pluck('pivot.slot')->map(static fn ($slot): int => (int) $slot)->all();
    }

    public function siegeLineupRequirement(): string
    {
        return "The Siege requires six full parties of level {$this->suggested_level} adventurers in saved order.";
    }

    public function rewardItem(): BelongsTo
    {
        return $this->belongsTo(ItemDefinition::class, 'reward_item_code');
    }
}
