<?php

namespace Tests\Unit;

use App\Game\Combat\AdventurerTargeting;
use App\Game\Combat\Combatant;
use App\Game\Combat\CombatReplay;
use App\Game\Combat\CombatResult;
use App\Game\Combat\CombatSimulator;
use App\Game\Combat\Fighter;
use App\Game\Combat\SkillStrategy;
use App\Game\DungeonCatalog;
use App\Game\Roster\AdventurerClass;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class CombatSimulatorTest extends TestCase
{
    public function test_raid_marked_strike_resolves_on_the_next_turn_and_stops_before_enrage(): void
    {
        $profile = ['level' => 1, 'dex' => 5, 'evasion' => 0, 'magic_defense' => 0, 'crit' => 0];
        $allies = array_map(static fn (int $slot): Combatant => new Combatant("Mage $slot", 500, 5, 0, 15, AdventurerClass::Mage, $profile), range(1, 8));
        $guard = new Combatant('Guard', 1, 1, 0, 1, profile: $profile);
        $boss = new Combatant('Boss', 100000, 10, 0, 1, profile: [...$profile, 'damage_type' => 'magic', 'enrage_round' => 9]);
        $waves = [array_fill(0, 4, $guard), array_fill(0, 4, $guard), [$boss]];
        $simulator = new CombatSimulator;
        $layout = DungeonCatalog::laneLayout('raid-bellkeeper-hard', true);
        $replay = new CombatReplay;
        $result = $simulator->simulateLanes($allies, $waves, $this->seed(), $layout,
            replay: $replay, markedStrikeDamage: 150);
        $events = $replay->export()['events'];
        $marks = array_values(array_filter($events, static fn (array $event): bool => $event['type'] === 'marked'));
        $hits = array_values(array_filter($events, static fn (array $event): bool => ($event['cause'] ?? null) === 'marked_strike'));

        $this->assertSame([2, 5], array_column($marks, 'turn'));
        $this->assertSame([3, 6], array_column($marks, 'impact_turn'));
        $this->assertSame([3, 6], array_column($hits, 'turn'));
        $this->assertSame([15, 15], array_column($hits, 'amount'));
        $this->assertSame(array_column($marks, 'target_id'), array_column($hits, 'target_id'));
        $this->assertSame([3, 3], array_column($hits, 'wave'));
        $this->assertSame([null, null], array_column($hits, 'action_id'));
        $this->assertContains('marked', array_column($result->events, 'kind'));

        $legacy = $simulator->simulateLanes($allies, $waves, $this->seed(), $layout);
        $this->assertNotContains('marked', array_column($legacy->events, 'kind'));
        $this->assertNotContains('marked_strike', array_column($legacy->events, 'move'));
    }

    public function test_turn_based_combat_keeps_stable_ties_and_stops_after_twenty_turns(): void
    {
        $profile = ['level' => 1, 'dex' => 5, 'evasion' => 0, 'magic_defense' => 0, 'crit' => 0];
        $allies = [
            new Combatant('First', 1000, 1, 10, 5, AdventurerClass::Warrior, $profile),
            new Combatant('Second', 1000, 1, 10, 5, AdventurerClass::Warrior, $profile),
        ];
        $enemy = new Combatant('Sentinel', 1000, 1, 10, 5, profile: $profile);
        $replay = new CombatReplay;
        $result = (new CombatSimulator)->simulate($allies, [$enemy], $this->seed(), $replay);
        $turns = array_filter($replay->export()['events'], static fn (array $event): bool => $event['type'] === 'turn_started');

        $this->assertSame(CombatResult::DEFEAT, $result->outcome);
        $this->assertSame(range(1, 20), array_column($turns, 'turn'));
        $this->assertSame(array_fill(0, 20, ['ally:1', 'ally:2', 'enemy:1:1']), array_column($turns, 'order'));
    }

    public function test_invalid_seed_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new CombatSimulator)->simulate([
            new Combatant('Rowan', 30, 10, 1, 4, AdventurerClass::Warrior),
        ], [new Combatant('Rat', 10, 3, 0, 4)], 'short');
    }

    public function test_allied_attacks_prioritize_eligible_non_bosses_by_current_hp(): void
    {
        $profile = ['level' => 1, 'dex' => 5, 'evasion' => 0, 'magic_defense' => 0, 'crit' => 0];
        $caster = new Combatant('Caster', 100, 1, 0, 10, AdventurerClass::Mage, $profile);
        $enemies = [
            new Combatant('Boss', 1, 1, 0, 1, profile: $profile + ['boss' => true]),
            new Combatant('Healthy', 40, 1, 0, 1, profile: $profile),
            new Combatant('Immune', 3, 1, 0, 1, profile: $profile + ['attack_protection' => 'magic_immunity']),
            new Combatant('Resistant', 20, 1, 0, 1, profile: $profile + ['attack_protection' => 'damage_resistance']),
        ];
        $simulator = new CombatSimulator;
        $alliedAttack = static fn (array $event): bool => ($event['actor_ally'] ?? false) && in_array($event['kind'], ['attack', 'critical', 'miss'], true);
        $result = $simulator->simulate([$caster], $enemies, $this->seed());
        $this->assertSame('Resistant', array_find($result->events, $alliedAttack)['target']);

        $legacy = $simulator->simulate([$caster], $enemies, $this->seed(), prioritizedTargeting: false);
        $this->assertSame('Boss', array_find($legacy->events, $alliedAttack)['target']);

        $replay = new CombatReplay;
        $result = $simulator->simulate([$caster], [$enemies[2]], $this->seed(), $replay);
        $this->assertNotContains('immune', array_column($result->events, 'kind'));
        $this->assertFalse(array_any($replay->export()['events'], static fn (array $event): bool => $event['type'] === 'action'
            && $event['actor_id'] === 'ally:1' && $event['skill'] === 'basic_attack'));
    }

    public function test_missed_attacks_break_health_ties_only_in_the_current_lane_and_round(): void
    {
        $combatant = new Combatant('Enemy', 40, 1, 0, 1);
        $first = new Fighter($combatant, 1, false, 'First');
        $second = new Fighter($combatant, 2, false, 'Second');
        $targeting = new AdventurerTargeting;
        $targeting->record(1, [['kind' => 'heal', 'actor_ally' => true], ['kind' => 'miss', 'actor_ally' => true, 'target_ally' => false, 'target_slot' => 2]]);
        $this->assertSame([$second, $first], $targeting->order([$first, $second], 1));
        $this->assertSame([$first, $second], $targeting->order([$first, $second], 0));
        $this->assertSame([$first, $second], new AdventurerTargeting()->order([$first, $second], 1));
        $first->hp--;
        $this->assertSame([$first, $second], $targeting->order([$first, $second], 1));
    }

    public function test_damage_skills_respect_priority_immunity_and_special_targeting(): void
    {
        $profile = ['level' => 60, 'evasion' => 0, 'magic_defense' => 0, 'max_mp' => 100, 'skill_rework' => true];
        $skill = static fn (string $code): array => ['code' => $code, 'mp_cost' => 1, 'cooldown' => 1, 'effect' => 100, 'secondary' => 20];
        $actor = static fn (AdventurerClass $class, string $code): Fighter => new Fighter(
            new Combatant('Adventurer', 100, 1, 0, 10, $class, $profile + ['skills' => [$code => $skill($code)]]), 1, true, 'Adventurer');
        $enemy = static fn (int $slot, int $hp, array $protection = []): Fighter => new Fighter(
            new Combatant('Enemy', $hp, 1, 0, 1, profile: $profile + $protection), $slot, false, 'Enemy');
        $immune = $enemy(1, 5, ['attack_protection' => 'magic_immunity']);
        $first = $enemy(2, 30);
        $second = $enemy(3, 40);
        $third = $enemy(4, 50);
        $boss = $enemy(5, 1, ['boss' => true]);
        $opponents = (new AdventurerTargeting)->order([$boss, $third, $second, $first, $immune], 0);

        $caster = $actor(AdventurerClass::Mage, 'cinderstorm');
        [, $targets] = SkillStrategy::choose($caster, [$caster], $opponents, prioritized: true);
        $this->assertSame([$first, $second, $third], $targets);

        $immune->nextTick = 3;
        $first->nextTick = 4;
        $second->nextTick = 1;
        $third->nextTick = 5;
        $boss->nextTick = 2;
        $ranger = $actor(AdventurerClass::Ranger, 'pinning');
        [, $targets] = SkillStrategy::choose($ranger, [$ranger], $opponents, prioritized: true);
        $this->assertSame([$second], $targets);

        $second->hp = 10;
        $finisher = $actor(AdventurerClass::Ranger, 'finishing');
        [$chosen, $targets] = SkillStrategy::choose($finisher, [$finisher], $opponents, prioritized: true);
        $this->assertSame([$second], $targets);
        $this->assertSame('execute', $chosen['scaling']);
    }

    private function seed(): string
    {
        return str_repeat("\0", 32);
    }
}
