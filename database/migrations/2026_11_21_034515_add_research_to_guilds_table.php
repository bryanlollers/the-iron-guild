<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('guilds', function (Blueprint $table): void {
            $table->json('research_ranks')->nullable();
            $table->string('research_project', 40)->nullable();
            $table->timestamp('research_due_at')->nullable()->index();
            $table->unsignedTinyInteger('recruitment_board_size')->default(10);
        });
    }

    public function down(): void
    {
        Schema::table('guilds', function (Blueprint $table): void {
            $table->dropIndex(['research_due_at']);
            $table->dropColumn(['research_ranks', 'research_project', 'research_due_at', 'recruitment_board_size']);
        });
    }
};
