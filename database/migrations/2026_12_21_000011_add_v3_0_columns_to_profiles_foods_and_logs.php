<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('profiles', function (Blueprint $table) {
            $table->string('general_goal', 20)->default('maintain')->after('gym_goal');
            $table->string('gym_pace', 20)->nullable()->after('general_goal');
            $table->decimal('protein_ratio_per_kg', 3, 2)->nullable()->after('gym_pace');
            $table->string('carb_fat_split', 20)->default('balanced')->after('protein_ratio_per_kg');
            $table->boolean('large_text_enabled')->default(false)->after('fasting_mode');
            $table->boolean('hide_calories')->default(false)->after('large_text_enabled');
            $table->string('gerd_bedtime', 5)->nullable()->after('hide_calories');
        });

        Schema::table('foods', function (Blueprint $table) {
            $table->string('portion_grams_ml', 30)->nullable()->after('serving_unit');
            $table->boolean('has_warung_cross_contam_risk')->default(false)->after('is_soft_texture');
            $table->boolean('is_guest_featured')->default(false)->after('has_warung_cross_contam_risk');
        });

        Schema::table('food_logs', function (Blueprint $table) {
            $table->string('cup_size', 15)->nullable()->after('applied_modifiers');
            $table->decimal('saved_sugar_g', 7, 2)->default(0)->after('total_saturated_fat_g');
            $table->decimal('saved_sodium_mg', 8, 2)->default(0)->after('saved_sugar_g');
        });
    }

    public function down(): void
    {
        Schema::table('food_logs', function (Blueprint $table) {
            $table->dropColumn(['cup_size', 'saved_sugar_g', 'saved_sodium_mg']);
        });

        Schema::table('foods', function (Blueprint $table) {
            $table->dropColumn(['portion_grams_ml', 'has_warung_cross_contam_risk', 'is_guest_featured']);
        });

        Schema::table('profiles', function (Blueprint $table) {
            $table->dropColumn([
                'general_goal',
                'gym_pace',
                'protein_ratio_per_kg',
                'carb_fat_split',
                'large_text_enabled',
                'hide_calories',
                'gerd_bedtime',
            ]);
        });
    }
};
