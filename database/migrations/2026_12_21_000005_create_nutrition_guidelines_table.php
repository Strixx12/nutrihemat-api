<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('nutrition_guidelines', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50)->unique();
            $table->string('name', 120);
            $table->string('scope', 20)->default('condition');
            $table->decimal('sugar_limit_g', 6, 2)->nullable();
            $table->decimal('sodium_limit_mg', 7, 2)->nullable();
            $table->decimal('fat_limit_g', 6, 2)->nullable();
            $table->decimal('saturated_fat_pct', 5, 2)->nullable();
            $table->string('source_reference', 200);
            $table->boolean('is_locked')->default(false);
            $table->text('clinical_notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nutrition_guidelines');
    }
};
