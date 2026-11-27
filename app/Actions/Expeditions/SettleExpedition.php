<?php

namespace App\Actions\Expeditions;

use App\Actions\Guild\GuildNotifications;
use App\Actions\Guild\TrackAchievements;
use App\Actions\Guild\UpgradeHall;
use App\Game\Combat\Combatant;
use App\Game\Combat\CombatReplay;
use App\Game\Combat\CombatResult;
use App\Game\Combat\CombatRulesV2;
use App\Game\Combat\CombatSimulator;
use App\Game\Combat\EnemyTargeting;
use App\Game\Combat\JournalRenderer;
use App\Game\Combat\OpeningSkills;
use App\Game\DungeonCatalog;
use App\Game\Guild\GuildHall;
use App\Game\Inventory\QuestLoot;
use App\Game\Roster\AdventurerClass;
use App\Game\Roster\Progression;
use App\Models\Expedition;
use App\Models\Guild;
use App\Models\Quest;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use LogicException;

class SettleExpedition
{
    public function __construct(
        private CombatSimulator $combat,
        private JournalRenderer $journal,
        private QuestLoot $loot,
        private UpgradeHall $upgrades,
        private TrackAchievements $achievements,
    ) {}

    public function handle(int $id): void
    {
        $expedition = Expedition::find($id);
        if ($expedition === null || ! $this->isDue($expedition)) {
            return;
        }
        $version = (int) $expedition->ruleset_version;
        if (! in_array($version, [CombatSimulator::VERSION, CombatRulesV2::VERSION, OpeningSkills::RULESET_VERSION, EnemyTargeting::RULESET_VERSION, CombatSimulator::RAID_SUPPORT_VERSION, CombatSimulator::SHARED_ENCOUNTER_SUPPORT_VERSION, CombatSimulator::SPLIT_ENCOUNTERS_VERSION, CombatSimulator::ROUND_BASED_VERSION, CombatSimulator::TURN_BASED_RAID_VERSION, CombatSimulator::TURN_BASED_SPEED_VERSION, CombatSimulator::INITIATIVE_ACTION_VERSION, CombatSimulator::REPLAY_VERSION, CombatSimulator::MARKED_STRIKE_VERSION], true)) {
            throw new LogicException('Unsupported expedition ruleset version.');
        }

        $snapshot = $expedition->input_snapshot;
        $replay = $version >= CombatSimulator::REPLAY_VERSION ? new CombatReplay : null;
        $formation = fn (array $sources): array => array_map(fn (array $source): Combatant => $this->combatant($source, $version), $sources);
        $allies = $formation($snapshot['members']);
        $seed = hex2bin($expedition->seed);
        if (isset($snapshot['waves'])) {
            $waves = array_map($formation, $snapshot['waves']);
            $result = match ($snapshot['raid_layout'] ?? null) {
                'lanes-v1' => $this->combat->simulateLanes(
                    $allies, $waves, $seed, $snapshot['lane_plan'],
                    openingSkills: $version >= OpeningSkills::RULESET_VERSION, swapped: $snapshot['swapped_lanes'] ?? false,
                    configurableTargeting: $version >= EnemyTargeting::RULESET_VERSION,
                    raidSupport: $version >= CombatSimulator::RAID_SUPPORT_VERSION,
                    supportAcrossLanes: $version === CombatSimulator::RAID_SUPPORT_VERSION,
                    splitEncounters: $version === CombatSimulator::SPLIT_ENCOUNTERS_VERSION || $version >= CombatSimulator::TURN_BASED_RAID_VERSION,
                    turnBased: $version >= CombatSimulator::TURN_BASED_RAID_VERSION,
                    diminishingSpeed: $version >= CombatSimulator::TURN_BASED_SPEED_VERSION,
                    initiativeActions: $version >= CombatSimulator::INITIATIVE_ACTION_VERSION,
                    replay: $replay,
                    markedStrikeDamage: $version >= CombatSimulator::MARKED_STRIKE_VERSION ? $snapshot['lane_plan']['marked_strike_damage'] : null,
                ),
                'belfry-v1' => $this->combat->simulateLanes($allies, $waves, $seed, DungeonCatalog::laneLayout('raid-bellkeeper')),
                default => $this->combat->simulateRaid($allies, $waves, $seed),
            };
        } else {
            $result = $this->combat->simulate($allies, $formation($snapshot['enemies']), $seed, $version, $replay);
        }
        $entries = $this->journal->render($result, $snapshot['briefing'], $snapshot['victory_text'], $snapshot['defeat_text']);
        $replayPayload = $replay === null ? null : [
            'ruleset_version' => $version,
            'expedition_id' => (string) $expedition->id,
            'encounter' => ['code' => $expedition->quest_code, 'title' => $snapshot['quest_title'], 'difficulty' => $snapshot['difficulty']],
            'outcome' => $result->outcome,
            ...isset($snapshot['lane_plan']) ? ['raid' => [
                'lanes' => $snapshot['lane_plan']['lanes'],
                'swapped_lanes' => $snapshot['swapped_lanes'] ?? false,
                'objective' => [
                    'lane' => $snapshot['lane_plan']['objective']['lane'] + 1,
                    ...array_intersect_key($snapshot['lane_plan']['objective'], array_flip(['deadline', 'enemy', 'penalty', 'amount'])),
                ],
            ]] : [],
            ...$replay->export(),
        ];

        DB::transaction(function () use ($expedition, $snapshot, $result, $entries, $replayPayload): void {
            $guild = Guild::query()->lockForUpdate()->findOrFail($expedition->guild_id);
            $expedition = $guild->expeditions()->lockForUpdate()->findOrFail($expedition->id);
            if (! $this->isDue($expedition)) {
                return;
            }
            $guild = $this->upgrades->completeDue($guild);
            $completedAt = now('UTC')->toImmutable();
            $fallenSlots = array_column($result->events, 'fallen_ally_slot');
            $rewards = $this->reward($guild, $snapshot, $result->outcome === CombatResult::VICTORY, hex2bin($expedition->seed), $fallenSlots, $completedAt->addMinutes($snapshot['recovery_minutes'] ?? 60));
            $awardedXp = array_sum(array_column($rewards['xp_awards'], 'xp_gained'));
            $loot = $rewards['loot'];
            $text = $loot === null
                ? "The party earned $awardedXp XP in total."
                : "The party brought back {$rewards['gold']} gold and {$loot['name']}, and earned $awardedXp XP in total.";
            if ($rewards['materials'] !== []) {
                $materials = array_map(static fn (array $stack): string => $stack['quantity'].' × '.$stack['name'], $rewards['materials']);
                $text .= ' Materials recovered: '.implode(', ', $materials).'.';
            }
            $entries[] = [
                'sequence' => count($entries) + 1, 'kind' => 'rewards', 'text' => $text,
                'round' => null, 'actor' => null, 'target' => null, 'hp_before' => null, 'hp_after' => null,
            ];
            $expedition->journal()->create(['schema_version' => JournalRenderer::SCHEMA_VERSION, 'events' => $entries, 'replay' => $replayPayload]);
            $expedition->forceFill([
                'status' => Expedition::COMPLETED,
                'outcome' => $result->outcome,
                'completed_at' => $completedAt,
                'reward_summary' => $rewards,
            ])->save();
            $guild->updateNextExpedition();
            $raid = isset($snapshot['waves']);
            $group = $raid ? 'Raid group' : 'Party';
            $kind = $raid ? 'raid_completed' : 'expedition_completed';
            $outcome = $result->outcome === CombatResult::VICTORY ? 'Victory' : 'Defeat';
            $guild->recordActivity($kind, "$group {$snapshot['party_name']} returned from {$snapshot['quest_title']}. $outcome.");
            GuildNotifications::send($guild, "expedition:{$expedition->id}", $raid ? 'raids' : 'expeditions', $raid ? 'Raid Complete' : 'Expedition Complete',
                "{$snapshot['quest_title']} · $outcome", "/expeditions/{$expedition->id}");
            if ($fallenSlots !== []) {
                $count = count(array_unique($fallenSlots));
                $message = $count === 1 ? 'An adventurer has returned to duty.' : "$count adventurers have returned to duty.";
                GuildNotifications::send($guild, "recovery:{$expedition->id}", 'roster', 'Recovery Complete', $message, '/roster',
                    $completedAt->addMinutes($snapshot['recovery_minutes'] ?? 60));
            }
            if ($result->outcome === CombatResult::VICTORY) {
                $hardRaid = $raid && str_ends_with($expedition->quest_code, '-hard');
                $hardQuest = ! $raid && count($snapshot['members']) === 4
                    && Quest::find($expedition->quest_code)?->difficulty === 'hard';
                if ($fallenSlots === [] && ($hardRaid || $hardQuest)) {
                    $this->achievements->recordSurvival($guild, $hardRaid ? 'ten-strong' : 'back-together', $completedAt);
                }
                $this->achievements->board($guild, 'Expeditions');
            }
            if ($awardedXp > 0 && $guild->hall_level === GuildHall::MAX_LEVEL) {
                $this->achievements->board($guild, 'Roster');
            }
        }, 3);
    }

    private function isDue(Expedition $expedition): bool
    {
        return $expedition->status === Expedition::PENDING && $expedition->due_at <= now('UTC');
    }

    private function combatant(array $source, int $version): Combatant
    {
        $class = isset($source['class_code']) ? AdventurerClass::from($source['class_code']) : null;
        if ($version >= CombatRulesV2::VERSION) {
            $profile = $source['combat'];

            return new Combatant($source['name'], $profile['max_hp'], $profile['attack'], $profile['defense'], $profile['speed'], $class, $profile);
        }

        return new Combatant(
            $source['name'], $source['max_hp'], $source['power'], $source['armor'], $source['speed'],
            $class,
        );
    }

    private function reward(Guild $guild, array $snapshot, bool $victory, string $seed, array $fallenSlots, CarbonImmutable $recoveringUntil): array
    {
        $xp = $victory ? $snapshot['xp'] : intdiv($snapshot['xp'], 2);
        $maxXp = Progression::xpForLevel(GuildHall::questCap($guild->hall()->level));
        $members = $guild->adventurers()->whereKey(array_column($snapshot['members'], 'id'))
            ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $awards = [];

        foreach ($snapshot['members'] as $index => $member) {
            $adventurer = $members->get($member['id']) ?? throw new LogicException('Expedition participant is missing.');
            $before = $adventurer->xp;
            $level = $adventurer->level();
            if ($before < $maxXp) {
                $adventurer->xp = min($maxXp, $before + $xp);
            }
            if (in_array($index + 1, $fallenSlots, true)) {
                $adventurer->recovering_until = $recoveringUntil;
            }
            if ($adventurer->isDirty()) {
                $adventurer->save();
            }
            $awards[] = [
                'adventurer_id' => $member['id'],
                'xp_gained' => $adventurer->xp - $before,
                'level_before' => $level,
                'level_after' => $adventurer->level(),
            ];
        }

        $grossGold = $victory ? $snapshot['gold'] : 0;
        $adventurerPay = $victory ? ($snapshot['adventurer_pay'] ?? 0) : 0;
        $gold = $grossGold - $adventurerPay;
        $payAwards = [];
        if ($adventurerPay > 0) {
            $members = array_values($snapshot['members']);
            $share = intdiv($adventurerPay, count($members));
            $remainder = $adventurerPay % count($members);
            foreach ($members as $index => $member) {
                $payAwards[] = [
                    'adventurer_id' => (string) $member['id'],
                    'name' => $member['name'],
                    'gold' => $share + (int) ($index < $remainder),
                ];
            }
        }
        $loot = null;
        $materials = [];
        if ($victory) {
            $guild->gold += $gold;
            $legacy = ($snapshot['loot_table'] ?? null) === null;
            $rolled = $legacy ? ['item' => $snapshot['item'], 'materials' => []] : $this->loot->roll($snapshot['loot_table'], $seed);
            $item = $rolled['item'];
            $materials = $rolled['materials'];
            $this->bonusMaterial($materials, $seed, $snapshot['salvage_chance'] ?? 0, catalyst: false);
            $this->bonusMaterial($materials, $seed, $snapshot['catalyst_chance'] ?? 0, catalyst: true);
            foreach ($materials as $stack) {
                $identity = ['guild_id' => $guild->id, 'material_code' => $stack['code']];
                $current = DB::table('guild_materials')->where($identity)->value('quantity') ?? 0;
                DB::table('guild_materials')->updateOrInsert($identity, ['quantity' => $current + $stack['quantity']]);
            }
            $loot = [
                'item_id' => (string) DB::table('inventory_items')->insertGetId([
                    'guild_id' => $guild->id, 'item_code' => $item['code'], 'slot' => $item['slot'],
                    'legacy_eligibility' => $legacy,
                ]),
                'item_code' => $item['code'],
                'name' => $item['name'],
            ];
        }

        return ['gold' => $gold, ...($adventurerPay > 0 ? [
            'gross_gold' => $grossGold, 'adventurer_pay' => $adventurerPay, 'pay_awards' => $payAwards,
        ] : []), 'xp_awards' => $awards, 'loot' => $loot, 'materials' => $materials];
    }

    private function bonusMaterial(array &$materials, string $seed, int $chance, bool $catalyst): void
    {
        if ($chance === 0) {
            return;
        }
        $eligible = array_filter($materials, static fn (array $stack): bool => str_starts_with($stack['code'], 'catalyst-') === $catalyst);
        $roll = unpack('nchance/nindex', hash('sha256', $seed.($catalyst ? ':catalyst' : ':salvage'), true));
        if ($eligible !== [] && $chance > $roll['chance'] % 100) {
            $index = array_keys($eligible)[$roll['index'] % count($eligible)];
            $materials[$index]['quantity']++;
        }
    }
}
