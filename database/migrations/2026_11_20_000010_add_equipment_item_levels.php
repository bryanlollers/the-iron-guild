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
            $table->unsignedTinyInteger('item_level')->nullable();
        });
        DB::table('item_definitions')->update(['item_level' => DB::raw('minimum_level')]);
    }

    public function down(): void
    {
        Schema::table('item_definitions', fn (Blueprint $table) => $table->dropColumn('item_level'));
    }
};
