<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('parties', fn (Blueprint $table) => $table->string('kind', 8)->default('quest'));
        Schema::table('quests', fn (Blueprint $table) => $table->unsignedTinyInteger('raid_hall_level')->nullable());
        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE party_members DROP CHECK party_members_slot_range, ADD CONSTRAINT party_members_slot_range CHECK (slot BETWEEN 1 AND 10)');
        }
    }

    public function down(): void
    {
        if (DB::table('parties')->where('kind', 'raid')->exists()
            || DB::table('expeditions')->whereIn('quest_code', DB::table('quests')->whereNotNull('raid_hall_level')->select('code'))->exists()) {
            throw new RuntimeException('Cannot roll back while raid groups or raid history exist.');
        }
        DB::table('quests')->whereNotNull('raid_hall_level')->delete();
        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE party_members DROP CHECK party_members_slot_range, ADD CONSTRAINT party_members_slot_range CHECK (slot BETWEEN 1 AND 4)');
        }
        Schema::table('quests', fn (Blueprint $table) => $table->dropColumn('raid_hall_level'));
        Schema::table('parties', fn (Blueprint $table) => $table->dropColumn('kind'));
    }
};
