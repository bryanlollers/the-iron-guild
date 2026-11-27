<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recruitment_offers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('guild_id')->constrained()->cascadeOnDelete();
            $table->string('name', 60);
            $table->string('class_code', 16);
            $table->unsignedTinyInteger('level');
            $table->unsignedSmallInteger('cost_gold');
            $table->index(['guild_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recruitment_offers');
    }
};
