<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\AuthorizesProfileAccess;
use App\Http\Controllers\Controller;
use App\Http\Resources\FoodFeedbackResource;
use App\Models\FoodFeedback;
use App\Models\MealCheckEvent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class FeedbackController extends Controller
{
    use AuthorizesProfileAccess;

    public function suggestMenu(Request $request): JsonResponse
    {
        $profile = $this->resolveAuthorizedProfile($request, $request->input('profile_id'));

        $validated = $request->validate([
            'user_id' => ['missing'],
            'suggested_menu_name' => ['required', 'string', 'min:2', 'max:40'],
            'suggested_category' => ['sometimes', 'nullable', 'string', 'in:makanan_pokok,lauk_protein,sayuran,camilan,minuman'],
            'notes' => ['missing'],
            'message' => ['missing'],
            'comment' => ['missing'],
            'description' => ['missing'],
        ], [
            'user_id.missing' => 'Field user_id dilarang dikirim.',
            'suggested_menu_name.max' => 'Tulis nama menunya saja (maksimal 40 karakter), bukan keluhan kesehatan.',
            'notes.missing' => 'Input teks bebas keluhan tidak diizinkan pada v1.',
            'message.missing' => 'Input teks bebas keluhan tidak diizinkan pada v1.',
            'comment.missing' => 'Input teks bebas keluhan tidak diizinkan pada v1.',
            'description.missing' => 'Input teks bebas keluhan tidak diizinkan pada v1.',
        ]);

        $feedback = FoodFeedback::create([
            'user_id' => $request->user()->id,
            'profile_id' => $profile->id,
            'feedback_type' => 'menu_suggestion',
            'suggested_menu_name' => trim($validated['suggested_menu_name']),
            'suggested_category' => $validated['suggested_category'] ?? 'lauk_protein',
            'priority' => 'normal',
            'status' => 'open',
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Usulan menu berhasil dikirim ke antrean kurator',
            'data' => (new FoodFeedbackResource($feedback))->resolve($request),
        ], 201);
    }

    public function reportIssue(Request $request): JsonResponse
    {
        $profile = $this->resolveAuthorizedProfile($request, $request->input('profile_id'));

        $validated = $request->validate([
            'user_id' => ['missing'],
            'food_id' => ['required', 'integer', 'exists:foods,id'],
            'report_chip' => ['required', 'string', Rule::in(FoodFeedback::VALID_REPORT_CHIPS)],
            'notes' => ['missing'],
            'message' => ['missing'],
            'comment' => ['missing'],
            'description' => ['missing'],
        ], [
            'user_id.missing' => 'Field user_id dilarang dikirim.',
            'report_chip.in' => 'Pilih salah satu chip laporan resmi: alergen_terlewat, takaran_janggal, gula_garam_keliru, tambahan_tidak_sesuai.',
            'notes.missing' => 'Laporan alergen/gizi 100% berbasis chip tanpa teks bebas.',
            'message.missing' => 'Laporan alergen/gizi 100% berbasis chip tanpa teks bebas.',
            'comment.missing' => 'Laporan alergen/gizi 100% berbasis chip tanpa teks bebas.',
            'description.missing' => 'Laporan alergen/gizi 100% berbasis chip tanpa teks bebas.',
        ]);

        $priority = $validated['report_chip'] === 'alergen_terlewat' ? 'high' : 'normal';

        $feedback = FoodFeedback::create([
            'user_id' => $request->user()->id,
            'profile_id' => $profile->id,
            'feedback_type' => 'allergen_nutrition_report',
            'food_id' => $validated['food_id'],
            'report_chip' => $validated['report_chip'],
            'priority' => $priority,
            'status' => 'open',
        ]);

        return response()->json([
            'success' => true,
            'message' => $priority === 'high'
                ? 'Laporan alergen terlewat diterima dengan prioritas tinggi'
                : 'Laporan data gizi berhasil dikirim',
            'data' => (new FoodFeedbackResource($feedback))->resolve($request),
        ], 201);
    }

    public function swapReaction(Request $request): JsonResponse
    {
        $profile = $this->resolveAuthorizedProfile($request, $request->input('profile_id'));

        if ($request->filled('meal_check_event_id')) {
            $event = MealCheckEvent::find((int) $request->input('meal_check_event_id'));
            if ($event && (int) $event->user_id !== (int) $request->user()->id) {
                return response()->json([
                    'success' => false,
                    'message' => 'Anda tidak berhak memberi reaksi pada event milik pengguna lain.',
                ], 403);
            }
        }

        $validated = $request->validate([
            'user_id' => ['missing'],
            'food_id' => ['sometimes', 'nullable', 'integer', 'exists:foods,id'],
            'meal_check_event_id' => ['sometimes', 'nullable', 'integer', 'exists:meal_check_events,id'],
            'reaction' => ['required', 'string', 'in:up,down'],
            'downvote_reason' => ['required_if:reaction,down', 'nullable', 'string', Rule::in(FoodFeedback::VALID_DOWNVOTE_REASONS)],
            'notes' => ['missing'],
            'message' => ['missing'],
            'comment' => ['missing'],
            'description' => ['missing'],
        ], [
            'user_id.missing' => 'Field user_id dilarang dikirim.',
            'downvote_reason.required_if' => 'Pilih 1 alasan saat menekan tidak cocok (susah_dicari, tidak_cocok_selera, tidak_cocok_kondisi).',
            'notes.missing' => 'Reaksi saran hanya menerima pilihan terstruktur tanpa teks bebas.',
        ]);

        $feedback = FoodFeedback::create([
            'user_id' => $request->user()->id,
            'profile_id' => $profile->id,
            'feedback_type' => 'swap_reaction',
            'food_id' => $validated['food_id'] ?? null,
            'meal_check_event_id' => $validated['meal_check_event_id'] ?? null,
            'reaction' => $validated['reaction'],
            'downvote_reason' => $validated['reaction'] === 'down' ? $validated['downvote_reason'] : null,
            'priority' => 'normal',
            'status' => 'reviewed',
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Reaksi saran perbaikan berhasil dicatat',
            'data' => (new FoodFeedbackResource($feedback))->resolve($request),
        ], 201);
    }
}
