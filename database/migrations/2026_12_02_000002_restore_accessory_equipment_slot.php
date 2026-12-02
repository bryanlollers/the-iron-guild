<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Restore accessory as the equipment slot without changing equipment types or reward rolls.
 * Completed expedition and workshop records remain historical snapshots.
 */
return new class extends Migration
{
    public $withinTransaction = false;

    public function up(): void
    {
        // SQLite cannot toggle foreign keys inside a transaction.
        Schema::withoutForeignKeyConstraints(function (): void {
            DB::transaction(function (): void {
                $wearers = DB::table('inventory_items')->where('slot', 'accessory')
                    ->whereNotNull('equipped_adventurer_id')->pluck('equipped_adventurer_id');
                DB::table('inventory_items')->where('slot', 'charm')
                    ->whereIn('equipped_adventurer_id', $wearers)->update(['equipped_adventurer_id' => null]);

                DB::table('item_definitions')->where('slot', 'charm')->update(['slot' => 'accessory']);
                DB::table('inventory_items')->where('slot', 'charm')->update(['slot' => 'accessory']);

                $this->convertJson(DB::table('quests')->whereNotNull('loot_table'), 'loot_table', 'code');
                $this->convertJson(DB::table('expeditions')->where('status', 'pending'), 'input_snapshot');
                $this->convertJson(DB::table('crafting_jobs')->whereNull('completed_at')->whereNull('cancelled_at'), 'output');

                if (DB::table('inventory_items as items')
                    ->leftJoin('item_definitions as definitions', function ($join): void {
                        $join->on('items.item_code', '=', 'definitions.code')->on('items.slot', '=', 'definitions.slot');
                    })->whereNull('definitions.code')->exists()) {
                    throw new RuntimeException('Equipment slot conversion would leave an invalid item reference.');
                }
            });
        });
    }

    public function down(): void
    {
        throw new LogicException('The accessory slot data conversion is irreversible.');
    }

    private function convertJson(Builder $query, string $column, string $key = 'id'): void
    {
        $query->select([$key, $column])->chunkById(200, function ($rows) use ($column, $key, $query): void {
            foreach ($rows as $row) {
                $data = json_decode($row->{$column}, flags: JSON_THROW_ON_ERROR);
                $changed = false;
                $this->convertSlots($data, $changed);
                if ($changed) {
                    (clone $query)->where($key, $row->{$key})->update([
                        $column => json_encode($data, JSON_THROW_ON_ERROR),
                    ]);
                }
            }
        }, $key);
    }

    private function convertSlots(mixed &$data, bool &$changed): void
    {
        if (! is_array($data) && ! $data instanceof stdClass) {
            return;
        }

        foreach ($data as $key => &$value) {
            if ($key === 'slot' && $value === 'charm') {
                $value = 'accessory';
                $changed = true;
            } else {
                $this->convertSlots($value, $changed);
            }
        }
        unset($value);
    }
};
