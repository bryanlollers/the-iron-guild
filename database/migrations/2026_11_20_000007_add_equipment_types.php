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
            $table->string('equipment_type', 20)->nullable();
        });

        foreach ([
            'ashwood-charm' => 'charm', 'padded-coat' => 'leather', 'iron-sidearm' => 'sword',
            'ringmail' => 'mail', 'tempered-sidearm' => 'sword',
        ] as $code => $type) {
            DB::table('item_definitions')->where('code', $code)->update(['equipment_type' => $type]);
        }
    }

    public function down(): void
    {
        Schema::table('item_definitions', function (Blueprint $table) {
            $table->dropColumn('equipment_type');
        });
    }
};
