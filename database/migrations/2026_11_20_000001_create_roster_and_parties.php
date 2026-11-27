<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('adventurers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('guild_id')->constrained();
            $table->string('name', 60);
            $table->string('class_code', 16);
            $table->unsignedSmallInteger('xp')->default(0);
            $table->timestamps(6);
            $table->unique(['guild_id', 'id']);
        });

        Schema::create('parties', function (Blueprint $table) {
            $table->id();
            $table->foreignId('guild_id')->constrained();
            $table->string('name', 60);
            $table->timestamps(6);
            $table->unique(['guild_id', 'id']);
        });

        Schema::create('party_members', function (Blueprint $table) {
            $table->unsignedBigInteger('guild_id');
            $table->unsignedBigInteger('party_id');
            $table->unsignedBigInteger('adventurer_id');
            $table->unsignedTinyInteger('slot');
            $table->primary(['party_id', 'slot']);
            $table->unique(['party_id', 'adventurer_id']);
            $table->foreign(['guild_id', 'party_id'])->references(['guild_id', 'id'])->on('parties')->cascadeOnDelete();
            $table->foreign(['guild_id', 'adventurer_id'])->references(['guild_id', 'id'])->on('adventurers');
            $table->index(['adventurer_id', 'party_id']);
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE adventurers ADD CONSTRAINT adventurers_xp_range CHECK (xp BETWEEN 0 AND 1800)');
            DB::statement('ALTER TABLE party_members ADD CONSTRAINT party_members_slot_range CHECK (slot BETWEEN 1 AND 4)');
            DB::statement('ALTER TABLE guilds ADD CONSTRAINT guilds_hall_level_range CHECK (hall_level BETWEEN 1 AND 3)');
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE guilds DROP CHECK guilds_hall_level_range');
        }

        Schema::dropIfExists('party_members');
        Schema::dropIfExists('parties');
        Schema::dropIfExists('adventurers');
    }
};
