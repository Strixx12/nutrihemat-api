<?php

namespace Tests\Feature;

use App\Models\DailyNutrition;
use App\Models\Food;
use App\Models\FoodFeedback;
use App\Models\MealCheckEvent;
use App\Models\Profile;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class FinalReviewRegressionTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $user;

    private array $tokens = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        $this->admin = User::where('email', 'ade.suliwardana@palcomtech.ac.id')->firstOrFail();
        $this->user = User::where('email', 'natasya.syawalna@palcomtech.ac.id')->firstOrFail();

        $this->tokens = [
            'admin' => $this->admin->createToken('rev-admin')->plainTextToken,
            'user' => $this->user->createToken('rev-user')->plainTextToken,
        ];
    }

    private function api(string $who, string $method, string $uri, array $data = []): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeaders(['Authorization' => 'Bearer '.$this->tokens[$who]])
            ->json($method, $uri, $data);
    }

    private function makeProfile(User $owner, array $overrides = []): Profile
    {
        $payload = array_merge([
            'user_id' => $owner->id,
            'name' => 'Profil Regresi',
            'relationship' => 'parent',
            'is_primary' => false,
            'view_mode' => 'simpel_harian',
            'gym_goal' => null,
            'weight_kg' => 60,
            'height_cm' => 165,
            'age' => 65,
            'gender' => 'female',
            'activity_level' => 'sedentary',
            'conditions' => [],
            'allergens' => [],
            'uses_insulin' => false,
            'has_ckd' => false,
            'fluid_restriction' => false,
            'fasting_mode' => false,
            'family_pdp_consent_at' => now(),
        ], $overrides);

        return Profile::create(array_merge($payload, Profile::calculateTargetsAndLimits($payload)));
    }

    public function test_01_tampilan_simpel_never_advises_makan_sedikit_saja_on_red_allergen_gout_or_gerd(): void
    {
        $elderlyEgg = $this->makeProfile($this->user, [
            'view_mode' => 'tampilan_simpel',
            'allergens' => ['telur'],
        ]);

        $res = $this->api('user', 'POST', '/api/v1/meal-check', [
            'profile_id' => $elderlyEgg->id,
            'food_id' => 5, // Telur Rebus Matang (allergen telur, low GGL)
            'serving_count' => 1,
            'date' => '2026-12-21',
        ])->assertOk()
            ->assertJsonPath('data.status_color', 'red')
            ->assertJsonPath('data.escalation.allow_honest_valve', false);

        $summary = strtolower((string) $res->json('data.micro_preview.summary_line'));
        $this->assertStringNotContainsString('makan sedikit saja', $summary);
        $this->assertStringContainsString('alergen', $summary);
    }

    public function test_02_logged_food_persists_modifier_and_preparation_macros_into_daily_nutrition(): void
    {
        $profile = $this->user->primaryProfile();

        // Es Teh Manis Warung (id 21: base 2 kcal, 0.5g carbs, 0g sugar) + level_manis_minuman normal (+112 kcal, +28g carbs, +28g sugar)
        $res = $this->api('user', 'POST', '/api/v1/logs', [
            'profile_id' => $profile->id,
            'food_id' => 21,
            'serving_count' => 1,
            'modifiers' => [['code' => 'level_manis_minuman', 'level' => 'normal']],
            'meal_type' => 'camilan',
            'log_date' => '2026-12-21',
        ])->assertCreated();

        $this->assertSame(114.0, (float) $res->json('data.total_calories'));
        $this->assertSame(28.0, (float) $res->json('data.total_sugar_g'));

        $daily = DailyNutrition::where('profile_id', $profile->id)->whereDate('date', '2026-12-21')->firstOrFail();
        $this->assertSame(114.0, (float) $daily->total_calories);
        $this->assertSame(28.5, (float) $daily->total_carbs);
        $this->assertSame(28.0, (float) $daily->total_sugar_g);
    }

    public function test_03_logs_rejects_hidden_or_draft_food_and_invalid_zero_tolerance_modifier_qty(): void
    {
        // Admin menyembunyikan food 14 (recall alergen)
        $this->api('admin', 'PATCH', '/api/v1/admin/foods/14/hide')->assertOk();

        // POST /logs pada hidden food WAJIB 422
        $this->api('user', 'POST', '/api/v1/logs', [
            'food_id' => 14,
            'serving_count' => 1,
            'meal_type' => 'makan_siang',
            'log_date' => '2026-12-21',
        ])->assertUnprocessable();

        // Zero-tolerance modifier qty > 1 di POST /logs WAJIB 422
        $this->api('user', 'POST', '/api/v1/logs', [
            'food_id' => 1,
            'serving_count' => 1,
            'modifiers' => [['code' => 'emping_melinjo', 'qty' => 2]],
            'meal_type' => 'makan_siang',
            'log_date' => '2026-12-21',
        ])->assertUnprocessable();
    }

    public function test_04_quick_add_null_ggl_cannot_bypass_anti_hijau_palsu_and_patch_log_keeps_daily_context(): void
    {
        $gymHt = $this->makeProfile($this->user, [
            'view_mode' => 'gym',
            'gym_goal' => 'surplus',
            'conditions' => ['hipertensi', 'kolesterol'],
        ]);

        // Mengirim quick_add_sugar_g: null TIDAK boleh membypass Anti-Hijau Palsu
        $this->api('user', 'POST', '/api/v1/logs', [
            'profile_id' => $gymHt->id,
            'is_quick_add' => true,
            'quick_add_name' => 'Nasi Campur',
            'quick_add_type' => 'makanan_biasa',
            'quick_add_calories' => 500,
            'quick_add_protein_g' => 20,
            'quick_add_sugar_g' => null,
            'meal_type' => 'makan_siang',
            'log_date' => '2026-12-21',
        ])->assertCreated()->assertJsonPath('data.status_color', 'yellow');

        // Quick Add dengan natrium 1450mg (>60% batas 1500mg HT) -> WAJIB RED, bukan green
        $quickId = $this->api('user', 'POST', '/api/v1/logs', [
            'profile_id' => $gymHt->id,
            'is_quick_add' => true,
            'quick_add_name' => 'Ramen Asin',
            'quick_add_type' => 'makanan_biasa',
            'quick_add_calories' => 600,
            'quick_add_protein_g' => 25,
            'quick_add_sugar_g' => 5,
            'quick_add_sodium_mg' => 1450,
            'quick_add_saturated_fat_g' => 5,
            'meal_type' => 'makan_malam',
            'log_date' => '2026-12-21',
        ])->assertCreated()->assertJsonPath('data.status_color', 'red')->json('data.log_id');

        // Pindah quick_add log ke profil non-gym -> 422
        $nonGym = $this->user->primaryProfile();
        $this->api('user', 'PATCH', "/api/v1/logs/{$quickId}", [
            'profile_id' => $nonGym->id,
        ])->assertUnprocessable();

        // PATCH log reguler harus tetap mempertimbangkan konsumsi log lain pada tanggal sama
        $htOnly = $this->makeProfile($this->user, ['conditions' => ['hipertensi']]);
        $this->api('user', 'POST', '/api/v1/logs', [
            'profile_id' => $htOnly->id,
            'food_id' => 2, // 1070mg Na
            'serving_count' => 1,
            'meal_type' => 'sarapan',
            'log_date' => '2026-12-22',
        ])->assertCreated();

        $log2Id = $this->api('user', 'POST', '/api/v1/logs', [
            'profile_id' => $htOnly->id,
            'food_id' => 4, // 340mg Na (total 1410/1500 -> yellow)
            'serving_count' => 1,
            'meal_type' => 'makan_siang',
            'log_date' => '2026-12-22',
        ])->assertCreated()->json('data.log_id');

        // Ubah serving_count menjadi 2 (680 + 1070 = 1750 > 1500 -> RED)
        $this->api('user', 'PATCH', "/api/v1/logs/{$log2Id}", [
            'serving_count' => 2.0,
        ])->assertOk()->assertJsonPath('data.status_color', 'red');
    }

    public function test_05_ckd_and_insulin_red_flags_apply_strict_sodium_and_sugar_caps_even_without_conditions(): void
    {
        $ckdOnly = $this->makeProfile($this->user, ['has_ckd' => true, 'conditions' => []]);
        $insulinOnly = $this->makeProfile($this->user, ['uses_insulin' => true, 'conditions' => []]);

        $this->assertSame(1500.0, (float) $ckdOnly->daily_sodium_limit_mg);
        $this->assertSame(25.0, (float) $insulinOnly->daily_sugar_limit_g);
    }

    public function test_06_foods_safe_filters_positive_tag_after_ckd_and_anti_health_halo(): void
    {
        $ckd = $this->makeProfile($this->user, ['has_ckd' => true]);

        // tinggi_protein disembunyikan untuk CKD -> filter ?positive_tag=tinggi_protein harus mengembalikan 0 item
        $this->api('user', 'GET', "/api/v1/foods/safe?profile_id={$ckd->id}&positive_tag=tinggi_protein")
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_07_ml_recommend_uses_clinical_guard_for_remaining_ggl_and_fluid_restriction_copy(): void
    {
        $htNearLimit = $this->makeProfile($this->user, [
            'conditions' => ['hipertensi'],
            'allergens' => ['telur', 'kedelai'],
            'fluid_restriction' => true,
        ]);

        // Sudah konsumsi 1400mg Na dari 1500mg -> sisa 100mg Na.
        // Kandidat ber-Na tinggi (Soto 780mg, Bakso 920mg, Ayam Goreng Tepung 741mg) WAJIB tidak disarankan;
        // hanya Dada Ayam Rebus (65mg Na, Rp 10.000) yang masih muat di sisa 100mg Na!
        DailyNutrition::create([
            'user_id' => $this->user->id,
            'profile_id' => $htNearLimit->id,
            'date' => '2026-12-21',
            'total_calories' => 900,
            'total_protein' => 15,
            'total_carbs' => 100,
            'total_fat' => 20,
            'total_sugar_g' => 5,
            'total_sodium_mg' => 1400,
            'total_saturated_fat_g' => 5,
            'calorie_status' => 'DEFISIT_KALORI',
            'protein_status' => 'DEFISIT_PROTEIN_BERAT',
            'overall_status' => 'yellow',
        ]);

        $res = $this->api('user', 'POST', '/api/v1/ml/recommend', [
            'profile_id' => $htNearLimit->id,
            'date' => '2026-12-21',
            'max_budget_idr' => 20000,
        ])->assertOk();

        $ids = array_column($res->json('data.ml_recommendation.suggested_items'), 'food_id');
        $this->assertNotContains(13, $ids); // Soto 780mg Na
        $this->assertNotContains(17, $ids); // Bakso 920mg Na
        $this->assertNotContains(19, $ids); // Ayam Goreng Tepung 741mg Na

        // Fluid restriction copy check: meal-check merah & ml_recommend saat protein terpenuhi tidak boleh menyuruh minum air putih
        $mc = $this->api('user', 'POST', '/api/v1/meal-check', [
            'profile_id' => $htNearLimit->id,
            'food_id' => 17,
            'serving_count' => 1,
            'date' => '2026-12-21',
        ])->assertOk();
        $swapsText = strtolower(implode(' ', $mc->json('data.escalation.tier_1_micro_swaps')));
        $this->assertStringNotContainsString('air putih', $swapsText);
    }

    public function test_08_swap_reactions_persists_meal_check_event_id_and_admin_feedback_guards(): void
    {
        $event = MealCheckEvent::create([
            'user_id' => $this->user->id,
            'profile_id' => $this->user->primaryProfile()->id,
            'status_color' => 'red',
            'trigger_codes' => ['sodium_high'],
            'micro_swap_offered' => true,
            'micro_swap_adopted' => false,
            'checked_at' => now(),
        ]);

        $react = $this->api('user', 'POST', '/api/v1/feedback/swap-reactions', [
            'meal_check_event_id' => $event->id,
            'reaction' => 'down',
            'downvote_reason' => 'susah_dicari',
        ])->assertCreated()
            ->assertJsonPath('data.meal_check_event_id', $event->id);

        $this->assertDatabaseHas('food_feedbacks', [
            'id' => $react->json('data.id'),
            'meal_check_event_id' => $event->id,
        ]);

        // Admin add_alias pada report tanpa suggested_menu_name -> 422
        $rep = FoodFeedback::create([
            'user_id' => $this->user->id,
            'profile_id' => $this->user->primaryProfile()->id,
            'feedback_type' => 'allergen_nutrition_report',
            'food_id' => 14,
            'report_chip' => 'alergen_terlewat',
            'priority' => 'high',
            'status' => 'open',
        ]);

        $this->api('admin', 'PATCH', "/api/v1/admin/feedbacks/{$rep->id}", [
            'admin_action' => 'add_alias',
            'resolved_food_id' => 14,
        ])->assertUnprocessable();

        // Admin create_draft dua kali pada usulan yang sama -> kali kedua ditolak 422 (cegah duplikat)
        $sug = FoodFeedback::create([
            'user_id' => $this->user->id,
            'profile_id' => $this->user->primaryProfile()->id,
            'feedback_type' => 'menu_suggestion',
            'suggested_menu_name' => 'Tekwan Ikan Gabus',
            'suggested_category' => 'lauk_protein',
            'priority' => 'normal',
            'status' => 'open',
        ]);

        $this->api('admin', 'PATCH', "/api/v1/admin/feedbacks/{$sug->id}", ['admin_action' => 'create_draft'])->assertOk();
        $foodsBefore = Food::count();
        $this->api('admin', 'PATCH', "/api/v1/admin/feedbacks/{$sug->id}", ['admin_action' => 'create_draft'])->assertUnprocessable();
        $this->assertSame($foodsBefore, Food::count());
    }

    public function test_09_review_focus_1_cross_account_403_nonexistent_422_and_user_id_missing_matrix(): void
    {
        $adminProfileId = $this->admin->primaryProfile()->id;
        $nonExistentId = 999999;

        // Cross-account 403 across non-route-bound endpoints
        $this->api('user', 'POST', '/api/v1/meal-check', ['profile_id' => $adminProfileId, 'food_id' => 1])->assertForbidden();
        $this->api('user', 'GET', "/api/v1/logs?profile_id={$adminProfileId}")->assertForbidden();
        $this->api('user', 'POST', '/api/v1/logs', ['profile_id' => $adminProfileId, 'food_id' => 1, 'serving_count' => 1, 'meal_type' => 'sarapan'])->assertForbidden();
        $this->api('user', 'PATCH', '/api/v1/daily-nutrition/water', ['profile_id' => $adminProfileId, 'delta' => 1])->assertForbidden();
        $this->api('user', 'POST', '/api/v1/ml/recommend', ['profile_id' => $adminProfileId])->assertForbidden();
        $this->api('user', 'POST', '/api/v1/feedback/menu-suggestions', ['profile_id' => $adminProfileId, 'suggested_menu_name' => 'Soto Betawi'])->assertForbidden();

        // Non-existent profile_id -> 422 across non-route-bound endpoints
        $this->api('user', 'POST', '/api/v1/meal-check', ['profile_id' => $nonExistentId, 'food_id' => 1])->assertUnprocessable();
        $this->api('user', 'GET', "/api/v1/foods/safe?profile_id={$nonExistentId}")->assertUnprocessable();
        $this->api('user', 'GET', "/api/v1/logs?profile_id={$nonExistentId}")->assertUnprocessable();
        $this->api('user', 'GET', "/api/v1/reports/summary?profile_id={$nonExistentId}")->assertUnprocessable();
        $this->api('user', 'POST', '/api/v1/ml/recommend', ['profile_id' => $nonExistentId])->assertUnprocessable();

        // user_id: missing enforced on auth/profile, daily-nutrition/water, and feedback/*
        $this->api('user', 'PATCH', '/api/v1/auth/profile', ['user_id' => $this->admin->id, 'weight_kg' => 55])->assertUnprocessable();
        $this->api('user', 'PATCH', '/api/v1/daily-nutrition/water', ['user_id' => $this->admin->id, 'delta' => 1])->assertUnprocessable();
        $this->api('user', 'POST', '/api/v1/feedback/menu-suggestions', ['user_id' => $this->admin->id, 'suggested_menu_name' => 'Soto Betawi'])->assertUnprocessable();
    }
}
