<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('food_logs', function (Blueprint $table) {
            $table->decimal('total_calories', 8, 2)->nullable()->after('applied_modifiers');
            $table->decimal('total_protein_g', 7, 2)->nullable()->after('total_calories');
            $table->decimal('total_carbs_g', 7, 2)->nullable()->after('total_protein_g');
            $table->decimal('total_fat_g', 7, 2)->nullable()->after('total_carbs_g');
        });

        Schema::table('food_feedbacks', function (Blueprint $table) {
            $table->foreignId('meal_check_event_id')->nullable()->after('food_id')->constrained('meal_check_events')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('food_feedbacks', function (Blueprint $table) {
            $table->dropConstrainedForeignId('meal_check_event_id');
        });

        Schema::table('food_logs', function (Blueprint $table) {
            $table->dropColumn(['total_calories', 'total_protein_g', 'total_carbs_g', 'total_fat_g']);
        });
    }
};
