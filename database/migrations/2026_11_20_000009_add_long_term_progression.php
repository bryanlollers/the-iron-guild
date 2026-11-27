<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE adventurers DROP CHECK adventurers_xp_range, MODIFY xp INT UNSIGNED NOT NULL DEFAULT 0, ADD CONSTRAINT adventurers_xp_range CHECK (xp <= 70800)');
            DB::statement('ALTER TABLE guilds DROP CHECK guilds_hall_level_range, ADD CONSTRAINT guilds_hall_level_range CHECK (hall_level BETWEEN 1 AND 30)');
        } else {
            Schema::table('adventurers', fn (Blueprint $table) => $table->unsignedInteger('xp')->default(0)->change());
        }
        Schema::table('guilds', function (Blueprint $table) {
            $table->dateTime('hall_upgrade_due_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        if (DB::table('guilds')->where('hall_level', '>', 3)->orWhereNotNull('hall_upgrade_due_at')->exists()
            || DB::table('adventurers')->where('xp', '>', 1800)->exists()) {
            throw new RuntimeException('Cannot roll back while guilds have active construction or expanded progression.');
        }

        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE adventurers DROP CHECK adventurers_xp_range, MODIFY xp SMALLINT UNSIGNED NOT NULL DEFAULT 0, ADD CONSTRAINT adventurers_xp_range CHECK (xp <= 1800)');
            DB::statement('ALTER TABLE guilds DROP CHECK guilds_hall_level_range, ADD CONSTRAINT guilds_hall_level_range CHECK (hall_level BETWEEN 1 AND 3)');
        } else {
            Schema::table('adventurers', fn (Blueprint $table) => $table->unsignedSmallInteger('xp')->default(0)->change());
        }

        Schema::table('guilds', function (Blueprint $table) {
            $table->dropIndex(['hall_upgrade_due_at']);
            $table->dropColumn('hall_upgrade_due_at');
        });
    }
};
