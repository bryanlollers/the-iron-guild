<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('guilds', function (Blueprint $table) {
            $table->dateTime('recruitment_refresh_at')->nullable();
        });

        Schema::table('recruitment_offers', function (Blueprint $table) {
            $table->unsignedTinyInteger('lock_slot')->nullable();
            $table->unique(['guild_id', 'lock_slot']);
        });
    }

    public function down(): void
    {
        Schema::table('recruitment_offers', function (Blueprint $table) {
            $table->dropUnique(['guild_id', 'lock_slot']);
            $table->dropColumn('lock_slot');
        });

        Schema::table('guilds', function (Blueprint $table) {
            $table->dropColumn('recruitment_refresh_at');
        });
    }
};
