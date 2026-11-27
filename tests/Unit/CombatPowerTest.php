<?php

namespace Tests\Unit;

use App\Game\Combat\CombatPower;
use App\Game\Combat\CombatRulesV2;
use App\Game\Inventory\EquipmentStats;
use App\Game\Inventory\EquipmentType;
use App\Game\Roster\AdventurerClass;
use App\Game\Roster\CharacterAttributes;
use PHPUnit\Framework\TestCase;

final class CombatPowerTest extends TestCase
{
    public function test_live_power_uses_per_item_rarity_and_flat_speed(): void
    {
        $legendary = CombatPower::equipmentContribution(70, 'legendary');
        $common = CombatPower::equipmentContribution(30, 'common');
        $this->assertSame(12460, CombatPower::breakdown(60, 323, 0, [])['general_combat_power']);
        $this->assertSame(30100, CombatPower::breakdown(60, 323, 3 * $legendary, [])['general_combat_power']);
        $this->assertSame(21940, CombatPower::breakdown(60, 323, $legendary + 2 * $common, [])['general_combat_power']);
        $this->assertSame(0, CombatPower::breakdown(60, 323, 0, ['action_speed' => 12500, 'healing_done' => 10])['combat_stat_bonus']);
        $this->assertSame([
            'general_combat_power' => 12460,
            'combat_stat_bonus' => 153.5,
            'combat_power' => 12614,
        ], CombatPower::breakdown(60, 323, 0, ['speed' => 10, 'block_chance' => 830, 'max_hp' => 100, 'max_mp' => 2]));
    }

    public function test_level_ten_cleric_with_reference_gear_scores_281_after_growth_rebalance(): void
    {
        $class = AdventurerClass::Cleric;
        $profile = CharacterAttributes::profile($class, 10, [], [
            EquipmentStats::calculate(10, 'uncommon', 'weapon', EquipmentType::Mace),
            EquipmentStats::calculate(10, 'uncommon', 'body', EquipmentType::Mail),
            EquipmentStats::calculate(10, 'uncommon', 'charm', EquipmentType::Charm),
        ]);

        $this->assertSame(281, CombatPower::score($class, 10, $profile));
    }

    public function test_older_snapshots_without_saved_power_use_the_pre_rebalance_reference(): void
    {
        $class = AdventurerClass::Warrior;
        $legacy = CharacterAttributes::profile($class, 60, [], legacyProgression: true, legacySkills: true);

        $this->assertSame(824, CombatPower::fromExpeditionSnapshot([
            'class_code' => $class->value,
            'combat' => array_diff_key(CombatRulesV2::ally($legacy, 60, withSkills: true), ['skill_rework' => true]),
        ]));
    }

    public function test_ranked_active_and_conditional_passive_skills_contribute_to_power(): void
    {
        $class = AdventurerClass::Warrior;
        $profile = CharacterAttributes::profile($class, 60, []);
        $full = CombatPower::score($class, 60, $profile);
        $this->assertSame(861, $full);

        $skills = $profile['skills'];
        $profile['skills'] = array_values(array_filter($skills, static fn (array $skill): bool => $skill['code'] !== 'battle_hardened'));
        $this->assertLessThan($full, CombatPower::score($class, 60, $profile));

        $profile['skills'] = array_values(array_filter($skills, static fn (array $skill): bool => ! $skill['active']));
        $withoutActive = CombatPower::score($class, 60, $profile);
        $this->assertLessThan($full, $withoutActive);

        $guard = array_column($skills, null, 'code')['guard'];
        $profile['skills'][] = [...$guard, 'rank' => 0];
        $this->assertSame($withoutActive, CombatPower::score($class, 60, $profile));
        $profile['skills'][array_key_last($profile['skills'])] = $guard;
        $this->assertGreaterThan($withoutActive, CombatPower::score($class, 60, $profile));
    }

    public function test_current_power_scores_mastery_and_preserves_previous_snapshot_scoring(): void
    {
        $class = AdventurerClass::Mage;
        $profile = CharacterAttributes::profile($class, 60, []);
        $member = ['class_code' => 'mage', 'combat' => CombatRulesV2::ally($profile, 60, withSkills: true)];
        $historical = CombatPower::fromExpeditionSnapshot($member + ['combat_power_reference_version' => 3]);
        $current = CombatPower::score($class, 60, $profile);
        $this->assertGreaterThan($historical, $current);
        $this->assertSame($current, CombatPower::fromExpeditionSnapshot($member + [
            'combat_power_reference_version' => CombatPower::REFERENCE_VERSION,
        ]));

        $profile['skills'] = array_values(array_filter($profile['skills'],
            static fn (array $skill): bool => $skill['code'] !== 'spell_mastery'));
        $this->assertLessThan($current, CombatPower::score($class, 60, $profile));
    }

    public function test_divine_renewal_can_extend_the_estimated_healing_budget(): void
    {
        $class = AdventurerClass::Cleric;
        $profile = CharacterAttributes::profile($class, 60, []);
        $profile['derived']['max_mp'] = 100;
        $profile['skills'] = array_values(array_filter($profile['skills'],
            static fn (array $skill): bool => in_array($skill['code'], ['mend', 'divine_renewal'], true)));
        $withRenewal = CombatPower::score($class, 60, $profile);
        $profile['skills'] = array_values(array_filter($profile['skills'],
            static fn (array $skill): bool => $skill['code'] !== 'divine_renewal'));
        $this->assertLessThan($withRenewal, CombatPower::score($class, 60, $profile));
    }
}
