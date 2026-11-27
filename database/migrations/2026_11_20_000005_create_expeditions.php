<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('guild_id')->constrained();
            $table->string('item_code', 40);
            $table->foreignId('equipped_adventurer_id')->nullable();
            $table->string('slot', 16);
            $table->foreign(['item_code', 'slot'])->references(['code', 'slot'])->on('item_definitions');
            $table->foreign(['guild_id', 'equipped_adventurer_id'])->references(['guild_id', 'id'])->on('adventurers');
            $table->unique(['equipped_adventurer_id', 'slot']);
        });

        Schema::create('expeditions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('guild_id')->constrained();
            $table->foreignId('party_id')->nullable();
            $table->foreign(['guild_id', 'party_id'])->references(['guild_id', 'id'])->on('parties');
            $table->string('quest_code', 40);
            $table->foreign('quest_code')->references('code')->on('quests');
            $table->string('status', 16)->default('pending');
            $table->string('outcome', 16)->nullable();
            $table->dateTime('started_at', 6);
            $table->dateTime('due_at', 6);
            $table->dateTime('completed_at', 6)->nullable();
            $table->unsignedSmallInteger('ruleset_version');
            $table->char('seed', 64);
            $table->json('input_snapshot');
            $table->json('reward_summary')->nullable();
            $table->uuid('dispatch_key');
            $table->char('request_hash', 64);
            $table->unique(['guild_id', 'dispatch_key']);
            $table->unique(['guild_id', 'id']);
            $table->index(['guild_id', 'started_at', 'id']);
            $table->index(['status', 'due_at', 'id']);
        });

        Schema::table('guilds', function (Blueprint $table) {
            $table->foreignId('active_expedition_id')->nullable();
            $table->foreign(['id', 'active_expedition_id'])->references(['guild_id', 'id'])->on('expeditions');
        });

        Schema::create('expedition_journals', function (Blueprint $table) {
            $table->foreignId('expedition_id')->primary()->constrained();
            $table->unsignedSmallInteger('schema_version');
            $table->json('events');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('expedition_journals');
        Schema::table('guilds', function (Blueprint $table) {
            $table->dropForeign(['id', 'active_expedition_id']);
            $table->dropColumn('active_expedition_id');
        });
        Schema::dropIfExists('expeditions');
        Schema::dropIfExists('inventory_items');
    }
};
