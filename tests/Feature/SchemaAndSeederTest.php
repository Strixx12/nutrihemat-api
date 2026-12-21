<?php

namespace Tests\Feature;

use App\Models\DailyNutrition;
use App\Models\Food;
use App\Models\FoodLog;
use App\Models\FoodModifier;
use App\Models\NutritionGuideline;
use App\Models\Profile;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SchemaAndSeederTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_all_11_additive_tables_exist_and_seeder_populates_golden_catalog(): void
    {
        foreach ([
            'users',
            'foods',
            'food_logs',
            'daily_nutrition',
            'ml_recommendations',
            'profiles',
            'food_modifiers',
            'nutrition_guidelines',
            'profile_favorites',
            'food_feedbacks',
            'meal_check_events',
        ] as $table) {
            $this->assertTrue(Schema::hasTable($table), "Missing table: {$table}");
        }

        // 26 published golden foods (v3.0 adds Paket Warteg & Gorengan), keeping exact 2 Tempe matches for v1 compat
        $this->assertSame(26, Food::published()->count());
        $this->assertSame(2, Food::where('food_name', 'like', '%Tempe%')->count());
        $this->assertSame(4, Food::published()->where('is_guest_featured', true)->count());
        $this->assertContains('kaya_zat_besi', Food::find(5)->positive_tags);
        $this->assertSame('±350g', Food::find(25)->portion_grams_ml);

        // Anti-myth plant purine on Tempe & Tahu vs animal high purine on Jeroan
        $this->assertTrue(Food::find(7)->is_plant_purine);
        $this->assertTrue(Food::find(8)->is_plant_purine);
        $this->assertTrue(Food::find(12)->is_plant_purine);

        $jeroan = Food::find(23);
        $this->assertSame('high', $jeroan->purine_level);
        $this->assertFalse($jeroan->is_plant_purine);

        // Composite Pempek & Drink Kopi Susu bare-dish accounting
        $pempek = Food::find(14);
        $this->assertContains('ikan', $pempek->allergen_tags);
        $this->assertContains('cuko_pempek', $pempek->default_modifier_codes);

        $kopiSusu = Food::find(20);
        $this->assertSame('drink', $kopiSusu->food_type);
        $this->assertSame(0.0, (float) $kopiSusu->sugar_g);
        $this->assertContains('level_manis_minuman', $kopiSusu->default_modifier_codes);
    }

    public function test_15_curated_modifiers_and_9_nutrition_guidelines_are_seeded_accurately(): void
    {
        $this->assertSame(15, FoodModifier::count());

        $kecap = FoodModifier::where('code', 'kecap_manis')->firstOrFail();
        $this->assertSame('dose_stepper', $kecap->regime);
        $this->assertSame(11.0, (float) $kecap->sugar_g);
        $this->assertSame(320.0, (float) $kecap->sodium_mg);

        $saus = FoodModifier::where('code', 'saus_sambal_sachet')->firstOrFail();
        $this->assertSame(270.0, (float) $saus->sodium_mg);

        $cuko = FoodModifier::where('code', 'cuko_pempek')->firstOrFail();
        $this->assertContains('krustasea_udang_ebi', $cuko->allergen_tags);
        $this->assertArrayHasKey('cocol_tipis', $cuko->levels);

        $sweetness = FoodModifier::where('code', 'level_manis_minuman')->firstOrFail();
        $this->assertSame('sweetness_switch', $sweetness->regime);
        $this->assertSame(28.0, (float) $sweetness->levels['normal']['sugar_g']);
        $this->assertSame(14.0, (float) $sweetness->levels['less_sugar']['sugar_g']);
        $this->assertSame(0.0, (float) $sweetness->levels['tanpa_gula']['sugar_g']);

        $emping = FoodModifier::where('code', 'emping_melinjo')->firstOrFail();
        $this->assertSame('binary_zero_tolerance', $emping->regime);
        $this->assertTrue($emping->triggers_gout);

        $skm = FoodModifier::where('code', 'skm_topping')->firstOrFail();
        $this->assertSame(19.0, (float) $skm->sugar_g);

        $this->assertSame(9, NutritionGuideline::count());
        $this->assertTrue(NutritionGuideline::where('code', 'ckd_kdigo_2024')->firstOrFail()->is_locked);
        $this->assertTrue(NutritionGuideline::where('code', 'insulin_3j')->firstOrFail()->is_locked);
        $this->assertTrue(NutritionGuideline::where('code', 'allergen_perbpom')->firstOrFail()->is_locked);
        $this->assertTrue(NutritionGuideline::where('code', 'anti_kcl_hiperkalemia')->firstOrFail()->is_locked);
    }

    public function test_seeded_users_have_synced_primary_profiles_and_strictest_safe_limits(): void
    {
        $ade = User::where('email', 'ade.suliwardana@palcomtech.ac.id')->firstOrFail();
        $sultan = User::where('email', 'sultan.jamaluddin@palcomtech.ac.id')->firstOrFail();

        $this->assertSame('Sultan Jamaluddin Aziz', $sultan->name);

        $primary = $ade->primaryProfile();
        $this->assertTrue($primary->is_primary);
        $this->assertSame(65, (int) $primary->daily_protein_target);

        $logsCount = FoodLog::where('user_id', $ade->id)
            ->where('profile_id', $primary->id)
            ->whereDate('log_date', '2026-11-02')
            ->count();
        $this->assertSame(4, $logsCount);

        $daily = DailyNutrition::where('user_id', $ade->id)
            ->where('profile_id', $primary->id)
            ->whereDate('date', '2026-11-02')
            ->first();
        $this->assertNotNull($daily);
        $this->assertSame(28.5, (float) $daily->total_protein);

        // Strictest Safe Constraint Wins + CKD cap
        $limits = Profile::calculateTargetsAndLimits([
            'weight_kg' => 70,
            'height_cm' => 170,
            'age' => 60,
            'gender' => 'male',
            'activity_level' => 'light',
            'view_mode' => 'simpel_harian',
            'conditions' => ['diabetes', 'hipertensi', 'kolesterol'],
            'has_ckd' => true,
        ]);

        $this->assertSame(25.0, (float) $limits['daily_sugar_limit_g']);
        $this->assertSame(1500.0, (float) $limits['daily_sodium_limit_mg']);
        $this->assertSame(56, (int) $limits['daily_protein_target']);
    }
}
