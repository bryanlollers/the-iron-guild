<?php

namespace Tests\Unit;

use App\Game\Combat\Combatant;
use App\Game\Combat\CombatReplay;
use App\Game\Combat\CombatResult;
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

    private function seed(): string
    {
        return str_repeat("\0", 32);
    }
}
