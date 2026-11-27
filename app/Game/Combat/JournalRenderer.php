<?php

namespace App\Game\Combat;

use LogicException;

final class JournalRenderer
{
    public const SCHEMA_VERSION = 2;

    /**
     * Produce entries in the journal API shape so the rendered text can be saved with a result.
     */
    public function render(CombatResult $result, string $briefing, string $victoryText, string $defeatText): array
    {
        $journal = [$this->entry(1, 'briefing', $briefing)];

        foreach ($result->events as $event) {
            $journal[] = $this->entry(count($journal) + 1, $event['kind'], $event['text'] ?? $this->text($event), $event);
        }

        $victory = $result->outcome === CombatResult::VICTORY;
        $journal[] = $this->entry(
            count($journal) + 1,
            'outcome',
            $victory ? 'Victory. '.$victoryText : 'Defeat. '.$defeatText,
        );

        return $journal;
    }

    private function text(array $event): string
    {
        $actor = $event['actor'];
        $target = $event['target'];
        $before = $event['hp_before'];
        $after = $event['hp_after'];

        $text = match ($event['kind']) {
            'attack' => match ($event['move']) {
                'shot' => "$actor shoots $target. HP falls from $before to $after.",
                'spell' => "$actor casts a spell on $target. HP falls from $before to $after.",
                'strike' => "$actor strikes $target. HP falls from $before to $after.",
                'heavy_strike' => "$actor lands a heavy strike on $target. HP falls from $before to $after.",
                'aimed_shot' => "$actor lands an aimed shot on $target. HP falls from $before to $after.",
                'marked_strike' => "$actor hits $target with Marked Strike. HP falls from $before to $after.",
                default => throw new LogicException('Unknown attack in combat result.'),
            },
            'heal' => match (true) {
                $before === $after => "$actor's healing restores no HP to $target.",
                $actor === $target => "$actor tends their wounds. HP rises from $before to $after.",
                default => "$actor heals $target. HP rises from $before to $after.",
            },
            'critical' => "$actor lands a critical hit on $target. HP falls from $before to $after.",
            'enrage' => "$actor enrages. Each pulse deals more damage to the raid and weakens healing.",
            'enrage_pulse' => "$actor's fury hits $target. HP falls from $before to $after.",
            'marked' => "$actor marks $target for Marked Strike at the end of Turn {$event['impact_turn']}.",
            'mark_expired' => "Marked Strike expires after $target falls.",
            'skill' => "$actor uses {$event['move']}".(($event['support_target'] ?? false) ? " to protect $target" : '')
                .(isset($event['mp_spent']) ? " for {$event['mp_spent']} MP." : '.'),
            'mp_restore' => "$actor recovers {$event['mp_restored']} MP through {$event['move']}.",
            'stun' => ($event['stun_applied'] ? "$target is stunned." : "$target resists Earthshaker's stun.")
                .(isset($event['boss_stuns']) && $event['stun_applied'] ? " Boss stun resistance rises ({$event['boss_stuns']}/3)." : ''),
            'stun_skip' => "$actor skips an action while stunned.",
            'cleric_stun' => $event['stun_applied'] ? "$actor stuns $target for one action." : "$actor tries to stun $target but fails.",
            'action_delay' => $event['delay_ticks'] > 0
                ? "$target's ".(($event['delay_next_round'] ?? false) ? 'initiative next turn' : 'next action').' is delayed'.($event['delay_capped'] ? ' up to its delay limit.' : '.')
                : "$target's next action cannot be delayed further.",
            'miss' => "$target avoids the attack from $actor.",
            'immune' => "$target is immune to the attack from $actor.",
            'exhausted' => "$actor is low on stamina and switches to basic attacks.",
            'defeat' => "$target falls.",
            default => throw new LogicException('Unknown event in combat result.'),
        };

        $text = match ($event['targeting_reason'] ?? null) {
            'taunt' => "$target's Taunt redirects $actor's attack. ".$text,
            'fixed' => $text.' Fixed target.',
            'priority' => match ($event['targeting_strategy']) {
                'HEALER' => $text.' Healer priority.',
                'CASTER' => $text.' Caster priority.',
                'LOWEST_HP' => $text.' Lowest HP percentage.',
                default => $text,
            },
            default => $text,
        };

        if (isset($event['barrier_amount'])) {
            $text .= " $target is shielded for {$event['barrier_amount']} HP.";
        }

        return isset($event['blocked_damage'])
            ? $text." $target blocks {$event['blocked_damage']} damage."
            : $text;
    }

    private function entry(int $sequence, string $kind, string $text, array $event = []): array
    {
        return [
            'sequence' => $sequence,
            'kind' => $kind,
            'text' => $text,
            'round' => $event['round'] ?? null,
            'actor' => $event['actor'] ?? null,
            'target' => $event['target'] ?? null,
            'hp_before' => $event['hp_before'] ?? null,
            'hp_after' => $event['hp_after'] ?? null,
            ...array_intersect_key($event, array_flip([
                'actor_ally', 'target_ally', 'actor_slot', 'target_slot', 'move', 'mp_spent', 'blocked_damage',
                'damage_passive', 'passive_crit_damage', 'healing_passive', 'mp_saved', 'mp_restored', 'barrier_amount', 'scaling', 'stun_chance', 'stun_applied', 'boss_stuns', 'delay_ticks', 'delay_capped',
                'wave', 'skill_code', 'affected_side', 'magnitude', 'reason', 'lane', 'targeting_strategy', 'targeting_reason', 'impact_turn', 'strike_multiplier',
            ])),
        ];
    }
}
