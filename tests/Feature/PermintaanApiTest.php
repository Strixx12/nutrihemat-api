<?php
namespace Tests\Feature;
use App\Models\Permintaan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;
class PermintaanApiTest extends TestCase
{
    use RefreshDatabase;
    private User $a;
    private User $b;
    private array $tokens;
    private array $valid = ['nama_alat' => 'Kamera laboratorium', 'keperluan' => 'Dokumentasi proyek multimedia kelompok', 'tanggal_pinjam' => '2026-10-26'];
    protected function beforeRefreshingDatabase(): void
    {
        // Always isolate these teaching tests from the application's configured database.
        config([
            'database.default' => 'integrasi04_testing',
            'database.connections.integrasi04_testing' => [
                'driver' => 'sqlite', 'url' => null, 'database' => ':memory:',
                'prefix' => '', 'foreign_key_constraints' => true,
            ],
        ]);
    }
    protected function setUp(): void
    {
        parent::setUp();
        if (! collect(\Illuminate\Support\Facades\Route::getRoutes())->contains(fn ($r) => $r->uri() === 'api/permintaan')) {
            \Illuminate\Support\Facades\Route::prefix('api')->middleware('api')->group(base_path('routes/integrasi04.php'));
        }
        $this->a = User::factory()->create();
        $this->b = User::factory()->create();
        $this->tokens = ['a' => $this->a->createToken('test-a')->plainTextToken, 'b' => $this->b->createToken('test-b')->plainTextToken];
    }
    private function api(string $who, string $method, string $uri, array $data = []): TestResponse
    {
        $this->app['auth']->forgetGuards();
        return $this->withHeaders(['Authorization' => 'Bearer '.$this->tokens[$who]])->json($method, $uri, $data);
    }
    private function fixture(): Permintaan
    {
        $item = new Permintaan($this->valid); $item->user_id = $this->a->id; $item->save(); return $item;
    }
    public function test_01_list_without_token_is_401(): void
    { $this->getJson('/api/permintaan')->assertUnauthorized(); }
    public function test_02_create_assigns_owner_on_server(): void
    {
        $response = $this->api('a', 'POST', '/api/permintaan', $this->valid)->assertCreated()->assertJsonPath('data.nama_alat', $this->valid['nama_alat']);
        $this->assertDatabaseHas('permintaan', ['id' => $response->json('data.id'), 'user_id' => $this->a->id]);
        $this->assertArrayNotHasKey('user_id', $response->json('data'));
    }
    public function test_03_owner_reads_detail(): void
    { $item = $this->fixture(); $this->api('a', 'GET', '/api/permintaan/'.$item->id)->assertOk()->assertJsonPath('data.tanggal_pinjam', '2026-10-26'); }
    public function test_04_list_b_excludes_a(): void
    { $this->fixture(); $this->api('b', 'GET', '/api/permintaan')->assertOk()->assertJsonPath('data', []); }
    public function test_05_other_owner_cannot_read_detail(): void
    { $item = $this->fixture(); $this->api('b', 'GET', '/api/permintaan/'.$item->id)->assertForbidden(); }
    public function test_06_missing_name_does_not_create(): void
    {
        $data = $this->valid; unset($data['nama_alat']);
        $this->api('a', 'POST', '/api/permintaan', $data)->assertUnprocessable()->assertJsonValidationErrors('nama_alat');
        $this->assertDatabaseCount('permintaan', 0);
    }
    public function test_07_owner_key_is_rejected_even_when_empty(): void
    {
        foreach ([$this->b->id, null, '', []] as $forged) $this->api('a', 'POST', '/api/permintaan', [...$this->valid, 'user_id' => $forged])->assertUnprocessable()->assertJsonValidationErrors('user_id');
        $this->assertDatabaseCount('permintaan', 0);
    }
    public function test_08_patch_keeps_omitted_fields(): void
    {
        $item = $this->fixture();
        $this->api('a', 'PATCH', '/api/permintaan/'.$item->id, ['nama_alat' => 'Tripod laboratorium'])->assertOk()->assertJsonPath('data.nama_alat', 'Tripod laboratorium')->assertJsonPath('data.keperluan', $this->valid['keperluan']);
        $this->assertDatabaseHas('permintaan', ['id' => $item->id, 'user_id' => $this->a->id, 'tanggal_pinjam' => '2026-10-26 00:00:00']);
    }
    public function test_09_other_owner_patch_is_forbidden_and_unchanged(): void
    {
        $item = $this->fixture(); $before = $item->fresh()->getAttributes();
        $this->api('b', 'PATCH', '/api/permintaan/'.$item->id, ['nama_alat' => 'Diubah B'])->assertForbidden();
        $this->assertSame($before, $item->fresh()->getAttributes());
    }
    public function test_10_invalid_patch_keeps_data(): void
    {
        $item = $this->fixture(); $before = $item->fresh()->getAttributes();
        $this->api('a', 'PATCH', '/api/permintaan/'.$item->id, ['keperluan' => 'X'])->assertUnprocessable();
        $this->assertSame($before, $item->fresh()->getAttributes());
    }
    public function test_11_missing_id_is_404(): void
    { config(['app.debug' => false]); $this->api('a', 'GET', '/api/permintaan/999999')->assertNotFound()->assertJsonMissingPath('exception'); }
    public function test_12_other_owner_cannot_delete(): void
    {
        $item = $this->fixture(); $this->api('b', 'DELETE', '/api/permintaan/'.$item->id)->assertForbidden();
        $this->assertDatabaseHas('permintaan', ['id' => $item->id]);
    }
    public function test_13_owner_deletes_then_resource_is_missing(): void
    {
        $item = $this->fixture(); $response = $this->api('a', 'DELETE', '/api/permintaan/'.$item->id)->assertNoContent();
        $this->assertSame('', $response->getContent());
        $this->api('a', 'GET', '/api/permintaan/'.$item->id)->assertNotFound();
        $this->assertDatabaseMissing('permintaan', ['id' => $item->id]);
    }
    public function test_14_real_tokens_represent_two_distinct_accounts(): void
    {
        $a = $this->api('a', 'POST', '/api/permintaan', $this->valid)->assertCreated()->json('data.id');
        $b = $this->api('b', 'POST', '/api/permintaan', [...$this->valid, 'nama_alat' => 'Mikroskop B'])->assertCreated()->json('data.id');
        $this->assertNotSame($a, $b);
        $this->api('a', 'GET', '/api/permintaan')->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $a);
        $this->api('b', 'GET', '/api/permintaan')->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $b);
        $this->api('b', 'PATCH', '/api/permintaan/'.$a, ['keperluan' => 'X'])->assertForbidden();
    }
    public function test_15_patch_presence_and_calendar_validation(): void
    {
        $item = $this->fixture(); $path = '/api/permintaan/'.$item->id;
        $this->api('a', 'PATCH', $path, [])->assertOk();
        $this->api('a', 'PATCH', $path, ['nama_alat' => null])->assertUnprocessable();
        $this->api('a', 'PATCH', $path, ['user_id' => null])->assertUnprocessable();
        $this->api('a', 'PATCH', $path, ['tanggal_pinjam' => '2026-02-30'])->assertUnprocessable();
        $this->api('a', 'PATCH', $path, ['tanggal_pinjam' => '2024-02-29'])->assertOk();
    }
}
