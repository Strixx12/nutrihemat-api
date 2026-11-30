<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Food;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FoodController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = Food::query()->orderBy('id');

        if ($request->filled('search')) {
            $search = trim((string) $request->query('search'));
            $query->where('food_name', 'like', "%{$search}%");
        }

        if ($request->filled('category')) {
            $query->where('category', (string) $request->query('category'));
        }

        if ($request->filled('max_price')) {
            $query->where('estimated_price_idr', '<=', (int) $request->query('max_price'));
        }

        $foods = $query->get();

        return response()->json([
            'success' => true,
            'message' => 'Katalog makanan ekonomis berhasil diambil',
            'data' => $foods,
        ]);
    }

    public function show(int $id): JsonResponse
    {
        $food = Food::find($id);

        if (! $food) {
            return response()->json([
                'success' => false,
                'message' => "Data makanan dengan ID {$id} tidak ditemukan.",
            ], 404);
        }

        return response()->json([
            'success' => true,
            'message' => 'Detail makanan berhasil diambil',
            'data' => $food,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'food_name' => ['required', 'string', 'min:1', 'max:120'],
            'serving_unit' => ['sometimes', 'required', 'string', 'max:50'],
            'calorie_kcal' => ['required', 'numeric', 'min:0', 'max:5000'],
            'protein_g' => ['sometimes', 'required', 'numeric', 'min:0', 'max:500'],
            'carbs_g' => ['sometimes', 'numeric', 'min:0', 'max:500'],
            'fat_g' => ['sometimes', 'numeric', 'min:0', 'max:500'],
            'fiber_g' => ['sometimes', 'numeric', 'min:0', 'max:200'],
            'estimated_price_idr' => ['required', 'integer', 'min:500', 'max:500000'],
            'category' => ['sometimes', 'string', 'in:makanan_pokok,lauk_protein,sayuran,camilan,minuman'],
        ], [
            'food_name.required' => 'Nama makanan wajib diisi.',
            'calorie_kcal.required' => 'Jumlah kalori wajib diisi.',
            'calorie_kcal.numeric' => 'Jumlah kalori harus berupa angka.',
            'calorie_kcal.min' => 'Jumlah kalori harus bernilai minimal 0.',
            'protein_g.min' => 'Jumlah protein harus bernilai minimal 0.',
            'estimated_price_idr.required' => 'Estimasi harga wajib diisi.',
            'estimated_price_idr.integer' => 'Estimasi harga harus berupa angka bulat.',
            'estimated_price_idr.min' => 'Estimasi harga minimal Rp 500.',
        ]);

        $food = Food::create([
            'food_name' => $validated['food_name'],
            'serving_unit' => $validated['serving_unit'] ?? 'porsi',
            'calorie_kcal' => $validated['calorie_kcal'],
            'protein_g' => $validated['protein_g'] ?? 0,
            'carbs_g' => $validated['carbs_g'] ?? 0,
            'fat_g' => $validated['fat_g'] ?? 0,
            'fiber_g' => $validated['fiber_g'] ?? 0,
            'estimated_price_idr' => $validated['estimated_price_idr'],
            'category' => $validated['category'] ?? 'lauk_protein',
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Master menu ekonomis berhasil ditambahkan',
            'data' => $food,
        ], 201);
    }
}
