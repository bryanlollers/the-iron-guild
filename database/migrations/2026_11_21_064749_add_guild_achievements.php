<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('guilds', function (Blueprint $table): void {
            $table->string('achievement_title', 64)->nullable();
        });
        Schema::create('guild_achievements', function (Blueprint $table): void {
            $table->foreignId('guild_id')->constrained()->cascadeOnDelete();
            $table->string('code', 64);
            $table->dateTime('earned_at');
            $table->primary(['guild_id', 'code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('guild_achievements');
        Schema::table('guilds', function (Blueprint $table): void {
            $table->dropColumn('achievement_title');
        });
    }
};
