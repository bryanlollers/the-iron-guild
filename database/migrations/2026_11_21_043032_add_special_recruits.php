<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['recruitment_offers', 'adventurers'] as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->boolean('special_recruit')->default(false);
            });
        }
    }

    public function down(): void
    {
        foreach (['recruitment_offers', 'adventurers'] as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->dropColumn('special_recruit');
            });
        }
    }
};
