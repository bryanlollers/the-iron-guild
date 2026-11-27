<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('item_definitions')->where('code', 'like', 'gear-60-60-legendary-%')
            ->where('name', 'like', 'Starfall Crown Iron Crown %')->get(['code', 'name'])
            ->each(static function (object $item): void {
                DB::table('item_definitions')->where('code', $item->code)
                    ->update(['name' => str_replace('Starfall Crown Iron Crown', 'Starfall Iron Crown', $item->name)]);
            });

        $this->renameCraftedGear(false);
    }

    public function down(): void
    {
        $this->renameCraftedGear(true);
    }

    private function renameCraftedGear(bool $reverse): void
    {
        $rename = static function (string $code, string $name) use ($reverse): string {
            if (! preg_match('/^forge-\d+-rare-[a-z]+$/D', $code)) {
                return $name;
            }

            return $reverse
                ? preg_replace('/^Guildwrought (.+) ([^ ]+)$/D', 'Guild-Forged $1 Runewrought $2', $name)
                : preg_replace('/^Guild-Forged (.+) Runewrought ([^ ]+)$/D', 'Guildwrought $1 $2', $name);
        };

        DB::table('item_definitions')->where('code', 'like', 'forge-%-rare-%')->get(['code', 'name'])
            ->each(static function (object $item) use ($rename): void {
                $name = $rename($item->code, $item->name);
                if ($name !== $item->name) {
                    DB::table('item_definitions')->where('code', $item->code)->update(['name' => $name]);
                }
            });

        DB::table('crafting_jobs')->where('kind', 'forge')->chunkById(200, static function ($jobs) use ($rename): void {
            foreach ($jobs as $job) {
                $output = json_decode($job->output, true, flags: JSON_THROW_ON_ERROR);
                if (! isset($output['item']['code'], $output['item']['name'])) {
                    continue;
                }
                $name = $rename($output['item']['code'], $output['item']['name']);
                if ($name !== $output['item']['name']) {
                    $output['item']['name'] = $output['name'] = $name;
                    DB::table('crafting_jobs')->where('id', $job->id)
                        ->update(['output' => json_encode($output, JSON_THROW_ON_ERROR)]);
                }
            }
        });
    }
};
