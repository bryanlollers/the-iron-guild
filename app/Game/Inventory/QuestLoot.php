<?php

namespace App\Game\Inventory;

use LogicException;

final class QuestLoot
{
    public function roll(array $table, string $seed, int $appraisalChance = 0): array
    {
        if (! in_array($table['version'], [1, 2], true)) {
            throw new LogicException('Unsupported loot rules version.');
        }

        $materials = [];
        foreach ($table['materials'] as $drop) {
            if (str_starts_with($drop['code'], 'quest-stock-') || $drop['code'] === 'frontier-11-stock') {
                continue;
            }
            $quantity = $drop['min'] + $this->uniform($seed, 'material:'.$drop['code'], $drop['max'] - $drop['min'] + 1);
            if ($quantity > 0) {
                $materials[] = ['code' => $drop['code'], 'name' => $drop['name'], 'rarity' => $drop['rarity'], 'quantity' => $quantity];
            }
        }

        if ($table['version'] === 2) {
            $weights = $table['rarity_weights'];
            $totalWeight = array_sum($weights);
            $roll = $this->uniform($seed, 'v2:rarity', $totalWeight);
            if ($appraisalChance > 0 && $this->uniform($seed, 'v2:appraisal:chance', 100) < $appraisalChance) {
                // Higher rolls map to the same or a higher rarity in the ordered weights below.
                $roll = max($roll, $this->uniform($seed, 'v2:appraisal:rarity', $totalWeight));
            }
            foreach (['common', 'uncommon', 'rare', 'epic', 'legendary'] as $rarity) {
                $roll -= $weights[$rarity] ?? 0;
                if ($roll < 0) {
                    $pool = array_values(array_filter($table['equipment'], static fn (array $item): bool => $item['rarity'] === $rarity));
                    if ($pool === []) {
                        throw new LogicException('The selected rarity has no equipment.');
                    }

                    $item = $pool[$this->uniform($seed, 'v2:equipment', count($pool))];
                    if (isset($item['int_variant']) && $this->uniform($seed, 'v2:equipment:int', 5) === 0) {
                        return ['materials' => $materials, 'item' => $item['int_variant']];
                    }
                    if (isset($item['attribute_variant']) && $this->uniform($seed, 'v2:equipment:attribute', 5) === 0) {
                        return ['materials' => $materials, 'item' => $item['attribute_variant']];
                    }
                    if (isset($item['weapon_alternative']) && $this->uniform($seed, 'v2:equipment:weapon-alternative', 2) === 0) {
                        return ['materials' => $materials, 'item' => $item['weapon_alternative']];
                    }
                    unset($item['int_variant'], $item['attribute_variant'], $item['weapon_alternative']);

                    return ['materials' => $materials, 'item' => $item];
                }
            }

            throw new LogicException('The rarity weights did not cover the loot roll.');
        }

        $roll = $this->uniform($seed, 'equipment', 100);
        foreach ($table['equipment'] as $item) {
            $roll -= $item['weight'];
            if ($roll < 0) {
                return ['materials' => $materials, 'item' => $item];
            }
        }

        throw new LogicException('The equipment pool did not cover the loot roll.');
    }

    private function uniform(string $seed, string $purpose, int $size): int
    {
        $space = 4294967296;
        $limit = $space - $space % $size;
        for ($attempt = 0; ; $attempt++) {
            $digest = hash('sha256', $seed."\0iron-guild:loot:v1:".$purpose.pack('N', $attempt), true);
            $sample = unpack('N', $digest)[1];
            if ($sample < $limit) {
                return $sample % $size;
            }
        }
    }
}
