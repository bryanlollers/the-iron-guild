<?php

namespace Tests\Unit;

use App\Game\Combat\Combatant;
use App\Game\Combat\CombatPower;
use App\Game\Combat\CombatRules;
use App\Game\Combat\CombatSimulator;
use App\Game\Combat\Fighter;
use App\Game\Combat\FormationType;
use App\Game\Inventory\EquipmentStats;
use App\Game\Roster\AdventurerClass;
use App\Game\Roster\CharacterAttributes;
use PHPUnit\Framework\TestCase;

final class CombatRulesTest extends TestCase
{
    public function test_flat_quest_attack_bonus_uses_the_level_band_after_difficulty_tuning(): void
    {
        $enemies = [['name' => 'Guard', 'max_hp' => 100, 'power' => 100, 'armor' => 0, 'speed' => 1]];
        $bands = [1 => 1, 5 => 1, 6 => 2, 10 => 2, 11 => 3, 25 => 3, 26 => 5, 45 => 5, 46 => 7, 60 => 7];

        foreach ($bands as $level => $bonus) {
            $quest = CombatRules::questFormation($enemies, $level, 'easy', 'test-quest');
            $this->assertSame(60 + $bonus, $quest[0]['combat']['attack']);
            $this->assertSame(105, $quest[0]['combat']['max_hp']);
        }

        $normal = CombatRules::questFormation($enemies, 1, 'normal', 'test-quest');
        $this->assertSame([92, 92, 92], array_column(array_column($normal, 'combat'), 'attack'));
        $hard = CombatRules::questFormation($enemies, 10, 'hard', 'test-quest');
        $this->assertSame(98, $hard[0]['combat']['attack']);
        $raid = CombatRules::enemyFormation($enemies, 10, 'normal', 'raid-bellkeeper', turnBased: true);
        $this->assertSame(65, $raid[0]['combat']['attack']);
    }

    public function test_turn_based_gear_adds_flat_speed_without_increasing_evasion(): void
    {
        $class = AdventurerClass::Mage;
        $gear = [
            'weapon_damage' => 20, 'defense' => 0, 'magic_defense' => 0,
            'attributes' => ['agi' => 5],
            'percentages' => ['agi' => 5, 'cast_speed' => 3, 'attack_speed' => 1],
        ];

        $timeline = CharacterAttributes::profile($class, 60, [], [$gear]);
        $turnBased = CharacterAttributes::profile($class, 60, [], [EquipmentStats::turnBasedBonuses($gear)], turnBased: true);

        $this->assertSame($timeline['attributes'], $turnBased['attributes']);
        $this->assertSame($timeline['derived']['evasion'], $turnBased['derived']['evasion']);
        $this->assertSame($timeline['derived']['speed'] + 8, $turnBased['derived']['speed']);
        $this->assertArrayNotHasKey('action_speed', $turnBased['derived']);
        $this->assertSame(75, CombatRules::initiativeInterval(150));
        $this->assertSame(70, CombatRules::initiativeInterval(220));
    }

    public function test_round_based_combat_uses_speed_for_order_and_ignores_action_speed(): void
    {
        $class = AdventurerClass::Warrior;
        $profile = CombatRules::ally(CharacterAttributes::profile($class, 1, []), 1, withSkills: true);
        $profile['attack'] = 1;
        $ally = static fn (int $rate): Combatant => new Combatant('Warrior', 1000, 1, 1, 20, $class, [...$profile, 'action_speed' => $rate]);
        $enemy = new Combatant('Enemy', 1000, 1, 1, 5, null, [...$profile, 'attack_speed' => 10000]);
        $simulator = new CombatSimulator;
        $seed = str_repeat('r', 32);

        $result = $simulator->simulate([$ally(10000)], [$enemy], $seed);
        $fasterGear = $simulator->simulate([$ally(13500)], [$enemy], $seed);

        $this->assertSame($result->events, $fasterGear->events);
        $actions = array_values(array_filter($result->events, static fn (array $event): bool => in_array($event['kind'], ['opening_skill', 'attack', 'miss'], true)));
        $this->assertSame(['Warrior', 'Enemy', 'Warrior', 'Enemy'], array_column(array_slice($actions, 0, 4), 'actor'));
        $this->assertSame([1, 1, 2, 2], array_column(array_slice($actions, 0, 4), 'round'));
    }

    public function test_cleric_attack_sets_base_healing_throughout_progression(): void
    {
        $class = AdventurerClass::Cleric;
        foreach ([1, 30, 60] as $level) {
            $unarmed = CharacterAttributes::profile($class, $level, []);
            $equipped = CharacterAttributes::profile($class, $level, [], [[
                'weapon_damage' => 20, 'defense' => 0, 'magic_defense' => 0,
                'attributes' => [], 'percentages' => ['attack' => 10],
            ]]);
            $current = CombatRules::ally($equipped, $level, withSkills: true);
            $legacy = CharacterAttributes::profile($class, $level, [], legacyHealing: true);

            $this->assertSame($unarmed['derived']['attack'], $unarmed['derived']['healing']);
            $this->assertSame($current['attack'], $current['healing']);
            $this->assertGreaterThan($unarmed['derived']['healing'], $current['healing']);
            $this->assertTrue($current['healing_from_attack']);
            $this->assertArrayNotHasKey('healing_from_attack', CombatRules::ally($legacy, $level, withSkills: true));
        }
    }

    public function test_devotion_and_gear_modify_cleric_heals_with_suppression_and_missing_hp_limits(): void
    {
        $profile = ['healing_done' => 20, 'skills' => ['devotion' => ['effect' => 10]]];
        $class = AdventurerClass::Cleric;
        $current = new Fighter(new Combatant('Cleric', 200, 100, 0, 5, $class, [...$profile, 'healing_from_attack' => true]), 1, true, 'Cleric');
        $legacy = new Fighter(new Combatant('Cleric', 200, 100, 0, 5, $class, $profile), 1, true, 'Cleric');
        $target = new Fighter(new Combatant('Ally', 200, 100, 0, 5), 2, true, 'Ally');
        $target->hp = 100;
        $target->healingReceivedPercent = 50;

        $this->assertSame(66, CombatRules::restoredHp($current, $target, 100));
        $this->assertSame(60, CombatRules::restoredHp($legacy, $target, 100));
        $this->assertSame(100, CombatRules::restoredHp($current, $target, 200));
    }

    public function test_enemy_attack_protection_uses_damage_type_and_stacks_with_mitigation(): void
    {
        $profile = ['level' => 10, 'dex' => 40, 'evasion' => 0, 'magic_defense' => 10, 'damage_reduction' => 20];
        $attacker = new Fighter(new Combatant('Warrior', 100, 100, 0, 5, AdventurerClass::Warrior, $profile), 1, true, 'Warrior');
        $enemy = static fn (array $protection): Fighter => new Fighter(
            new Combatant('Guard', 100, 1, 10, 5, null, [...$profile, ...$protection]), 1, false, 'Guard',
        );
        foreach (['magic', 'physical'] as $type) {
            $skill = ['code' => 'heavy', 'effect' => 100, 'damage_type' => $type];
            for ($index = 0; ; $index++) {
                $baseline = CombatRules::attack($attacker, $enemy([]), str_repeat('x', 32), $index, $skill);
                if ($baseline['damage'] > 0) {
                    break;
                }
            }
            $attack = static fn (string $protection): array => CombatRules::attack(
                $attacker, $enemy(['attack_protection' => $protection]), str_repeat('x', 32), $index, $skill,
            );
            $immune = $attack($type.'_immunity');
            $this->assertTrue($immune['immune']);
            $this->assertSame(0, $immune['damage']);
            $this->assertSame($baseline, $attack($type === 'magic' ? 'physical_immunity' : 'magic_immunity'));
            $this->assertSame(intdiv($baseline['damage'] * 70, 100), $attack('damage_resistance')['damage']);
        }
    }

    public function test_formation_bonuses_apply_to_four_slots_and_share_the_damage_reduction_cap(): void
    {
        $profile = ['attack' => 103, 'damage_reduction' => 24, 'defense' => 50, 'magic_defense' => 21];
        $expected = [
            'standard' => [$profile, $profile, $profile, $profile],
            'shield_wall' => [[...$profile, 'damage_reduction' => 30], [...$profile, 'damage_reduction' => 29], [...$profile, 'attack' => 108], [...$profile, 'attack' => 108]],
            'spearhead' => [[...$profile, 'damage_reduction' => 30], [...$profile, 'attack' => 108], [...$profile, 'attack' => 108], [...$profile, 'attack' => 108]],
            'assault' => [[...$profile, 'attack' => 108], [...$profile, 'attack' => 108], [...$profile, 'attack' => 108], [...$profile, 'attack' => 113]],
        ];
        foreach (FormationType::cases() as $formation) {
            foreach (range(1, 10) as $slot) {
                $this->assertSame($expected[$formation->value][$slot - 1] ?? $profile, $formation->apply($profile, $slot, 10));
            }
            $this->assertSame($profile, $formation->apply($profile, 1, 1));
        }
        $this->assertSame(10, FormationType::Spearhead->apply(['attack' => 100], 1, 2)['damage_reduction']);
    }

    public function test_hard_encounters_use_level_band_scaling(): void
    {
        $enemy = ['max_hp' => 100, 'power' => 100, 'armor' => 10, 'speed' => 5];
        $this->assertSame([105, 60], array_values(array_intersect_key(CombatRules::enemy($enemy, 3, 'easy'), array_flip(['max_hp', 'attack']))));
        $this->assertSame([110, 65], array_values(array_intersect_key(CombatRules::enemy($enemy, 3, 'normal'), array_flip(['max_hp', 'attack']))));

        foreach ([3 => [198, 131], 6 => [186, 124], 7 => [180, 120], 10 => [162, 107], 60 => [139, 86]] as $level => [$hp, $attack]) {
            $profile = CombatRules::enemy($enemy, $level, 'hard');
            $this->assertSame($hp, $profile['max_hp']);
            $this->assertSame($attack, $profile['attack']);
        }
    }

    public function test_action_speed_combines_equipment_modifiers_for_every_class(): void
    {
        foreach (AdventurerClass::cases() as $class) {
            $base = CharacterAttributes::profile($class, 60, [])['derived']['action_speed'];
            $stats = CharacterAttributes::profile($class, 60, [], [[
                'weapon_damage' => 0, 'defense' => 0, 'magic_defense' => 0, 'attributes' => [],
                'percentages' => ['attack_speed' => 3, 'cast_speed' => 4],
            ]])['derived'];
            $this->assertSame(intdiv($base * 107, 100), $stats['action_speed']);
            $this->assertArrayNotHasKey('attack_speed', $stats);
            $this->assertArrayNotHasKey('cast_speed', $stats);
            $fighter = new Combatant('Adventurer', 100, 10, 0, 10, $class, $stats);
        }
    }

    public function test_final_action_speed_cap_limits_combat_timing_and_combat_power(): void
    {
        $class = AdventurerClass::Ranger;
        $gear = ['weapon_damage' => 0, 'defense' => 0, 'magic_defense' => 0, 'attributes' => ['agi' => 20]];
        $profile = static fn (int $speed): array => CharacterAttributes::profile($class, 60, [], [
            [...$gear, 'percentages' => ['action_speed' => $speed]],
        ]);
        $below = $profile(7);
        $at = $profile(8);
        $above = $profile(20);
        $this->assertSame(13_375, $below['derived']['action_speed']);
        $this->assertSame(13_500, $at['derived']['action_speed']);
        $this->assertSame($at['derived'], $above['derived']);
        $this->assertSame(CombatPower::score($class, 60, $at), CombatPower::score($class, 60, $above));

        $combat = CombatRules::ally($above, 60, withSkills: true);

        $snapshot = [...$combat, 'action_speed' => 14_000];
    }

    public function test_adventurer_progression_preserves_starting_attributes_and_grows_every_stat(): void
    {
        $expected = [
            'warrior' => [[12, 12, 3, 7, 6], [25, 23, 8, 14, 13], [95, 83, 38, 54, 53], 76, 499],
            'ranger' => [[6, 7, 4, 13, 10], [11, 14, 9, 26, 23], [41, 54, 39, 96, 93], 66, 396],
            'mage' => [[3, 6, 15, 6, 10], [8, 13, 31, 12, 19], [38, 53, 121, 42, 69], 64, 394],
            'cleric' => [[6, 10, 13, 5, 6], [11, 21, 29, 10, 12], [41, 81, 119, 40, 42], 72, 450],
        ];

        foreach (AdventurerClass::cases() as $class) {
            [$start, $middle, $maximum, $startingHp, $maximumHp] = $expected[$class->value];
            $levelOne = CharacterAttributes::profile($class, 1, []);
            $levelTen = CharacterAttributes::profile($class, 10, []);
            $levelSixty = CharacterAttributes::profile($class, 60, []);

            $this->assertSame($start, array_values($levelOne['attributes']));
            $this->assertSame($middle, array_values($levelTen['attributes']));
            $this->assertSame($maximum, array_values($levelSixty['attributes']));
            $this->assertSame($startingHp, $levelOne['derived']['max_hp']);
            $this->assertSame($maximumHp, $levelSixty['derived']['max_hp']);
            $previous = $levelOne['attributes'];
            foreach (range(2, 60) as $level) {
                $attributes = CharacterAttributes::profile($class, $level, [])['attributes'];
                $this->assertSame(40 + intdiv(24 * ($level - 1), 5), array_sum($attributes));
                foreach ($attributes as $stat => $amount) {
                    $this->assertGreaterThanOrEqual($previous[$stat], $amount);
                }
                $previous = $attributes;
            }
        }
    }

    public function test_hp_applies_flat_vitality_and_gear_before_the_passive_and_percentages(): void
    {
        $startingWarrior = CharacterAttributes::profile(AdventurerClass::Warrior, 1, [], research: ['vit' => 1]);
        $this->assertSame(78, $startingWarrior['derived']['max_hp']);

        $equippedWarrior = CharacterAttributes::profile(AdventurerClass::Warrior, 60, [], [
            ['weapon_damage' => 0, 'defense' => 0, 'magic_defense' => 0, 'max_hp' => 20,
                'attributes' => ['vit' => 5], 'percentages' => ['max_hp' => 10]],
        ], research: ['max_hp' => 5]);

        $this->assertSame(611, $equippedWarrior['derived']['max_hp']);
    }

    public function test_evasion_increases_misses_for_physical_attacks(): void
    {
        $class = AdventurerClass::Warrior;
        $profile = CombatRules::ally(CharacterAttributes::profile($class, 1, []), 1);
        $actor = new Fighter(new Combatant('Warrior', 36, 11, 2, 6, $class, $profile), 1, true, 'Warrior');
        $misses = [];
        foreach ([200, 2500] as $evasion) {
            $target = new Fighter(new Combatant('Target', 30, 1, 0, 1, null, [...$profile, 'evasion' => $evasion]), 1, false, 'Target');
            $misses[$evasion] = 0;
            for ($index = 0; $index < 250; $index++) {
                $hit = CombatRules::attack($actor, $target, str_repeat('x', 32), $index);
                $misses[$evasion] += (int) ($hit['damage'] === 0);
            }
        }

        $this->assertLessThan($misses[2500], $misses[200]);
    }

    public function test_block_scales_with_strength_and_reduces_only_landed_physical_damage_after_other_reduction(): void
    {
        $this->assertSame(600, CombatRules::blockChance(40));
        $this->assertSame(2000, CombatRules::blockChance(250));

        $profile = ['level' => 1, 'dex' => 5, 'evasion' => 200, 'magic_defense' => 0, 'crit' => 100, 'crit_damage' => 50];
        $physical = new Fighter(new Combatant('Warrior', 100, 100, 0, 5, AdventurerClass::Warrior, $profile), 1, true, 'Warrior');
        $magic = new Fighter(new Combatant('Mage', 100, 100, 0, 5, AdventurerClass::Mage, $profile), 1, true, 'Mage');
        $legacy = new Fighter(new Combatant('Legacy', 100, 1, 10, 5, null, [...$profile, 'damage_reduction' => 20]), 1, false, 'Legacy');
        $blocker = new Fighter(new Combatant('Blocker', 100, 1, 10, 5, null, [...$profile, 'damage_reduction' => 20, 'block_chance' => 2000]), 1, false, 'Blocker');
        $seed = str_repeat('x', 32);
        $blocks = 0;

        for ($index = 0; $index < 100; $index++) {
            $baseline = CombatRules::attack($physical, $legacy, $seed, $index);
            $result = CombatRules::attack($physical, $blocker, $seed, $index);
            $this->assertSame($baseline['critical'], $result['critical']);
            $this->assertSame(0, $baseline['blockedDamage']);
            $this->assertSame(0, CombatRules::attack($magic, $blocker, $seed, $index)['blockedDamage']);

            if ($result['blockedDamage'] > 0) {
                $blocks++;
                $this->assertTrue($result['critical']);
                $this->assertSame(intdiv($baseline['damage'] * 70, 100), $result['damage']);
                $this->assertSame($baseline['damage'] - $result['damage'], $result['blockedDamage']);
            } else {
                $this->assertSame($baseline['damage'], $result['damage']);
            }
        }

        $this->assertGreaterThan(0, $blocks);
    }

    public function test_same_v2_snapshot_and_seed_produce_the_same_events(): void
    {
        $class = AdventurerClass::Mage;
        $profile = CombatRules::ally(CharacterAttributes::profile($class, 1, []), 1);
        $ally = new Combatant('Mage', $profile['max_hp'], $profile['attack'], $profile['defense'], $profile['speed'], $class, $profile);
        $rat = CombatRules::enemy(['max_hp' => 13, 'power' => 5, 'armor' => 0, 'speed' => 6], 1, 'easy');
        $enemy = new Combatant('Rat', $rat['max_hp'], $rat['attack'], $rat['defense'], $rat['speed'], null, $rat);
        $simulator = new CombatSimulator;
        $first = $simulator->simulate([$ally], [$enemy], str_repeat('x', 32));
        $second = $simulator->simulate([$ally], [$enemy], str_repeat('x', 32));

        $this->assertSame($first->events, $second->events);
        $this->assertSame('victory', $first->outcome);
    }
}
