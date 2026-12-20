<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\AuthorizesProfileAccess;
use App\Http\Controllers\Controller;
use App\Http\Resources\ProfileFavoriteResource;
use App\Models\ProfileFavorite;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class ProfileFavoriteController extends Controller
{
    use AuthorizesProfileAccess;

    public function index(Request $request): JsonResponse
    {
        $query = ProfileFavorite::where('user_id', $request->user()->id)->orderBy('id');

        if ($request->filled('profile_id')) {
            $profile = $this->resolveAuthorizedProfile($request, $request->query('profile_id'));
            $query->where('profile_id', $profile->id);
        }

        $items = $query->get();

        return response()->json([
            'success' => true,
            'message' => 'Daftar menu langganan berhasil diambil',
            'data' => ProfileFavoriteResource::collection($items)->resolve($request),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $profile = $this->resolveAuthorizedProfile($request, $request->input('profile_id'));

        $validated = $request->validate($this->rules(false), [
            'user_id.missing' => 'Field user_id dilarang dikirim; pemilik ditetapkan oleh server.',
        ]);

        $favorite = ProfileFavorite::create(array_merge($validated, [
            'user_id' => $request->user()->id,
            'profile_id' => $profile->id,
        ]));

        return response()->json([
            'success' => true,
            'message' => 'Menu langganan berhasil disimpan',
            'data' => (new ProfileFavoriteResource($favorite))->resolve($request),
        ], 201);
    }

    public function show(Request $request, ProfileFavorite $favorite): JsonResponse
    {
        Gate::authorize('view', $favorite);

        return response()->json([
            'success' => true,
            'message' => 'Detail menu langganan berhasil diambil',
            'data' => (new ProfileFavoriteResource($favorite))->resolve($request),
        ]);
    }

    public function update(Request $request, ProfileFavorite $favorite): JsonResponse
    {
        Gate::authorize('update', $favorite);

        $validated = $request->validate($this->rules(true), [
            'user_id.missing' => 'Field user_id dilarang dikirim.',
        ]);

        if (array_key_exists('profile_id', $validated)) {
            $targetProfile = $this->resolveAuthorizedProfile($request, $validated['profile_id']);
            $validated['profile_id'] = $targetProfile->id;
        }

        $favorite->fill($validated);
        if ($favorite->isDirty()) {
            $favorite->save();
        }

        return response()->json([
            'success' => true,
            'message' => 'Menu langganan berhasil diperbarui',
            'data' => (new ProfileFavoriteResource($favorite->refresh()))->resolve($request),
        ]);
    }

    public function destroy(ProfileFavorite $favorite): Response
    {
        Gate::authorize('delete', $favorite);
        $favorite->delete();

        return response()->noContent();
    }

    private function rules(bool $patch): array
    {
        $presence = $patch ? ['sometimes', 'required'] : ['required'];

        return [
            'user_id' => ['missing'],
            'profile_id' => ['sometimes', 'required', 'integer'],
            'food_id' => ['sometimes', 'nullable', 'integer', 'exists:foods,id'],
            'custom_name' => [...$presence, 'string', 'min:1', 'max:120'],
            'base_ingredient' => ['sometimes', 'nullable', 'string', 'max:60'],
            'cooking_style' => ['sometimes', 'nullable', 'string', 'max:60'],
            'preparation_code' => ['sometimes', 'nullable', 'string', 'max:40'],
            'default_modifiers' => ['sometimes', 'array'],
            'calorie_kcal' => ['sometimes', 'numeric', 'min:0', 'max:4000'],
            'protein_g' => ['sometimes', 'numeric', 'min:0', 'max:300'],
            'carbs_g' => ['sometimes', 'numeric', 'min:0', 'max:500'],
            'fat_g' => ['sometimes', 'numeric', 'min:0', 'max:300'],
            'sugar_g' => ['sometimes', 'numeric', 'min:0', 'max:300'],
            'sodium_mg' => ['sometimes', 'numeric', 'min:0', 'max:8000'],
            'is_quick_add' => ['sometimes', 'boolean'],
            'quick_add_type' => ['sometimes', 'nullable', 'string', 'in:suplemen_polos,makanan_biasa'],
        ];
    }
}
