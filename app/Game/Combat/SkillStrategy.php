<?php

namespace App\Game\Combat;

use App\Game\Roster\AdventurerClass;

final class SkillStrategy
{
    public static function choose(Fighter $actor, array $friends, array $enemies, ?array $supportAllies = null, ?OpeningSkills $opening = null): ?array
    {
        $skills = $actor->combatant->profile['skills'] ?? [];
        if ($skills === [] || ($enemies === [] && ! in_array($actor->combatant->class?->value, ['warrior', 'cleric'], true))) {
            return null;
        }
        $friendsByHealth = $supportAllies ?? $friends;
        usort($friendsByHealth, static fn (Fighter $a, Fighter $b): int => $a->hp * $b->combatant->maxHp <=> $b->hp * $a->combatant->maxHp);
        $other = array_values(array_filter($friendsByHealth, static fn (Fighter $friend): bool => $friend !== $actor))[0] ?? null;
        $wounded = $friendsByHealth[0];
        $front = $enemies[0] ?? null;
        $byHealth = $enemies;
        usort($byHealth, static fn (Fighter $a, Fighter $b): int => $a->hp <=> $b->hp);
        $weakest = $byHealth[0] ?? null;
        $soonest = $enemies;
        usort($soonest, static fn (Fighter $a, Fighter $b): int => $a->nextTick <=> $b->nextTick);
        $delayTarget = $soonest[0] ?? null;
        $byEvasion = $enemies;
        usort($byEvasion, static fn (Fighter $a, Fighter $b): int => $b->combatant->profile['evasion'] <=> $a->combatant->profile['evasion']);
        $healingTargets = array_values(array_filter($friendsByHealth, static fn (Fighter $friend): bool => $friend->hp * 100 < $friend->combatant->maxHp * 60));

        $reworked = $actor->combatant->profile['skill_rework'] ?? false;
        if ($reworked) {
            $healingTargets = array_values(array_filter($friendsByHealth, static fn (Fighter $friend): bool => $friend->hp * 100 < $friend->combatant->maxHp * 75 && $friend->healingReceivedPercent > 0));
        }
        $mendThreshold = $reworked ? 65 : 50;
        $canMend = $wounded->hp * 100 <= $wounded->combatant->maxHp * $mendThreshold
            && (! $reworked || $wounded->healingReceivedPercent > 0);
        $canDelay = $delayTarget !== null && ($reworked ? $delayTarget->delayCapacity() > 0 : ! $delayTarget->delayed);
        $guarding = $actor === $friends[0] || ($reworked && $opening?->owner(AdventurerClass::Warrior) === $actor);
        $executeTarget = $reworked ? array_find($byHealth, static fn (Fighter $enemy): bool => $enemy->hp * 100 < $enemy->combatant->maxHp * 30)
            : ($weakest !== null && $weakest->hp * 100 < $weakest->combatant->maxHp * 30 ? $weakest : null);
        $cheapFinish = $weakest !== null && $weakest->hp <= intdiv($actor->combatant->power, 2)
            && isset($skills['aimed']) && $actor->mp >= $skills['aimed']['mp_cost'] && $actor->actions >= ($actor->cooldowns['aimed'] ?? 0);

        $choices = match ($actor->combatant->class?->value) {
            'warrior' => [
                'stand_together' => $other && $other->hp * 2 <= $other->combatant->maxHp && ! $other->effect('guard') ? [$actor, $other] : [],
                'guard' => $front !== null && $guarding && $actor->hp * 4 <= $actor->combatant->maxHp * 3 && ! $actor->effect('guard') ? [$actor] : [],
                'break' => $front !== null && $front->combatant->armor >= max(5, intdiv($front->combatant->profile['level'], 3)) && ! $front->effect('physical_defense') ? [$front] : [],
                'earthshaker' => $reworked && count($enemies) >= 2 ? array_slice($enemies, 0, 3) : [],
                'heavy' => $front === null ? [] : [$front],
            ],
            'ranger' => [
                'finishing' => $executeTarget !== null && (! $reworked || ! $cheapFinish) ? [$executeTarget] : [],
                'split' => ($reworked || count($enemies) >= 2) && (! $reworked || ! $cheapFinish) ? array_slice($byHealth, 0, 2) : [],
                'pinning' => $canDelay && (! $reworked || ! $cheapFinish) ? [$delayTarget] : [],
                'aimed' => [$reworked && $cheapFinish ? $weakest : $byEvasion[0]],
            ],
            'mage' => [
                'cinderstorm' => ($reworked || count($enemies) >= 3) ? array_slice($enemies, 0, 3) : [],
                'shatter' => $front->combatant->profile['magic_defense'] >= max(4, intdiv($front->combatant->profile['level'], 4)) && ! $front->effect('magic_defense') ? [$front] : [],
                'frostbind' => $canDelay && $delayTarget->nextTick < $actor->nextTick ? [$delayTarget] : [],
                'bolt' => [$front],
            ],
            'cleric' => [
                'renewal' => count($healingTargets) >= 2 ? array_slice($healingTargets, 0, 3) : [],
                'mend' => $canMend ? [$wounded] : [],
                'sanctuary' => $wounded->hp * 100 <= $wounded->combatant->maxHp * 65 && ! $wounded->effect('barrier') ? [$wounded] : [],
                'radiant' => $front !== null && ! $canMend ? [$front] : [],
            ],
            default => [],
        };
        if ($reworked) {
            if ($actor->combatant->class === AdventurerClass::Mage && count($enemies) === 1) {
                $choices = ['shatter' => $choices['shatter']] + $choices;
            }
            if ($actor->combatant->class === AdventurerClass::Ranger && $executeTarget === null && ! $cheapFinish) {
                $choices = array_diff_key($choices, ['finishing' => true]) + ['finishing' => [$weakest]];
            } elseif ($actor->combatant->class === AdventurerClass::Warrior && $front !== null) {
                $choices['earthshaker'] = $choices['earthshaker'] ?: [$front];
                if (count($enemies) === 1) {
                    $choices = array_diff_key($choices, ['earthshaker' => true]) + ['earthshaker' => [$front]];
                }
            } elseif ($actor->combatant->class === AdventurerClass::Cleric && $choices['renewal'] !== [] && $canMend) {
                $healing = $actor->combatant->profile['healing'];
                $renewal = $skills['renewal']['effect'] ?? 0;
                $estimate = static fn (Fighter $target, int $power): int => ($actor->combatant->profile['healing_from_attack'] ?? false)
                    ? CombatRulesV2::restoredHp($actor, $target, max(1, intdiv($healing * $power, 100)))
                    : min($target->combatant->maxHp - $target->hp, intdiv($healing * $power * $target->healingReceivedPercent, 10000));
                $restored = array_sum(array_map(
                    static fn (Fighter $friend): int => $estimate($friend, $renewal),
                    $choices['renewal'],
                ));
                $mend = $estimate($wounded, $skills['mend']['effect'] ?? 0);
                if ($mend >= $restored) {
                    $choices = ['mend' => $choices['mend']] + $choices;
                }
            }
        }
        foreach ($choices as $code => $targets) {
            $skill = $skills[$code] ?? null;
            $reserve = $code === 'radiant' ? ($skills['mend']['mp_cost'] ?? 0) : 0;
            if ($targets && $skill && $actor->mp >= $skill['mp_cost'] + $reserve
                && $actor->actions >= ($actor->cooldowns[$code] ?? 0)) {
                $actor->mp -= $skill['mp_cost'];
                $actor->cooldowns[$code] = $actor->actions + $skill['cooldown'];

                if ($reworked && count($enemies) === 1 && in_array($code, ['split', 'cinderstorm'], true)) {
                    $skill['effect'] = $skill['secondary'];
                    $skill['scaling'] = 'single_target';
                } elseif ($reworked && $code === 'earthshaker' && isset($skill['single_target_effect']) && count($targets) < 3) {
                    $single = count($targets) === 1;
                    $skill['effect'] = $single ? $skill['single_target_effect'] : $skill['two_target_effect'];
                    $skill['scaling'] = $single ? 'single_target' : 'two_targets';
                } elseif ($reworked && $code === 'finishing' && $executeTarget !== null) {
                    $skill['damage_factor'] = 125;
                    $skill['scaling'] = 'execute';
                }

                return [$skill, $targets];
            }
        }

        return null;
    }
}
