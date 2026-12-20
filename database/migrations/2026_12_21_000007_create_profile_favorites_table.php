<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('profile_favorites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('profile_id')->constrained('profiles')->cascadeOnDelete();
            $table->foreignId('food_id')->nullable()->constrained('foods')->nullOnDelete();
            $table->string('custom_name', 120);
            $table->string('base_ingredient', 60)->nullable();
            $table->string('cooking_style', 60)->nullable();
            $table->string('preparation_code', 40)->nullable();
            $table->json('default_modifiers')->nullable();
            $table->decimal('calorie_kcal', 7, 2)->default(0);
            $table->decimal('protein_g', 6, 2)->default(0);
            $table->decimal('carbs_g', 6, 2)->default(0);
            $table->decimal('fat_g', 6, 2)->default(0);
            $table->decimal('sugar_g', 6, 2)->default(0);
            $table->decimal('sodium_mg', 7, 2)->default(0);
            $table->boolean('is_quick_add')->default(false);
            $table->string('quick_add_type', 30)->nullable();
            $table->timestamps();

            $table->index(['user_id', 'profile_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('profile_favorites');
    }
};
