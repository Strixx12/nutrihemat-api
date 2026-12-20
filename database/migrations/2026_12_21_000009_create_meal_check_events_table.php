<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('meal_check_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('profile_id')->constrained('profiles')->cascadeOnDelete();
            $table->string('status_color', 10);
            $table->json('trigger_codes')->nullable();
            $table->boolean('micro_swap_offered')->default(false);
            $table->boolean('micro_swap_adopted')->default(false);
            $table->timestamp('checked_at');
            $table->timestamps();

            $table->index(['user_id', 'profile_id', 'checked_at']);
            $table->index('status_color');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('meal_check_events');
    }
};
