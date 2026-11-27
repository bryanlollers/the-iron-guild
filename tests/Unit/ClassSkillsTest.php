<?php

namespace Tests\Unit;

use App\Game\Combat\ClassSkills;
use App\Game\Combat\Combatant;
use App\Game\Combat\CombatRulesV2;
use App\Game\Combat\CombatSimulator;
use App\Game\Combat\Fighter;
use App\Game\Combat\JournalRenderer;
use App\Game\Combat\SkillStrategy;
use App\Game\Roster\AdventurerClass;
use App\Game\Roster\CharacterAttributes;
use PHPUnit\Framework\TestCase;

final class ClassSkillsTest extends TestCase
{
    public function test_turn_based_profiles_use_resource_growth_and_fixed_skill_costs(): void
    {
        $expected = [
            'warrior' => [[124, 59], [617, 223], [12, 16, 21, 28]],
            'ranger' => [[114, 62], [444, 226], [12, 17, 22, 27]],
            'mage' => [[112, 95], [442, 442], [33, 41, 59, 87]],
            'cleric' => [[120, 89], [498, 436], [35, 43, 62, 106]],
        ];

        foreach (AdventurerClass::cases() as $class) {
            [$levelOne, $levelSixty, $costs] = $expected[$class->value];
            $early = CharacterAttributes::profile($class, 1, [], turnBased: true);
            $max = CharacterAttributes::profile($class, 60, [], turnBased: true);
            $boosted = CharacterAttributes::profile($class, 60, [], research: ['int' => 10], turnBased: true);
            $this->assertSame($levelOne, [$early['derived']['max_hp'], $early['derived']['max_mp']]);
            $this->assertSame($levelSixty, [$max['derived']['max_hp'], $max['derived']['max_mp']]);
            $this->assertSame($levelSixty[1] + 30, $boosted['derived']['max_mp']);
            $this->assertSame($costs, array_column(array_filter($max['skills'], fn (array $skill): bool => $skill['active']), 'mp_cost'));
            $this->assertSame(array_column($max['skills'], 'mp_cost'), array_column($boosted['skills'], 'mp_cost'));
        }

        $guardCosts = array_map(
            fn (int $level): int => ClassSkills::forLevel(AdventurerClass::Warrior, $level, 200, fixedCosts: true)['guard']['mp_cost'],
            [3, 18, 36],
        );
        $this->assertSame([5, 8, 12], $guardCosts);
    }

    public function test_all_classes_have_four_actives_and_two_passives_at_max_rank(): void
    {
        foreach (AdventurerClass::cases() as $class) {
            $early = ClassSkills::forLevel($class, 1, 100);
            $middle = ClassSkills::forLevel($class, 18, 100);
            $max = ClassSkills::forLevel($class, 60, 100);
            $this->assertSame([0, 0, 0, 0, 0, 0], array_column($early, 'rank'));
            $this->assertSame([2, 1, 1, 0, 0, 0], array_column($middle, 'rank'));
            $this->assertSame([3, 3, 3, 3, 3, 3], array_column($max, 'rank'));
            $this->assertCount(4, array_filter($max, fn (array $skill): bool => $skill['active']));
        }
    }

    public function test_arcane_bolt_spends_mp_observes_cooldown_and_falls_back_to_basic_attacks(): void
    {
        $class = AdventurerClass::Mage;
        $profile = CharacterAttributes::profile($class, 3, []);
        $mage = CombatRulesV2::ally($profile, 3, withSkills: true);
        $this->assertSame(10, $mage['skills']['bolt']['mp_cost']);
        $caster = new Combatant('Mage', $mage['max_hp'], $mage['attack'], $mage['defense'], $mage['speed'], $class, $mage);
        $profile = CombatRulesV2::enemy(['max_hp' => 10000, 'power' => 1, 'armor' => 0, 'speed' => 1], 3, 'easy');
        $target = new Combatant('Target', $profile['max_hp'], 1, 0, 1, null, $profile);
        $result = (new CombatSimulator)->simulate([$caster], [$target], str_repeat('x', 32), CombatRulesV2::VERSION);
        $casts = array_values(array_filter($result->events, fn (array $event): bool => $event['kind'] === 'skill'));

        $this->assertCount(6, $casts);
        $this->assertSame([1, 3, 6, 9, 12, 15], array_column($casts, 'round'));
        $this->assertSame(60, array_sum(array_column($casts, 'mp_spent')));
        $this->assertStringContainsString('Arcane Bolt for 10 MP', implode(' ', array_column(
            (new JournalRenderer)->render($result, 'Start', 'Win', 'Loss'),
            'text',
        )));
        $this->assertNotEmpty(array_filter($result->events, fn (array $event): bool => $event['round'] > 15 && $event['actor'] === 'Mage' && $event['move'] === 'spell'));
    }

    public function test_ally_targeted_skills_can_choose_the_other_raid_party(): void
    {
        $cleric = new Fighter($this->raidCombatant('Cleric', AdventurerClass::Cleric, 100, 200), 1, true, 'Cleric');
        $warrior = new Fighter($this->raidCombatant('Warrior', AdventurerClass::Warrior, 100, 100), 2, true, 'Warrior');
        $ally = new Fighter($this->raidCombatant('Ally', AdventurerClass::Mage, 100, 10), 5, true, 'Ally');
        $other = new Fighter($this->raidCombatant('Other', AdventurerClass::Mage, 100, 10), 6, true, 'Other');
        $friends = [$cleric, $warrior];
        $raid = [...$friends, $ally, $other];
        $ally->hp = 35;
        $this->assertNull(SkillStrategy::choose($cleric, $friends, []));
        [$skill, $targets] = SkillStrategy::choose($cleric, $friends, [], $raid);
        $this->assertSame('mend', $skill['code']);
        $this->assertSame([$ally], $targets);
        $ally->hp = 55;
        [$skill, $targets] = SkillStrategy::choose($cleric, $friends, [], $raid);
        $this->assertSame('sanctuary', $skill['code']);
        $this->assertSame([$ally], $targets);
        $other->hp = 40;
        [$skill, $targets] = SkillStrategy::choose($cleric, $friends, [], $raid);
        $this->assertSame('renewal', $skill['code']);
        $this->assertSame([$other, $ally], $targets);
        [$skill, $targets] = SkillStrategy::choose($warrior, $friends, [], $raid);
        $this->assertSame('stand_together', $skill['code']);
        $this->assertSame([$warrior, $other], $targets);
    }

    public function test_cross_party_healing_requires_a_shared_encounter_for_new_raids(): void
    {
        $allies = [$this->raidCombatant('Cleric', AdventurerClass::Cleric, 180, 200)];
        foreach (range(2, 8) as $slot) {
            $allies[] = $this->raidCombatant('Member '.$slot, AdventurerClass::Mage, 180, $slot < 5 ? 200 : 20);
        }
        $small = $this->raidCombatant('Small', null, 10, 1);
        $wounder = $this->raidCombatant('Wounder', null, 200, 85, ['damage_type' => 'magic', 'targeting' => 'FIXED', 'fixed_slot' => 1]);
        $second = $this->raidCombatant('Second', null, 200, 45, ['damage_type' => 'magic', 'targeting' => 'FIXED', 'fixed_slot' => 2]);
        $boss = $this->raidCombatant('Boss', null, 2500, 76, ['damage_type' => 'magic']);
        $waves = [[$small, $small, $wounder, $second], [$small, $small, $small, $small], [$boss]];
        $layout = ['lanes' => ['Left', 'Right'], 'waves' => ['First', 'Second'], 'seed_namespace' => 'support',
            'objective' => ['lane' => 1, 'deadline' => 20, 'penalty' => 'attack', 'amount' => 20, 'success' => 'Done.', 'failure' => 'Failed.']];
        $simulator = new CombatSimulator;
        $seed = hash('sha256', 'raid-healing', true);
        $previous = $simulator->simulateLanes($allies, $waves, $seed, $layout, openingSkills: true, configurableTargeting: true);
        $previousRaidWide = $simulator->simulateLanes($allies, $waves, $seed, $layout, openingSkills: true, configurableTargeting: true, raidSupport: true, supportAcrossLanes: true);
        $crossPartyHeal = static fn (array $event): bool => $event['kind'] === 'heal' && $event['actor_slot'] === 1
            && $event['target_slot'] > 4 && $event['hp_after'] > $event['hp_before'];
        $this->assertFalse(array_any($previous->events, $crossPartyHeal));
        $this->assertTrue(array_any($previousRaidWide->events, $crossPartyHeal));
        $leftCleared = array_find_key($previousRaidWide->events, static fn (array $event): bool => ($event['text'] ?? '') === 'Lane 1 clears.');
        $this->assertNotNull($leftCleared);
        $this->assertGreaterThan($leftCleared, array_find_key($previousRaidWide->events, $crossPartyHeal));
        $current = $simulator->simulateLanes($allies, $waves, $seed, $layout, openingSkills: true, configurableTargeting: true, raidSupport: true);
        $bossStart = array_find_key($current->events, static fn (array $event): bool => ($event['text'] ?? '') === 'Wave 3: Boss.');
        $this->assertNotNull($bossStart);
        $this->assertFalse(array_any(array_slice($current->events, 0, $bossStart), $crossPartyHeal));
        $this->assertTrue(array_any(array_slice($current->events, $bossStart), $crossPartyHeal));
    }

    public function test_rework_rank_values_and_mage_cast_costs(): void
    {
        $expected = [
            'warrior' => [[25, 4, 150, 100, 4, 90], [32, 7, 175, 115, 8, 105], [40, 10, 200, 130, 12, 120]],
            'ranger' => [[120, 2, 95, 80, 5, 150], [135, 3, 105, 90, 10, 175], [150, 5, 115, 100, 15, 200]],
            'mage' => [[125, 4, 85, 90, 3, 75], [140, 7, 95, 100, 5, 90], [155, 10, 105, 110, 7, 105]],
            'cleric' => [[110, 4, 115, 65, 2, 55], [125, 7, 130, 80, 3, 65], [140, 10, 145, 100, 4, 75]],
        ];
        foreach (AdventurerClass::cases() as $class) {
            foreach ($expected[$class->value] as $rank => $values) {
                $catalog = ClassSkills::forLevel($class, 60, 100);
                foreach (array_values($catalog) as $index => $skill) {
                    $atRank = ClassSkills::forLevel($class, $skill['rank_levels'][$rank], 100)[$skill['code']];
                    $this->assertSame($values[$index], $atRank['effect']);
                }
            }
        }
        $this->assertSame(18, ClassSkills::forLevel(AdventurerClass::Mage, 60, 100)['shatter']['mp_cost']);
        $this->assertSame(2, ClassSkills::forLevel(AdventurerClass::Mage, 60, 100)['shatter']['mp_saved']);
        $ranger = CharacterAttributes::profile(AdventurerClass::Ranger, 60, []);
        $this->assertSame(10, $ranger['derived']['crit']);
        $this->assertSame(65, $ranger['derived']['crit_damage']);
        $this->assertSame(CombatRulesV2::evasion($ranger['attributes']['agi']), $ranger['derived']['evasion']);
    }

    public function test_adaptive_skills_pick_distinct_targets_and_keep_their_single_target_power(): void
    {
        $enemy = fn (int $slot): Fighter => new Fighter($this->raidCombatant('Enemy '.$slot, null, 200, 10), $slot, false, 'Enemy '.$slot);
        $enemies = array_map($enemy, [1, 2, 3, 4]);
        foreach ([
            [AdventurerClass::Warrior, 'earthshaker', 165, 3, 120],
            [AdventurerClass::Ranger, 'split', 180, 2, 100],
            [AdventurerClass::Mage, 'cinderstorm', 225, 3, 105],
        ] as [$class, $code, $singlePower, $targetCount, $multiPower]) {
            foreach ([1, 2, 4] as $count) {
                $actor = new Fighter($this->raidCombatant('Actor', $class, 100, 50, ['skill_rework' => true]), 1, true, 'Actor');
                if ($class === AdventurerClass::Warrior) {
                    $actor->cooldowns['heavy'] = 5;
                }
                [$skill, $targets] = SkillStrategy::choose($actor, [$actor], array_slice($enemies, 0, $count));
                $this->assertSame($code, $skill['code']);
                $this->assertSame($count === 1 ? $singlePower : ($code === 'earthshaker' && $count === 2 ? 135 : $multiPower), $skill['effect']);
                $this->assertSame(array_slice($enemies, 0, min($targetCount, $count)), $targets);
            }
        }
    }

    public function test_boss_control_math_and_scheduled_skips_are_deterministic(): void
    {
        $boss = $this->raidCombatant('Boss', null, 10000, 1, ['boss' => true]);
        $fighter = new Fighter($boss, 1, false, 'Boss');
        $this->assertSame(1200, $fighter->stunChance(25));
        foreach ([1500, 750, 375, 0] as $count => $chance) {
            $fighter->successfulStuns = $count;
            $this->assertSame($chance, $fighter->stunChance(30));
        }
        $fighter->successfulStuns = 0;
        $fighter->stunned = true;
        $this->assertSame(0, $fighter->stunChance(30));
        $this->assertSame(30, $fighter->delayCapacity());
        $fighter->pendingDelay = 25;
        $this->assertSame(5, $fighter->delayCapacity());

        $warrior = $this->raidCombatant('Warrior', AdventurerClass::Warrior, 10000, 15, [
            'skill_rework' => true, 'max_mp' => 2000, 'dex' => 100,
            'skills' => ['earthshaker' => ['code' => 'earthshaker', 'name' => 'Earthshaker', 'effect' => 120, 'secondary' => 30, 'mp_cost' => 1, 'cooldown' => 1]],
        ]);
        $simulator = new CombatSimulator;
        $foundStuns = false;
        for ($index = 0; $index < 16; $index++) {
            $seed = hash('sha256', 'control:'.$index, true);
            $result = $simulator->simulate([$warrior], [$boss], $seed, CombatRulesV2::VERSION);
            $this->assertSame($result->events, $simulator->simulate([$warrior], [$boss], $seed, CombatRulesV2::VERSION)->events);
            $stuns = array_values(array_filter($result->events, fn (array $event): bool => $event['kind'] === 'stun' && $event['stun_applied']));
            $skips = array_values(array_filter($result->events, fn (array $event): bool => $event['kind'] === 'stun_skip'));
            $this->assertLessThanOrEqual(3, count($stuns));
            $this->assertLessThanOrEqual(count($stuns), count($skips));
            $this->assertLessThanOrEqual(1, count($stuns) - count($skips));
            $this->assertSame(array_slice([1500, 750, 375], 0, count($stuns)), array_column($stuns, 'stun_chance'));
            $foundStuns = $foundStuns || $skips !== [];
        }
        $this->assertTrue($foundStuns);
    }

    public function test_damage_passives_follow_the_damage_type(): void
    {
        $mage = new Fighter($this->raidCombatant('Mage', AdventurerClass::Mage, 1000, 100, ['skill_rework' => true]), 1, true, 'Mage');
        $warrior = new Fighter($this->raidCombatant('Warrior', AdventurerClass::Warrior, 1000, 100, ['skill_rework' => true]), 2, true, 'Warrior');
        $enemy = new Fighter($this->raidCombatant('Enemy', null, 1000, 100), 1, false, 'Enemy');
        $seed = str_repeat('b', 32);
        $magic = CombatRulesV2::attack($mage, $warrior, $seed, 0);
        $this->assertSame(7, $magic['damage_passive']);
        $physical = CombatRulesV2::attack($mage, $enemy, $seed, 0, ['code' => 'test', 'effect' => 100, 'damage_type' => 'physical']);
        $this->assertArrayNotHasKey('damage_passive', $physical);
        for ($index = 0; $index < 10; $index++) {
            $base = CombatRulesV2::attack($enemy, $mage, $seed, $index);
            if ($base['damage'] > 0) {
                $reduced = CombatRulesV2::attack($enemy, $warrior, $seed, $index);
                $this->assertSame(-12, $reduced['damage_passive']);
                $this->assertSame(intdiv($base['damage'] * 88, 100), $reduced['damage']);

                return;
            }
        }
        $this->fail('Expected a landed physical hit.');
    }

    public function test_boss_delay_is_shared_and_resets_after_each_action(): void
    {
        $mage = $this->raidCombatant('Mage', AdventurerClass::Mage, 10000, 20, [
            'skill_rework' => true, 'max_mp' => 2000,
            'skills' => ['frostbind' => ['code' => 'frostbind', 'effect' => 105, 'secondary' => 25, 'name' => 'Frostbind', 'mp_cost' => 1, 'cooldown' => 1]],
        ]);
        $ranger = $this->raidCombatant('Ranger', AdventurerClass::Ranger, 10000, 20, [
            'skill_rework' => true, 'max_mp' => 2000, 'dex' => 100,
            'skills' => ['pinning' => ['code' => 'pinning', 'effect' => 115, 'secondary' => 20, 'name' => 'Pinning Shot', 'mp_cost' => 1, 'cooldown' => 1]],
        ]);
        $boss = $this->raidCombatant('Boss', null, 10000, 10, ['boss' => true]);
        $result = (new CombatSimulator)->simulate([$mage, $ranger], [$boss], str_repeat('q', 32), CombatRulesV2::VERSION);
        $delays = $pending = $capped = $actions = 0;
        foreach ($result->events as $event) {
            if ($event['kind'] === 'action_delay') {
                $delays++;
                $pending += $event['delay_ticks'];
                $capped += (int) $event['delay_capped'];
                $this->assertLessThanOrEqual(30, $pending);
            }
            if (! $event['actor_ally'] && in_array($event['kind'], ['attack', 'critical', 'miss'], true)) {
                $actions++;
                $pending = 0;
            }
        }
        $this->assertGreaterThan(1, $actions);
        $this->assertGreaterThan(2, $delays);
        $this->assertGreaterThan(0, $capped);
    }

    public function test_divine_renewal_refunds_once_for_a_multi_target_heal(): void
    {
        $cleric = $this->raidCombatant('Cleric', AdventurerClass::Cleric, 400, 10, [
            'skill_rework' => true, 'max_mp' => 100,
            'skills' => array_intersect_key(ClassSkills::forLevel(AdventurerClass::Cleric, 60, 100),
                ['renewal' => true, 'divine_renewal' => true, 'mend' => true]),
        ]);
        $ally = $this->raidCombatant('Ally', AdventurerClass::Warrior, 400, 10, ['skills' => []]);
        $enemies = array_map(fn (int $slot): Combatant => $this->raidCombatant('Enemy '.$slot, null, 1000, 65,
            ['damage_type' => 'magic', 'targeting' => 'FIXED', 'fixed_slot' => $slot]), [1, 2]);
        $result = (new CombatSimulator)->simulate([$cleric, $ally], $enemies, str_repeat('h', 32), 4);
        $count = 0;
        foreach ($result->events as $index => $event) {
            if ($event['kind'] === 'skill' && $event['move'] === 'Light of Renewal') {
                $count++;
                foreach ([1, 2] as $offset) {
                    $heal = $result->events[$index + $offset];
                    $this->assertSame('heal', $heal['kind']);
                    $this->assertGreaterThan($heal['hp_before'], $heal['hp_after']);
                }
                $refund = $result->events[$index + 3];
                $this->assertSame('mp_restore', $refund['kind']);
                $this->assertSame(4, $refund['mp_restored']);
                $this->assertNotSame('mp_restore', $result->events[$index + 4]['kind'] ?? null);
            }
        }
        $this->assertGreaterThan(0, $count);
    }

    private function raidCombatant(string $name, ?AdventurerClass $class, int $hp, int $attack, array $extra = []): Combatant
    {
        $skills = $class === null ? [] : ClassSkills::forLevel($class, 60, 100);
        if ($class === AdventurerClass::Warrior && ! ($extra['skill_rework'] ?? false)) {
            $skills['stand_together'] = ['code' => 'stand_together', 'name' => 'Stand Together', 'effect' => 30, 'mp_cost' => 28, 'cooldown' => 5];
        }

        return new Combatant($name, $hp, $attack, 0, $class === null ? 10 : 20, $class, [
            'level' => 60, 'skills' => $skills, 'max_mp' => 100, 'healing' => 75, 'magic_defense' => 0,
            'attack_speed' => 10000, 'cast_speed' => 10000, 'dex' => 40, 'evasion' => 0, ...$extra,
        ]);
    }
}
