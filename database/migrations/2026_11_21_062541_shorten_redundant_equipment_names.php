<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $this->renameCraftedGear('Starfall Crown Iron Crown', 'Starfall Iron Crown');
    }

    public function down(): void
    {
        $this->renameCraftedGear('Starfall Iron Crown', 'Starfall Crown Iron Crown');
    }

    private function renameCraftedGear(string $from, string $to): void
    {
        DB::table('item_definitions')->where('code', 'like', 'forge-60-legendary-%')
            ->where('name', 'like', "Guild-Forged $from %")->get(['code', 'name'])
            ->each(static function (object $item) use ($from, $to): void {
                DB::table('item_definitions')->where('code', $item->code)
                    ->update(['name' => str_replace($from, $to, $item->name)]);
            });

        DB::table('crafting_jobs')->where('kind', 'forge')->chunkById(200, static function ($jobs) use ($from, $to): void {
            foreach ($jobs as $job) {
                $output = json_decode($job->output, true, flags: JSON_THROW_ON_ERROR);
                if (! str_starts_with($output['item']['code'] ?? '', 'forge-60-legendary-')
                    || ! str_starts_with($output['item']['name'] ?? '', "Guild-Forged $from ")) {
                    continue;
                }
                $output['item']['name'] = str_replace($from, $to, $output['item']['name']);
                $output['name'] = $output['item']['name'];
                DB::table('crafting_jobs')->where('id', $job->id)
                    ->update(['output' => json_encode($output, JSON_THROW_ON_ERROR)]);
            }
        });
    }
};
