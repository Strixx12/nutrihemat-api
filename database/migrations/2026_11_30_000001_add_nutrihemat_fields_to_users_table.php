<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role', 20)->default('user')->after('password');
            $table->decimal('weight_kg', 5, 2)->default(60.00)->after('role');
            $table->decimal('height_cm', 5, 2)->default(165.00)->after('weight_kg');
            $table->unsignedSmallInteger('age')->default(21)->after('height_cm');
            $table->string('gender', 10)->default('male')->after('age');
            $table->string('activity_level', 20)->default('moderate')->after('gender');
            $table->unsignedInteger('daily_calorie_target')->default(2000)->after('activity_level');
            $table->unsignedInteger('daily_protein_target')->default(60)->after('daily_calorie_target');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn([
                'role',
                'weight_kg',
                'height_cm',
                'age',
                'gender',
                'activity_level',
                'daily_calorie_target',
                'daily_protein_target',
            ]);
        });
    }
};
