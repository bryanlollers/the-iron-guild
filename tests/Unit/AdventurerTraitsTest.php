<?php

namespace Tests\Unit;

use App\Game\Roster\AdventurerClass;
use App\Game\Roster\AdventurerTraits;
use App\Game\Roster\AttributeTraits;
use App\Game\Roster\CharacterAttributes;
use PHPUnit\Framework\TestCase;
use Random\Engine\Mt19937;
use Random\Randomizer;

class AdventurerTraitsTest extends TestCase
{
    public function test_evasion_scales_with_agi_from_traits_and_equipment_and_is_capped(): void
    {
        $class = AdventurerClass::Ranger;
        $base = CharacterAttributes::profile($class, 1, []);
        $boosted = CharacterAttributes::profile($class, 1, ['attribute-agi-common']);
        $capped = CharacterAttributes::profile($class, 60, ['attribute-agi-legendary'], [
            ['attributes' => ['agi' => 60], 'weapon_damage' => 0, 'defense' => 0, 'magic_defense' => 0],
        ]);

        $this->assertSame(350, $base['derived']['evasion']);
        $this->assertSame(380, $boosted['derived']['evasion']);
        $this->assertSame(30, $boosted['trait_bonuses']['evasion']);
        $this->assertSame(2500, $capped['derived']['evasion']);
    }

    public function test_rolled_traits_are_limited_and_boost_distinct_stats(): void
    {
        $random = new Randomizer(new Mt19937(42));
        $counts = [];
        for ($index = 0; $index < 1000; $index++) {
            $class = AdventurerClass::Ranger;
            $traits = array_map(fn ($code) => AttributeTraits::describe($code, $class), AttributeTraits::roll($class, $random));
            $count = count($traits);
            $counts[$count] = true;
            $this->assertLessThanOrEqual(2, $count);
            $this->assertCount($count, array_unique(array_column($traits, 'stat')));
            foreach ($traits as $trait) {
                $this->assertContains($trait['stat'], ['str', 'vit', 'int', 'dex', 'agi']);
            }
        }

        $this->assertArrayHasKey(0, $counts);
        $this->assertArrayHasKey(1, $counts);
        $this->assertArrayHasKey(2, $counts);
    }

    public function test_recruitment_surcharges_increase_by_rarity_and_stack(): void
    {
        $this->assertSame(0, AdventurerTraits::recruitmentSurcharge([]));

        foreach (['stout' => 5, 'vigorous' => 10, 'quickstep' => 15, 'stoneborn' => 25, 'titanhand' => 40] as $code => $fee) {
            $this->assertSame($fee, AdventurerTraits::recruitmentSurcharge([$code]));
        }

        $this->assertSame(45, AdventurerTraits::recruitmentSurcharge(['windrunner', 'stout']));
        $this->assertSame(100, AdventurerTraits::recruitmentSurcharge(['attribute-int-rare', 'attribute-vit-uncommon'], 100));
    }

    public function test_ranger_profile_uses_dex_for_attack_and_secondary_defense(): void
    {
        $profile = CharacterAttributes::profile(AdventurerClass::Ranger, 1, ['attribute-dex-common'], [
            ['attributes' => ['dex' => 9], 'weapon_damage' => 12, 'defense' => 8, 'magic_defense' => 0],
        ]);

        $this->assertSame(24, $profile['attributes']['dex']);
        $this->assertSame(26, $profile['derived']['attack']);
        $this->assertSame(11, $profile['derived']['defense']);
        $this->assertSame(1, $profile['traits'][0]['effects']['defense']);
        $this->assertSame(20, $profile['derived']['max_mp']);
        foreach (AdventurerClass::cases() as $class) {
            $base = CharacterAttributes::profile($class, 1, [])['derived'];
            $this->assertSame(5, $base['crit']);
            $this->assertSame(50, $base['crit_damage']);
            foreach (['attack', 'defense', 'max_hp', 'max_mp', 'magic_defense', 'speed'] as $stat) {
                $this->assertGreaterThan(0, $base[$stat], $class->value.' '.$stat);
            }
        }
        $this->assertSame(5, $profile['derived']['crit']);
        $this->assertSame(50, $profile['derived']['crit_damage']);
    }

    public function test_active_trait_bonuses_increase_with_rarity_for_every_stat(): void
    {
        $progressions = [
            [['stout', 'hardy', 'tireless', 'unyielding', 'gianthearted'], [3, 5, 6, 8, 11]],
            [['strong-armed', 'vigorous', 'heavy-handed', 'mighty', 'titanhand'], [1, 2, 3, 4, 5]],
            [['thick-skinned', 'sureguard', 'ironhide', 'stoneborn', 'adamant'], [1, 2, 3, 4, 5]],
        ];

        foreach ($progressions as [$codes, $bonuses]) {
            $traits = AdventurerTraits::describe($codes);
            $this->assertSame(['common', 'uncommon', 'rare', 'epic', 'legendary'], array_column($traits, 'rarity'));
            $this->assertSame($bonuses, array_column($traits, 'bonus'));
        }
    }

    public function test_existing_speed_traits_now_grant_agi(): void
    {
        $class = AdventurerClass::Warrior;
        $traits = array_map(fn ($code) => AttributeTraits::describe($code, $class), [
            'galefoot', 'windrunner', 'attribute-speed-epic', 'attribute-speed-legendary',
        ]);
        $this->assertSame(['agi', 'agi', 'agi', 'agi'], array_column($traits, 'stat'));
        $this->assertSame([9, 12, 9, 12], array_column($traits, 'bonus'));
    }

    public function test_traits_increase_only_their_own_stats_at_any_level(): void
    {
        $this->assertSame(
            ['max_hp' => 40, 'power' => 16, 'armor' => 11, 'speed' => 4],
            AdventurerClass::Warrior->statsAtLevel(2, ['titanhand', 'windrunner'])
        );
    }
}
