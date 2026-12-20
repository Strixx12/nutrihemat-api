<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('foods', function (Blueprint $table) {
            $table->decimal('sugar_g', 6, 2)->default(0)->after('fiber_g');
            $table->decimal('sodium_mg', 7, 2)->default(0)->after('sugar_g');
            $table->decimal('saturated_fat_g', 6, 2)->default(0)->after('sodium_mg');
            $table->string('purine_level', 16)->default('low')->after('saturated_fat_g');
            $table->boolean('is_plant_purine')->default(false)->after('purine_level');
            $table->boolean('is_soupy_fluid')->default(false)->after('is_plant_purine');
            $table->boolean('is_protective_veg')->default(false)->after('is_soupy_fluid');
            $table->boolean('is_gerd_trigger')->default(false)->after('is_protective_veg');
            $table->boolean('is_soft_texture')->default(false)->after('is_gerd_trigger');
            $table->string('food_type', 20)->default('single_dish')->after('category');
            $table->json('aliases')->nullable()->after('food_type');
            $table->json('preparations')->nullable()->after('aliases');
            $table->json('default_modifier_codes')->nullable()->after('preparations');
            $table->json('hidden_modifier_codes')->nullable()->after('default_modifier_codes');
            $table->json('allergen_tags')->nullable()->after('hidden_modifier_codes');
            $table->json('positive_tags')->nullable()->after('allergen_tags');
            $table->string('source_label', 40)->default('estimasi_porsi_rumah_tangga')->after('positive_tags');
            $table->string('curation_status', 20)->default('published')->after('source_label');
            $table->boolean('source_reference_checked')->default(false)->after('curation_status');
            $table->boolean('allergen_bpom_checked')->default(false)->after('source_reference_checked');
            $table->boolean('requires_nonzero_sodium')->default(false)->after('allergen_bpom_checked');

            $table->index('curation_status');
            $table->index('food_type');
        });
    }

    public function down(): void
    {
        Schema::table('foods', function (Blueprint $table) {
            $table->dropIndex(['curation_status']);
            $table->dropIndex(['food_type']);
            $table->dropColumn([
                'sugar_g',
                'sodium_mg',
                'saturated_fat_g',
                'purine_level',
                'is_plant_purine',
                'is_soupy_fluid',
                'is_protective_veg',
                'is_gerd_trigger',
                'is_soft_texture',
                'food_type',
                'aliases',
                'preparations',
                'default_modifier_codes',
                'hidden_modifier_codes',
                'allergen_tags',
                'positive_tags',
                'source_label',
                'curation_status',
                'source_reference_checked',
                'allergen_bpom_checked',
                'requires_nonzero_sodium',
            ]);
        });
    }
};
