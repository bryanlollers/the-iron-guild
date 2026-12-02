<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Converts development data that the application previously translated at runtime:
 * the "accessory" charm slot, legacy equipment eligibility, "crafting" notifications,
 * and retired research identifiers. Data rewrites are not reversible.
 */
return new class extends Migration
{
    public $withinTransaction = false;

    private const ATTRIBUTE_PROJECTS = ['str', 'vit', 'dex', 'int', 'agi'];

    /** Research identifiers retained by this conversion, fixed at the time it was introduced. */
    private const RETAINED_PROJECTS = [
        'recovery', 'xp', 'gold', 'workshop_queue', 'attributes', 'forge_gold', 'process_time',
        'quest_salvage', 'recruit_gold', 'recruit_count', 'max_hp', 'forge_time', 'defense',
        'magic_defense', 'raid_appraisal', 'quest_time', 'raid_salvage', 'catalyst', 'speed', 'raid_time',
    ];

    /** Base gold used to repay research projects that were retired while in progress. */
    private const RETIRED_BASE_GOLD = ['hall_gold' => 7000, 'capacity' => 14000, 'hard_gold' => 20400];

    private const RANK_COSTS = [1 => 2200, 2 => 11500, 3 => 32000];

    public function up(): void
    {
        // SQLite can change foreign-key enforcement only before the transaction begins.
        Schema::withoutForeignKeyConstraints(function (): void {
            DB::transaction(function (): void {
                $this->unifyCharmSlot();
                $this->moveCraftingNotifications();
                $this->normalizeResearch();

                if (DB::table('inventory_items as items')
                    ->leftJoin('item_definitions as definitions', function ($join): void {
                        $join->on('items.item_code', '=', 'definitions.code')->on('items.slot', '=', 'definitions.slot');
                    })->whereNull('definitions.code')->exists()) {
                    throw new RuntimeException('Equipment slot conversion would leave an invalid item reference.');
                }
            });
        });

        if (Schema::hasColumn('inventory_items', 'legacy_eligibility')) {
            Schema::table('inventory_items', fn (Blueprint $table) => $table->dropColumn('legacy_eligibility'));
        }
    }

    public function down(): void
    {
        Schema::table('inventory_items', fn (Blueprint $table) => $table->boolean('legacy_eligibility')->default(false));
    }

    private function unifyCharmSlot(): void
    {
        // An adventurer may wear only one charm once both slot names become "charm".
        $wearers = DB::table('inventory_items')->where('slot', 'charm')->whereNotNull('equipped_adventurer_id')
            ->pluck('equipped_adventurer_id')->all();
        DB::table('inventory_items')->where('slot', 'accessory')->whereIn('equipped_adventurer_id', $wearers)
            ->update(['equipped_adventurer_id' => null]);

        // inventory_items(item_code, slot) references item_definitions(code, slot); both change together.
        DB::table('item_definitions')->where('slot', 'accessory')->update(['slot' => 'charm']);
        DB::table('inventory_items')->where('slot', 'accessory')->update(['slot' => 'charm']);
    }

    private function moveCraftingNotifications(): void
    {
        DB::table('guild_notifications')->where('section', 'crafting')->update(['section' => 'workshop']);
        DB::table('guild_notifications')
            ->where(fn ($query) => $query->where('destination', '/crafting')->orWhere('destination', 'like', '/crafting?%'))
            ->select('id', 'destination')
            ->chunkById(200, function ($notifications): void {
                foreach ($notifications as $notification) {
                    DB::table('guild_notifications')->where('id', $notification->id)
                        ->update(['destination' => '/workshop'.substr($notification->destination, strlen('/crafting'))]);
                }
            });
    }

    private function normalizeResearch(): void
    {
        DB::table('guilds')->select('id', 'gold', 'research_project', 'research_ranks')
            ->lockForUpdate()
            ->chunkById(200, function ($guilds): void {
                foreach ($guilds as $guild) {
                    $this->normalizeGuildResearch($guild);
                }
            });
    }

    private function normalizeGuildResearch(object $guild): void
    {
        $stored = json_decode($guild->research_ranks ?? 'null', true, flags: JSON_THROW_ON_ERROR) ?? [];
        $ranks = [];
        foreach ($stored as $code => $rank) {
            $code = $this->currentCode($code);
            if (in_array($code, self::RETAINED_PROJECTS, true)) {
                $ranks[$code] = max($ranks[$code] ?? 0, $rank);
            }
        }

        $updates = [];
        if ($ranks !== $stored) {
            $updates['research_ranks'] = json_encode((object) $ranks, JSON_THROW_ON_ERROR);
        }

        $project = $guild->research_project;
        if ($project !== null && ! in_array($project, self::RETAINED_PROJECTS, true)) {
            $current = $this->currentCode($project);
            $startedRank = ($stored[$project] ?? 0) + 1;
            $refund = null;
            if (! in_array($current, self::RETAINED_PROJECTS, true)) {
                $refund = intdiv((self::RETIRED_BASE_GOLD[$project] ?? 0) * ($startedRank + 1), 2);
            } elseif ($startedRank <= ($ranks[$current] ?? 0)) {
                // The merged project already holds this rank, so the research in progress adds nothing.
                $refund = self::RANK_COSTS[$startedRank];
            } else {
                $updates['research_project'] = $current;
            }

            if ($refund !== null) {
                $updates += ['gold' => $guild->gold + $refund, 'research_project' => null, 'research_due_at' => null];
                DB::table('guild_activities')->insert([
                    'guild_id' => $guild->id, 'kind' => 'research_cancelled',
                    'description' => "A retired research project was cancelled and $refund gold repaid.",
                    'created_at' => now('UTC'),
                ]);
            }
        }

        if ($updates !== []) {
            DB::table('guilds')->where('id', $guild->id)->update($updates);
        }
    }

    private function currentCode(string $code): string
    {
        return in_array($code, self::ATTRIBUTE_PROJECTS, true) ? 'attributes' : $code;
    }
};
