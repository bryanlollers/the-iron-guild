<?php

namespace App\Game\Combat;

final class CombatReplay
{
    private array $combatants = [];

    private array $events = [];

    private array $fighters = [];

    private array $states = [];

    private int $wave = 1;

    private int $actionId = 0;

    /** @param list<Fighter> $fighters */
    public function startWave(int $wave, array $fighters, bool $split, ?int $enrageTurn, ?array $assignments = null): void
    {
        $this->wave = $wave;
        $this->fighters = $fighters;
        $this->states = [];
        $lanes = [];
        foreach ($fighters as $fighter) {
            $id = $this->id($fighter->ally, $fighter->slot);
            $state = $this->state($fighter);
            $this->combatants[$id] ??= [
                'id' => $id, 'name' => $fighter->combatant->name,
                'side' => $fighter->ally ? 'ally' : 'enemy', 'slot' => $fighter->slot,
                'class' => $fighter->combatant->class?->value, 'speed' => $fighter->combatant->speed,
                'max_hp' => $fighter->combatant->maxHp, 'max_mp' => $fighter->combatant->profile['max_mp'] ?? 0,
                'starting_hp' => $state['hp'], 'starting_mp' => $state['mp'],
            ];
            $this->states[$id] = $state;
            if ($split && $assignments === null) {
                $lanes[] = ['combatant_id' => $id, 'lane' => 1 + intdiv($fighter->slot - 1, $fighter->ally ? 4 : 2)];
            }
        }
        $this->append('wave_started', [
            'fight' => $split ? 'split_lanes' : 'shared',
            'lanes' => $assignments === null ? $lanes : $this->laneAssignments($assignments),
            'enrage_turn' => $enrageTurn, 'states' => $this->states,
        ]);
    }

    public function moveLanes(int $turn, array $assignments): void
    {
        $this->append('lanes_changed', ['turn' => $turn, 'lanes' => $this->laneAssignments($assignments)]);
    }

    private function laneAssignments(array $assignments): array
    {
        return array_map(fn (array $assignment): array => [
            'combatant_id' => $this->id($assignment['ally'], $assignment['slot']),
            'lane' => $assignment['lane'],
        ], $assignments);
    }

    /** @param list<Fighter> $queue */
    public function startTurn(int $turn, array $queue): void
    {
        $this->append('turn_started', [
            'turn' => $turn, 'order' => array_map(fn (Fighter $fighter): string => $this->id($fighter->ally, $fighter->slot), $queue),
        ]);
    }

    public function action(Fighter $actor, int $turn, array $events): void
    {
        $first = $events[0] ?? [];
        $skill = $first['skill_code'] ?? match ($first['kind'] ?? null) {
            'stun_skip' => 'stun_skip',
            'cleric_stun' => 'cleric_stun',
            'heal' => 'basic_heal',
            default => 'basic_attack',
        };
        $action = ++$this->actionId;
        $this->append('action', [
            'turn' => $turn, 'action_id' => $action, 'actor_id' => $this->id($actor->ally, $actor->slot),
            'skill' => $skill, 'mp_spent' => $first['mp_spent'] ?? 0,
            'target_id' => $this->eventId($first, 'target'),
        ]);
        $this->recordEffects($turn, $events, $action);
    }

    public function recordEffects(int $turn, array $events, ?int $action = null): void
    {
        foreach ($events as $event) {
            $type = match ($event['kind']) {
                'attack', 'critical', 'enrage_pulse', 'siege_volley', 'gatekeeper_execution' => 'damage',
                'heal' => 'healing',
                default => $event['kind'],
            };
            $fields = array_intersect_key($event, array_flip([
                'move', 'skill_code', 'mp_spent', 'mp_restored', 'mp_saved', 'barrier_amount', 'blocked_damage',
                'reason', 'magnitude', 'delay_ticks', 'delay_capped', 'stun_chance', 'stun_applied', 'boss_stuns',
                'hp_before', 'hp_after', 'targeting_strategy', 'targeting_reason', 'scaling', 'impact_turn', 'strike_multiplier',
                'text', 'lane',
            ]));
            if ($type === 'damage' || $type === 'healing') {
                $fields['amount'] = abs($event['hp_after'] - $event['hp_before']);
                $fields['cause'] = ($event['move'] ?? null) === 'marked_strike' ? 'marked_strike' : $event['kind'];
            }
            $this->append($type, [
                'turn' => $turn, 'action_id' => $action,
                'actor_id' => $this->eventId($event, 'actor'), 'target_id' => $this->eventId($event, 'target'),
                ...$fields,
            ]);
        }

        foreach ($this->fighters as $fighter) {
            $id = $this->id($fighter->ally, $fighter->slot);
            $after = $this->state($fighter);
            $before = $this->states[$id];
            $changed = array_filter($after, static fn (mixed $value, string $key): bool => $value !== $before[$key], ARRAY_FILTER_USE_BOTH);
            if ($changed !== []) {
                $this->append('state_changed', [
                    'turn' => $turn, 'action_id' => $action, 'combatant_id' => $id,
                    'before' => array_intersect_key($before, $changed), 'after' => $changed,
                ]);
            }
            $this->states[$id] = $after;
        }
    }

    public function objective(int $lane, int $deadline, ?int $clearedOn, bool $met): void
    {
        $this->append('objective_resolved', ['lane' => $lane, 'deadline' => $deadline, 'cleared_on' => $clearedOn, 'met' => $met]);
    }

    public function laneEnded(int $turn, int $lane, bool $cleared): void
    {
        $this->append('lane_ended', ['turn' => $turn, 'lane' => $lane, 'cleared' => $cleared]);
    }

    public function export(): array
    {
        return ['schema_version' => 1, 'combatants' => array_values($this->combatants), 'events' => $this->events];
    }

    private function append(string $type, array $data): void
    {
        $this->events[] = ['seq' => count($this->events) + 1, 'type' => $type, 'wave' => $this->wave, ...$data];
    }

    private function eventId(array $event, string $role): ?string
    {
        return isset($event[$role.'_slot'], $event[$role.'_ally'])
            ? $this->id($event[$role.'_ally'], $event[$role.'_slot']) : null;
    }

    private function id(bool $ally, int $slot): string
    {
        return $ally ? "ally:$slot" : "enemy:$this->wave:$slot";
    }

    private function state(Fighter $fighter): array
    {
        $effects = [];
        foreach (array_keys($fighter->effects) as $code) {
            if (($effect = $fighter->effect($code)) !== null) {
                $owner = $effect['owner'];
                $effects[] = [
                    'code' => $code, 'amount' => $effect['amount'], 'owner_id' => $this->id($owner->ally, $owner->slot),
                    'expires_at_owner_action' => $effect['expires'], 'hits' => $effect['hits'],
                ];
            }
        }

        return [
            'hp' => $fighter->hp, 'mp' => $fighter->mp, 'barrier' => $fighter->effect('barrier')['amount'] ?? 0,
            'stunned' => $fighter->stunned, 'readiness' => $fighter->nextTick, 'actions' => $fighter->actions,
            'healing_received_percent' => $fighter->healingReceivedPercent, 'effects' => $effects,
        ];
    }
}
