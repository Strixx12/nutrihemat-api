<?php

namespace Tests\Feature;

use App\Models\NutritionGuideline;
use App\Models\Profile;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class V3FinalLockedContractTest extends TestCase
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
            'admin' => $this->admin->createToken('v3-admin')->plainTextToken,
            'user' => $this->user->createToken('v3-user')->plainTextToken,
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
            'name' => 'Profil v3',
            'relationship' => 'parent',
            'is_primary' => false,
            'view_mode' => 'simpel_harian',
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

    public function test_01_guest_featured_and_guest_meal_check_work_without_auth_and_cap_at_yellow(): void
    {
        $feat = $this->getJson('/api/v1/guest/featured')
            ->assertOk()
            ->assertJsonPath('data.is_guest', true)
            ->assertJsonPath('data.banner', 'ⓘ Acuan Umum · Belum cek penyakit/alergi')
            ->assertJsonCount(4, 'data.featured_foods');

        $featuredIds = array_column($feat->json('data.featured_foods'), 'id');
        $this->assertSame([13, 20, 25, 26], $featuredIds);

        // Green guest check uses "Masuk batas harian umum", NEVER "Aman Untukmu"
        $green = $this->postJson('/api/v1/guest/meal-check', [
            'food_id' => 20,
            'modifiers' => [['code' => 'level_manis_minuman', 'level' => 'tanpa_gula']],
        ])->assertOk()
            ->assertJsonPath('data.is_guest', true)
            ->assertJsonPath('data.status_color', 'green')
            ->assertJsonPath('data.status_badge.label', 'Masuk batas harian umum');

        $this->assertStringNotContainsString('aman untukmu', strtolower((string) $green->getContent()));
        $this->assertNotEmpty($green->json('data.carry_over_payload.items'));

        // Extreme overload for Guest (non-medical) MUST cap at yellow, NEVER red
        $this->postJson('/api/v1/guest/meal-check', [
            'food_id' => 20,
            'serving_count' => 3,
            'cup_size' => 'besar',
            'modifiers' => [['code' => 'level_manis_minuman', 'level' => 'normal']],
        ])->assertOk()
            ->assertJsonPath('data.status_color', 'yellow')
            ->assertJsonPath('data.status_badge.label', 'Agak Padat — Yuk Imbangi');
    }

    public function test_02_three_pure_colors_and_ckd_hard_lock_with_allergen_override(): void
    {
        // Healthy Gym user overloaded -> caps at yellow, NEVER red
        $gym = $this->makeProfile($this->user, ['view_mode' => 'gym', 'gym_goal' => 'deficit']);
        $this->api('user', 'POST', '/api/v1/meal-check', [
            'profile_id' => $gym->id,
            'food_id' => 2,
            'serving_count' => 3,
        ])->assertOk()->assertJsonPath('data.status_color', 'yellow');

        // CKD non-allergen -> neutral (⚪)
        $ckdAllergy = $this->makeProfile($this->user, [
            'has_ckd' => true,
            'conditions' => ['hipertensi'],
            'allergens' => ['krustasea_udang_ebi'],
        ]);
        $this->api('user', 'POST', '/api/v1/meal-check', [
            'profile_id' => $ckdAllergy->id,
            'food_id' => 2,
        ])->assertOk()
            ->assertJsonPath('data.status_color', 'neutral')
            ->assertJsonPath('data.status_badge.icon', 'ℹ')
            ->assertJsonPath('data.contextual_slot.type', 'ckd_neutral');

        // CKD + PerBPOM allergen -> MUST override to RED with allergy_card!
        $this->api('user', 'POST', '/api/v1/meal-check', [
            'profile_id' => $ckdAllergy->id,
            'food_id' => 14, // Pempek + default cuko (ebi)
        ])->assertOk()
            ->assertJsonPath('data.status_color', 'red')
            ->assertJsonPath('data.contextual_slot.type', 'allergen_red')
            ->assertJsonPath('data.escalation.allow_honest_valve', false)
            ->assertJsonPath('data.positive_tags', []);
    }

    public function test_03_contextual_slot_priority_insulin_warung_caution_and_anti_myth_gout(): void
    {
        // Insulin + yellow/red -> insulin_safety wins over positive tags / warung caution
        $insulin = $this->makeProfile($this->user, ['conditions' => ['diabetes'], 'uses_insulin' => true]);
        $this->api('user', 'POST', '/api/v1/meal-check', [
            'profile_id' => $insulin->id,
            'food_id' => 25, // Paket Warteg + default kecap manis
        ])->assertOk()
            ->assertJsonPath('data.contextual_slot.type', 'insulin_safety');

        // Allergy profile on green/yellow warung menu -> allergen_warung_caution
        $allergy = $this->makeProfile($this->user, ['allergens' => ['kacang_tanah']]);
        $this->api('user', 'POST', '/api/v1/meal-check', [
            'profile_id' => $allergy->id,
            'food_id' => 3, // Tumis Kangkung (has_warung_cross_contam_risk=true, no peanut tag)
        ])->assertOk()
            ->assertJsonPath('data.status_color', 'green')
            ->assertJsonPath('data.contextual_slot.type', 'allergen_warung_caution');

        // Gout profile on Tahu (id 8) -> anti_myth_gout
        $gout = $this->makeProfile($this->user, ['conditions' => ['asam_urat']]);
        $this->api('user', 'POST', '/api/v1/meal-check', [
            'profile_id' => $gout->id,
            'food_id' => 8,
        ])->assertOk()
            ->assertJsonPath('data.contextual_slot.type', 'anti_myth_gout');
    }

    public function test_04_visual_sendok_vendor_script_cup_size_gerd_bedtime_and_quick_register(): void
    {
        $gerd = $this->makeProfile($this->user, ['conditions' => ['gerd'], 'gerd_bedtime' => '08:00']);
        $res = $this->api('user', 'POST', '/api/v1/meal-check', [
            'profile_id' => $gerd->id,
            'food_id' => 20,
            'cup_size' => 'besar',
            'modifiers' => [['code' => 'level_manis_minuman', 'level' => 'normal']],
        ])->assertOk()
            ->assertJsonPath('data.plate_totals.sugar_g', 42); // 28g * 1.5

        $this->assertStringContainsString('sdt', (string) $res->json('data.micro_preview.summary_line'));
        $vendorText = (string) $res->json('data.escalation.vendor_script.copy_text');
        $this->assertNotEmpty($vendorText);
        $this->assertStringNotContainsString('bang', strtolower($vendorText));

        $warnings = implode(' ', $res->json('data.clinical_warnings'));
        $this->assertStringContainsString('08:00', $warnings);

        // 5-second quick registration without weight_kg / height_cm
        $reg = $this->postJson('/api/v1/auth/register', [
            'name' => 'Daftar Cepat v3',
            'email' => 'cepat.v3@palcomtech.ac.id',
            'password' => 'Rahasia123!',
            'view_mode' => 'tampilan_simpel',
            'hide_calories' => true,
        ])->assertCreated();

        $p = Profile::findOrFail($reg->json('data.primary_profile_id'));
        $this->assertTrue($p->large_text_enabled);
        $this->assertTrue($p->hide_calories);
    }

    public function test_05_family_live_preview_first_bite_tip_honest_savings_and_minor_fixes(): void
    {
        $ibu = $this->makeProfile($this->user, [
            'name' => 'Ibu',
            'conditions' => ['diabetes'],
            'allergens' => ['krustasea_udang_ebi'],
        ]);
        $ayah = $this->makeProfile($this->user, [
            'name' => 'Ayah',
            'has_ckd' => true,
        ]);

        // Family preview evaluates all 3 profiles at once
        $prev = $this->api('user', 'POST', '/api/v1/meal-check/family-preview', [
            'food_id' => 14, // Pempek + default cuko (ebi)
        ])->assertOk();

        $pills = collect($prev->json('data.family_pills'));
        $this->assertSame('red', $pills->firstWhere('profile_id', $ibu->id)['status_color']);
        $this->assertSame('neutral', $pills->firstWhere('profile_id', $ayah->id)['status_color']);

        // Log Kopi Susu with less_sugar (14g saved vs 28g default normal!)
        $logRes = $this->api('user', 'POST', '/api/v1/logs', [
            'profile_id' => $this->user->primaryProfile()->id,
            'food_id' => 20,
            'serving_count' => 1,
            'modifiers' => [['code' => 'level_manis_minuman', 'level' => 'less_sugar']],
            'meal_type' => 'camilan',
            'log_date' => '2026-12-21',
        ])->assertCreated()
            ->assertJsonPath('data.saved_sugar_g', 14);

        $this->assertNotNull($logRes->json('data.first_bite_tip.message'));

        // GET /logs returns single smart_message_slot
        $logsIndex = $this->api('user', 'GET', '/api/v1/logs?date=2026-12-21')->assertOk();
        $this->assertNotNull($logsIndex->json('data.smart_message_slot.type'));

        // Report returns honest_savings (14g sugar = 3.5 sdt) & UU PDP-clean share_summary_text
        $rep = $this->api('user', 'GET', "/api/v1/reports/summary?profile_id={$this->user->primaryProfile()->id}&days=7&end_date=2026-12-21")
            ->assertOk()
            ->assertJsonPath('data.honest_savings.saved_sugar_g', 14);

        $share = strtolower((string) $rep->json('data.share_summary_text'));
        foreach (['diabetes', 'hipertensi', 'ckd', 'kolesterol', 'asam urat', 'gerd'] as $term) {
            $this->assertStringNotContainsString($term, $share);
        }

        // Minor #14: non-integer profile_id "1.5" -> 422
        $this->api('user', 'GET', '/api/v1/logs?profile_id=1.5')->assertUnprocessable();

        // Minor #16: empty meal-check payload reports error on `items`, not `_normalized_items`
        $emptyMc = $this->api('user', 'POST', '/api/v1/meal-check', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('items');
        $this->assertArrayNotHasKey('_normalized_items', $emptyMc->json('errors'));

        // Minor #12: admin updateGuideline syncs primary user targets cleanly
        $general = NutritionGuideline::where('code', 'umum_permenkes_30_2013')->firstOrFail();
        $this->api('admin', 'PATCH', "/api/v1/admin/guidelines/{$general->id}", ['sugar_limit_g' => 45])
            ->assertOk();
        $this->assertSame(45.0, (float) $this->admin->primaryProfile()->fresh()->daily_sugar_limit_g);
    }
}
