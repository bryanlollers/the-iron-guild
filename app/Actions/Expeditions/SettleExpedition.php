<?php

namespace App\Actions\Expeditions;

use App\Actions\Guild\GuildNotifications;
use App\Actions\Guild\TrackAchievements;
use App\Actions\Guild\UpgradeHall;
use App\Game\Combat\Combatant;
use App\Game\Combat\CombatReplay;
use App\Game\Combat\CombatResult;
use App\Game\Combat\CombatSimulator;
use App\Game\Combat\JournalRenderer;
use App\Game\Guild\GuildHall;
use App\Game\Inventory\QuestLoot;
use App\Game\Inventory\SiegeEquipment;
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
        if (! in_array($version, [CombatSimulator::REPLAY_VERSION, CombatSimulator::MARKED_STRIKE_VERSION, CombatSimulator::SIEGE_VERSION], true)) {
            throw new LogicException('Unsupported expedition ruleset version.');
        }

        $snapshot = $expedition->input_snapshot;
        $replay = new CombatReplay;
        $formation = fn (array $sources): array => array_map($this->combatant(...), $sources);
        $allies = $formation($snapshot['members']);
        $seed = hex2bin($expedition->seed);
        $siege = $version === CombatSimulator::SIEGE_VERSION;
        $prioritizedTargeting = $snapshot['prioritized_targeting'] ?? false;
        if ($siege) {
            $result = $this->combat->simulateSiege($allies, array_map($formation, $snapshot['waves']), $seed, $replay, prioritizedTargeting: $prioritizedTargeting);
        } elseif (isset($snapshot['waves'])) {
            $result = $this->combat->simulateLanes(
                $allies, array_map($formation, $snapshot['waves']), $seed, $snapshot['lane_plan'],
                swapped: $snapshot['swapped_lanes'] ?? false,
                replay: $replay,
                markedStrikeDamage: $version === CombatSimulator::MARKED_STRIKE_VERSION ? $snapshot['lane_plan']['marked_strike_damage'] : null,
                prioritizedTargeting: $prioritizedTargeting,
            );
        } else {
            $result = $this->combat->simulate($allies, $formation($snapshot['enemies']), $seed, $replay, prioritizedTargeting: $prioritizedTargeting);
        }
        $entries = $this->journal->render($result, $snapshot['briefing'], $snapshot['victory_text'], $snapshot['defeat_text']);
        $replayPayload = [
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

        DB::transaction(function () use ($expedition, $snapshot, $result, $entries, $replayPayload, $siege): void {
            $guild = Guild::query()->lockForUpdate()->findOrFail($expedition->guild_id);
            $expedition = $guild->expeditions()->lockForUpdate()->findOrFail($expedition->id);
            if (! $this->isDue($expedition)) {
                return;
            }
            $guild = $this->upgrades->completeDue($guild);
            $completedAt = now('UTC')->toImmutable();
            $fallenSlots = array_column($result->events, 'fallen_ally_slot');
            $rewards = $this->reward(
                $guild,
                $snapshot,
                $result->outcome === CombatResult::VICTORY,
                hex2bin($expedition->seed),
                $fallenSlots,
                $completedAt,
            );
            if ($siege) {
                $rewards = [...$rewards, ...$this->grantSiegeRewards($guild, $result, hex2bin($expedition->seed))];
            }
            $awardedXp = array_sum(array_column($rewards['xp_awards'], 'xp_gained'));
            $loot = $rewards['loot'];
            $text = $siege ? 'Siege areas cleared: '.count($result->clearedWaves).' of '.count($snapshot['waves']).'.' : ($loot === null
                ? "The party earned $awardedXp XP in total."
                : "The party brought back {$rewards['gold']} gold and {$loot['name']}, and earned $awardedXp XP in total.");
            if (($rewards['siege_loot'] ?? []) !== []) {
                $text .= ' Equipment recovered: '.implode(', ', array_column($rewards['siege_loot'], 'name')).'.';
            }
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
            $group = $siege ? 'Siege Group' : ($raid ? 'Raid group' : 'Party');
            $kind = $raid ? 'raid_completed' : 'expedition_completed';
            $outcome = $result->outcome === CombatResult::VICTORY ? 'Victory' : 'Defeat';
            $guild->recordActivity($kind, "$group {$snapshot['party_name']} returned from {$snapshot['quest_title']}. $outcome.");
            GuildNotifications::send($guild, "expedition:{$expedition->id}", $raid ? 'raids' : 'expeditions', $raid ? 'Raid Complete' : 'Expedition Complete',
                "{$snapshot['quest_title']} · $outcome", "/expeditions/{$expedition->id}");
            $this->scheduleRecoveryNotifications(
                $guild,
                $expedition,
                $snapshot['members'],
                $fallenSlots,
                $completedAt,
            );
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

    private function scheduleRecoveryNotifications(
        Guild $guild,
        Expedition $expedition,
        array $members,
        array $fallenSlots,
        CarbonImmutable $completedAt,
    ): void {
        $groups = [];

        foreach ($members as $index => $member) {
            if (! in_array($index + 1, $fallenSlots, true)) {
                continue;
            }

            $minutes = $member['recovery_minutes'];
            $groups[$minutes] = ($groups[$minutes] ?? 0) + 1;
        }

        foreach ($groups as $minutes => $count) {
            $message = $count === 1
                ? 'An adventurer has returned to duty.'
                : "$count adventurers have returned to duty.";

            GuildNotifications::send(
                $guild,
                "recovery:{$expedition->id}:{$minutes}",
                'roster',
                'Recovery Complete',
                $message,
                '/roster',
                $completedAt->addMinutes($minutes),
            );
        }
    }

    private function isDue(Expedition $expedition): bool
    {
        return $expedition->status === Expedition::PENDING && $expedition->due_at <= now('UTC');
    }

    private function combatant(array $source): Combatant
    {
        $class = isset($source['class_code']) ? AdventurerClass::from($source['class_code']) : null;
        $profile = $source['combat'];

        return new Combatant($source['name'], $profile['max_hp'], $profile['attack'], $profile['defense'], $profile['speed'], $class, $profile);
    }

    private function reward(
        Guild $guild,
        array $snapshot,
        bool $victory,
        string $seed,
        array $fallenSlots,
        CarbonImmutable $completedAt,
    ): array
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
                $adventurer->recovering_until = $completedAt->addMinutes(
                    $member['recovery_minutes']
                );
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
        if ($victory && ! isset($snapshot['siege_formations'])) {
            $guild->gold += $gold;
            $legacy = ($snapshot['loot_table'] ?? null) === null;
            $rolled = $legacy ? ['item' => $snapshot['item'], 'materials' => []]
                : $this->loot->roll($snapshot['loot_table'], $seed, $snapshot['raid_appraisal_chance'] ?? 0);
            $item = $rolled['item'];
            $materials = $rolled['materials'];
            $this->bonusMaterial($materials, $seed, $snapshot['salvage_chance'] ?? 0, catalyst: false);
            $this->bonusMaterial($materials, $seed, $snapshot['catalyst_chance'] ?? 0, catalyst: true);
            $this->creditMaterials($guild, $materials);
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

    /**
     * @return array{cleared_waves: list<int>, siege_loot: list<array{wave: int, item_id: string, item_code: string, name: string}>, materials: list<array{code: string, name: string, rarity: string, quantity: int}>}
     */
    private function grantSiegeRewards(Guild $guild, CombatResult $result, string $seed): array
    {
        $rolled = SiegeEquipment::rollRewards($result->clearedWaves, $result->outcome === CombatResult::VICTORY, $seed);
        $loot = [];
        foreach ($rolled['equipment'] as $definition) {
            $item = $guild->inventoryItems()->forceCreate(['item_code' => $definition['code'], 'slot' => $definition['slot']]);
            $loot[] = ['wave' => $definition['wave'], 'item_id' => (string) $item->id, 'item_code' => $definition['code'], 'name' => $definition['name']];
        }

        $materials = $rolled['sigils'] === 0 ? [] : [[
            'code' => SiegeEquipment::SIGIL_CODE, 'name' => SiegeEquipment::SIGIL_NAME, 'rarity' => 'legendary', 'quantity' => $rolled['sigils'],
        ]];
        $this->creditMaterials($guild, $materials);

        return ['cleared_waves' => $result->clearedWaves, 'siege_loot' => $loot, 'materials' => $materials];
    }

    /** @param list<array{code: string, name: string, rarity: string, quantity: int}> $materials */
    private function creditMaterials(Guild $guild, array $materials): void
    {
        foreach ($materials as $stack) {
            $identity = ['guild_id' => $guild->id, 'material_code' => $stack['code']];
            $current = DB::table('guild_materials')->where($identity)->value('quantity') ?? 0;
            DB::table('guild_materials')->updateOrInsert($identity, ['quantity' => $current + $stack['quantity']]);
        }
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
