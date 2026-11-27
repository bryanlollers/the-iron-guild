<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $pending = DB::table('expeditions')->where('status', 'pending')
            ->where('ruleset_version', '<', 12)->count();

        if ($pending > 0) {
            throw new RuntimeException("Wait for $pending legacy expedition(s) to settle on the previous build before deploying.");
        }
    }

    public function down(): void {}
};
