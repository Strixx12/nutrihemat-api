<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('daily_nutrition', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->decimal('total_calories', 8, 2)->default(0);
            $table->decimal('total_protein', 7, 2)->default(0);
            $table->decimal('total_carbs', 7, 2)->default(0);
            $table->decimal('total_fat', 7, 2)->default(0);
            $table->string('calorie_status', 40)->default('BELUM_TERPENUHI');
            $table->string('protein_status', 40)->default('DEFISIT_PROTEIN');
            $table->timestamps();

            $table->unique(['user_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('daily_nutrition');
    }
};
