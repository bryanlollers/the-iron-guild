<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Raids field eight adventurers, so the Hard raid survival achievement is now "Eight Strong".
 * Awarded achievements and their unlock notifications move to the new code.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function (): void {
            DB::table('guild_achievements')->where('code', 'ten-strong')->update(['code' => 'eight-strong']);
            DB::table('guild_notifications')->where('event_key', 'achievement:ten-strong')
                ->update(['event_key' => 'achievement:eight-strong', 'message' => 'Eight Strong']);
        });
    }

    public function down(): void
    {
        DB::transaction(function (): void {
            DB::table('guild_achievements')->where('code', 'eight-strong')->update(['code' => 'ten-strong']);
            DB::table('guild_notifications')->where('event_key', 'achievement:eight-strong')
                ->update(['event_key' => 'achievement:ten-strong', 'message' => 'Ten Strong']);
        });
    }
};
