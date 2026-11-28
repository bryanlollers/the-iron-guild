<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('parties', fn (Blueprint $table) => $table->json('siege_formations')->nullable());
        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE party_members DROP CHECK party_members_slot_range, ADD CONSTRAINT party_members_slot_range CHECK (slot BETWEEN 1 AND 24)');
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::table('parties')->where('kind', 'siege')->exists()) {
            throw new RuntimeException('Cannot roll back while Siege Groups exist.');
        }
        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE party_members DROP CHECK party_members_slot_range, ADD CONSTRAINT party_members_slot_range CHECK (slot BETWEEN 1 AND 10)');
        }
        Schema::table('parties', fn (Blueprint $table) => $table->dropColumn('siege_formations'));
    }
};
