<?php

namespace Tests\Unit;

use App\Game\Combat\Combatant;
use App\Game\Combat\CombatSimulator;
use App\Game\Combat\EnemyTargeting;
use App\Game\Combat\Fighter;
use App\Game\Combat\JournalRenderer;
use App\Game\Combat\OpeningSkills;
use App\Game\Roster\AdventurerClass as MemberClass;
use PHPUnit\Framework\TestCase;

class EnemyTargetingTest extends TestCase
{
    public function test_random_and_priority_fallbacks_use_only_living_candidates_from_either_party(): void
    {
        $dead = $this->fighter('Fallen', MemberClass::Cleric, 1, 0);
        $firstParty = $this->fighter('Ranger A', MemberClass::Ranger, 3);
        $secondParty = $this->fighter('Ranger B', MemberClass::Ranger, 7);
        $targets = [$dead, $firstParty, $secondParty];
        $seen = [];
        foreach (range(0, 63) as $index) {
            $random = $this->resolve([], $targets, index: $index);
            $this->assertSame('RANDOM', $random['targeting_strategy']);
            $this->assertSame($random, $this->resolve([], $targets, index: $index));
            $seen[$random['target']->slot] = true;
            foreach (['HEALER', 'CASTER', 'FRONTLINE'] as $strategy) {
                $fallback = $this->resolve(['targeting' => $strategy], $targets, index: $index);
                $this->assertSame('random_fallback', $fallback['targeting_reason']);
                $this->assertSame($random['target'], $fallback['target']);
            }
        }
        $this->assertEqualsCanonicalizing([3, 7], array_keys($seen));
    }

    public function test_priorities_use_hp_percentage_damage_type_and_stable_slot_order(): void
    {
        $ranger = $this->fighter('Front', MemberClass::Ranger, 2, 40);
        $mage = $this->fighter('Mage', MemberClass::Mage, 3, 20, 50);
        $cleric = $this->fighter('Cleric', MemberClass::Cleric, 6, 30, 100);
        $targets = [$ranger, $mage, $cleric];

        $this->assertSame($ranger, $this->resolve(['targeting' => 'FRONTLINE'], $targets)['target']);
        $this->assertSame($cleric, $this->resolve(['targeting' => 'LOWEST_HP'], $targets)['target']);
        $this->assertSame($cleric, $this->resolve(['targeting' => 'HEALER'], $targets)['target']);
        $this->assertSame($mage, $this->resolve(['targeting' => 'CASTER'], $targets)['target']);
        $mage->hp = 15;
        $this->assertSame($mage, $this->resolve(['targeting' => 'LOWEST_HP'], $targets)['target']);
    }

    public function test_taunt_redirects_each_eligible_strategy_until_the_last_warrior_falls(): void
    {
        $front = $this->fighter('Healer', MemberClass::Cleric, 1);
        $warrior = $this->fighter('Warrior A', MemberClass::Warrior, 4);
        $backup = $this->fighter('Warrior B', MemberClass::Warrior, 5);
        $targets = [$front, $warrior, $backup];
        $opening = new OpeningSkills($targets);
        $opening->refresh(1, 1);
        foreach (['RANDOM', 'FRONTLINE', 'LOWEST_HP', 'HEALER', 'CASTER'] as $strategy) {
            $decision = $this->resolve(['targeting' => $strategy], $targets, $opening);
            $this->assertSame($warrior, $decision['target']);
            $this->assertSame('taunt', $decision['targeting_reason']);
        }
        $this->assertSame($front, $this->resolve(['targeting' => 'HEALER', 'tauntable' => false], $targets, $opening)['target']);
        $boss = new Fighter($this->combatant('Boss', null, ['targeting' => 'HEALER', 'tauntable' => false]), 1, false, 'Boss');
        $this->assertSame($front, EnemyTargeting::resolve($boss, $targets, $targets, $this->seed(), 0, 2, $opening, true)['target']);
        $this->assertSame($warrior, $this->resolve(['targeting' => 'FIXED', 'fixed_slot' => 4], $targets, $opening)['target']);
        $this->assertSame('fixed', $this->resolve(['targeting' => 'FIXED'], $targets, $opening)['targeting_reason']);
        $warrior->hp = 0;
        $opening->refresh(1, 1);
        $this->assertSame($backup, $this->resolve(['targeting' => 'HEALER'], $targets, $opening)['target']);
        $backup->hp = 0;
        $opening->refresh(1, 1);
        $this->assertSame($front, $this->resolve([], $targets, $opening)['target']);
    }

    public function test_split_raid_attacks_cross_lanes_but_fixed_attacks_and_enrage_keep_their_targets(): void
    {
        $allies = array_map(fn (int $slot): Combatant => $this->combatant(
            'Member '.$slot,
            $slot === 3 ? MemberClass::Warrior : MemberClass::Ranger,
        ), range(1, 8));
        $enemy = $this->combatant('Guard', null);
        $fixed = $this->combatant('Fixed Guard', null, ['pressure_second_slot' => true]);
        $boss = $this->combatant('Boss', null, ['enrage_round' => 1, 'enrage_pulse' => ['percentages' => [6], 'escalation' => 0]]);
        $waves = [[$enemy, $enemy, $enemy, $fixed], array_fill(0, 4, $enemy), [$boss]];
        $layout = ['lanes' => ['Left', 'Right'], 'waves' => ['First', 'Second'], 'seed_namespace' => 'targets',
            'objective' => ['lane' => 1, 'deadline' => 20, 'penalty' => 'attack', 'amount' => 20, 'success' => 'Done.', 'failure' => 'Failed.']];
        $simulator = new CombatSimulator;
        $run = fn () => $simulator->simulateLanes($allies, $waves, $this->seed(), $layout, openingSkills: true, configurableTargeting: true);
        $result = $run();
        $this->assertSame($result->events, $run()->events);
        $crossLane = array_find($result->events, fn (array $event): bool => ($event['actor_slot'] ?? 0) === 3 && ($event['actor_ally'] ?? true) === false && ($event['targeting_reason'] ?? '') === 'taunt');
        $this->assertSame(3, $crossLane['target_slot']);
        $fixedAttack = array_find($result->events, fn (array $event): bool => ($event['actor'] ?? '') === 'Fixed Guard' && ($event['targeting_reason'] ?? '') === 'fixed');
        $this->assertSame(6, $fixedAttack['target_slot']);
        $this->assertNotEmpty(array_filter($result->events, fn (array $event): bool => $event['kind'] === 'enrage_pulse'));
        $pulseTargets = array_column(array_filter($result->events, fn (array $event): bool => $event['kind'] === 'enrage_pulse' && $event['round'] === 1), 'target_slot');
        $this->assertSame(range(1, 8), $pulseTargets);
        $journal = (new JournalRenderer)->render($result, 'Start', 'Won', 'Lost');
        $this->assertStringContainsString('Taunt redirects', array_find($journal, fn (array $event): bool => ($event['targeting_reason'] ?? '') === 'taunt')['text']);

        $split = $simulator->simulateLanes($allies, $waves, $this->seed(), $layout, openingSkills: true,
            configurableTargeting: true, raidSupport: true, splitEncounters: true);
        $waveTwo = array_find_key($split->events, fn (array $event): bool => ($event['text'] ?? '') === 'Wave 2: Second.');
        $this->assertNotNull($waveTwo);
        $rightLaneAttacks = array_filter(array_slice($split->events, 0, $waveTwo), fn (array $event): bool => isset($event['targeting_reason']) && $event['actor_slot'] > 2);
        $this->assertNotEmpty($rightLaneAttacks);
        foreach ($rightLaneAttacks as $attack) {
            $this->assertGreaterThan(4, $attack['target_slot']);
            $this->assertNotSame('taunt', $attack['targeting_reason']);
        }
    }

    public function test_fixed_random_lane_attacks_can_hit_every_living_local_slot_despite_taunt(): void
    {
        $lane = [
            $this->fighter('Warrior', MemberClass::Warrior, 1),
            $this->fighter('Cleric', MemberClass::Cleric, 2),
            $this->fighter('Ranger', MemberClass::Ranger, 3),
            $this->fighter('Mage', MemberClass::Mage, 4),
        ];
        $targets = [...$lane, $this->fighter('Other Lane', MemberClass::Ranger, 5)];
        $opening = new OpeningSkills($targets);
        $opening->refresh(1, 1);
        $enemy = new Fighter($this->combatant('Enemy', null, ['targeting' => 'FIXED', 'fixed_rule' => 'random_lane']), 2, false, 'Enemy');
        $resolve = fn (int $index): array => EnemyTargeting::resolve($enemy, $targets, $lane, $this->seed(), $index, 1, $opening);
        $slots = [];
        foreach (range(0, 63) as $index) {
            $attack = $resolve($index);
            $this->assertSame('fixed', $attack['targeting_reason']);
            $this->assertSame($attack, $resolve($index));
            $slots[] = $attack['target']->slot;
        }
        $this->assertEqualsCanonicalizing([1, 2, 3, 4], array_values(array_unique($slots)));
        $lane[1]->hp = 0;
        foreach (range(0, 63) as $index) {
            $this->assertContains($resolve($index)['target']->slot, [1, 3, 4]);
        }
    }

    public function test_opt_in_cleric_stun_consumes_the_enemy_turn_without_damage(): void
    {
        $allies = array_map(fn (int $slot): Combatant => $this->combatant(
            'Member '.$slot,
            match ($slot) {
                1, 5 => MemberClass::Warrior,
                2 => MemberClass::Cleric,
                default => MemberClass::Ranger,
            },
        ), range(1, 8));
        $stunner = $this->combatant('Disruptor', null, ['cleric_stun' => true], hp: 600);
        $guard = $this->combatant('Guard', null);
        $waves = [[$stunner, $guard, $stunner, $guard], array_fill(0, 4, $guard), [$guard]];
        $layout = ['lanes' => ['Lane 1', 'Lane 2'], 'waves' => ['First', 'Second'], 'seed_namespace' => 'cleric-stun',
            'objective' => ['lane' => 1, 'deadline' => 20, 'penalty' => 'attack', 'amount' => 20, 'success' => 'Done.', 'failure' => 'Failed.']];
        $run = fn () => (new CombatSimulator)->simulateLanes($allies, $waves, $this->seed(), $layout,
            openingSkills: true, configurableTargeting: true, splitEncounters: true);
        $result = $run();
        $this->assertSame($result->events, $run()->events);
        $attempts = array_filter($result->events, static fn (array $event): bool => $event['kind'] === 'cleric_stun');
        $this->assertNotEmpty($attempts);
        $this->assertContains(true, array_column($attempts, 'stun_applied'));
        $this->assertContains(false, array_column($attempts, 'stun_applied'));
        foreach ($attempts as $attempt) {
            $this->assertSame(1, $attempt['actor_slot']);
            $this->assertSame(2, $attempt['target_slot']);
            $this->assertSame(3000, $attempt['stun_chance']);
            $this->assertSame($attempt['hp_before'], $attempt['hp_after']);
        }
        $this->assertNull(array_find($result->events, static fn (array $event): bool => ($event['actor'] ?? '') === 'Disruptor (slot 1)'
            && isset($event['targeting_reason'])));
        $this->assertNotNull(array_find($result->events, static fn (array $event): bool => ($event['actor'] ?? '') === 'Disruptor (slot 3)'
            && ($event['target_slot'] ?? null) === 5 && ($event['targeting_reason'] ?? '') === 'taunt'));
        $this->assertNotNull(array_find($result->events, static fn (array $event): bool => $event['kind'] === 'stun_skip' && $event['actor'] === 'Member 2'));
        $journal = (new JournalRenderer)->render($result, 'Start', 'Won', 'Lost');
        $this->assertStringContainsString('stuns Member 2', array_find($journal, static fn (array $event): bool => $event['kind'] === 'cleric_stun'
            && $event['stun_applied'])['text']);
    }

    private function resolve(array $profile, array $targets, ?OpeningSkills $opening = null, int $index = 0): array
    {
        $enemy = new Fighter($this->combatant('Enemy', null, $profile), 1, false, 'Enemy');

        return EnemyTargeting::resolve($enemy, $targets, $targets, $this->seed(), $index, 1, $opening);
    }

    private function fighter(string $name, MemberClass $class, int $slot, int $hp = 100, int $maxHp = 100): Fighter
    {
        $fighter = new Fighter($this->combatant($name, $class, hp: $maxHp), $slot, true, $name);
        $fighter->hp = $hp;

        return $fighter;
    }

    private function combatant(string $name, ?MemberClass $class, array $profile = [], int $hp = 100): Combatant
    {
        return new Combatant($name, $hp, $class === null ? 1 : 30, 0, $class === null ? 20 : 5, $class, [
            'level' => 10, 'dex' => 40, 'evasion' => 0, 'crit' => 0, 'crit_damage' => 50, 'magic_defense' => 0,
            'attack_speed' => 10000, 'cast_speed' => 10000, ...$profile,
        ]);
    }

    private function seed(): string
    {
        return hash('sha256', 'enemy-targeting', true);
    }
}
