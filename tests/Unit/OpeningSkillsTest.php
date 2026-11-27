<?php

namespace Tests\Unit;

use App\Game\Combat\Combatant;
use App\Game\Combat\CombatRules;
use App\Game\Combat\CombatSimulator;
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

        $result = (new CombatSimulator)->simulate([$warrior, $mage], [$enemy], $seed);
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
        $state = new OpeningSkills;

        $this->assertSame([], $state->refresh(1, 1));
        $this->assertSame('activation', $state->activate($first, 1, 1)['reason']);
        $this->assertNull($state->activate($replacement, 1, 1));
        $first->hp = 0;
        $this->assertSame('expiration', $state->refresh(1, 1)[0]['reason']);
        $this->assertNull($state->owner(AdventurerClass::Warrior));
        $this->assertSame('replacement', $state->activate($replacement, 2, 1)['reason']);
        $this->assertSame($replacement, $state->owner(AdventurerClass::Warrior));
    }

    public function test_each_class_has_one_owner_and_replacements_follow_actions(): void
    {
        $first = $this->fighter(AdventurerClass::Warrior, 1);
        $backup = $this->fighter(AdventurerClass::Warrior, 3);
        $otherParty = $this->fighter(AdventurerClass::Warrior, 5);
        $cleric = $this->fighter(AdventurerClass::Cleric, 2);
        $mage = $this->fighter(AdventurerClass::Mage, 6);
        $ranger = $this->fighter(AdventurerClass::Ranger, 7);
        $state = new OpeningSkills;
        $events = array_map(fn (Fighter $actor): ?array => $state->activate($actor, 1, 2), [$first, $cleric, $mage, $ranger]);
        $this->assertNull($state->activate($backup, 1, 2));
        $this->assertSame(['taunt', 'sacred_ward', 'arcane_resonance', 'eagle_eye'], array_column($events, 'skill_code'));
        $this->assertSame([1, 2, 6, 7], array_column($events, 'actor_slot'));
        $this->assertSame([0, 0, 0, 0], array_column($events, 'mp_spent'));
        $this->assertSame([2, 2, 2, 2], array_column($events, 'wave'));
        $first->hp = 0;
        $this->assertSame('expiration', $state->refresh(2, 2)[0]['reason']);
        $this->assertSame('replacement', $state->activate($backup, 2, 2)['reason']);
        $this->assertSame($backup, $state->owner(AdventurerClass::Warrior));
        $backup->hp = 0;
        $state->refresh(3, 2);
        $this->assertSame(5, $state->activate($otherParty, 3, 2)['actor_slot']);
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

    public function test_magic_damage_and_physical_crit_are_modified_in_their_existing_paths(): void
    {
        $state = new OpeningSkills;
        $state->activate($this->fighter(AdventurerClass::Mage, 1), 1, 1);
        $state->activate($this->fighter(AdventurerClass::Ranger, 3), 1, 1);
        $seed = hash('sha256', 'crit-and-magic', true);
        $enemy = new Fighter($this->combatant('Target', null), 1, false, 'Target');
        $fighter = fn (AdventurerClass $class, int $crit): Fighter => new Fighter($this->combatant('Ally', $class, extra: ['crit' => $crit]), 1, true, 'Ally');
        $caster = $fighter(AdventurerClass::Cleric, 5);
        $physical = $fighter(AdventurerClass::Warrior, 5);
        $critChanges = 0;
        for ($index = 0; $index < 200; $index++) {
            $base = CombatRules::attack($caster, $enemy, $seed, $index);
            $bonus = CombatRules::attack($caster, $enemy, $seed, $index, opening: $state);
            $this->assertSame(intdiv($base['damage'] * 105, 100), $bonus['damage']);
            $this->assertSame($base['critical'], $bonus['critical']);
            $this->assertSame(
                CombatRules::attack($fighter(AdventurerClass::Warrior, 10), $enemy, $seed, $index),
                CombatRules::attack($physical, $enemy, $seed, $index, opening: $state),
            );
            $critChanges += (int) (CombatRules::attack($physical, $enemy, $seed, $index)['critical']
                !== CombatRules::attack($physical, $enemy, $seed, $index, opening: $state)['critical']);
        }
        $this->assertGreaterThan(0, $critChanges);
        $this->assertSame(
            CombatRules::attack($fighter(AdventurerClass::Warrior, 100), $enemy, $seed, 0),
            CombatRules::attack($fighter(AdventurerClass::Warrior, 98), $enemy, $seed, 0, opening: $state),
        );
        $explicitMagic = $fighter(AdventurerClass::Warrior, 0);
        $skill = ['code' => 'test_magic', 'effect' => 100, 'damage_type' => 'magic'];
        $damage = CombatRules::attack($explicitMagic, $enemy, $seed, 0, $skill)['damage'];
        $this->assertSame(intdiv($damage * 105, 100), CombatRules::attack($explicitMagic, $enemy, $seed, 0, $skill, $state)['damage']);
    }

    private function combatant(string $name, ?AdventurerClass $class, int $hp = 100, int $power = 100, array $extra = []): Combatant
    {
        return new Combatant($name, $hp, $power, 0, $class === null ? 0 : 20, $class, [
            'level' => 10, 'dex' => 40, 'evasion' => 0, 'crit' => 0, 'crit_damage' => 50, 'magic_defense' => 0,
            'attack_speed' => 10000, 'cast_speed' => 10000, ...$extra,
        ]);
    }
}
