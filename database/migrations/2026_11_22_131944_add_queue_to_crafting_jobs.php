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
        Schema::table('crafting_jobs', function (Blueprint $table) {
            $table->dateTime('starts_at')->nullable();
            $table->dateTime('cancelled_at')->nullable();
            $table->json('reserved_cost')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('crafting_jobs', function (Blueprint $table) {
            $table->dropColumn(['starts_at', 'cancelled_at', 'reserved_cost']);
        });
    }
};
