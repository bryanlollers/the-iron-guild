<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('adventurers', function (Blueprint $table) {
            $table->softDeletes();
            $table->index(['guild_id', 'deleted_at']);
        });
    }

    public function down(): void
    {
        if (DB::table('adventurers')->whereNotNull('deleted_at')->exists()) {
            throw new RuntimeException('Cannot roll back while dismissed adventurers are retained.');
        }

        Schema::table('adventurers', function (Blueprint $table) {
            $table->dropIndex(['guild_id', 'deleted_at']);
            $table->dropSoftDeletes();
        });
    }
};
