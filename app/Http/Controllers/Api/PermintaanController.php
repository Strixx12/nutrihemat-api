<?php
namespace App\Http\Controllers\Api;
use App\Http\Controllers\Controller;
use App\Http\Resources\PermintaanResource;
use App\Models\Permintaan;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
class PermintaanController extends Controller
{
    public function index(Request $request)
    {
        return PermintaanResource::collection(
            Permintaan::where('user_id', $request->user()->id)->orderBy('id')->get()
        );
    }
    public function store(Request $request)
    {
        $data = $request->validate($this->rules(false));
        $permintaan = new Permintaan($data);
        $permintaan->user_id = $request->user()->id;
        $permintaan->save();
        return (new PermintaanResource($permintaan))->response()->setStatusCode(201);
    }
    public function show(Permintaan $permintaan)
    {
        Gate::authorize('view', $permintaan);
        return new PermintaanResource($permintaan);
    }
    public function update(Request $request, Permintaan $permintaan)
    {
        Gate::authorize('update', $permintaan);
        $data = $request->validate($this->rules(true));
        $permintaan->fill($data);
        if ($permintaan->isDirty()) $permintaan->save();
        return new PermintaanResource($permintaan->refresh());
    }
    public function destroy(Permintaan $permintaan)
    {
        Gate::authorize('delete', $permintaan);
        $permintaan->delete();
        return response()->noContent();
    }
    private function rules(bool $patch): array
    {
        $presence = $patch ? ['sometimes', 'required'] : ['required'];
        return [
            'nama_alat' => [...$presence, 'string', 'max:100'],
            'keperluan' => [...$presence, 'string', 'min:10', 'max:500'],
            'tanggal_pinjam' => [...$presence, 'date_format:Y-m-d'],
            // Larangan berdasarkan kehadiran key, termasuk null/empty.
            'user_id' => ['missing'],
        ];
    }
}
