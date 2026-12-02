<?php

namespace App\Models;

use App\Game\Combat\FormationType;
use App\Game\DungeonMode;
use App\Game\Guild\GuildHall;
use App\Game\Guild\ResearchCatalog;
use App\Game\Inventory\WorkshopCatalog;
use App\Game\QuestDifficulty;
use App\Game\Roster\PartyKind;
use App\Game\SiegeCatalog;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

#[Fillable(['name'])]
class Guild extends Model
{
    protected $attributes = [
        'gold' => 120,
        'hall_level' => 1,
    ];

    protected function casts(): array
    {
        return ['recruitment_refresh_at' => 'immutable_datetime', 'hall_upgrade_due_at' => 'immutable_datetime',
            'research_ranks' => 'array', 'research_due_at' => 'immutable_datetime'];
    }

    public function hall(): GuildHall
    {
        return new GuildHall($this->hall_level);
    }

    public function hallSummary(): array
    {
        $hall = $this->hall();
        $next = null;

        if ($hall->level < GuildHall::MAX_LEVEL) {
            $next = $hall->nextUpgrade($this->hallUpgradeRequirements($hall));
            $target = $next['target_level'];
            $next['research_unlock'] = match ($target) {
                ResearchCatalog::UNLOCK_HALL_LEVEL => 'All Rank I projects',
                ResearchCatalog::RANK_II_HALL_LEVEL => 'All Rank II projects',
                GuildHall::MAX_LEVEL => 'All Rank III projects',
                default => null,
            };
            $next['research_rank_unlocks'] = [];
            foreach (ResearchCatalog::PROJECTS as $code => [$name]) {
                foreach ([2, 3] as $rank) {
                    if (ResearchCatalog::rank($code, $rank)['hall_level'] === $target) {
                        $next['research_rank_unlocks'][] = ['name' => $name, 'rank' => $rank];
                    }
                }
            }
            $next['workshop_rarities'] = WorkshopCatalog::newlyUnlockedRarities($target);
            $next['raid_unlock'] = in_array($target, GuildHall::raidUnlockLevels(), true)
                ? Quest::query()->where('raid_hall_level', $target)->where('code', '<>', SiegeCatalog::CODE)
                    ->where('code', 'not like', '%'.DungeonMode::HARD_CODE_SUFFIX)->first(['title', 'suggested_level'])?->toArray()
                : null;
        }

        $activeResearch = $this->research_project;
        $activeResearchRank = ($this->research_ranks[$activeResearch] ?? 0) + 1;
        $drillsRank = $this->formationDrillsRank();

        return [
            'level' => $hall->level,
            'max_level' => GuildHall::MAX_LEVEL,
            'raid_unlock_level' => GuildHall::RAID_UNLOCK_LEVEL,
            'roster_capacity' => $this->rosterCapacity(),
            'advanced_formations_unlocked' => $drillsRank > 0,
            'formation_drills_rank' => $drillsRank,
            'formations' => array_map(static fn (FormationType $formation): array => [
                'type' => $formation->value,
                'required_rank' => $formation->requiredRank(),
                'unlocked' => $formation->requiredRank() <= $drillsRank,
                'slot_bonuses' => $formation->slotBonuses(),
            ], FormationType::cases()),
            'research_in_progress' => $activeResearch === null || ! $this->research_due_at?->isFuture() ? null : [
                'name' => ResearchCatalog::PROJECTS[$activeResearch][0],
                'rank' => $activeResearchRank,
                'duration_seconds' => ResearchCatalog::rank($activeResearch, $activeResearchRank)['seconds'],
                'due_at' => $this->research_due_at->toISOString(),
            ],
            'next_upgrade' => $next,
            'upgrade_in_progress' => $this->hall_upgrade_due_at === null ? null : [
                'target_level' => $hall->level + 1,
                'due_at' => $this->hall_upgrade_due_at->toISOString(),
            ],
        ];
    }

    private function hallUpgradeRequirements(GuildHall $hall): array
    {
        $firstLevel = $hall->questBandStart();
        $lastLevel = GuildHall::questCap($hall->level);
        $quests = Quest::query()->whereNull('raid_hall_level')
            ->whereBetween('suggested_level', [$firstLevel, $lastLevel])
            ->whereIn('difficulty', [QuestDifficulty::Normal->value, QuestDifficulty::Hard->value])
            ->orderByDesc('suggested_level')->orderBy('code')->get(['code', 'title', 'suggested_level', 'difficulty']);
        $hardQuests = $quests->where('difficulty', QuestDifficulty::Hard->value);
        $options = [
            'hard_quest_win' => $hardQuests->where('suggested_level', $lastLevel)->take(1)->values()->toArray(),
            'normal_quest_win' => $quests->where('difficulty', QuestDifficulty::Normal->value)->values()->toArray(),
        ];

        if ($hall->level + 1 >= 10 && $firstLevel < $lastLevel) {
            $options['additional_hard_quest_win'] = $hardQuests->where('suggested_level', '<', $lastLevel)->values()->toArray();
        }

        $raidHallLevel = $hall->prerequisiteRaidHallLevel();
        if ($raidHallLevel !== null) {
            $options['normal_raid_win'] = Quest::query()->where('raid_hall_level', $raidHallLevel)
                ->where('code', 'not like', '%'.DungeonMode::HARD_CODE_SUFFIX)->orderBy('code')->limit(1)->get(['code', 'title', 'suggested_level'])->toArray();
        }

        $won = $this->victoriousQuestCodes(array_column(array_merge(...array_values($options)), 'code'));

        $requirements = [];
        if ($hall->level === 2) {
            $recruits = $this->adventurers_count ?? $this->adventurers()->count();
            $requirements[] = ['code' => 'recruits', 'current' => $recruits, 'required' => 6, 'met' => $recruits >= 6];
        }

        foreach ($options as $code => $encounters) {
            $met = array_any($encounters, static fn (array $encounter): bool => $won->has($encounter['code']));
            $requirements[] = ['code' => $code, 'current' => (int) $met, 'required' => 1, 'met' => $met, 'encounters' => $encounters];
        }

        return $requirements;
    }

    public function effectiveResearchRanks(): array
    {
        $ranks = $this->research_ranks ?? [];
        if ($this->research_due_at !== null && ! $this->research_due_at->isFuture()) {
            $ranks[$this->research_project] = ($ranks[$this->research_project] ?? 0) + 1;
        }

        return $ranks;
    }

    public function researchEffect(string $code): int
    {
        $rank = $this->effectiveResearchRanks()[$code] ?? 0;

        return ResearchCatalog::PROJECTS[$code][2][$rank - 1] ?? 0;
    }

    public function formationDrillsRank(): int
    {
        return $this->effectiveResearchRanks()['speed'] ?? 0;
    }

    public function rosterCapacity(): int
    {
        return $this->hall()->capacity();
    }

    public function combatResearch(): array
    {
        $effects = ['max_hp', 'defense', 'magic_defense'];

        return array_fill_keys(['str', 'vit', 'dex', 'int', 'agi'], $this->researchEffect('attributes'))
            + array_combine($effects, array_map($this->researchEffect(...), $effects));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function adventurers(): HasMany
    {
        return $this->hasMany(Adventurer::class)->chaperone('guild');
    }

    public function recruitmentOffers(): HasMany
    {
        return $this->hasMany(RecruitmentOffer::class);
    }

    public function inventoryItems(): HasMany
    {
        return $this->hasMany(InventoryItem::class);
    }

    public function expeditions(): HasMany
    {
        return $this->hasMany(Expedition::class);
    }

    /**
     * @param  list<string>|null  $codes  limit the lookup to these quest codes
     * @return Collection<string, int> quest codes this guild has won, as keys
     */
    public function victoriousQuestCodes(?array $codes = null): Collection
    {
        return $this->expeditions()->victorious()
            ->when($codes !== null, static fn ($query) => $query->whereIn('quest_code', $codes))
            ->distinct()->pluck('quest_code')->flip();
    }

    /** Load what the guild summary response needs: the roster size and the expeditions in progress. */
    public function loadSummary(): static
    {
        return $this->loadCount('adventurers')->load(['pendingExpeditions' => static fn ($query) => $query
            ->select(['id', 'guild_id', 'quest_code', 'started_at', 'due_at', 'input_snapshot'])]);
    }

    public function pendingExpeditions(): HasMany
    {
        return $this->expeditions()->where('status', Expedition::PENDING)->orderBy('due_at')->orderBy('id');
    }

    public function updateNextExpedition(): void
    {
        $this->active_expedition_id = $this->pendingExpeditions()->value('id');
        $this->save();
    }

    public function activities(): HasMany
    {
        return $this->hasMany(GuildActivity::class);
    }

    public function workshopJobs(): HasMany
    {
        return $this->hasMany(WorkshopJob::class);
    }

    public function recordActivity(string $kind, string $description): void
    {
        $this->activities()->create(['kind' => $kind, 'description' => $description]);
    }

    public function parties(): HasMany
    {
        return $this->hasMany(Party::class);
    }

    /** @return EloquentCollection<int, Party> saved lineups of one kind, with members loaded for lineup checks */
    public function lineups(PartyKind $kind): EloquentCollection
    {
        return $this->parties()->where('kind', $kind)->with('members.guild')->get();
    }
}
