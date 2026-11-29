<?php

namespace App\Actions\Expeditions;

use App\Actions\Guild\UpgradeHall;
use App\Game\Combat\CombatResult;
use App\Game\Combat\CombatRules;
use App\Game\Combat\CombatSimulator;
use App\Game\Combat\FormationType;
use App\Game\DungeonCatalog;
use App\Game\Guild\GuildConflict;
use App\Game\Guild\GuildHall;
use App\Game\Guild\ResearchCatalog;
use App\Game\SiegeCatalog;
use App\Models\Adventurer;
use App\Models\Expedition;
use App\Models\Guild;
use App\Models\Quest;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DispatchExpedition
{
    public function __construct(private PublishExpedition $publisher, private UpgradeHall $upgrades) {}

    public function handle(Guild $guild, string $partyId, string $questCode, string $key, bool $swapLanes = false): Expedition
    {
        $fingerprint = hash('sha256', $partyId.':'.$questCode.($swapLanes ? ':swap' : ''));

        $expedition = DB::transaction(function () use ($guild, $partyId, $questCode, $key, $fingerprint, $swapLanes): Expedition {
            $guild = Guild::query()->lockForUpdate()->findOrFail($guild->getKey());
            $existing = $guild->expeditions()->where('dispatch_key', $key)->first();

            if ($existing !== null) {
                if ($existing->request_hash !== $fingerprint) {
                    throw new GuildConflict('idempotency_conflict', 'This dispatch key was already used for a different expedition.');
                }

                return $existing;
            }

            $guild = $this->upgrades->completeDue($guild);
            $party = $guild->parties()->with(['members.equipment.definition', 'members.guild'])->findOrFail($partyId);
            $quest = Quest::find($questCode);
            if ($quest === null) {
                throw ValidationException::withMessages(['quest_code' => 'Choose a quest from the board.']);
            }

            if ($guild->pendingExpeditions()->where('quest_code', $questCode)->exists()) {
                throw new GuildConflict('expedition_active', 'A group has already been dispatched to this quest or dungeon.');
            }
            $raid = $quest->raid_hall_level !== null;
            $siege = $quest->code === SiegeCatalog::CODE;
            if ($raid && ! in_array($quest->raid_hall_level, GuildHall::raidUnlockLevels(), true)) {
                throw new GuildConflict('raid_unavailable', 'This dungeon is no longer available for dispatch.');
            }
            if ($party->kind !== ($siege ? 'siege' : ($raid ? 'raid' : 'quest'))) {
                throw ValidationException::withMessages(['party_id' => $siege ? 'Choose a Siege Group.' : ($raid ? 'Choose a raid group.' : 'Choose a quest party.')]);
            }

            $requiredHallLevel = $quest->requiredHallLevel();
            if ($guild->hall()->level < $requiredHallLevel) {
                throw new GuildConflict($raid ? 'raid_locked' : 'quest_locked', $raid
                    ? "This dungeon unlocks at Guild Hall level $requiredHallLevel."
                    : "This quest unlocks at Guild Hall level $requiredHallLevel.");
            }
            $normalRaid = $quest->normalRaidCode();
            if ($normalRaid !== null && ! $guild->expeditions()
                ->where('quest_code', $normalRaid)->where('status', Expedition::COMPLETED)
                ->where('outcome', CombatResult::VICTORY)->exists()) {
                throw new GuildConflict('raid_normal_clear_required', 'Win this dungeon on Normal to unlock Hard mode.');
            }

            if ($party->members->isEmpty()) {
                throw ValidationException::withMessages(['party_id' => 'Add at least one member to this party.']);
            }
            $busy = $party->members->filter(static fn (Adventurer $member): bool => (bool) $member->busy);
            if ($busy->isNotEmpty()) {
                throw new GuildConflict('members_on_expedition', 'Already on an expedition: '.$busy->pluck('name')->implode(', ').'.');
            }
            $recovering = $party->members->filter(static fn (Adventurer $member): bool => $member->recoveryDeadline() !== null);
            if ($recovering->isNotEmpty()) {
                throw new GuildConflict('members_recovering', 'Still recovering: '.$recovering->pluck('name')->implode(', ').'.');
            }

            $questLimit = $guild->hall()->level;
            if (! $raid && $guild->pendingExpeditions()
                ->whereIn('quest_code', Quest::query()->whereNull('raid_hall_level')->select('code'))
                ->count() >= $questLimit) {
                throw new GuildConflict('quest_dispatch_limit', "All $questLimit quest dispatch slots are in use. Wait for an expedition to finish.");
            }

            $layout = $raid && ! $siege ? DungeonCatalog::laneLayout($questCode, true) : null;
            if ($layout !== null) {
                $layout['marked_strike_damage'] = DungeonCatalog::markedStrikeDamage($quest->raid_hall_level);
            }
            if ($siege && ($swapLanes || count($party->siege_formations ?? []) !== 6
                || $party->members->pluck('pivot.slot')->map(static fn ($slot): int => (int) $slot)->all() !== range(1, SiegeCatalog::SIZE)
                || $party->members->contains(fn (Adventurer $member): bool => $member->level() !== $quest->suggested_level))) {
                throw ValidationException::withMessages(['party_id' => "The Siege requires six full parties of level {$quest->suggested_level} adventurers in saved order."]);
            }
            if (($raid && ! $siege && ($party->second_formation_type === null
                || $party->members->where('pivot.slot', '<=', 4)->count() !== 4))
                || ($swapLanes && ! $raid)) {
                throw ValidationException::withMessages(['party_id' => $raid
                    ? 'Choose a split raid group with four members in each party.'
                    : 'Choose a lineup matching this expedition format.']);
            }
            if ($raid && ! $siege && (
                $party->members->count() !== 8
                || $party->members->contains(fn (Adventurer $member): bool => $member->level() < $quest->suggested_level)
            )) {
                throw ValidationException::withMessages([
                    'party_id' => "Dungeon raids require exactly 8 adventurers at level {$quest->suggested_level} or higher.",
                ]);
            }

            $formation = static fn (array $enemies): array => CombatRules::enemyFormation(
                $enemies,
                $quest->suggested_level,
                $raid ? 'normal' : $quest->difficulty,
                $quest->code,
                turnBased: true,
            );

            $formationRank = $guild->formationDrillsRank();
            $partyFormation = $party->formation_type->requiredRank() <= $formationRank ? $party->formation_type : FormationType::Standard;
            $secondFormation = $party->second_formation_type !== null && $party->second_formation_type->requiredRank() <= $formationRank
                ? $party->second_formation_type : FormationType::Standard;
            $siegeFormations = array_map(static function (string $value) use ($formationRank): FormationType {
                $formation = FormationType::from($value);

                return $formation->requiredRank() <= $formationRank ? $formation : FormationType::Standard;
            }, $party->siege_formations ?? []);
            $members = $party->members;
            if ($swapLanes) {
                $members = $members->slice(4)->concat($members->take(4))->values();
            }
            $waves = $siege ? $quest->enemy_formation : ($raid ? array_map($formation, $quest->enemy_formation) : []);
            if ($layout !== null) {
                $waves = DungeonCatalog::laneWaves($waves, $layout, $normalRaid !== null, turnBased: true, suggestedLevel: $quest->suggested_level);
            }
            $now = now('UTC')->toImmutable();
            $expedition = $guild->expeditions()->make();
            $expedition->forceFill([
                'party_id' => $party->id,
                'quest_code' => $quest->code,
                'status' => Expedition::PENDING,
                'started_at' => $now->format('Y-m-d H:i:s.u'),
                'due_at' => $now->addSeconds(ResearchCatalog::adjust($quest->duration_seconds, -$guild->researchEffect($raid ? 'raid_time' : 'quest_time'))),
                'ruleset_version' => $siege ? CombatSimulator::SIEGE_VERSION : ($raid ? CombatSimulator::MARKED_STRIKE_VERSION : CombatSimulator::REPLAY_VERSION),
                'seed' => bin2hex(random_bytes(32)),
                'dispatch_key' => $key,
                'request_hash' => $fingerprint,
                'input_snapshot' => [
                    'party_name' => $party->name,
                    'prioritized_targeting' => true,
                    'formation_type' => ($swapLanes ? $secondFormation : $partyFormation)->value,
                    ...($layout !== null ? ['raid_layout' => 'lanes-v1', 'lane_plan' => $layout, 'swapped_lanes' => $swapLanes, 'second_formation_type' => ($swapLanes ? $partyFormation : $secondFormation)->value] : []),
                    ...($siege ? ['siege_formations' => array_map(static fn (FormationType $formation): string => $formation->value, $siegeFormations)] : []),
                    'members' => $members->map(static fn (Adventurer $member): array => [
                        'id' => (string) $member->id,
                        'name' => $member->name,
                        'class_code' => $member->class_code->value,
                        ...$member->combatPowerBreakdown(),
                        'equipment' => $member->equipment->map(static fn ($item): array => [
                            'id' => (string) $item->id,
                            'item_code' => $item->item_code,
                            'name' => $item->definition->name,
                            'slot' => $item->slot,
                            'bonuses' => $item->bonuses(),
                        ])->all(),
                        ...$member->effectiveStats(),
                        'combat' => ($siege
                            ? ($siegeFormations[intdiv($member->pivot->slot - 1, 4)] ?? FormationType::Standard)
                            : ($raid && $member->pivot->slot > 4 ? $secondFormation : $partyFormation))->apply(
                                CombatRules::ally($member->combatProfile(), $member->level(), withSkills: true),
                                $raid ? ($member->pivot->slot - 1) % 4 + 1 : $member->pivot->slot,
                                $raid ? 4 : $party->members->count(),
                            ),
                    ])->all(),
                    'quest_title' => $quest->title,
                    'difficulty' => $siege ? 'siege' : ($raid ? ($normalRaid === null ? 'normal' : 'hard') : $quest->difficulty),
                    'briefing' => $quest->briefing,
                    'victory_text' => $quest->victory_text,
                    'defeat_text' => $quest->defeat_text,
                    ...($raid
                            ? ['waves' => $waves]
                            : ['enemies' => CombatRules::questFormation($quest->enemy_formation, $quest->suggested_level, $quest->difficulty, $quest->code)]),
                    ...$quest->victoryGold($guild),
                    'xp' => ResearchCatalog::adjust($quest->victory_xp_per_member, $guild->researchEffect('xp')),
                    'recovery_minutes' => ResearchCatalog::adjust(60, -$guild->researchEffect('recovery')),
                    'salvage_chance' => $guild->researchEffect($raid ? 'raid_salvage' : 'quest_salvage'),
                    'catalyst_chance' => $raid ? $guild->researchEffect('catalyst') : 0,
                    ...($raid && ! $siege ? ['raid_appraisal_chance' => $guild->researchEffect('raid_appraisal')] : []),
                    'loot_table' => $quest->loot_table,
                    'item' => $siege ? null : ['code' => $quest->rewardItem->code, 'name' => $quest->rewardItem->name, 'slot' => $quest->rewardItem->slot],
                ],
            ])->save();
            $guild->updateNextExpedition();
            $group = $siege ? 'Siege Group' : ($raid ? 'Raid group' : 'Party');
            $kind = $raid ? 'raid_started' : 'expedition_started';
            $guild->recordActivity($kind, "$group {$party->name} set out for {$quest->title}.");

            return $expedition;
        }, 3);

        if ($expedition->wasRecentlyCreated) {
            $this->publisher->publish($expedition->id, $expedition->due_at);
        }

        return $expedition;
    }
}
