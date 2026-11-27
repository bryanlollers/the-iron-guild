<?php

namespace Tests\Unit;

use App\Game\Combat\Combatant;
use App\Game\Combat\CombatRulesV2;
use App\Game\Combat\CombatSimulator;
use App\Game\Combat\EnemyTargeting;
use App\Game\Combat\Fighter;
use App\Game\Combat\OpeningSkills;
use App\Game\Roster\AdventurerClass;
use PHPUnit\Framework\TestCase;

class OpeningSkillsTest extends TestCase
{
    public function test_initiative_skills_spend_the_owners_action_in_turn_order(): void
    {
        $warrior = $this->combatant('Warrior', AdventurerClass::Warrior, 1000, 1);
        $enemy = new Combatant('Enemy', 1000, 1, 0, 30, profile: $this->combatant('Enemy', null)->profile);
        $mage = new Combatant('Mage', 1000, 1, 0, 40, AdventurerClass::Mage, $this->combatant('Mage', AdventurerClass::Mage)->profile);
        $seed = hash('sha256', 'initiative-order', true);

        $result = (new CombatSimulator)->simulate([$warrior, $mage], [$enemy], $seed, CombatSimulator::INITIATIVE_ACTION_VERSION);
        $firstTurn = array_values(array_filter($result->events, static fn (array $event): bool => $event['round'] === 1));

        $this->assertSame(['Mage', 'Enemy', 'Warrior'], array_column($firstTurn, 'actor'));
        $this->assertSame(['arcane_resonance', 'taunt'], array_column($firstTurn, 'skill_code'));
        $this->assertNotSame('taunt', $firstTurn[1]['targeting_reason']);
        $this->assertCount(2, array_filter($result->events, static fn (array $event): bool => $event['kind'] === 'opening_skill'));
    }

    public function test_initiative_effect_fades_until_a_replacement_spends_an_action(): void
    {
        $first = $this->fighter(AdventurerClass::Warrior, 1);
        $replacement = $this->fighter(AdventurerClass::Warrior, 2);
        $state = new OpeningSkills([$first, $replacement], spendsAction: true);

        $this->assertSame([], $state->refresh(1, 1));
        $this->assertSame('activation', $state->activate($first, 1, 1)['reason']);
        $this->assertNull($state->activate($replacement, 1, 1));
        $first->hp = 0;
        $this->assertSame('expiration', $state->refresh(1, 1)[0]['reason']);
        $this->assertNull($state->owner(AdventurerClass::Warrior));
        $this->assertSame('replacement', $state->activate($replacement, 2, 1)['reason']);
        $this->assertSame($replacement, $state->owner(AdventurerClass::Warrior));
    }

    public function test_each_class_has_one_owner_and_replacements_follow_priority(): void
    {
        $first = $this->fighter(AdventurerClass::Warrior, 1);
        $backup = $this->fighter(AdventurerClass::Warrior, 3);
        $otherParty = $this->fighter(AdventurerClass::Warrior, 5);
        $cleric = $this->fighter(AdventurerClass::Cleric, 2);
        $mage = $this->fighter(AdventurerClass::Mage, 6);
        $ranger = $this->fighter(AdventurerClass::Ranger, 7);
        $state = new OpeningSkills([$first, $cleric, $backup, $otherParty, $mage, $ranger]);
        $events = $state->refresh(1, 2);
        $this->assertSame(['taunt', 'sacred_ward', 'arcane_resonance', 'eagle_eye'], array_column($events, 'skill_code'));
        $this->assertSame([1, 2, 6, 7], array_column($events, 'actor_slot'));
        $this->assertSame([0, 0, 0, 0], array_column($events, 'mp_spent'));
        $this->assertSame([2, 2, 2, 2], array_column($events, 'wave'));
        $first->hp = 0;
        $this->assertSame('replacement', $state->refresh(2, 2)[0]['reason']);
        $this->assertSame($backup, $state->owner(AdventurerClass::Warrior));
        $backup->hp = 0;
        $this->assertSame(5, $state->refresh(3, 2)[0]['actor_slot']);
        $otherParty->hp = 0;
        $this->assertSame('expiration', $state->refresh(4, 2)[0]['reason']);
        $this->assertNull($state->owner(AdventurerClass::Warrior));
        $this->assertSame($cleric, $state->owner(AdventurerClass::Cleric));
        $this->assertSame(5, $state->amount(AdventurerClass::Mage));
    }

    private function fighter(AdventurerClass $class, int $slot): Fighter
    {
        $name = $class->value.' '.$slot;

        return new Fighter(new Combatant($name, 100, 25, 0, 10, $class), $slot, true, $name);
    }

    public function test_enemy_targeting_respects_taunt_exceptions_and_uses_seeded_behaviors(): void
    {
        $cleric = $this->fighter(AdventurerClass::Cleric, 1);
        $mage = $this->fighter(AdventurerClass::Mage, 2);
        $warrior = $this->fighter(AdventurerClass::Warrior, 3);
        $targets = [$cleric, $mage, $warrior];
        $state = new OpeningSkills($targets);
        $state->refresh(1, 1);
        $seed = hash('sha256', 'targeting', true);
        $enemy = fn (array $profile): Fighter => new Fighter($this->combatant('Enemy', null, 100, 20, $profile), 1, false, 'Enemy');
        $choose = fn (array $profile, bool $boss = false): Fighter => EnemyTargeting::choose($enemy($profile), $targets, $seed, 4, 1, $state, $boss);

        $this->assertSame($warrior, $choose(['targeting' => 'cleric']));
        $this->assertSame($cleric, $choose(['targeting' => 'cleric', 'tauntable' => false]));
        $this->assertSame($mage, $choose(['pressure_second_slot' => true]));
        $this->assertSame($cleric, $choose([], true));
        $warrior->hp = 0;
        $state->refresh(2, 1);
        $targets = [$cleric, $mage];
        $mage->hp = 30;
        $this->assertSame($mage, EnemyTargeting::choose($enemy(['targeting' => 'lowest_hp_percent']), $targets, $seed, 4, 2, $state, false));
        $this->assertSame($mage, EnemyTargeting::choose($enemy(['targeting' => 'caster']), $targets, $seed, 4, 2, $state, false));
        $this->assertSame(
            EnemyTargeting::choose($enemy(['targeting' => 'random']), $targets, $seed, 4, 2, $state, false),
            EnemyTargeting::choose($enemy(['targeting' => 'random']), $targets, $seed, 4, 2, $state, false),
        );
    }

    public function test_magic_damage_and_physical_crit_are_modified_in_their_existing_paths(): void
    {
        $state = new OpeningSkills([
            $this->fighter(AdventurerClass::Mage, 1), $this->fighter(AdventurerClass::Mage, 2),
            $this->fighter(AdventurerClass::Ranger, 3), $this->fighter(AdventurerClass::Ranger, 4),
        ]);
        $state->refresh(1, 1);
        $seed = hash('sha256', 'crit-and-magic', true);
        $enemy = new Fighter($this->combatant('Target', null), 1, false, 'Target');
        $fighter = fn (AdventurerClass $class, int $crit): Fighter => new Fighter($this->combatant('Ally', $class, extra: ['crit' => $crit]), 1, true, 'Ally');
        $caster = $fighter(AdventurerClass::Cleric, 5);
        $physical = $fighter(AdventurerClass::Warrior, 5);
        $critChanges = 0;
        for ($index = 0; $index < 200; $index++) {
            $base = CombatRulesV2::attack($caster, $enemy, $seed, $index);
            $bonus = CombatRulesV2::attack($caster, $enemy, $seed, $index, opening: $state);
            $this->assertSame(intdiv($base['damage'] * 105, 100), $bonus['damage']);
            $this->assertSame($base['critical'], $bonus['critical']);
            $this->assertSame(
                CombatRulesV2::attack($fighter(AdventurerClass::Warrior, 10), $enemy, $seed, $index),
                CombatRulesV2::attack($physical, $enemy, $seed, $index, opening: $state),
            );
            $critChanges += (int) (CombatRulesV2::attack($physical, $enemy, $seed, $index)['critical']
                !== CombatRulesV2::attack($physical, $enemy, $seed, $index, opening: $state)['critical']);
        }
        $this->assertGreaterThan(0, $critChanges);
        $this->assertSame(
            CombatRulesV2::attack($fighter(AdventurerClass::Warrior, 100), $enemy, $seed, 0),
            CombatRulesV2::attack($fighter(AdventurerClass::Warrior, 98), $enemy, $seed, 0, opening: $state),
        );
        $explicitMagic = $fighter(AdventurerClass::Warrior, 0);
        $skill = ['code' => 'test_magic', 'effect' => 100, 'damage_type' => 'magic'];
        $damage = CombatRulesV2::attack($explicitMagic, $enemy, $seed, 0, $skill)['damage'];
        $this->assertSame(intdiv($damage * 105, 100), CombatRulesV2::attack($explicitMagic, $enemy, $seed, 0, $skill, $state)['damage']);
    }

    public function test_raid_openings_reset_and_a_pulse_keeps_ward_until_all_targets_resolve(): void
    {
        $allies = [];
        foreach (range(1, 8) as $slot) {
            $isCleric = in_array($slot, [1, 5], true);
            $allies[] = $this->combatant('Slot '.$slot, $isCleric ? AdventurerClass::Cleric : AdventurerClass::Mage, $isCleric ? 10 : 100);
        }
        $mob = $this->combatant('Mob', null, 1, 0);
        $boss = $this->combatant('Boss', null, 1500, 0, [
            'enrage_round' => 1, 'enrage_pulse' => ['percentages' => [105], 'escalation' => 0],
        ]);
        $layout = [
            'lanes' => ['Left', 'Right'], 'waves' => ['First', 'Second'], 'seed_namespace' => 'test',
            'objective' => ['lane' => 1, 'deadline' => 4, 'success' => 'Done.', 'failure' => 'Failed.', 'penalty' => 'attack', 'amount' => 20],
        ];
        $seed = hash('sha256', 'pulse', true);
        $simulator = new CombatSimulator;
        $waves = [array_fill(0, 4, $mob), array_fill(0, 4, $mob), [$boss]];
        $result = $simulator->simulateLanes($allies, $waves, $seed, $layout, openingSkills: true, swapped: true);
        $this->assertSame($result->events, $simulator->simulateLanes($allies, $waves, $seed, $layout, openingSkills: true, swapped: true)->events);
        $wards = array_values(array_filter($result->events, fn (array $event): bool => ($event['skill_code'] ?? null) === 'sacred_ward'));
        $this->assertSame([1, 2, 3, 3], array_column($wards, 'wave'));
        $this->assertSame([5, 5, 5, 5], array_column($wards, 'actor_slot'));
        $this->assertSame(['activation', 'activation', 'activation', 'expiration'], array_column($wards, 'reason'));
        $pulses = array_values(array_filter($result->events, fn (array $event): bool => $event['kind'] === 'enrage_pulse'));
        $this->assertSame(0, $pulses[0]['hp_after']);
        $this->assertSame(1, $pulses[7]['hp_after']);

        $split = $simulator->simulateLanes($allies, $waves, $seed, $layout, openingSkills: true,
            swapped: true, raidSupport: true, splitEncounters: true);
        $splitWards = array_values(array_filter($split->events, fn (array $event): bool => ($event['skill_code'] ?? null) === 'sacred_ward' && $event['reason'] === 'activation'));
        $this->assertSame([1, 5, 1, 5, 5], array_column($splitWards, 'actor_slot'));
        $this->assertSame([1, 1, 2, 2, 3], array_column($splitWards, 'wave'));
        $this->assertSame([0, 1, 0, 1], array_column($splitWards, 'lane'));
        $splitPulses = array_values(array_filter($split->events, fn (array $event): bool => $event['kind'] === 'enrage_pulse'));
        $this->assertSame(1, $splitPulses[7]['hp_after']);
    }

    public function test_taunt_changes_owner_between_enemy_actions_in_the_same_round(): void
    {
        $allies = [
            $this->combatant('Healer', AdventurerClass::Cleric, 1000, 1, ['healing' => 0]),
            $this->combatant('First Warrior', AdventurerClass::Warrior, 10, 1),
            $this->combatant('Backup Warrior', AdventurerClass::Warrior, 10, 1),
        ];
        $enemies = [
            $this->combatant('First Enemy', null, 100, 200, ['damage_type' => 'magic']),
            $this->combatant('Second Enemy', null, 100, 200, ['damage_type' => 'magic']),
            $this->combatant('Third Enemy', null, 100, 200, ['damage_type' => 'magic']),
        ];
        $result = (new CombatSimulator)->simulate($allies, $enemies, hash('sha256', 'immediate-taunt', true), OpeningSkills::RULESET_VERSION);
        $events = array_values(array_filter($result->events, static fn (array $event): bool => $event['round'] === 1 && (($event['skill_code'] ?? null) === 'taunt'
                || ($event['kind'] === 'attack' && ! $event['actor_ally']))));
        $this->assertSame(['activation', 'First Warrior', 'replacement', 'Backup Warrior', 'expiration', 'Healer'],
            array_map(static fn (array $event): string => $event['reason'] ?? $event['target'], $events));
    }

    public function test_single_target_ward_reduces_physical_and_magic_damage_after_formation(): void
    {
        $target = $this->combatant('Frontliner', AdventurerClass::Mage, 1000, 1, ['damage_reduction' => 10]);
        $cleric = $this->combatant('Cleric', AdventurerClass::Cleric, 1000, 1, ['healing' => 0]);
        $secondCleric = $this->combatant('Backup', AdventurerClass::Cleric, 1000, 1, ['healing' => 0]);
        $seed = hash('sha256', 'ward-damage', true);
        $simulator = new CombatSimulator;
        foreach (['physical', 'magic'] as $type) {
            $enemy = $this->combatant('Enemy', null, 1000, 100, ['damage_type' => $type]);
            $base = $simulator->simulate([$target, $cleric, $secondCleric], [$enemy], $seed, CombatRulesV2::VERSION);
            $withWard = $simulator->simulate([$target, $cleric, $secondCleric], [$enemy], $seed, OpeningSkills::RULESET_VERSION);
            $hit = static fn (array $event): bool => $event['kind'] === 'attack' && ! $event['actor_ally'];
            $normalAttack = array_find($base->events, $hit);
            $protectedAttack = array_find($withWard->events, $hit);
            $damage = $normalAttack['hp_before'] - $normalAttack['hp_after'];
            $this->assertGreaterThan(1, $damage);
            $this->assertSame(intdiv($damage * 95, 100), $protectedAttack['hp_before'] - $protectedAttack['hp_after']);
        }
    }

    private function combatant(string $name, ?AdventurerClass $class, int $hp = 100, int $power = 100, array $extra = []): Combatant
    {
        return new Combatant($name, $hp, $power, 0, $class === null ? 0 : 20, $class, [
            'level' => 10, 'dex' => 40, 'evasion' => 0, 'crit' => 0, 'crit_damage' => 50, 'magic_defense' => 0,
            'attack_speed' => 10000, 'cast_speed' => 10000, ...$extra,
        ]);
    }
}
