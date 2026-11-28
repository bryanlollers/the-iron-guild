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
        Schema::table('material_definitions', function (Blueprint $table): void {
            $table->unsignedTinyInteger('item_level')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('material_definitions', function (Blueprint $table): void {
            $table->dropColumn('item_level');
        });
    }
};
