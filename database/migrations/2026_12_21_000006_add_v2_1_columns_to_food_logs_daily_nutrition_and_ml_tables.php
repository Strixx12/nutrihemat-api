<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('food_logs', function (Blueprint $table) {
            $table->foreignId('profile_id')->nullable()->after('user_id')->constrained('profiles')->cascadeOnDelete();
            $table->foreignId('food_id')->nullable()->change();
            $table->string('preparation_code', 40)->nullable()->after('meal_type');
            $table->json('applied_modifiers')->nullable()->after('preparation_code');
            $table->decimal('total_sugar_g', 7, 2)->default(0)->after('applied_modifiers');
            $table->decimal('total_sodium_mg', 8, 2)->default(0)->after('total_sugar_g');
            $table->decimal('total_saturated_fat_g', 7, 2)->default(0)->after('total_sodium_mg');
            $table->string('status_color', 10)->default('green')->after('total_saturated_fat_g');
            $table->json('trigger_codes')->nullable()->after('status_color');
            $table->boolean('is_quick_add')->default(false)->after('trigger_codes');
            $table->string('quick_add_name', 120)->nullable()->after('is_quick_add');
            $table->string('quick_add_type', 30)->nullable()->after('quick_add_name');
            $table->decimal('quick_add_calories', 7, 2)->nullable()->after('quick_add_type');
            $table->decimal('quick_add_protein_g', 6, 2)->nullable()->after('quick_add_calories');
            $table->decimal('quick_add_carbs_g', 6, 2)->nullable()->after('quick_add_protein_g');
            $table->decimal('quick_add_fat_g', 6, 2)->nullable()->after('quick_add_carbs_g');

            $table->index(['profile_id', 'log_date']);
        });

        Schema::table('daily_nutrition', function (Blueprint $table) {
            $table->dropUnique(['user_id', 'date']);
            $table->foreignId('profile_id')->nullable()->after('user_id')->constrained('profiles')->cascadeOnDelete();
            $table->decimal('total_sugar_g', 7, 2)->default(0)->after('total_fat');
            $table->decimal('total_sodium_mg', 8, 2)->default(0)->after('total_sugar_g');
            $table->decimal('total_saturated_fat_g', 7, 2)->default(0)->after('total_sodium_mg');
            $table->unsignedSmallInteger('water_glasses')->default(0)->after('total_saturated_fat_g');
            $table->string('overall_status', 10)->default('green')->after('protein_status');

            $table->unique(['user_id', 'profile_id', 'date']);
        });

        Schema::table('ml_recommendations', function (Blueprint $table) {
            $table->foreignId('profile_id')->nullable()->after('user_id')->constrained('profiles')->cascadeOnDelete();
            $table->json('clinical_flags')->nullable()->after('suggestion_text');

            $table->index(['profile_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::table('ml_recommendations', function (Blueprint $table) {
            $table->dropIndex(['profile_id', 'date']);
            $table->dropConstrainedForeignId('profile_id');
            $table->dropColumn('clinical_flags');
        });

        Schema::table('daily_nutrition', function (Blueprint $table) {
            $table->dropUnique(['user_id', 'profile_id', 'date']);
            $table->dropConstrainedForeignId('profile_id');
            $table->dropColumn([
                'total_sugar_g',
                'total_sodium_mg',
                'total_saturated_fat_g',
                'water_glasses',
                'overall_status',
            ]);
            $table->unique(['user_id', 'date']);
        });

        Schema::table('food_logs', function (Blueprint $table) {
            $table->dropIndex(['profile_id', 'log_date']);
            $table->dropConstrainedForeignId('profile_id');
            $table->dropColumn([
                'preparation_code',
                'applied_modifiers',
                'total_sugar_g',
                'total_sodium_mg',
                'total_saturated_fat_g',
                'status_color',
                'trigger_codes',
                'is_quick_add',
                'quick_add_name',
                'quick_add_type',
                'quick_add_calories',
                'quick_add_protein_g',
                'quick_add_carbs_g',
                'quick_add_fat_g',
            ]);
        });
    }
};
