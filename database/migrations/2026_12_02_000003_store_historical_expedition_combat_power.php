<?php

use App\Game\Combat\CombatPower;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Store the Combat Power previously displayed for expedition members without a saved total.
 * Existing totals and the remaining snapshot fields are preserved. This backfill is irreversible.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function (): void {
            DB::table('expeditions')->select('id', 'input_snapshot')->lockForUpdate()
                ->chunkById(200, function ($expeditions): void {
                    foreach ($expeditions as $expedition) {
                        $this->backfill($expedition);
                    }
                });
        });
    }

    private function backfill(object $expedition): void
    {
        $snapshot = json_decode($expedition->input_snapshot, flags: JSON_THROW_ON_ERROR);
        $memberInputs = json_decode($expedition->input_snapshot, associative: true, flags: JSON_THROW_ON_ERROR)['members'] ?? [];
        $changed = false;

        foreach ($snapshot->members ?? [] as $index => $member) {
            if (isset($member->combat_power)) {
                continue;
            }

            $power = CombatPower::fromExpeditionSnapshot($memberInputs[$index]);
            if ($power !== null) {
                $member->combat_power = $power;
                $changed = true;
            }
        }

        if ($changed) {
            DB::table('expeditions')->where('id', $expedition->id)->update([
                'input_snapshot' => json_encode($snapshot, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION),
            ]);
        }
    }

    public function down(): void
    {
        throw new LogicException('The historical expedition Combat Power backfill is irreversible.');
    }
};
