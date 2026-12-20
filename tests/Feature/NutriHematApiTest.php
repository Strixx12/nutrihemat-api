<?php

namespace Tests\Feature;

use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NutriHematApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_login_returns_sanctum_token_and_user_profile(): void
    {
        $response = $this->postJson('/api/v1/auth/login', [
            'email' => 'ade.suliwardana@palcomtech.ac.id',
            'password' => 'Rahasia123!',
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Login berhasil')
            ->assertJsonPath('data.user.email', 'ade.suliwardana@palcomtech.ac.id')
            ->assertJsonPath('data.user.daily_protein_target', 65)
            ->assertJsonPath('data.token_type', 'Bearer');

        $this->assertNotEmpty($response->json('data.token'));
    }

    public function test_register_calculates_nutrition_targets_automatically(): void
    {
        $response = $this->postJson('/api/v1/auth/register', [
            'name' => 'Mahasiswa Kos Baru',
            'email' => 'mahasiswa.kos@palcomtech.ac.id',
            'password' => 'Rahasia123!',
            'weight_kg' => 60,
            'height_cm' => 168,
            'age' => 20,
            'gender' => 'male',
            'activity_level' => 'moderate',
        ]);

        $response->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.user.daily_protein_target', 60);
    }

    public function test_protected_endpoint_without_token_returns_401(): void
    {
        $this->getJson('/api/v1/foods')
            ->assertUnauthorized()
            ->assertJsonPath('success', false);
    }

    public function test_foods_catalog_detail_and_404_not_found(): void
    {
        $token = $this->loginToken('ade.suliwardana@palcomtech.ac.id');

        // List & search
        $this->withToken($token)
            ->getJson('/api/v1/foods?search=Tempe')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(2, 'data');

        // Detail valid
        $this->withToken($token)
            ->getJson('/api/v1/foods/12')
            ->assertOk()
            ->assertJsonPath('data.food_name', 'Tempe Goreng Tepung');

        // Detail 404 (tanpa stack trace saat APP_DEBUG=false)
        config(['app.debug' => false]);
        $this->asToken($token)
            ->getJson('/api/v1/foods/9999')
            ->assertNotFound()
            ->assertJsonPath('success', false)
            ->assertJsonMissingPath('exception');
    }

    public function test_food_validation_422_and_role_authorization(): void
    {
        $adminToken = $this->loginToken('ade.suliwardana@palcomtech.ac.id');
        $userToken = $this->loginToken('natasya.syawalna@palcomtech.ac.id');

        // User biasa ditolak 403
        $this->asToken($userToken)
            ->postJson('/api/v1/foods', [
                'food_name' => 'Susu Kedelai',
                'calorie_kcal' => 110,
                'estimated_price_idr' => 3000,
            ])
            ->assertForbidden()
            ->assertJsonPath('success', false);

        // Admin kirim data tidak valid -> 422 sesuai Contoh 4 rancangan
        $this->asToken($adminToken)
            ->postJson('/api/v1/foods', [
                'food_name' => '',
                'calorie_kcal' => -50,
                'estimated_price_idr' => 'gratis',
            ])
            ->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Validasi data gagal')
            ->assertJsonValidationErrors(['food_name', 'calorie_kcal', 'estimated_price_idr']);
    }

    public function test_create_read_and_delete_food_logs(): void
    {
        $token = $this->loginToken('ade.suliwardana@palcomtech.ac.id');

        $create = $this->withToken($token)
            ->postJson('/api/v1/logs', [
                'food_id' => 12,
                'serving_count' => 2.0,
                'meal_type' => 'makan_siang',
                'log_date' => '2026-11-30',
            ]);

        $create->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Catatan konsumsi berhasil ditambahkan')
            ->assertJsonPath('data.food_name', 'Tempe Goreng Tepung')
            ->assertJsonPath('data.unit', 'potong')
            ->assertJsonPath('data.total_calories', 240)
            ->assertJsonPath('data.total_protein_g', 14)
            ->assertJsonPath('data.total_estimated_cost', 3000);

        $logId = $create->json('data.log_id');

        $this->withToken($token)
            ->getJson('/api/v1/logs?date=2026-11-30')
            ->assertOk()
            ->assertJsonPath('data.daily_nutrition.total_protein_g', 14);

        $this->withToken($token)
            ->deleteJson("/api/v1/logs/{$logId}")
            ->assertOk()
            ->assertJsonPath('success', true);
    }

    public function test_ml_recommendation_matches_design_contract(): void
    {
        $token = $this->loginToken('ade.suliwardana@palcomtech.ac.id');

        $response = $this->withToken($token)
            ->postJson('/api/v1/ml/recommend', [
                'date' => '2026-11-02',
            ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Analisis Machine Learning berhasil diproses')
            ->assertJsonPath('data.daily_summary.current_protein_g', 28.5)
            ->assertJsonPath('data.daily_summary.target_protein_g', 65)
            ->assertJsonPath('data.daily_summary.deficit_protein_g', 36.5)
            ->assertJsonPath('data.status_gizi', 'DEFISIT_PROTEIN_SEDANG')
            ->assertJsonPath('data.ml_recommendation.suggested_items.0.food_id', 5)
            ->assertJsonPath('data.ml_recommendation.suggested_items.1.food_id', 8)
            ->assertJsonPath('data.ml_recommendation.total_additional_budget_idr', 4500);
    }

    private function asToken(string $token): self
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token);
    }

    private function loginToken(string $email): string
    {
        $this->app['auth']->forgetGuards();

        $res = $this->postJson('/api/v1/auth/login', [
            'email' => $email,
            'password' => 'Rahasia123!',
        ]);

        return (string) $res->json('data.token');
    }
}
