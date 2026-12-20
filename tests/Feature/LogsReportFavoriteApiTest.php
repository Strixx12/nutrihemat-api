<?php

namespace Tests\Feature;

use App\Models\DailyNutrition;
use App\Models\FoodLog;
use App\Models\MealCheckEvent;
use App\Models\Profile;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class LogsReportFavoriteApiTest extends TestCase
{
    use RefreshDatabase;

    private User $a;

    private User $b;

    private array $tokens = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        $this->a = User::where('email', 'ade.suliwardana@palcomtech.ac.id')->firstOrFail();
        $this->b = User::where('email', 'natasya.syawalna@palcomtech.ac.id')->firstOrFail();

        $this->tokens = [
            'a' => $this->a->createToken('test-a')->plainTextToken,
            'b' => $this->b->createToken('test-b')->plainTextToken,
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
            'name' => 'Profil Keluarga',
            'relationship' => 'parent',
            'is_primary' => false,
            'view_mode' => 'simpel_harian',
            'gym_goal' => null,
            'weight_kg' => 60,
            'height_cm' => 165,
            'age' => 45,
            'gender' => 'male',
            'activity_level' => 'light',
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

    public function test_01_patch_logs_moves_profile_resyncs_daily_nutrition_and_blocks_cross_account_403(): void
    {
        $family = $this->makeProfile($this->a, ['name' => 'Ibu']);
        $primary = $this->a->primaryProfile();

        $created = $this->api('a', 'POST', '/api/v1/logs', [
            'profile_id' => $primary->id,
            'food_id' => 5, // Telur Rebus (6.5g protein)
            'serving_count' => 1.0,
            'meal_type' => 'sarapan',
            'log_date' => '2026-12-21',
        ])->assertCreated();

        $logId = $created->json('data.log_id');
        $before = FoodLog::findOrFail($logId)->getAttributes();

        // Cross-account PATCH -> 403 & DB unchanged
        $this->api('b', 'PATCH', "/api/v1/logs/{$logId}", ['serving_count' => 5.0])->assertForbidden();
        $this->assertSame($before, FoodLog::findOrFail($logId)->fresh()->getAttributes());

        // user_id dilarang -> 422
        $this->api('a', 'PATCH', "/api/v1/logs/{$logId}", ['user_id' => $this->b->id])->assertUnprocessable();

        // Owner edit porsi + pindah ke profil Ibu -> resync saldo Primary (0g) dan Ibu (13g)
        $this->api('a', 'PATCH', "/api/v1/logs/{$logId}", [
            'profile_id' => $family->id,
            'serving_count' => 2.0,
            'meal_type' => 'sahur',
        ])->assertOk()
            ->assertJsonPath('data.profile_id', $family->id)
            ->assertJsonPath('data.serving_count', 2)
            ->assertJsonPath('data.meal_type', 'sahur');

        $this->assertSame(0.0, (float) DailyNutrition::where('profile_id', $primary->id)->whereDate('date', '2026-12-21')->firstOrFail()->total_protein);
        $this->assertSame(13.0, (float) DailyNutrition::where('profile_id', $family->id)->whereDate('date', '2026-12-21')->firstOrFail()->total_protein);
    }

    public function test_02_logs_tracks_micro_swap_adoption_and_forbids_cross_account_event(): void
    {
        $check = $this->api('a', 'POST', '/api/v1/meal-check', [
            'food_id' => 2,
            'serving_count' => 1,
            'date' => '2026-12-21',
        ])->assertOk();

        $eventId = $check->json('data.meal_check_event_id');
        $this->assertNotNull($eventId);

        // User B tidak boleh menautkan event milik A -> 403
        $this->api('b', 'POST', '/api/v1/logs', [
            'food_id' => 2,
            'serving_count' => 1,
            'meal_type' => 'makan_siang',
            'log_date' => '2026-12-21',
            'meal_check_event_id' => $eventId,
            'micro_swap_adopted' => true,
        ])->assertForbidden();

        // User A mencatat dengan micro_swap_adopted -> event ter-update true
        $this->api('a', 'POST', '/api/v1/logs', [
            'food_id' => 2,
            'serving_count' => 1,
            'preparation_code' => 'setengah_bumbu',
            'meal_type' => 'makan_siang',
            'log_date' => '2026-12-21',
            'meal_check_event_id' => $eventId,
            'micro_swap_adopted' => true,
        ])->assertCreated();

        $this->assertTrue(MealCheckEvent::findOrFail($eventId)->micro_swap_adopted);
    }

    public function test_03_quick_add_gym_only_and_anti_hijau_palsu_on_comorbid_gym(): void
    {
        // Mode simpel_harian menolak Quick Add -> 422
        $this->api('b', 'POST', '/api/v1/logs', [
            'is_quick_add' => true,
            'quick_add_name' => 'Whey Isolate',
            'quick_add_type' => 'suplemen_polos',
            'quick_add_calories' => 120,
            'quick_add_protein_g' => 25,
            'meal_type' => 'camilan',
            'log_date' => '2026-12-21',
        ])->assertUnprocessable();

        $gymComorbid = $this->makeProfile($this->b, [
            'name' => 'Gym Komorbid',
            'view_mode' => 'gym',
            'gym_goal' => 'surplus',
            'conditions' => ['hipertensi'],
        ]);

        // Makanan biasa tanpa angka GGL pada Gym komorbid -> WAJIB yellow (Anti-Hijau Palsu!)
        $this->api('b', 'POST', '/api/v1/logs', [
            'profile_id' => $gymComorbid->id,
            'is_quick_add' => true,
            'quick_add_name' => 'Nasi Warteg Campur',
            'quick_add_type' => 'makanan_biasa',
            'quick_add_calories' => 500,
            'quick_add_protein_g' => 25,
            'meal_type' => 'makan_siang',
            'log_date' => '2026-12-21',
        ])->assertCreated()
            ->assertJsonPath('data.status_color', 'yellow')
            ->assertJsonPath('data.is_quick_add', true);

        // Suplemen polos -> boleh green
        $this->api('b', 'POST', '/api/v1/logs', [
            'profile_id' => $gymComorbid->id,
            'is_quick_add' => true,
            'quick_add_name' => 'Whey Isolate Polos',
            'quick_add_type' => 'suplemen_polos',
            'quick_add_calories' => 120,
            'quick_add_protein_g' => 25,
            'meal_type' => 'camilan',
            'log_date' => '2026-12-21',
        ])->assertCreated()
            ->assertJsonPath('data.status_color', 'green');
    }

    public function test_04_water_tracker_fluid_restriction_and_conditional_cards(): void
    {
        $normalProfile = $this->b->primaryProfile();
        $fluidProfile = $this->makeProfile($this->b, ['fluid_restriction' => true]);

        // Profil normal -> increment water berhasil
        $this->api('b', 'PATCH', '/api/v1/daily-nutrition/water', [
            'profile_id' => $normalProfile->id,
            'date' => '2026-12-21',
            'delta' => 2,
        ])->assertOk()->assertJsonPath('data.water_glasses', 2);

        // Profil batasan cairan -> ditolak 422 & water_tracker_visible = false
        $this->api('b', 'PATCH', '/api/v1/daily-nutrition/water', [
            'profile_id' => $fluidProfile->id,
            'date' => '2026-12-21',
            'delta' => 1,
        ])->assertUnprocessable();

        // Log lama 3 hari lalu -> needs_fresh_start_card = true
        FoodLog::create([
            'user_id' => $this->b->id,
            'profile_id' => $fluidProfile->id,
            'food_id' => 1,
            'serving_count' => 1,
            'meal_type' => 'sarapan',
            'log_date' => '2026-12-18',
        ]);

        $this->api('b', 'GET', "/api/v1/logs?profile_id={$fluidProfile->id}&date=2026-12-21")
            ->assertOk()
            ->assertJsonPath('data.cards.water_tracker_visible', false)
            ->assertJsonPath('data.cards.needs_fresh_start_card', true);
    }

    public function test_05_reports_summary_7_and_30_days_uses_logged_triggers_and_enforces_403(): void
    {
        $htProfile = $this->makeProfile($this->b, ['conditions' => ['hipertensi']]);

        // Log Mie Instan (trigger sodium_high) 2 hari & Dada Ayam (green) 1 hari
        $this->api('b', 'POST', '/api/v1/logs', [
            'profile_id' => $htProfile->id,
            'food_id' => 2,
            'serving_count' => 1,
            'meal_type' => 'makan_siang',
            'log_date' => '2026-12-20',
        ])->assertCreated();

        $this->api('b', 'POST', '/api/v1/logs', [
            'profile_id' => $htProfile->id,
            'food_id' => 2,
            'serving_count' => 1,
            'meal_type' => 'makan_siang',
            'log_date' => '2026-12-21',
        ])->assertCreated();

        $this->api('b', 'POST', '/api/v1/logs', [
            'profile_id' => $htProfile->id,
            'food_id' => 18,
            'serving_count' => 1,
            'meal_type' => 'sarapan',
            'log_date' => '2026-12-19',
        ])->assertCreated();

        $report = $this->api('b', 'GET', "/api/v1/reports/summary?profile_id={$htProfile->id}&days=7&end_date=2026-12-21")
            ->assertOk()
            ->assertJsonPath('data.title', 'Ringkasan Catatan Pola Makan Mandiri (Estimasi)')
            ->assertJsonPath('data.period_days', 7)
            ->assertJsonPath('data.logged_days', 3)
            ->assertJsonPath('data.green_days', 1)
            ->assertJsonPath('data.top_recurring_triggers.0.code', 'sodium_high');

        $this->assertStringContainsString('bukan diagnosis medis', strtolower($report->json('data.disclaimer')));

        // Cross-account -> 403
        $this->api('a', 'GET', "/api/v1/reports/summary?profile_id={$htProfile->id}")->assertForbidden();
    }

    public function test_06_favorites_crud_follows_pertemuan_4_contract_with_204_delete(): void
    {
        $profile = $this->a->primaryProfile();

        // user_id forbidden via missing -> 422
        $this->api('a', 'POST', '/api/v1/favorites', [
            'user_id' => $this->b->id,
            'profile_id' => $profile->id,
            'custom_name' => 'Ayam Bakar Langganan',
            'calorie_kcal' => 230,
            'protein_g' => 22,
        ])->assertUnprocessable()->assertJsonValidationErrors('user_id');

        $created = $this->api('a', 'POST', '/api/v1/favorites', [
            'profile_id' => $profile->id,
            'custom_name' => 'Rakit Cepat Dada Ayam Kukus',
            'base_ingredient' => 'Dada Ayam',
            'cooking_style' => 'Kukus',
            'calorie_kcal' => 160,
            'protein_g' => 24,
        ])->assertCreated()->assertJsonPath('data.custom_name', 'Rakit Cepat Dada Ayam Kukus');

        $favId = $created->json('data.id');

        // Cross-account 403
        $this->api('b', 'GET', '/api/v1/favorites')->assertOk()->assertJsonCount(0, 'data');
        $this->api('b', 'PATCH', "/api/v1/favorites/{$favId}", ['custom_name' => 'Bajakan'])->assertForbidden();
        $this->api('b', 'DELETE', "/api/v1/favorites/{$favId}")->assertForbidden();

        // Owner PATCH partial -> 200
        $this->api('a', 'PATCH', "/api/v1/favorites/{$favId}", ['custom_name' => 'Dada Ayam Kukus Favorit'])
            ->assertOk()
            ->assertJsonPath('data.custom_name', 'Dada Ayam Kukus Favorit')
            ->assertJsonPath('data.base_ingredient', 'Dada Ayam');

        // Owner DELETE -> 204 empty body
        $del = $this->api('a', 'DELETE', "/api/v1/favorites/{$favId}")->assertNoContent();
        $this->assertSame('', $del->getContent());
    }

    public function test_07_ml_recommend_filters_allergens_respects_ckd_and_avoids_kcl(): void
    {
        // Profil alergi telur: rekomendasi TIDAK BOLEH menyarankan Telur Rebus (id 5) atau Telur Dadar (id 6)
        $eggAllergy = $this->makeProfile($this->b, [
            'allergens' => ['telur'],
            'conditions' => ['asam_urat'],
        ]);

        $res = $this->api('b', 'POST', '/api/v1/ml/recommend', [
            'profile_id' => $eggAllergy->id,
            'date' => '2026-12-21',
            'max_budget_idr' => 10000,
        ])->assertOk();

        $suggestedIds = array_column($res->json('data.ml_recommendation.suggested_items'), 'food_id');
        $this->assertNotContains(5, $suggestedIds);
        $this->assertNotContains(6, $suggestedIds);
        $this->assertStringNotContainsString('kcl', strtolower((string) $res->getContent()));

        // Profil CKD: tidak mendorong surplus protein agresif
        $ckdProfile = $this->makeProfile($this->b, ['has_ckd' => true]);
        $ckdRes = $this->api('b', 'POST', '/api/v1/ml/recommend', [
            'profile_id' => $ckdProfile->id,
            'date' => '2026-12-21',
        ])->assertOk();
        $this->assertTrue((bool) $ckdRes->json('data.profile_context.has_ckd'));
    }
}
