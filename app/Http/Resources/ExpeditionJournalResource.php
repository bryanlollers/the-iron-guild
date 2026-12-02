<?php

namespace App\Http\Resources;

use App\Game\Combat\CombatSimulator;
use App\Models\ItemDefinition;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

class ExpeditionJournalResource extends JsonResource
{
    /** @param Collection<string, ItemDefinition> $definitions the reward item definitions, keyed by code */
    public function __construct(mixed $resource, private readonly Collection $definitions)
    {
        parent::__construct($resource);
    }

    public function toArray(Request $request): array
    {
        $rewards = $this->reward_summary;
        $loot = $rewards['loot'] ?? null;
        if ($loot !== null && ($definition = $this->definitions->get($loot['item_code'])) !== null) {
            $rewards['loot']['equipment'] = $definition->equipmentDetails();
        }
        if (! empty($rewards['siege_loot'])) {
            foreach ($rewards['siege_loot'] as &$drop) {
                $definition = $this->definitions->get($drop['item_code']);
                if ($definition !== null) {
                    $drop['equipment'] = $definition->equipmentDetails();
                }
            }
            unset($drop);
        }
        $replay = $this->journal->replay;

        return [
            'expedition_id' => (string) $this->id,
            'schema_version' => $this->journal->schema_version,
            'combat_model' => CombatSimulator::modelName((int) $this->ruleset_version),
            'replay_available' => $replay !== null,
            ...($replay === null ? [] : ['battle_waves' => $this->battleWaves($replay)]),
            'outcome' => $this->outcome,
            'events' => $this->journal->events,
            'rewards' => $rewards,
            'combatants' => $this->combatants($this->input_snapshot),
        ];
    }

    private function battleWaves(array $replay): array
    {
        $waves = [];
        $combatants = array_column($replay['combatants'], null, 'id');
        uasort($combatants, static fn (array $first, array $second): int => [$first['side'], $first['slot']] <=> [$second['side'], $second['slot']]);

        foreach ($replay['events'] as $event) {
            $wave = $event['wave'];
            if ($event['type'] === 'wave_started') {
                $assignments = array_column($event['lanes'], 'lane', 'combatant_id');
                $lanes = [];

                foreach (array_intersect_key($combatants, $event['states']) as $id => $combatant) {
                    $lane = $assignments[$id] ?? 0;
                    $lanes[$lane] ??= [
                        'number' => $lane,
                        'name' => $lane === 0 ? 'Shared Battle' : ($replay['raid']['lanes'][$lane - 1] ?? "Lane $lane"),
                        'combatants' => [],
                    ];
                    $lanes[$lane]['combatants'][] = array_intersect_key($combatant, array_flip(['id', 'name', 'side']));
                }

                $waves[$wave] = ['number' => $wave, 'lanes' => $lanes];
            } elseif ($event['type'] === 'lanes_changed') {
                foreach ($event['lanes'] as $assignment) {
                    $lane = $assignment['lane'];
                    $id = $assignment['combatant_id'];
                    $members = &$waves[$wave]['lanes'][$lane]['combatants'];
                    if (! in_array($id, array_column($members, 'id'), true)) {
                        $members[] = array_intersect_key($combatants[$id], array_flip(['id', 'name', 'side']));
                    }
                    unset($members);
                }
            } elseif ($event['type'] === 'lane_ended') {
                $waves[$wave]['lanes'][$event['lane']]['result'] = ['turn' => $event['turn'], 'cleared' => $event['cleared']];
            } elseif ($event['type'] === 'objective_resolved') {
                $waves[$wave]['objective'] = array_intersect_key($event, array_flip(['lane', 'deadline', 'cleared_on', 'met']));
            }
        }

        foreach ($waves as $number => $wave) {
            ksort($wave['lanes']);
            $waves[$number]['lanes'] = array_values($wave['lanes']);
        }

        return array_values($waves);
    }

    private function combatants(array $snapshot): array
    {
        $combatants = static fn (array $sources): array => array_map(
            static fn (array $source): array => [
                'name' => $source['name'],
                'max_hp' => $source['combat']['max_hp'] ?? $source['max_hp'] ?? null,
            ],
            array_values($sources),
        );

        return [
            'allies' => $combatants($snapshot['members']),
            ...isset($snapshot['waves'])
                ? ['waves' => array_map($combatants, $snapshot['waves'])]
                : ['enemies' => $combatants($snapshot['enemies'])],
        ];
    }
}
