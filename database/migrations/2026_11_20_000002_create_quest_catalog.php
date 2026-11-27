<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('item_definitions', function (Blueprint $table) {
            $table->string('code', 40)->primary();
            $table->string('name', 60);
            $table->string('slot', 16);
            $table->unsignedSmallInteger('max_hp')->default(0);
            $table->unsignedSmallInteger('power')->default(0);
            $table->unsignedSmallInteger('armor')->default(0);
            $table->unique(['code', 'slot']);
        });

        Schema::create('quests', function (Blueprint $table) {
            $table->string('code', 40)->primary();
            $table->string('title', 60);
            $table->text('briefing');
            $table->unsignedSmallInteger('duration_seconds');
            $table->unsignedTinyInteger('suggested_level');
            $table->json('enemy_formation');
            $table->unsignedSmallInteger('victory_gold');
            $table->unsignedSmallInteger('victory_xp_per_member');
            $table->string('reward_item_code', 40);
            $table->foreign('reward_item_code')->references('code')->on('item_definitions');
            $table->text('victory_text');
            $table->text('defeat_text');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quests');
        Schema::dropIfExists('item_definitions');
    }
};
