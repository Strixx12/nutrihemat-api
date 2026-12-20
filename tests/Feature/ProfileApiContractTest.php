<?php

namespace Tests\Feature;

use App\Models\DailyNutrition;
use App\Models\FoodFeedback;
use App\Models\FoodLog;
use App\Models\Profile;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class ProfileApiContractTest extends TestCase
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

    private function validFamilyPayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Ibu Kartini',
            'relationship' => 'parent',
            'view_mode' => 'tampilan_simpel',
            'weight_kg' => 58,
            'height_cm' => 155,
            'age' => 68,
            'gender' => 'female',
            'activity_level' => 'sedentary',
            'conditions' => ['diabetes', 'hipertensi'],
            'allergens' => ['krustasea_udang_ebi'],
            'uses_insulin' => true,
            'fluid_restriction' => true,
            'family_pdp_consent' => true,
        ], $overrides);
    }

    public function test_01_profiles_list_without_token_returns_401(): void
    {
        $this->getJson('/api/v1/profiles')
            ->assertUnauthorized()
            ->assertJsonPath('success', false);
    }

    public function test_02_create_family_profile_assigns_owner_and_strictest_safe_limits(): void
    {
        $res = $this->api('a', 'POST', '/api/v1/profiles', $this->validFamilyPayload())
            ->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.name', 'Ibu Kartini')
            ->assertJsonPath('data.is_primary', false)
            ->assertJsonPath('data.daily_sugar_limit_g', 25)
            ->assertJsonPath('data.daily_sodium_limit_mg', 1500);

        $this->assertArrayNotHasKey('user_id', $res->json('data'));
        $this->assertDatabaseHas('profiles', [
            'id' => $res->json('data.id'),
            'user_id' => $this->a->id,
            'name' => 'Ibu Kartini',
        ]);
    }

    public function test_03_family_profile_requires_uu_pdp_consent_and_forbids_user_id_spoofing(): void
    {
        $beforeCount = Profile::count();

        // Tanpa persetujuan UU PDP keluarga -> 422
        $this->api('a', 'POST', '/api/v1/profiles', $this->validFamilyPayload(['family_pdp_consent' => false]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('family_pdp_consent');

        // Key user_id dilarang bahkan jika null/kosong/array (standar Pertemuan 4 `missing`)
        foreach ([$this->b->id, null, '', []] as $forged) {
            $this->api('a', 'POST', '/api/v1/profiles', $this->validFamilyPayload(['user_id' => $forged]))
                ->assertUnprocessable()
                ->assertJsonValidationErrors('user_id');
        }

        $this->assertSame($beforeCount, Profile::count());
    }

    public function test_04_account_enforces_max_4_profiles_limit(): void
    {
        // Account A sudah punya 1 primary; tambah 3 anggota keluarga (total 4)
        $this->api('a', 'POST', '/api/v1/profiles', $this->validFamilyPayload(['name' => 'Ibu']))->assertCreated();
        $this->api('a', 'POST', '/api/v1/profiles', $this->validFamilyPayload(['name' => 'Ayah']))->assertCreated();
        $this->api('a', 'POST', '/api/v1/profiles', $this->validFamilyPayload(['name' => 'Adik']))->assertCreated();

        // Profil ke-5 wajib ditolak 422
        $this->api('a', 'POST', '/api/v1/profiles', $this->validFamilyPayload(['name' => 'Paman']))
            ->assertUnprocessable();
    }

    public function test_05_cross_account_isolation_list_detail_patch_and_delete_return_403(): void
    {
        $created = $this->api('a', 'POST', '/api/v1/profiles', $this->validFamilyPayload())->assertCreated();
        $aFamilyId = $created->json('data.id');
        $before = Profile::findOrFail($aFamilyId)->getAttributes();

        // List akun B hanya berisi profil milik B
        $bList = $this->api('b', 'GET', '/api/v1/profiles')->assertOk();
        $this->assertNotContains($aFamilyId, array_column($bList->json('data'), 'id'));

        // Akses silang GET / PATCH / DELETE -> 403 tanpa mutasi
        $this->api('b', 'GET', "/api/v1/profiles/{$aFamilyId}")->assertForbidden();
        $this->api('b', 'PATCH', "/api/v1/profiles/{$aFamilyId}", ['name' => 'Dibajak B'])->assertForbidden();
        $this->api('b', 'DELETE', "/api/v1/profiles/{$aFamilyId}")->assertForbidden();

        $this->assertSame($before, Profile::findOrFail($aFamilyId)->fresh()->getAttributes());
    }

    public function test_06_patch_partial_noop_validation_and_clean_404_without_stack_trace(): void
    {
        $familyId = $this->api('a', 'POST', '/api/v1/profiles', $this->validFamilyPayload())->assertCreated()->json('data.id');

        // PATCH parsial mempertahankan field lain
        $this->api('a', 'PATCH', "/api/v1/profiles/{$familyId}", ['name' => 'Ibu Kartini Updated'])
            ->assertOk()
            ->assertJsonPath('data.name', 'Ibu Kartini Updated')
            ->assertJsonPath('data.relationship', 'parent');

        // PATCH {} diterima sebagai no-op
        $this->api('a', 'PATCH', "/api/v1/profiles/{$familyId}", [])
            ->assertOk()
            ->assertJsonPath('data.name', 'Ibu Kartini Updated');

        // Field terkirim null & user_id ditolak 422
        $this->api('a', 'PATCH', "/api/v1/profiles/{$familyId}", ['name' => null])->assertUnprocessable();
        $this->api('a', 'PATCH', "/api/v1/profiles/{$familyId}", ['user_id' => null])->assertUnprocessable();

        // 404 bersih tanpa stack trace saat APP_DEBUG=false
        config(['app.debug' => false]);
        $this->api('a', 'GET', '/api/v1/profiles/999999')
            ->assertNotFound()
            ->assertJsonMissingPath('exception');
    }

    public function test_07_delete_family_profile_returns_204_cascades_health_data_and_preserves_anonymized_feedback(): void
    {
        $familyId = $this->api('a', 'POST', '/api/v1/profiles', $this->validFamilyPayload())->assertCreated()->json('data.id');

        FoodLog::create([
            'user_id' => $this->a->id,
            'profile_id' => $familyId,
            'food_id' => 1,
            'serving_count' => 1.0,
            'meal_type' => 'sarapan',
            'log_date' => '2026-12-20',
        ]);
        DailyNutrition::create([
            'user_id' => $this->a->id,
            'profile_id' => $familyId,
            'date' => '2026-12-20',
            'total_calories' => 204,
            'total_protein' => 4,
            'total_carbs' => 44.5,
            'total_fat' => 0.4,
            'calorie_status' => 'DEFISIT_KALORI',
            'protein_status' => 'DEFISIT_PROTEIN_BERAT',
        ]);
        $feedback = FoodFeedback::create([
            'user_id' => $this->a->id,
            'profile_id' => $familyId,
            'feedback_type' => 'allergen_nutrition_report',
            'food_id' => 14,
            'report_chip' => 'alergen_terlewat',
            'priority' => 'high',
            'status' => 'open',
        ]);

        // Primary profile tidak boleh dihapus
        $primaryId = $this->a->primaryProfile()->id;
        $this->api('a', 'DELETE', "/api/v1/profiles/{$primaryId}")->assertUnprocessable();

        // Hapus family profile -> 204 tanpa body
        $del = $this->api('a', 'DELETE', "/api/v1/profiles/{$familyId}")->assertNoContent();
        $this->assertSame('', $del->getContent());

        // GET sesudahnya -> 404, data kesehatan cascade-deleted, feedback teranonimkan tetap ada
        $this->api('a', 'GET', "/api/v1/profiles/{$familyId}")->assertNotFound();
        $this->assertDatabaseMissing('food_logs', ['profile_id' => $familyId]);
        $this->assertDatabaseMissing('daily_nutrition', ['profile_id' => $familyId]);
        $this->assertDatabaseHas('food_feedbacks', ['id' => $feedback->id, 'profile_id' => null]);
    }

    public function test_08_two_way_sync_ckd_cap_precedence_and_gym_manual_guardrails(): void
    {
        $primary = $this->a->primaryProfile();

        // Aktifkan CKD di Primary Profile -> cap 0.8 g/kgBB (70 * 0.8 = 56g) & sync ke users
        $this->api('a', 'PATCH', "/api/v1/profiles/{$primary->id}", [
            'weight_kg' => 70,
            'has_ckd' => true,
        ])->assertOk()->assertJsonPath('data.daily_protein_target', 56);

        $this->assertSame(56, $this->a->fresh()->daily_protein_target);

        // Legacy PUT /api/v1/auth/profile update BB=80 tetap tunduk pada CKD cap (64g, bukan 80g!)
        $this->api('a', 'PUT', '/api/v1/auth/profile', ['weight_kg' => 80])
            ->assertOk()
            ->assertJsonPath('data.daily_protein_target', 64);

        $this->assertSame(64, $primary->fresh()->daily_protein_target);

        // Mode Gym: manual_calorie_target out-of-range & manual_protein_target melampaui CKD cap -> 422
        $this->api('a', 'PATCH', "/api/v1/profiles/{$primary->id}", [
            'view_mode' => 'gym',
            'gym_goal' => 'surplus',
            'manual_calorie_target' => 6000,
        ])->assertUnprocessable();

        $this->api('a', 'PATCH', "/api/v1/profiles/{$primary->id}", [
            'view_mode' => 'gym',
            'gym_goal' => 'surplus',
            'manual_protein_target' => 100,
        ])->assertUnprocessable();

        // Matikan CKD lalu pakai surplus Gym -> 1.8 * 80 = 144g protein
        $this->api('a', 'PATCH', "/api/v1/profiles/{$primary->id}", [
            'has_ckd' => false,
            'view_mode' => 'gym',
            'gym_goal' => 'surplus',
            'manual_calorie_target' => null,
            'manual_protein_target' => null,
        ])->assertOk()->assertJsonPath('data.daily_protein_target', 144);
    }

    public function test_09_login_and_register_expose_primary_profile_metadata(): void
    {
        $reg = $this->postJson('/api/v1/auth/register', [
            'name' => 'Pengguna Baru v2',
            'email' => 'baru.v2@palcomtech.ac.id',
            'password' => 'Rahasia123!',
            'weight_kg' => 62,
            'height_cm' => 168,
            'view_mode' => 'simpel_harian',
            'conditions' => ['hipertensi'],
            'allergens' => ['kacang_tanah'],
            'non_samd_consent' => true,
            'pdp_consent' => true,
        ])->assertCreated();

        $this->assertNotNull($reg->json('data.primary_profile_id'));
        $this->assertSame(1, $reg->json('data.profiles_count'));

        $profile = Profile::findOrFail($reg->json('data.primary_profile_id'));
        $this->assertSame(1500.0, (float) $profile->daily_sodium_limit_mg);
        $this->assertContains('kacang_tanah', $profile->allergens);
    }
}
