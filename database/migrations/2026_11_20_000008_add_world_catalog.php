<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('item_definitions', function (Blueprint $table) {
            $table->unsignedTinyInteger('minimum_level')->default(1);
            $table->string('rarity', 16)->default('common');
        });

        Schema::table('inventory_items', function (Blueprint $table) {
            $table->boolean('legacy_eligibility')->default(false);
        });
        DB::table('inventory_items')->update(['legacy_eligibility' => true]);

        Schema::table('quests', function (Blueprint $table) {
            $table->string('difficulty', 10)->default('easy');
            $table->json('loot_table')->nullable();
        });

        Schema::create('material_definitions', function (Blueprint $table) {
            $table->string('code', 40)->primary();
            $table->string('name', 60);
            $table->string('rarity', 16);
            $table->unsignedTinyInteger('source_level_min');
            $table->unsignedTinyInteger('source_level_max');
        });

        Schema::create('guild_materials', function (Blueprint $table) {
            $table->foreignId('guild_id')->constrained()->cascadeOnDelete();
            $table->string('material_code', 40);
            $table->foreign('material_code')->references('code')->on('material_definitions');
            $table->unsignedBigInteger('quantity');
            $table->primary(['guild_id', 'material_code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('guild_materials');
        Schema::dropIfExists('material_definitions');
        Schema::table('quests', fn (Blueprint $table) => $table->dropColumn(['difficulty', 'loot_table']));
        Schema::table('inventory_items', fn (Blueprint $table) => $table->dropColumn('legacy_eligibility'));
        Schema::table('item_definitions', fn (Blueprint $table) => $table->dropColumn(['minimum_level', 'rarity']));
    }
};
