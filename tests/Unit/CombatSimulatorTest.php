<?php

namespace Tests\Unit;

use App\Game\Combat\Combatant;
use App\Game\Combat\CombatReplay;
use App\Game\Combat\CombatResult;
use App\Game\Combat\CombatRulesV2;
use App\Game\Combat\CombatSimulator;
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
            openingSkills: true, splitEncounters: true, turnBased: true, initiativeActions: true, replay: $replay, markedStrikeDamage: 150);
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

        $legacy = $simulator->simulateLanes($allies, $waves, $this->seed(), $layout,
            openingSkills: true, splitEncounters: true, turnBased: true, initiativeActions: true);
        $this->assertNotContains('marked', array_column($legacy->events, 'kind'));
        $this->assertNotContains('marked_strike', array_column($legacy->events, 'move'));
    }

    public function test_fixed_seed_keeps_mage_damage_and_event_order_stable(): void
    {
        $simulator = new CombatSimulator;
        $allies = [new Combatant('Edda', 22, 12, 1, 6, AdventurerClass::Mage)];
        $enemies = [new Combatant('Sentinel', 20, 8, 5, 6)];

        $first = $simulator->simulate($allies, $enemies, $this->seed());
        $this->assertSame(CombatResult::VICTORY, $first->outcome);
        $this->assertSame($first->events, $simulator->simulate($allies, $enemies, $this->seed())->events);
        $this->assertSame([
            ['attack', 'spell', 1, 'Edda', 'Sentinel', true, false, 1, 1, 20, 10],
            ['attack', 'strike', 1, 'Sentinel', 'Edda', false, true, 1, 1, 22, 16],
            ['attack', 'spell', 2, 'Edda', 'Sentinel', true, false, 1, 1, 10, 1],
            ['attack', 'strike', 2, 'Sentinel', 'Edda', false, true, 1, 1, 16, 10],
            ['attack', 'spell', 3, 'Edda', 'Sentinel', true, false, 1, 1, 1, 0],
            ['defeat', null, 3, 'Edda', 'Sentinel', true, false, 1, 1, 0, 0],
        ], array_map('array_values', $first->events));
    }

    public function test_speed_ties_use_side_and_slot_and_defeated_enemies_skip_their_turn(): void
    {
        $result = (new CombatSimulator)->simulate([
            new Combatant('Ari', 30, 1, 0, 5, AdventurerClass::Warrior),
            new Combatant('Bex', 30, 100, 0, 5, AdventurerClass::Warrior),
        ], [
            new Combatant('Guard', 20, 5, 0, 5),
            new Combatant('Guard', 30, 5, 0, 5),
        ], $this->seed());

        $turns = array_filter($result->events, fn (array $event): bool => $event['round'] === 1 && $event['kind'] === 'attack');
        $this->assertSame(['Ari', 'Bex', 'Guard (slot 2)'], array_column($turns, 'actor'));
        $this->assertSame(['Guard (slot 1)', 'Guard (slot 1)', 'Ari'], array_column($turns, 'target'));
    }

    public function test_ranger_targets_lowest_current_hp_then_lowest_slot(): void
    {
        $result = (new CombatSimulator)->simulate([
            new Combatant('Tamsin', 35, 1, 2, 8, AdventurerClass::Ranger),
        ], [
            new Combatant('Captain', 25, 4, 2, 3),
            new Combatant('Scout', 8, 4, 1, 3),
            new Combatant('Sentry', 8, 4, 1, 3),
        ], $this->seed());

        $this->assertSame('shot', $result->events[0]['move']);
        $this->assertSame('Scout', $result->events[0]['target']);
    }

    public function test_cleric_heals_a_qualifying_ally_and_caps_self_healing(): void
    {
        $simulator = new CombatSimulator;
        $enemy = new Combatant('Shade', 30, 6, 0, 4);
        $cleric = new Combatant('Iona', 12, 8, 0, 2, AdventurerClass::Cleric);

        $self = $simulator->simulate([$cleric], [$enemy], $this->seed());
        $this->assertSame(['heal', null, 1, 'Iona', 'Iona', true, true, 1, 1, 6, 12], array_values($self->events[1]));
        $this->assertSame(['attack', 'strike', 2, 'Shade', 'Iona', false, true, 1, 1, 12, 7], array_values($self->events[2]));
        $this->assertSame('attack', $self->events[3]['kind']);

        $withAlly = $simulator->simulate([
            new Combatant('Rowan', 10, 4, 0, 3, AdventurerClass::Warrior),
            $cleric,
        ], [$enemy], $this->seed());

        $this->assertSame(['heal', null, 1, 'Iona', 'Rowan', true, true, 2, 1, 4, 10], array_values($withAlly->events[2]));
    }

    public function test_minimum_damage_and_twenty_round_limit(): void
    {
        $result = (new CombatSimulator)->simulate([
            new Combatant('Rowan', 100, 0, 100, 1, AdventurerClass::Warrior),
        ], [new Combatant('Sentinel', 100, 0, 100, 1)], $this->seed());

        $this->assertSame(CombatResult::DEFEAT, $result->outcome);
        $this->assertCount(40, $result->events);
        $this->assertSame(20, $result->events[39]['round']);
        $this->assertSame(80, $result->events[39]['hp_after']);
        foreach ($result->events as $event) {
            $this->assertSame(1, $event['hp_before'] - $event['hp_after']);
        }
    }

    public function test_durable_raid_follows_the_late_pulse_ramp_and_still_times_out(): void
    {
        // Exaggerated defenses keep a low-damage team alive long enough to reach the fallback.
        $stats = [
            'level' => 1, 'dex' => 60, 'evasion' => 0, 'crit' => 0, 'magic_defense' => 0,
            'attack_speed' => 10000, 'cast_speed' => 10000, 'max_mp' => 100,
        ];
        $guard = ['code' => 'guard', 'name' => 'Guard', 'effect' => 99, 'mp_cost' => 1, 'cooldown' => 1];
        $sanctuary = ['code' => 'sanctuary', 'name' => 'Sanctuary', 'effect' => 100, 'mp_cost' => 1, 'cooldown' => 1];
        $mend = ['code' => 'mend', 'name' => 'Mend', 'effect' => 1, 'mp_cost' => 1, 'cooldown' => 1];
        $allies = [
            new Combatant('Tank', 1000, 1, 0, 9, AdventurerClass::Warrior, [...$stats, 'skills' => ['guard' => $guard]]),
            new Combatant('Shield Cleric', 1000, 1, 0, 8, AdventurerClass::Cleric, [
                ...$stats, 'healing' => 12000, 'skills' => ['mend' => [...$mend, 'mp_cost' => 999], 'sanctuary' => $sanctuary],
            ]),
            new Combatant('Heal Cleric', 1000, 1, 0, 7, AdventurerClass::Cleric, [
                ...$stats, 'healing' => 1000, 'skills' => ['mend' => $mend],
            ]),
        ];
        for ($slot = 4; $slot <= 10; $slot++) {
            $allies[] = new Combatant('Reserve '.$slot, 10, 1, 0, 5, AdventurerClass::Warrior, $stats);
        }

        $sentry = new Combatant('Sentry', 1, 1, 0, 1, null, $stats);
        $bossProfile = CombatRulesV2::enemyFormation([[
            'max_hp' => 100000, 'power' => 110, 'armor' => 0, 'speed' => 1,
            'enrage_round' => 6, 'enrage_initial_healing' => 25,
        ]], 1, 'normal', 'raid-hollow-sovereign-hard')[0]['combat'];
        $boss = new Combatant('Boss', 100000, 110, 0, 1, null, [...$stats, ...$bossProfile]);
        $result = (new CombatSimulator)->simulateRaid($allies, [[$sentry], [$sentry], [$boss]], $this->seed());

        $this->assertSame(CombatResult::DEFEAT, $result->outcome);
        $tankPulses = $lateHeals = [];
        foreach ($result->events as $event) {
            if ($event['kind'] === 'enrage_pulse' && $event['target'] === 'Tank') {
                $tankPulses[$event['round']] = $event['hp_before'] - $event['hp_after'];
            }
            if ($event['kind'] === 'heal' && $event['round'] >= 7) {
                $lateHeals[] = $event['hp_after'] - $event['hp_before'];
            }
        }
        $this->assertSame(range(6, 20), array_keys($tankPulses));
        $this->assertSame([1, 2, 3, 4, 7, 9, 11, 13, 15, 17, 19, 21, 23, 25, 27], array_values($tankPulses));
        $this->assertNotEmpty($lateHeals);
        $this->assertSame([0], array_unique($lateHeals));
        $this->assertContains([
            'kind' => 'enrage_pulse', 'move' => null, 'round' => 14,
            'actor' => 'Boss', 'target' => 'Shield Cleric', 'actor_ally' => false, 'target_ally' => true,
            'actor_slot' => 1, 'target_slot' => 2, 'hp_before' => 200, 'hp_after' => 200,
        ], $result->events);
        $this->assertSame(20, $result->events[array_key_last($result->events)]['round']);
    }

    public function test_invalid_seed_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new CombatSimulator)->simulate([
            new Combatant('Rowan', 30, 10, 1, 4, AdventurerClass::Warrior),
        ], [new Combatant('Rat', 10, 3, 0, 4)], 'short');
    }

    private function seed(): string
    {
        return str_repeat("\0", 32);
    }
}
