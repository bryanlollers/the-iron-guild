<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('guild_notifications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('guild_id')->constrained()->cascadeOnDelete();
            $table->string('event_key', 100);
            $table->string('section', 24);
            $table->string('title', 100);
            $table->string('message', 255);
            $table->string('destination', 120);
            $table->dateTime('available_at');
            $table->dateTime('read_at')->nullable();
            $table->unique(['guild_id', 'event_key']);
            $table->index(['guild_id', 'read_at', 'available_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('guild_notifications');
    }
};
