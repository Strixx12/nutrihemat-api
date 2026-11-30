<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('foods', function (Blueprint $table) {
            $table->id();
            $table->string('food_name', 120);
            $table->string('serving_unit', 50);
            $table->decimal('calorie_kcal', 7, 2);
            $table->decimal('protein_g', 6, 2);
            $table->decimal('carbs_g', 6, 2)->default(0);
            $table->decimal('fat_g', 6, 2)->default(0);
            $table->decimal('fiber_g', 6, 2)->default(0);
            $table->unsignedInteger('estimated_price_idr');
            $table->string('category', 50)->default('lauk_protein');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('foods');
    }
};
