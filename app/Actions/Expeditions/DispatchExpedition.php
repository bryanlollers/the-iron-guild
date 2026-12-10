<?php

namespace App\Actions\Expeditions;

use App\Actions\Guild\UpgradeHall;
use App\Game\Combat\CombatRules;
use App\Game\Combat\CombatSimulator;
use App\Game\Combat\FormationType;
use App\Game\DungeonCatalog;
use App\Game\DungeonMode;
use App\Game\Guild\GuildConflict;
use App\Game\Guild\GuildHall;
use App\Game\Guild\ResearchCatalog;
use App\Game\Roster\PartyKind;
use App\Game\Roster\RecoveryDuration;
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
            $existing = $guild->expeditions()->where('dispatch_key', $key)->first(['id', 'request_hash', 'ruleset_version']);

            if ($existing !== null) {
                if (! in_array((int) $existing->ruleset_version, CombatSimulator::CURRENT_RULESETS, true)) {
                    throw new GuildConflict('idempotency_conflict', 'This dispatch key belongs to a retired expedition. Use a new key for a new dispatch.');
                }
                if ($existing->request_hash !== $fingerprint) {
                    throw new GuildConflict('idempotency_conflict', 'This dispatch key was already used for a different expedition.');
                }

                return $existing->refresh();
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
            if (($kindIssue = $quest->partyKindIssue($party)) !== null) {
                throw ValidationException::withMessages(['party_id' => $kindIssue]);
            }

            $requiredHallLevel = $quest->requiredHallLevel();
            if ($guild->hall()->level < $requiredHallLevel) {
                throw new GuildConflict($raid ? 'raid_locked' : 'quest_locked', $raid
                    ? "This dungeon unlocks at Guild Hall level $requiredHallLevel."
                    : "This quest unlocks at Guild Hall level $requiredHallLevel.");
            }
            $normalRaid = $quest->normalRaidCode();
            if ($normalRaid !== null && ! $guild->expeditions()->victorious()->where('quest_code', $normalRaid)->exists()) {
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

            $layout = $raid && ! $siege ? DungeonCatalog::laneLayout($questCode, true) : null;
            if ($layout !== null) {
                $layout['marked_strike_damage'] = DungeonCatalog::markedStrikeDamage($quest->raid_hall_level);
            }
            if ($siege && $swapLanes) {
                throw ValidationException::withMessages(['party_id' => $quest->siegeLineupRequirement()]);
            }
            if ($swapLanes && ! $raid) {
                throw ValidationException::withMessages(['party_id' => 'Choose a lineup matching this expedition format.']);
            }
            if (($shapeIssue = $quest->lineupShapeIssue($party)) !== null) {
                throw ValidationException::withMessages(['party_id' => $shapeIssue]);
            }
            $partySize = PartyKind::SLOTS_PER_PARTY;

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
                $members = $members->slice($partySize)->concat($members->take($partySize))->values();
            }
            $waves = match (true) {
                $siege => $quest->enemy_formation,
                $raid => DungeonCatalog::raidWaves($quest->code, $quest->enemy_formation, $quest->suggested_level, $normalRaid !== null),
                default => [],
            };
            $recoveryReduction = $guild->researchEffect('recovery');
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
                        'recovery_minutes' => RecoveryDuration::minutes(
                            $member->level(),
                            $recoveryReduction,
                        ),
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
                            ? ($siegeFormations[intdiv($member->pivot->slot - 1, $partySize)] ?? FormationType::Standard)
                            : ($raid && $member->pivot->slot > $partySize ? $secondFormation : $partyFormation))->apply(
                                CombatRules::ally($member->combatProfile(), $member->level(), withSkills: true),
                                $raid ? ($member->pivot->slot - 1) % $partySize + 1 : $member->pivot->slot,
                                $raid ? $partySize : $party->members->count(),
                            ),
                    ])->all(),
                    'quest_title' => $quest->title,
                    'difficulty' => $siege ? 'siege' : ($raid ? ($normalRaid === null ? DungeonMode::Normal : DungeonMode::Hard)->value : $quest->difficulty),
                    'briefing' => $quest->briefing,
                    'victory_text' => $quest->victory_text,
                    'defeat_text' => $quest->defeat_text,
                    ...($raid
                            ? ['waves' => $waves]
                            : ['enemies' => CombatRules::questFormation($quest->enemy_formation, $quest->suggested_level, $quest->difficulty, $quest->code)]),
                    ...$quest->victoryGold($guild),
                    'xp' => ResearchCatalog::adjust($quest->victory_xp_per_member, $guild->researchEffect('xp')),
                    'salvage_chance' => $guild->researchEffect($raid ? 'raid_salvage' : 'quest_salvage'),
                    'catalyst_chance' => $raid ? $guild->researchEffect('catalyst') : 0,
                    ...($raid && ! $siege ? ['raid_appraisal_chance' => $guild->researchEffect('raid_appraisal')] : []),
                    'loot_table' => $quest->loot_table,
                ],
            ])->save();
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
