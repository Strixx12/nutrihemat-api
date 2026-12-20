<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('food_feedbacks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('profile_id')->nullable()->constrained('profiles')->nullOnDelete();
            $table->string('feedback_type', 40);
            $table->foreignId('food_id')->nullable()->constrained('foods')->nullOnDelete();
            $table->string('suggested_menu_name', 40)->nullable();
            $table->string('suggested_category', 50)->nullable();
            $table->string('report_chip', 40)->nullable();
            $table->string('reaction', 10)->nullable();
            $table->string('downvote_reason', 40)->nullable();
            $table->string('priority', 16)->default('normal');
            $table->string('status', 20)->default('open');
            $table->foreignId('resolved_food_id')->nullable()->constrained('foods')->nullOnDelete();
            $table->string('admin_action', 40)->nullable();
            $table->timestamps();

            $table->index(['priority', 'status']);
            $table->index('feedback_type');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('food_feedbacks');
    }
};
