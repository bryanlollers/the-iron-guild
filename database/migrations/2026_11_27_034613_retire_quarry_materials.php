<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const MATERIALS = [
        'quarry-iron-ore' => ['bog-iron', 'Bog Iron', 'common', 1, 2],
        'quarry-deepsteel-ore' => ['deepsteel-ore', 'Deepsteel Ore', 'uncommon', 5, 6],
        'quarry-silvervein-ore' => ['silvervein-ore', 'Silvervein Ore', 'uncommon', 21, 30],
        'quarry-embersteel-ore' => ['embersteel-ore', 'Embersteel Ore', 'rare', 31, 40],
        'quarry-starforged-ore' => ['starforged-ore', 'Starforged Ore', 'rare', 41, 50],
        'quarry-crown-ore' => ['crown-ore', 'Crown Ore', 'rare', 51, 60],
    ];

    public function up(): void
    {
        DB::transaction(function (): void {
            $this->convertStock();

            DB::table('crafting_jobs')->whereNull('completed_at')->whereNull('cancelled_at')
                ->select('id', 'output', 'reserved_cost')->chunkById(200, function ($jobs): void {
                    foreach ($jobs as $job) {
                        $output = json_decode($job->output, true, flags: JSON_THROW_ON_ERROR);
                        $cost = $job->reserved_cost === null ? null : json_decode($job->reserved_cost, true, flags: JSON_THROW_ON_ERROR);
                        $updates = [];

                        $legacy = $output['material_code'] ?? null;
                        if (isset(self::MATERIALS[$legacy])) {
                            [$output['material_code'], $output['name']] = $this->replacement($legacy);
                            $updates['output'] = json_encode($output, JSON_THROW_ON_ERROR);
                        }

                        foreach (array_intersect_key($cost['materials'] ?? [], self::MATERIALS) as $legacy => $quantity) {
                            [$code] = $this->replacement($legacy);
                            $cost['materials'][$code] = ($cost['materials'][$code] ?? 0) + $quantity;
                            unset($cost['materials'][$legacy]);
                            $updates['reserved_cost'] = json_encode($cost, JSON_THROW_ON_ERROR);
                        }

                        if ($updates !== []) {
                            DB::table('crafting_jobs')->where('id', $job->id)->update($updates);
                        }
                    }
                });
        });
    }

    public function down(): void
    {
        // Merged stock cannot be separated back into its original quantities.
    }

    private function convertStock(): void
    {
        foreach (array_keys(self::MATERIALS) as $legacy) {
            $stock = DB::table('guild_materials')->where('material_code', $legacy);
            $stock->chunkById(200, function ($stacks) use ($legacy): void {
                [$code] = $this->replacement($legacy);
                foreach ($stacks as $stack) {
                    $key = ['guild_id' => $stack->guild_id, 'material_code' => $code];
                    $materials = DB::table('guild_materials');
                    $materials->insertOrIgnore([...$key, 'quantity' => 0]);
                    $materials->where($key)->increment('quantity', $stack->quantity);
                }
            }, 'guild_id');
            $stock->delete();
            DB::table('material_definitions')->where('code', $legacy)->delete();
        }
    }

    /** @return array{string, string} */
    private function replacement(string $legacy): array
    {
        [$code, $name, $rarity, $first, $last] = self::MATERIALS[$legacy];
        DB::table('material_definitions')->insertOrIgnore([
            'code' => $code, 'name' => $name, 'rarity' => $rarity,
            'source_level_min' => $first, 'source_level_max' => $last,
        ]);

        return [$code, $name];
    }
};
