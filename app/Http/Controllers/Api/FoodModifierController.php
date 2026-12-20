<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\FoodModifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FoodModifierController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = FoodModifier::query()->orderBy('id');

        if ($request->filled('regime')) {
            $query->where('regime', (string) $request->query('regime'));
        }

        $modifiers = $query->get();

        return response()->json([
            'success' => true,
            'message' => 'Daftar tambahan (modifiers) terkurasi berhasil diambil',
            'data' => $modifiers,
        ]);
    }
}
