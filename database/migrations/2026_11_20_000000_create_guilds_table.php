<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('guilds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained();
            $table->string('name', 60);
            $table->unsignedBigInteger('gold')->default(120);
            $table->unsignedTinyInteger('hall_level')->default(1);
            $table->timestamps(6);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('guilds');
    }
};
