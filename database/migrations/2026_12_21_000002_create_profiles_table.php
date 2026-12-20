<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('relationship', 20)->default('self');
            $table->boolean('is_primary')->default(false);
            $table->string('view_mode', 30)->default('simpel_harian');
            $table->string('gym_goal', 20)->nullable();
            $table->decimal('weight_kg', 5, 2)->default(60.00);
            $table->decimal('height_cm', 5, 2)->default(165.00);
            $table->unsignedSmallInteger('age')->default(21);
            $table->string('gender', 10)->default('male');
            $table->string('activity_level', 20)->default('moderate');
            $table->json('conditions')->nullable();
            $table->json('allergens')->nullable();
            $table->boolean('uses_insulin')->default(false);
            $table->boolean('has_ckd')->default(false);
            $table->boolean('fluid_restriction')->default(false);
            $table->boolean('fasting_mode')->default(false);
            $table->timestamp('family_pdp_consent_at')->nullable();
            $table->unsignedInteger('daily_calorie_target')->default(2000);
            $table->unsignedInteger('daily_protein_target')->default(60);
            $table->decimal('daily_sugar_limit_g', 6, 2)->default(50.00);
            $table->decimal('daily_sodium_limit_mg', 7, 2)->default(2000.00);
            $table->decimal('daily_fat_limit_g', 6, 2)->default(67.00);
            $table->decimal('daily_sat_fat_limit_g', 6, 2)->default(20.00);
            $table->unsignedInteger('manual_calorie_target')->nullable();
            $table->unsignedInteger('manual_protein_target')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'is_primary']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('profiles');
    }
};
