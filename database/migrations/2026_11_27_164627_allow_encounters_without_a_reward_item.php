<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $this->changeRewardNullability(true);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::table('quests')->whereNull('reward_item_code')->exists()) {
            throw new RuntimeException('Cannot roll back while encounters without a reward item exist.');
        }
        $this->changeRewardNullability(false);
    }

    private function changeRewardNullability(bool $nullable): void
    {
        $mysql = DB::getDriverName() === 'mysql';
        if ($mysql) {
            Schema::table('quests', fn (Blueprint $table) => $table->dropForeign(['reward_item_code']));
        }
        Schema::table('quests', fn (Blueprint $table) => $table->string('reward_item_code', 40)->nullable($nullable)->change());
        if ($mysql) {
            Schema::table('quests', fn (Blueprint $table) => $table->foreign('reward_item_code')->references('code')->on('item_definitions'));
        }
    }
};
