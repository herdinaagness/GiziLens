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
        Schema::table('food_logs', function (Blueprint $table) {
            $table->float('water_g')->default(0)->after('calcium_mg');
            $table->float('ash_g')->default(0)->after('water_g');
            $table->float('phosphorus_mg')->default(0)->after('ash_g');
            $table->float('sodium_mg')->default(0)->after('phosphorus_mg');
            $table->float('potassium_mg')->default(0)->after('sodium_mg');
            $table->float('copper_mg')->default(0)->after('potassium_mg');
            $table->float('zinc_mg')->default(0)->after('copper_mg');
            $table->float('vit_b1_mg')->default(0)->after('zinc_mg');
            $table->float('bdd_persen')->nullable()->after('vit_b1_mg');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('food_logs', function (Blueprint $table) {
            $table->dropColumn([
                'water_g',
                'ash_g',
                'phosphorus_mg',
                'sodium_mg',
                'potassium_mg',
                'copper_mg',
                'zinc_mg',
                'vit_b1_mg',
                'bdd_persen',
            ]);
        });
    }
};
