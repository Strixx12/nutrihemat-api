<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\AuthorizesProfileAccess;
use App\Http\Controllers\Controller;
use App\Models\DailyNutrition;
use App\Models\FoodLog;
use App\Services\ClinicalGuardService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReportController extends Controller
{
    use AuthorizesProfileAccess;

    public function __construct(private readonly ClinicalGuardService $guard) {}

    public function summary(Request $request): JsonResponse
    {
        $profile = $this->resolveAuthorizedProfile($request, $request->query('profile_id'));

        $validated = $request->validate([
            'days' => ['sometimes', 'integer', 'in:7,30'],
            'end_date' => ['sometimes', 'date_format:Y-m-d'],
        ]);

        $days = (int) ($validated['days'] ?? 7);
        $endDate = Carbon::parse($validated['end_date'] ?? now()->toDateString());
        $startDate = $endDate->copy()->subDays($days - 1);

        $logs = FoodLog::where('user_id', $request->user()->id)
            ->where('profile_id', $profile->id)
            ->whereBetween('log_date', [$startDate->toDateString(), $endDate->toDateString()])
            ->get();

        $loggedDates = $logs->pluck('log_date')->map(fn ($d) => Carbon::parse($d)->toDateString())->unique()->values();
        $loggedDaysCount = $loggedDates->count();

        $dailyRows = DailyNutrition::where('user_id', $request->user()->id)
            ->where('profile_id', $profile->id)
            ->whereIn('date', $loggedDates->all())
            ->get();

        $greenDays = $dailyRows->where('overall_status', 'green')->count();
        $yellowDays = $dailyRows->where('overall_status', 'yellow')->count();
        $redDays = $dailyRows->where('overall_status', 'red')->count();
        $neutralDays = $dailyRows->where('overall_status', 'neutral')->count();

        // Penghematan Jujur (v3.0): HANYA gula tambahan & garam dari selisih standar -> simpan nyata
        // Pada profil Bulking / Tampilan Simpel (cegah anti-ED / kurang gizi), balik fokus ke pencapaian protein
        $savedSugarG = round((float) $logs->sum('saved_sugar_g'), 1);
        $savedSodiumMg = round((float) $logs->sum('saved_sodium_mg'), 1);
        $savedSugarTsp = round($savedSugarG / 4.0, 2);
        $savedSaltTsp = round($savedSodiumMg / 2000.0, 2);
        $sugarTspStr = $this->guard->formatTeaspoons($savedSugarTsp);
        $saltTspStr = $this->guard->formatTeaspoons($savedSaltTsp);
        $proteinDaysMet = $dailyRows->where('protein_status', 'PROTEIN_TERPENUHI')->count();

        $isProteinFocus = ($profile->view_mode === 'gym' && $profile->gym_goal === 'surplus')
            || $profile->view_mode === 'tampilan_simpel';

        $honestSavings = [
            'mode' => $isProteinFocus ? 'protein_focus' : 'sugar_sodium_saved',
            'saved_sugar_g' => $savedSugarG,
            'saved_sugar_tsp' => $savedSugarTsp,
            'saved_sodium_mg' => $savedSodiumMg,
            'saved_salt_tsp' => $savedSaltTsp,
            'protein_days_met' => $proteinDaysMet,
            'highlight_text' => $isProteinFocus
                ? "Target protein tercapai {$proteinDaysMet}/{$days} hari — mantap menjaga kekuatan tubuh!"
                : "Kamu berhasil menghindari ≈{$sugarTspStr} sdt gula tambahan & ≈{$saltTspStr} sdt garam.",
        ];

        // Teks berbagi WA ramah UU PDP: NOL label diagnosis medis!
        $shareSummaryText = $profile->view_mode === 'tampilan_simpel'
            ? "Hebat! {$profile->name} mencatat {$greenDays} hari makan lebih aman dalam {$days} hari terakhir."
            : "Ringkasan pola makan mandiri {$days} hari: {$loggedDaysCount}/{$days} hari tercatat, {$greenDays} hari pas dengan target harian.";

        // Top 3 Pemicu Berulang dihitung strictly dari food_logs.trigger_codes yang benar-benar dikonsumsi
        $triggerFreq = [];
        foreach ($logs as $log) {
            foreach ((array) ($log->trigger_codes ?? []) as $code) {
                $triggerFreq[$code] = ($triggerFreq[$code] ?? 0) + 1;
            }
        }
        arsort($triggerFreq);

        $topTriggers = [];
        foreach (array_slice($triggerFreq, 0, 3, true) as $code => $count) {
            $topTriggers[] = [
                'code' => $code,
                'occurrences' => $count,
            ];
        }

        $dailyRanges = $dailyRows->isNotEmpty() ? [
            'calories_min' => (float) $dailyRows->min('total_calories'),
            'calories_max' => (float) $dailyRows->max('total_calories'),
            'sugar_g_min' => (float) $dailyRows->min('total_sugar_g'),
            'sugar_g_max' => (float) $dailyRows->max('total_sugar_g'),
            'sodium_mg_min' => (float) $dailyRows->min('total_sodium_mg'),
            'sodium_mg_max' => (float) $dailyRows->max('total_sodium_mg'),
        ] : null;

        return response()->json([
            'success' => true,
            'message' => 'Rapor ringkasan pola makan berhasil diambil',
            'data' => [
                'title' => 'Ringkasan Catatan Pola Makan Mandiri (Estimasi)',
                'profile_id' => $profile->id,
                'profile_name' => $profile->name,
                'period_days' => $days,
                'start_date' => $startDate->toDateString(),
                'end_date' => $endDate->toDateString(),
                'logged_days' => $loggedDaysCount,
                'completion_label' => "{$loggedDaysCount}/{$days} hari",
                'completion_rate_pct' => (int) round(($loggedDaysCount / max(1, $days)) * 100),
                'green_days' => $greenDays,
                'yellow_days' => $yellowDays,
                'red_days' => $redDays,
                'neutral_days' => $neutralDays,
                'honest_savings' => $honestSavings,
                'share_summary_text' => $shareSummaryText,
                'daily_ranges' => $dailyRanges,
                'top_recurring_triggers' => $topTriggers,
                'active_conditions' => array_values((array) ($profile->conditions ?? [])),
                'active_allergens' => array_values((array) ($profile->allergens ?? [])),
                'limits' => $this->guard->resolveLimits($profile),
                'disclaimer' => 'Ringkasan estimasi pola makan mandiri ini merupakan alat bantu edukasi non-medis (non-SaMD, UU Kesehatan 17/2023) dan bukan diagnosis medis atau pengganti konsultasi dokter/ahli gizi.',
            ],
        ]);
    }
}
