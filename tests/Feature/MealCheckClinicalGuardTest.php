<?php

namespace Tests\Feature;

use App\Models\DailyNutrition;
use App\Models\Profile;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class MealCheckClinicalGuardTest extends TestCase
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

    private function makeProfile(User $owner, array $overrides = []): Profile
    {
        $payload = array_merge([
            'user_id' => $owner->id,
            'name' => 'Profil Uji',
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

    public function test_01_two_layer_ggl_and_strictest_safe_wins_with_kecap_manis_dose_stepper(): void
    {
        $dmProfile = $this->makeProfile($this->user, ['conditions' => ['diabetes', 'hipertensi']]);
        $generalProfile = $this->user->primaryProfile();

        // Nasi Putih + 2 sdm Kecap Manis (22g gula, 640mg Na)
        $payload = [
            'items' => [[
                'food_id' => 1,
                'serving_count' => 1,
                'modifiers' => [['code' => 'kecap_manis', 'qty' => 2]],
            ]],
            'date' => '2026-12-21',
        ];

        // Pada profil DM (batas 25g, >60% sesi = 15g) -> RED + safe_max_steps_today hint
        $dmRes = $this->api('user', 'POST', '/api/v1/meal-check', array_merge($payload, ['profile_id' => $dmProfile->id]))
            ->assertOk()
            ->assertJsonPath('data.status_color', 'red')
            ->assertJsonPath('data.limits.daily_sugar_limit_g', 25)
            ->assertJsonPath('data.limits.daily_sodium_limit_mg', 1500);

        $this->assertNotEmpty($dmRes->json('data.modifier_safe_limits'));
        $this->assertStringContainsString('Batas amanmu hari ini', $dmRes->json('data.modifier_safe_limits.0.hint'));

        // Pada profil Umum (batas 50g gula, 2000mg Na) -> 22g = 44% -> YELLOW (bukan RED)
        $this->api('user', 'POST', '/api/v1/meal-check', array_merge($payload, ['profile_id' => $generalProfile->id]))
            ->assertOk()
            ->assertJsonPath('data.status_color', 'yellow');
    }

    public function test_02_zero_tolerance_allergens_perbpom_and_modifier_untap_and_qty_guard(): void
    {
        $ebiAllergy = $this->makeProfile($this->user, ['allergens' => ['krustasea_udang_ebi']]);

        // Pempek (id 14) tanpa key modifiers -> auto-apply default cuko_pempek (ebi!) -> RED, allow_honest_valve=false, positive_tags=[]
        $this->api('user', 'POST', '/api/v1/meal-check', [
            'profile_id' => $ebiAllergy->id,
            'food_id' => 14,
            'serving_count' => 1,
            'date' => '2026-12-21',
        ])->assertOk()
            ->assertJsonPath('data.status_color', 'red')
            ->assertJsonPath('data.escalation.allow_honest_valve', false)
            ->assertJsonPath('data.positive_tags', []);

        // Un-tap modifiers explicitly ("modifiers": []) -> bebas ebi -> bukan allergen merah
        $untapped = $this->api('user', 'POST', '/api/v1/meal-check', [
            'profile_id' => $ebiAllergy->id,
            'food_id' => 14,
            'serving_count' => 1,
            'modifiers' => [],
            'date' => '2026-12-21',
        ])->assertOk();

        $this->assertNotContains('allergen_krustasea_udang_ebi', $untapped->json('data.trigger_codes'));

        // Zero-tolerance modifier menolak qty > 1 -> 422
        $this->api('user', 'POST', '/api/v1/meal-check', [
            'profile_id' => $ebiAllergy->id,
            'food_id' => 1,
            'serving_count' => 1,
            'modifiers' => [['code' => 'emping_melinjo', 'qty' => 2]],
        ])->assertUnprocessable();
    }

    public function test_03_anti_myth_gout_tempe_tahu_safe_while_jeroan_and_emping_red(): void
    {
        $goutProfile = $this->makeProfile($this->user, ['conditions' => ['asam_urat']]);

        // Tempe Orek (id 7) & Tahu (id 8) WAJIB AMAN (bukan RED) untuk Asam Urat!
        $tempeRes = $this->api('user', 'POST', '/api/v1/meal-check', [
            'profile_id' => $goutProfile->id,
            'food_id' => 7,
            'serving_count' => 1,
            'date' => '2026-12-21',
        ])->assertOk();
        $this->assertNotSame('red', $tempeRes->json('data.status_color'));
        $this->assertNotContains('gout_high_purine', $tempeRes->json('data.trigger_codes'));

        // Jeroan Hati Ampela (id 23) -> RED keras
        $this->api('user', 'POST', '/api/v1/meal-check', [
            'profile_id' => $goutProfile->id,
            'food_id' => 23,
            'serving_count' => 1,
            'date' => '2026-12-21',
        ])->assertOk()
            ->assertJsonPath('data.status_color', 'red')
            ->assertJsonPath('data.positive_tags', []);

        // Emping melinjo modifier -> RED keras
        $this->api('user', 'POST', '/api/v1/meal-check', [
            'profile_id' => $goutProfile->id,
            'food_id' => 1,
            'serving_count' => 1,
            'modifiers' => [['code' => 'emping_melinjo', 'qty' => 1]],
            'date' => '2026-12-21',
        ])->assertOk()
            ->assertJsonPath('data.status_color', 'red');
    }

    public function test_04_anti_health_halo_and_ckd_hides_tinggi_protein_and_never_mentions_kcl(): void
    {
        $ckdProfile = $this->makeProfile($this->user, ['conditions' => ['hipertensi'], 'has_ckd' => true]);

        // Dada Ayam Panggang (id 18) punya tag tinggi_protein -> wajib disembunyikan saat CKD aktif
        $ckdRes = $this->api('user', 'POST', '/api/v1/meal-check', [
            'profile_id' => $ckdProfile->id,
            'food_id' => 18,
            'serving_count' => 1,
            'date' => '2026-12-21',
        ])->assertOk();

        $this->assertNotContains('tinggi_protein', $ckdRes->json('data.positive_tags'));
        $this->assertLessThanOrEqual(2, count($ckdRes->json('data.positive_tags')));

        // Menu tinggi Na pada CKD non-alergen -> status neutral (CKD Hard Lock ⚪), zero KCl mention anywhere
        $ckdNeutral = $this->api('user', 'POST', '/api/v1/meal-check', [
            'profile_id' => $ckdProfile->id,
            'food_id' => 2,
            'serving_count' => 1,
            'date' => '2026-12-21',
        ])->assertOk()
            ->assertJsonPath('data.status_color', 'neutral')
            ->assertJsonPath('data.contextual_slot.type', 'ckd_neutral');

        $rawCkd = strtolower((string) $ckdNeutral->getContent());
        $this->assertStringNotContainsString('kcl', $rawCkd);
        $this->assertStringNotContainsString('kalium klorida', $rawCkd);
        $this->assertNotEmpty($ckdNeutral->json('data.escalation.tier_1_micro_swaps'));
        $this->assertNotEmpty($ckdNeutral->json('data.escalation.tier_2_safe_twins'));

        // Non-CKD HT -> menu merah -> positive_tags kosong + zero KCl mention anywhere
        $htProfile = $this->makeProfile($this->user, ['conditions' => ['hipertensi']]);
        $redRes = $this->api('user', 'POST', '/api/v1/meal-check', [
            'profile_id' => $htProfile->id,
            'food_id' => 2,
            'serving_count' => 1,
            'date' => '2026-12-21',
        ])->assertOk()
            ->assertJsonPath('data.status_color', 'red')
            ->assertJsonPath('data.positive_tags', []);

        $raw = strtolower((string) $redRes->getContent());
        $this->assertStringNotContainsString('kcl', $raw);
        $this->assertStringNotContainsString('kalium klorida', $raw);
        $this->assertNotEmpty($redRes->json('data.escalation.tier_1_micro_swaps'));
        $this->assertNotEmpty($redRes->json('data.escalation.tier_2_safe_twins'));
    }

    public function test_05_sweetness_switch_on_kopi_susu_gula_aren_updates_status_live(): void
    {
        $dmProfile = $this->makeProfile($this->user, ['conditions' => ['diabetes']]);

        // Normal (28g > 25g DM) -> RED
        $this->api('user', 'POST', '/api/v1/meal-check', [
            'profile_id' => $dmProfile->id,
            'food_id' => 20,
            'serving_count' => 1,
            'modifiers' => [['code' => 'level_manis_minuman', 'level' => 'normal']],
            'date' => '2026-12-21',
            'dry_run' => true,
        ])->assertOk()
            ->assertJsonPath('data.status_color', 'red')
            ->assertJsonPath('data.plate_totals.sugar_g', 28);

        // Less Sugar (14g = 56% dari 25g DM) -> YELLOW
        $this->api('user', 'POST', '/api/v1/meal-check', [
            'profile_id' => $dmProfile->id,
            'food_id' => 20,
            'serving_count' => 1,
            'modifiers' => [['code' => 'level_manis_minuman', 'level' => 'less_sugar']],
            'date' => '2026-12-21',
            'dry_run' => true,
        ])->assertOk()
            ->assertJsonPath('data.status_color', 'yellow')
            ->assertJsonPath('data.plate_totals.sugar_g', 14);

        // Tanpa Gula (0g) -> GREEN
        $this->api('user', 'POST', '/api/v1/meal-check', [
            'profile_id' => $dmProfile->id,
            'food_id' => 20,
            'serving_count' => 1,
            'modifiers' => [['code' => 'level_manis_minuman', 'level' => 'tanpa_gula']],
            'date' => '2026-12-21',
            'dry_run' => true,
        ])->assertOk()
            ->assertJsonPath('data.status_color', 'green')
            ->assertJsonPath('data.plate_totals.sugar_g', 0);
    }

    public function test_06_fluid_restriction_fasting_insulin_food_sequencing_tampilan_simpel_and_gym_surplus(): void
    {
        // 1. Lansia Tampilan Simpel + Fluid Restriction + Insulin + Fasting
        $elderly = $this->makeProfile($this->user, [
            'view_mode' => 'tampilan_simpel',
            'conditions' => ['diabetes'],
            'uses_insulin' => true,
            'fluid_restriction' => true,
            'fasting_mode' => true,
        ]);

        $elderlyRes = $this->api('user', 'POST', '/api/v1/meal-check', [
            'profile_id' => $elderly->id,
            'items' => [
                ['food_id' => 1, 'serving_count' => 1],
                ['food_id' => 4, 'serving_count' => 1], // Sayur Sop Bening (kuah + protective veg)
            ],
            'date' => '2026-12-21',
        ])->assertOk();

        $warningsJoined = strtolower(implode(' ', $elderlyRes->json('data.clinical_warnings')));
        $this->assertStringContainsString('cairan', $warningsJoined);
        $this->assertStringContainsString('dokter', $warningsJoined);
        // v3.0 life-safety guardrail: food_sequencing_note MUST be disabled when uses_insulin=true!
        $this->assertNull($elderlyRes->json('data.food_sequencing_note'));
        $this->assertSame('visual_icons', $elderlyRes->json('data.micro_preview.format'));

        // DM non-insulin + non-CKD DOES receive food_sequencing_note
        $dmNoInsulin = $this->makeProfile($this->user, ['conditions' => ['diabetes'], 'uses_insulin' => false]);
        $dmSeqRes = $this->api('user', 'POST', '/api/v1/meal-check', [
            'profile_id' => $dmNoInsulin->id,
            'items' => [
                ['food_id' => 1, 'serving_count' => 1],
                ['food_id' => 4, 'serving_count' => 1],
            ],
            'date' => '2026-12-21',
        ])->assertOk();
        $this->assertNotNull($dmSeqRes->json('data.food_sequencing_note'));

        // 2. Gym Surplus Bulking Plate -> GREEN
        $gym = $this->makeProfile($this->user, [
            'view_mode' => 'gym',
            'gym_goal' => 'surplus',
            'weight_kg' => 72,
        ]);

        $this->api('user', 'POST', '/api/v1/meal-check', [
            'profile_id' => $gym->id,
            'items' => [
                ['food_id' => 1, 'serving_count' => 2],
                ['food_id' => 18, 'serving_count' => 2],
            ],
            'date' => '2026-12-21',
        ])->assertOk()
            ->assertJsonPath('data.status_color', 'green');
    }

    public function test_07_safe_explore_separates_intrinsic_vs_remaining_balance_and_enforces_403_and_modifiers_endpoint(): void
    {
        $htProfile = $this->makeProfile($this->user, ['conditions' => ['hipertensi']]);

        // Simulasikan saldo natrium hari ini sudah terpakai 1300mg dari batas 1500mg (sisa 200mg)
        DailyNutrition::create([
            'user_id' => $this->user->id,
            'profile_id' => $htProfile->id,
            'date' => '2026-12-21',
            'total_calories' => 1200,
            'total_protein' => 45,
            'total_carbs' => 150,
            'total_fat' => 30,
            'total_sugar_g' => 10,
            'total_sodium_mg' => 1300,
            'total_saturated_fat_g' => 8,
            'calorie_status' => 'DEFISIT_KALORI',
            'protein_status' => 'DEFISIT_PROTEIN_RINGAN',
            'overall_status' => 'yellow',
        ]);

        $safeRes = $this->api('user', 'GET', "/api/v1/foods/safe?profile_id={$htProfile->id}&date=2026-12-21")
            ->assertOk();

        // Sayur Sop Bening (340mg Na): sifat umum GREEN, tetapi sisa jatah 200mg -> remaining RED!
        $sop = collect($safeRes->json('data'))->firstWhere('id', 4);
        $this->assertNotNull($sop);
        $this->assertSame('green', $sop['intrinsic_status']);
        $this->assertSame('red', $sop['remaining_balance_status']);

        // Filter only_green=1 menyaring hanya yang hijau di kedua baris
        $onlyGreen = $this->api('user', 'GET', "/api/v1/foods/safe?profile_id={$htProfile->id}&date=2026-12-21&only_green=1")
            ->assertOk();
        foreach ($onlyGreen->json('data') as $item) {
            $this->assertSame('green', $item['intrinsic_status']);
            $this->assertSame('green', $item['remaining_balance_status']);
        }

        // Minuman racik default normal (28g gula) TIDAK boleh muncul hijau untuk DM di Jelajah Aman Untukmu
        $dmProfile = $this->makeProfile($this->user, ['conditions' => ['diabetes']]);
        $dmSafe = $this->api('user', 'GET', "/api/v1/foods/safe?profile_id={$dmProfile->id}&date=2026-12-21")
            ->assertOk();
        $kopi = collect($dmSafe->json('data'))->firstWhere('id', 20);
        $this->assertSame('red', $kopi['intrinsic_status']);

        // Cross-account profile_id -> 403
        $this->api('admin', 'GET', "/api/v1/foods/safe?profile_id={$htProfile->id}")
            ->assertForbidden();

        // GET /api/v1/modifiers -> 15 items
        $this->api('user', 'GET', '/api/v1/modifiers')
            ->assertOk()
            ->assertJsonCount(15, 'data');
    }

    public function test_08_post_foods_defaults_to_draft_and_blocks_unsafe_direct_publish(): void
    {
        // Admin tambah item baru tanpa flag -> default draft (tidak muncul di user GET /foods)
        $created = $this->api('admin', 'POST', '/api/v1/foods', [
            'food_name' => 'Rawon Daging Sapi',
            'serving_unit' => 'mangkok',
            'calorie_kcal' => 320,
            'protein_g' => 22,
            'sodium_mg' => 0,
            'requires_nonzero_sodium' => true,
            'estimated_price_idr' => 20000,
            'category' => 'lauk_protein',
        ])->assertCreated()
            ->assertJsonPath('data.curation_status', 'draft');

        $draftId = $created->json('data.id');

        $this->api('user', 'GET', "/api/v1/foods/{$draftId}")->assertNotFound();

        // Mencoba langsung publish dengan Na=0 / tanpa checklist -> 422
        $this->api('admin', 'POST', '/api/v1/foods', [
            'food_name' => 'Kuah Asin Palsu',
            'serving_unit' => 'mangkok',
            'calorie_kcal' => 150,
            'protein_g' => 5,
            'sodium_mg' => 0,
            'requires_nonzero_sodium' => true,
            'estimated_price_idr' => 10000,
            'curation_status' => 'published',
            'source_reference_checked' => true,
            'allergen_bpom_checked' => true,
            'source_label' => 'tkpi_kemenkes',
        ])->assertUnprocessable();
    }
}
