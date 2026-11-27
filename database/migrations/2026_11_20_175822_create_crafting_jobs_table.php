<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('crafting_jobs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('guild_id')->constrained()->cascadeOnDelete();
            $table->foreignId('adventurer_id')->nullable();
            $table->foreign(['guild_id', 'adventurer_id'])->references(['guild_id', 'id'])->on('adventurers');
            $table->string('kind', 12);
            $table->uuid('request_key');
            $table->char('request_hash', 64);
            $table->json('output');
            $table->dateTime('due_at');
            $table->dateTime('completed_at')->nullable();
            $table->unique(['guild_id', 'request_key']);
            $table->index(['completed_at', 'due_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('crafting_jobs');
    }
};
