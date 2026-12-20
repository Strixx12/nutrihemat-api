<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('food_modifiers', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50)->unique();
            $table->string('name', 100);
            $table->string('regime', 30)->default('dose_stepper');
            $table->string('unit_label', 40)->default('porsi');
            $table->unsignedTinyInteger('max_steps')->default(5);
            $table->json('levels')->nullable();
            $table->decimal('calorie_kcal', 7, 2)->default(0);
            $table->decimal('protein_g', 6, 2)->default(0);
            $table->decimal('carbs_g', 6, 2)->default(0);
            $table->decimal('fat_g', 6, 2)->default(0);
            $table->decimal('saturated_fat_g', 6, 2)->default(0);
            $table->decimal('sugar_g', 6, 2)->default(0);
            $table->decimal('sodium_mg', 7, 2)->default(0);
            $table->json('allergen_tags')->nullable();
            $table->boolean('triggers_gout')->default(false);
            $table->boolean('triggers_gerd')->default(false);
            $table->boolean('is_fluid')->default(false);
            $table->string('source_label', 40)->default('label_kemasan_bpom');
            $table->string('notes', 255)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('food_modifiers');
    }
};
