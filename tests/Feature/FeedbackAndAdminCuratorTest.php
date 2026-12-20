<?php

namespace Tests\Feature;

use App\Models\Food;
use App\Models\NutritionGuideline;
use App\Models\Profile;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class FeedbackAndAdminCuratorTest extends TestCase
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
            'admin' => $this->admin->createToken('test-admin')->plainTextToken,
            'user' => $this->user->createToken('test-user')->plainTextToken,
        ];
    }

    private function api(string $who, string $method, string $uri, array $data = []): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeaders(['Authorization' => 'Bearer '.$this->tokens[$who]])
            ->json($method, $uri, $data);
    }

    public function test_01_three_point_micro_feedback_enforces_no_free_text_and_allergen_priority(): void
    {
        // Titik 1: Usul Menu (maks 40 char)
        $this->api('user', 'POST', '/api/v1/feedback/menu-suggestions', [
            'suggested_menu_name' => 'Tekwan Palembang Asli',
            'suggested_category' => 'lauk_protein',
        ])->assertCreated()
            ->assertJsonPath('data.feedback_type', 'menu_suggestion')
            ->assertJsonPath('data.priority', 'normal');

        // >40 karakter ditolak (anti curhat kesehatan)
        $this->api('user', 'POST', '/api/v1/feedback/menu-suggestions', [
            'suggested_menu_name' => str_repeat('KeluhanGulaDarahPanjang', 3),
        ])->assertUnprocessable();

        // Titik 2: Lapor Alergen / Gizi (100% chip, nol teks bebas; alergen_terlewat = priority high)
        $this->api('user', 'POST', '/api/v1/feedback/reports', [
            'food_id' => 14,
            'report_chip' => 'alergen_terlewat',
        ])->assertCreated()
            ->assertJsonPath('data.priority', 'high');

        $this->api('user', 'POST', '/api/v1/feedback/reports', [
            'food_id' => 14,
            'report_chip' => 'takaran_janggal',
            'notes' => 'Teks bebas harus ditolak',
        ])->assertUnprocessable();

        // Titik 3: Reaksi Saran Perbaikan (down wajib downvote_reason)
        $this->api('user', 'POST', '/api/v1/feedback/swap-reactions', [
            'reaction' => 'down',
        ])->assertUnprocessable()->assertJsonValidationErrors('downvote_reason');

        $this->api('user', 'POST', '/api/v1/feedback/swap-reactions', [
            'reaction' => 'down',
            'downvote_reason' => 'tidak_cocok_kondisi',
        ])->assertCreated()->assertJsonPath('data.downvote_reason', 'tidak_cocok_kondisi');
    }

    public function test_02_non_admin_is_rejected_with_403_across_all_admin_endpoints(): void
    {
        $this->api('user', 'GET', '/api/v1/admin/dashboard')->assertForbidden();
        $this->api('user', 'GET', '/api/v1/admin/foods')->assertForbidden();
        $this->api('user', 'GET', '/api/v1/admin/guidelines')->assertForbidden();
        $this->api('user', 'GET', '/api/v1/admin/feedbacks')->assertForbidden();
    }

    public function test_03_safety_gated_publishing_prevents_bypass_and_sodium_zero_corruption(): void
    {
        $draft = $this->api('admin', 'POST', '/api/v1/foods', [
            'food_name' => 'Sop Buntut Warung',
            'serving_unit' => 'mangkok',
            'calorie_kcal' => 360,
            'protein_g' => 24,
            'sodium_mg' => 0,
            'requires_nonzero_sodium' => true,
            'estimated_price_idr' => 28000,
            'category' => 'lauk_protein',
        ])->assertCreated()->json('data.id');

        // PATCH dilarang set curation_status=published langsung
        $this->api('admin', 'PATCH', "/api/v1/admin/foods/{$draft}", [
            'curation_status' => 'published',
        ])->assertUnprocessable();

        // Publish dengan Na=0 -> ditolak 422
        $this->api('admin', 'POST', "/api/v1/admin/foods/{$draft}/publish", [
            'source_reference_checked' => true,
            'allergen_bpom_checked' => true,
            'source_label' => 'tkpi_kemenkes',
        ])->assertUnprocessable()->assertJsonValidationErrors('sodium_mg');

        // Lengkapi natrium, tapi checklist alergen false -> 422
        $this->api('admin', 'PATCH', "/api/v1/admin/foods/{$draft}", ['sodium_mg' => 620])->assertOk();
        $this->api('admin', 'POST', "/api/v1/admin/foods/{$draft}/publish", [
            'source_reference_checked' => true,
            'allergen_bpom_checked' => false,
            'source_label' => 'tkpi_kemenkes',
        ])->assertUnprocessable();

        // Lulus penuh Safety-Gated Publishing -> 200 & tampil di user GET /foods
        $this->api('admin', 'POST', "/api/v1/admin/foods/{$draft}/publish", [
            'source_reference_checked' => true,
            'allergen_bpom_checked' => true,
            'source_label' => 'tkpi_kemenkes',
        ])->assertOk()->assertJsonPath('data.curation_status', 'published');

        $this->api('user', 'GET', "/api/v1/foods/{$draft}")->assertOk();

        // Edit item published menjadi Na=0 -> ditolak 422 (cegah korupsi live)
        $this->api('admin', 'PATCH', "/api/v1/admin/foods/{$draft}", ['sodium_mg' => 0])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('sodium_mg');

        // 1-Klik Sembunyikan Sementara -> hilang dari user, tampil di admin filter hidden
        $this->api('admin', 'PATCH', "/api/v1/admin/foods/{$draft}/hide")
            ->assertOk()
            ->assertJsonPath('data.curation_status', 'hidden');

        $this->api('user', 'GET', "/api/v1/foods/{$draft}")->assertNotFound();
        $hiddenList = $this->api('admin', 'GET', '/api/v1/admin/foods?curation_status=hidden')->assertOk();
        $this->assertContains($draft, array_column($hiddenList->json('data'), 'id'));
    }

    public function test_04_guidelines_blocks_locked_red_flags_with_403_and_syncs_profiles_on_update(): void
    {
        // Buat profil hipertensi
        $htProfile = Profile::create(array_merge([
            'user_id' => $this->user->id,
            'name' => 'Ayah Hipertensi',
            'relationship' => 'parent',
            'is_primary' => false,
            'view_mode' => 'tampilan_simpel',
            'weight_kg' => 66,
            'height_cm' => 168,
            'age' => 65,
            'gender' => 'male',
            'activity_level' => 'light',
            'conditions' => ['hipertensi'],
            'allergens' => [],
            'family_pdp_consent_at' => now(),
        ], Profile::calculateTargetsAndLimits(['weight_kg' => 66, 'height_cm' => 168, 'age' => 65, 'conditions' => ['hipertensi']])));

        $locked = NutritionGuideline::where('code', 'ckd_kdigo_2024')->firstOrFail();
        $htGuide = NutritionGuideline::where('code', 'hipertensi_dash')->firstOrFail();

        // Pedoman terkunci -> 403 Forbidden
        $this->api('admin', 'PATCH', "/api/v1/admin/guidelines/{$locked->id}", [
            'sodium_limit_mg' => 2500,
        ])->assertForbidden();

        // Pedoman non-locked -> 200 & otomatis segarkan profil hipertensi
        $this->api('admin', 'PATCH', "/api/v1/admin/guidelines/{$htGuide->id}", [
            'sodium_limit_mg' => 1400,
        ])->assertOk()->assertJsonPath('data.sodium_limit_mg', 1400);

        $this->assertSame(1400.0, (float) $htProfile->fresh()->daily_sodium_limit_mg);
    }

    public function test_05_admin_feedback_queue_actions_and_dashboard_metrics(): void
    {
        // Buat meal-check & adopsi + 3 feedback (1 normal, 1 high priority allergen, 1 alias suggestion)
        $check = $this->api('user', 'POST', '/api/v1/meal-check', ['food_id' => 2, 'serving_count' => 1])->assertOk();
        $this->api('user', 'POST', '/api/v1/logs', [
            'food_id' => 2,
            'serving_count' => 1,
            'meal_type' => 'makan_siang',
            'meal_check_event_id' => $check->json('data.meal_check_event_id'),
            'micro_swap_adopted' => true,
        ])->assertCreated();

        $sug1 = $this->api('user', 'POST', '/api/v1/feedback/menu-suggestions', [
            'suggested_menu_name' => 'Pindang Patin Palembang',
            'suggested_category' => 'lauk_protein',
        ])->assertCreated()->json('data.id');

        $sug2 = $this->api('user', 'POST', '/api/v1/feedback/menu-suggestions', [
            'suggested_menu_name' => 'Pempek Adaan',
            'suggested_category' => 'camilan',
        ])->assertCreated()->json('data.id');

        $repHigh = $this->api('user', 'POST', '/api/v1/feedback/reports', [
            'food_id' => 14,
            'report_chip' => 'alergen_terlewat',
        ])->assertCreated()->json('data.id');

        // Queue menempatkan priority high paling atas
        $queue = $this->api('admin', 'GET', '/api/v1/admin/feedbacks')->assertOk();
        $this->assertSame($repHigh, $queue->json('data.0.id'));
        $this->assertSame('high', $queue->json('data.0.priority'));

        // Dashboard metrics
        $dash = $this->api('admin', 'GET', '/api/v1/admin/dashboard')->assertOk();
        $this->assertGreaterThanOrEqual(1, $dash->json('data.pending_feedback_badges.high_priority_allergen_reports'));
        $this->assertGreaterThanOrEqual(2, $dash->json('data.pending_feedback_badges.open_menu_suggestions'));
        $this->assertSame(100, (int) $dash->json('data.micro_swap_adoption_rate_pct'));

        // Aksi 1: hide_food pada laporan alergen -> food 14 jadi hidden
        $this->api('admin', 'PATCH', "/api/v1/admin/feedbacks/{$repHigh}", [
            'admin_action' => 'hide_food',
        ])->assertOk()->assertJsonPath('data.status', 'resolved');
        $this->assertSame('hidden', Food::findOrFail(14)->curation_status);

        // Aksi 2: create_draft pada usulan menu -> buat baris draft baru di foods
        $resDraft = $this->api('admin', 'PATCH', "/api/v1/admin/feedbacks/{$sug1}", [
            'admin_action' => 'create_draft',
        ])->assertOk()->assertJsonPath('data.status', 'resolved');
        $newFoodId = $resDraft->json('data.resolved_food_id');
        $this->assertNotNull($newFoodId);
        $this->assertDatabaseHas('foods', [
            'id' => $newFoodId,
            'food_name' => 'Pindang Patin Palembang',
            'curation_status' => 'draft',
        ]);

        // Aksi 3: add_alias -> tambah ke aliases food 14
        $this->api('admin', 'PATCH', "/api/v1/admin/feedbacks/{$sug2}", [
            'admin_action' => 'add_alias',
            'resolved_food_id' => 14,
        ])->assertOk()->assertJsonPath('data.status', 'resolved');
        $this->assertContains('Pempek Adaan', Food::findOrFail(14)->aliases);
    }
}
