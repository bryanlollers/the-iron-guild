<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('parties')->where('formation_type', 'vanguard')->update(['formation_type' => 'assault']);
        DB::table('parties')->where('formation_type', 'rear_guard')->update(['formation_type' => 'spearhead']);
    }

    public function down(): void
    {
        DB::table('parties')->where('formation_type', 'assault')->update(['formation_type' => 'vanguard']);
        DB::table('parties')->where('formation_type', 'spearhead')->update(['formation_type' => 'rear_guard']);
    }
};
