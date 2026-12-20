<?php

namespace App\Services;

use App\Models\Food;
use App\Models\FoodModifier;
use App\Models\Profile;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class ClinicalGuardService
{
    /**
     * Ambil batas harian efektif (Strictest Safe Constraint Wins).
     */
    public function resolveLimits(Profile $profile): array
    {
        $computed = Profile::calculateTargetsAndLimits($profile->toArray());

        return [
            'daily_calorie_target' => (int) ($profile->daily_calorie_target ?: $computed['daily_calorie_target']),
            'daily_protein_target' => (int) ($profile->daily_protein_target ?: $computed['daily_protein_target']),
            'daily_sugar_limit_g' => (float) $computed['daily_sugar_limit_g'],
            'daily_sodium_limit_mg' => (float) $computed['daily_sodium_limit_mg'],
            'daily_fat_limit_g' => (float) $computed['daily_fat_limit_g'],
            'daily_sat_fat_limit_g' => (float) $computed['daily_sat_fat_limit_g'],
        ];
    }

    /**
     * Evaluasi 1 item atau multi-item (1 Piring Utuh) terhadap saldo harian dinamis profil.
     *
     * @param  array<int, array{food: Food, serving_count: float, preparation_code?: ?string, modifiers: array<int, array{modifier: FoodModifier, qty: int, level?: ?string}>}>  $resolvedItems
     * @param  array{calories?: float, protein_g?: float, carbs_g?: float, fat_g?: float, sugar_g?: float, sodium_mg?: float, saturated_fat_g?: float}  $consumedTotals
     */
    public function evaluatePlate(
        Profile $profile,
        array $resolvedItems,
        array $consumedTotals = [],
        bool $includeSafeTwins = true
    ): array {
        $limits = $this->resolveLimits($profile);
        $conditions = array_values(array_unique((array) ($profile->conditions ?? [])));
        $allergens = array_values(array_unique((array) ($profile->allergens ?? [])));

        $consumed = [
            'calories' => round((float) ($consumedTotals['calories'] ?? 0), 1),
            'protein_g' => round((float) ($consumedTotals['protein_g'] ?? 0), 1),
            'carbs_g' => round((float) ($consumedTotals['carbs_g'] ?? 0), 1),
            'fat_g' => round((float) ($consumedTotals['fat_g'] ?? 0), 1),
            'sugar_g' => round((float) ($consumedTotals['sugar_g'] ?? 0), 1),
            'sodium_mg' => round((float) ($consumedTotals['sodium_mg'] ?? 0), 1),
            'saturated_fat_g' => round((float) ($consumedTotals['saturated_fat_g'] ?? 0), 1),
        ];

        $plate = [
            'calories' => 0.0,
            'protein_g' => 0.0,
            'carbs_g' => 0.0,
            'fat_g' => 0.0,
            'sugar_g' => 0.0,
            'sodium_mg' => 0.0,
            'saturated_fat_g' => 0.0,
            'estimated_price_idr' => 0,
        ];

        $plateAllergens = [];
        $candidatePositiveTags = [];
        $hasAnimalHighPurine = false;
        $hasGoutModifier = false;
        $hasGerdTrigger = false;
        $hasSoupyFluid = false;
        $hasProtectiveVeg = false;
        $hasCarbs = false;
        $activeStepModifiers = [];
        $activeSwitchModifiers = [];
        $itemFoodIds = [];
        $primaryFood = null;

        foreach ($resolvedItems as $entry) {
            /** @var Food $food */
            $food = $entry['food'];
            $servings = (float) ($entry['serving_count'] ?? 1.0);
            $prepCode = $entry['preparation_code'] ?? null;
            $itemModifiers = $entry['modifiers'] ?? [];

            if ($primaryFood === null) {
                $primaryFood = $food;
            }
            $itemFoodIds[] = $food->id;

            $itemCal = (float) $food->calorie_kcal;
            $itemPro = (float) $food->protein_g;
            $itemCarbs = (float) $food->carbs_g;
            $itemFat = (float) $food->fat_g;
            $itemSatFat = (float) $food->saturated_fat_g;
            $itemSugar = (float) $food->sugar_g;
            $itemSodium = (float) $food->sodium_mg;
            $itemAllergens = (array) ($food->allergen_tags ?? []);

            // Apply preparation delta if chosen
            if ($prepCode !== null && ! empty($food->preparations)) {
                foreach ($food->preparations as $prep) {
                    if (($prep['code'] ?? null) === $prepCode) {
                        $itemCal = max(0, $itemCal + (float) ($prep['calorie_delta'] ?? 0));
                        $itemPro = max(0, $itemPro + (float) ($prep['protein_delta'] ?? 0));
                        $itemCarbs = max(0, $itemCarbs + (float) ($prep['carbs_delta'] ?? 0));
                        $itemFat = max(0, $itemFat + (float) ($prep['fat_delta'] ?? 0));
                        $itemSatFat = max(0, $itemSatFat + (float) ($prep['saturated_fat_delta'] ?? 0));
                        $itemSugar = max(0, $itemSugar + (float) ($prep['sugar_delta'] ?? 0));
                        $itemSodium = max(0, $itemSodium + (float) ($prep['sodium_delta'] ?? 0));
                        if (! empty($prep['extra_allergens'])) {
                            $itemAllergens = array_merge($itemAllergens, (array) $prep['extra_allergens']);
                        }
                        break;
                    }
                }
            }

            $plate['calories'] += $itemCal * $servings;
            $plate['protein_g'] += $itemPro * $servings;
            $plate['carbs_g'] += $itemCarbs * $servings;
            $plate['fat_g'] += $itemFat * $servings;
            $plate['saturated_fat_g'] += $itemSatFat * $servings;
            $plate['sugar_g'] += $itemSugar * $servings;
            $plate['sodium_mg'] += $itemSodium * $servings;
            $plate['estimated_price_idr'] += (int) round($food->estimated_price_idr * $servings);

            $plateAllergens = array_merge($plateAllergens, $itemAllergens);
            $candidatePositiveTags = array_merge($candidatePositiveTags, (array) ($food->positive_tags ?? []));

            // Anti-mitos Gout: hanya purin hewani tinggi (is_plant_purine = false) yang memicu Gout
            if ($food->purine_level === 'high' && ! $food->is_plant_purine) {
                $hasAnimalHighPurine = true;
            }
            if ($food->is_gerd_trigger) {
                $hasGerdTrigger = true;
            }
            if ($food->is_soupy_fluid) {
                $hasSoupyFluid = true;
            }
            if ($food->is_protective_veg) {
                $hasProtectiveVeg = true;
            }
            if (($itemCarbs * $servings) >= 20.0) {
                $hasCarbs = true;
            }

            // Apply modifiers
            foreach ($itemModifiers as $modEntry) {
                /** @var FoodModifier $mod */
                $mod = $modEntry['modifier'];
                $qty = max(1, (int) ($modEntry['qty'] ?? 1));
                $levelKey = $modEntry['level'] ?? null;

                $modNutrition = $this->computeModifierImpact($mod, $qty, $levelKey);

                $plate['calories'] = max(0, $plate['calories'] + $modNutrition['calories']);
                $plate['protein_g'] = max(0, $plate['protein_g'] + $modNutrition['protein_g']);
                $plate['carbs_g'] = max(0, $plate['carbs_g'] + $modNutrition['carbs_g']);
                $plate['fat_g'] = max(0, $plate['fat_g'] + $modNutrition['fat_g']);
                $plate['saturated_fat_g'] = max(0, $plate['saturated_fat_g'] + $modNutrition['saturated_fat_g']);
                $plate['sugar_g'] = max(0, $plate['sugar_g'] + $modNutrition['sugar_g']);
                $plate['sodium_mg'] = max(0, $plate['sodium_mg'] + $modNutrition['sodium_mg']);

                if (! $modNutrition['suppress_allergens']) {
                    $plateAllergens = array_merge($plateAllergens, (array) ($mod->allergen_tags ?? []));
                }

                if ($mod->triggers_gout) {
                    $hasGoutModifier = true;
                }
                if ($mod->triggers_gerd && ! $modNutrition['suppress_allergens']) {
                    $hasGerdTrigger = true;
                }
                if ($mod->is_fluid && ! $modNutrition['suppress_allergens']) {
                    $hasSoupyFluid = true;
                }

                if ($mod->regime === 'dose_stepper') {
                    $activeStepModifiers[] = ['modifier' => $mod, 'qty' => $qty];
                } elseif ($mod->regime === 'sweetness_switch') {
                    $activeSwitchModifiers[] = ['modifier' => $mod, 'level' => $modNutrition['level_used']];
                }
            }
        }

        foreach (['calories', 'protein_g', 'carbs_g', 'fat_g', 'saturated_fat_g', 'sugar_g', 'sodium_mg'] as $k) {
            $plate[$k] = round($plate[$k], 1);
        }

        $projected = [
            'calories' => round($consumed['calories'] + $plate['calories'], 1),
            'protein_g' => round($consumed['protein_g'] + $plate['protein_g'], 1),
            'carbs_g' => round($consumed['carbs_g'] + $plate['carbs_g'], 1),
            'fat_g' => round($consumed['fat_g'] + $plate['fat_g'], 1),
            'sugar_g' => round($consumed['sugar_g'] + $plate['sugar_g'], 1),
            'sodium_mg' => round($consumed['sodium_mg'] + $plate['sodium_mg'], 1),
            'saturated_fat_g' => round($consumed['saturated_fat_g'] + $plate['saturated_fat_g'], 1),
        ];

        $remainingAfter = [
            'calories' => round($limits['daily_calorie_target'] - $projected['calories'], 1),
            'protein_g' => round($limits['daily_protein_target'] - $projected['protein_g'], 1),
            'sugar_g' => round($limits['daily_sugar_limit_g'] - $projected['sugar_g'], 1),
            'sodium_mg' => round($limits['daily_sodium_limit_mg'] - $projected['sodium_mg'], 1),
            'fat_g' => round($limits['daily_fat_limit_g'] - $projected['fat_g'], 1),
            'saturated_fat_g' => round($limits['daily_sat_fat_limit_g'] - $projected['saturated_fat_g'], 1),
        ];

        // Evaluate traffic-light status & triggers
        $status = 'green';
        $triggers = [];
        $warnings = [];
        $hasAllergenTrigger = false;

        $plateAllergens = array_values(array_unique($plateAllergens));
        $matchedAllergens = array_values(array_intersect($plateAllergens, $allergens));
        if (! empty($matchedAllergens)) {
            $status = 'red';
            $hasAllergenTrigger = true;
            foreach ($matchedAllergens as $tag) {
                $triggers[] = "allergen_{$tag}";
                $warnings[] = "Peringatan Alergen (PerBPOM): mengandung {$tag} yang terdaftar pada profil Anda.";
            }
        }

        if (in_array('asam_urat', $conditions, true) && ($hasAnimalHighPurine || $hasGoutModifier)) {
            $status = 'red';
            $triggers[] = 'gout_high_purine';
            $warnings[] = 'Pemicu Asam Urat: mengandung purin hewani tinggi atau emping melinjo (Tempe/Tahu tetap aman).';
        }

        if (in_array('gerd', $conditions, true) && $hasGerdTrigger) {
            $status = 'red';
            $triggers[] = 'gerd_trigger';
            $warnings[] = 'Pemicu GERD: hidangan atau tambahan pedas/asam/berlemak tinggi berisiko memicu refluks.';
        }

        $hasCondition = ! empty($conditions);
        $isGymSurplus = $profile->view_mode === 'gym' && $profile->gym_goal === 'surplus';
        $nonSugarYellowPct = $profile->fasting_mode ? 0.55 : 0.40;
        $nonSugarRedPct = $profile->fasting_mode ? 0.75 : 0.60;

        $gglChecks = [
            ['key' => 'sugar_g', 'limit' => $limits['daily_sugar_limit_g'], 'code' => 'sugar_high', 'label' => 'Gula', 'yellow_single' => 0.40, 'red_single' => 0.60],
            ['key' => 'sodium_mg', 'limit' => $limits['daily_sodium_limit_mg'], 'code' => 'sodium_high', 'label' => 'Natrium/Garam', 'yellow_single' => $nonSugarYellowPct, 'red_single' => $nonSugarRedPct],
            ['key' => 'saturated_fat_g', 'limit' => $limits['daily_sat_fat_limit_g'], 'code' => 'saturated_fat_high', 'label' => 'Lemak Jenuh', 'yellow_single' => $nonSugarYellowPct, 'red_single' => $nonSugarRedPct],
        ];

        if (! $isGymSurplus) {
            $gglChecks[] = ['key' => 'fat_g', 'limit' => $limits['daily_fat_limit_g'], 'code' => 'fat_high', 'label' => 'Lemak Total', 'yellow_single' => $nonSugarYellowPct, 'red_single' => $nonSugarRedPct];
        }

        foreach ($gglChecks as $check) {
            $limit = max(0.1, (float) $check['limit']);
            $singleRatio = $plate[$check['key']] / $limit;
            $cumRatio = $projected[$check['key']] / $limit;

            if ($cumRatio > 1.0 || ($hasCondition && $singleRatio > $check['red_single'])) {
                $status = 'red';
                $triggers[] = $check['code'];
                $warnings[] = "{$check['label']} melampaui batas aman harian/sesi untuk profil ini.";
            } elseif ($cumRatio >= 0.75 || $singleRatio > $check['yellow_single']) {
                if ($status === 'green') {
                    $status = 'yellow';
                }
                $triggers[] = $check['code'];
                $warnings[] = "{$check['label']} mendekati batas harian — pertimbangkan porsi atau tambahan lebih ringan.";
            }
        }

        // Red-flag clinical warnings (zero KCl recommendation!)
        if ($profile->fluid_restriction && $hasSoupyFluid) {
            $warnings[] = 'Pengingat Batasan Cairan: kuah dan minuman ikut dihitung ke dalam batas cairan harian dokter Anda.';
        }
        if ($profile->uses_insulin) {
            if ($profile->fasting_mode) {
                $warnings[] = 'Pola Puasa dengan Insulin (IDF-DAR 2021): wajib konsultasikan jadwal makan dan dosis obat dengan dokter Anda.';
            } else {
                $warnings[] = 'Pengguna Insulin (Prinsip 3J): jaga keteraturan porsi karbohidrat, hindari pemotongan ekstrem mendadak.';
            }
        }
        if ($profile->has_ckd) {
            $warnings[] = 'Pagar Ginjal (CKD — KDIGO 2024): target protein dikunci konservatif (0.8 g/kgBB) dan natrium dibatasi ketat.';
        }

        // Food Sequencing positive note (DM only, disabled when CKD active)
        $foodSequencingNote = null;
        if (in_array('diabetes', $conditions, true) && ! $profile->has_ckd && $hasProtectiveVeg && $hasCarbs) {
            $foodSequencingNote = 'Efek Pelindung Sayur (Food Sequencing): santap sayur berserat dan lauk protein terlebih dahulu sebelum karbohidrat untuk membantu meredam lonjakan gula darah.';
        }

        // Anti-Health Halo positive tags (ALWAYS empty on RED, hide tinggi_protein on CKD, max 2)
        $positiveTags = $this->filterPositiveTags($candidatePositiveTags, $status, $profile);

        // Modifier safe limits ("Batas amanmu hari ini: X sdm")
        $modifierSafeLimits = $this->computeModifierSafeLimits($activeStepModifiers, $consumed, $limits);

        // Adaptive Micro-Preview per view_mode
        $microPreview = $this->buildMicroPreview($profile, $plate, $status, $triggers);

        // 2-Tier Escalation
        $escalation = $this->buildEscalation(
            $profile,
            $status,
            $triggers,
            $hasAllergenTrigger,
            $resolvedItems,
            $activeStepModifiers,
            $activeSwitchModifiers,
            $consumed,
            $primaryFood,
            $itemFoodIds,
            $includeSafeTwins
        );

        return [
            'status_color' => $status,
            'limits' => $limits,
            'consumed_before' => $consumed,
            'plate_totals' => $plate,
            'projected_totals' => $projected,
            'remaining_after' => $remainingAfter,
            'trigger_codes' => array_values(array_unique($triggers)),
            'clinical_warnings' => array_values(array_unique($warnings)),
            'food_sequencing_note' => $foodSequencingNote,
            'micro_preview' => $microPreview,
            'modifier_safe_limits' => $modifierSafeLimits,
            'positive_tags' => $positiveTags,
            'escalation' => $escalation,
        ];
    }

    /**
     * Evaluasi 1 makanan untuk Mode Jelajah "Aman Untukmu" (memisahkan sifat umum vs sisa jatah hari ini).
     * Menerapkan default_modifier_codes agar minuman racik/komposit dinilai sesuai sajian defaultnya.
     *
     * @param  array<string, FoodModifier>|null  $modifiersByCode
     */
    public function evaluateSingleFood(Profile $profile, Food $food, array $consumedTotals = [], ?array $modifiersByCode = null): array
    {
        $defaultModifiers = $this->resolveDefaultModifiersForFood($food, $modifiersByCode);
        $item = [['food' => $food, 'serving_count' => 1.0, 'preparation_code' => null, 'modifiers' => $defaultModifiers]];

        $intrinsic = $this->evaluatePlate($profile, $item, [], false);
        $remaining = $this->evaluatePlate($profile, $item, $consumedTotals, false);

        return [
            'intrinsic_status' => $intrinsic['status_color'],
            'intrinsic_label' => 'Untuk kondisimu (sifat umum)',
            'remaining_balance_status' => $remaining['status_color'],
            'remaining_balance_label' => 'Sisa jatahmu hari ini',
            'positive_tags' => $remaining['positive_tags'],
            'trigger_codes' => $remaining['trigger_codes'],
        ];
    }

    /**
     * @param  array<string, FoodModifier>|null  $modifiersByCode
     * @return array<int, array{modifier: FoodModifier, qty: int, level: ?string}>
     */
    private function resolveDefaultModifiersForFood(Food $food, ?array $modifiersByCode = null): array
    {
        $codes = (array) ($food->default_modifier_codes ?? []);
        if (empty($codes)) {
            return [];
        }

        if ($modifiersByCode === null) {
            $modifiersByCode = FoodModifier::whereIn('code', $codes)->get()->keyBy('code')->all();
        }

        $resolved = [];
        foreach ($codes as $code) {
            if (isset($modifiersByCode[$code])) {
                $resolved[] = [
                    'modifier' => $modifiersByCode[$code],
                    'qty' => 1,
                    'level' => null,
                ];
            }
        }

        return $resolved;
    }

    /**
     * Validasi dan resolusi daftar modifier secara seragam untuk meal-check & food logs.
     *
     * @param  array<int, array{code: string, qty?: int, level?: ?string}>  $rawModifiers
     * @param  array<string, FoodModifier>|null  $modifiersByCode
     * @return array<int, array{modifier: FoodModifier, qty: int, level: ?string}>
     */
    public function validateAndResolveModifiers(array $rawModifiers, ?array $modifiersByCode = null, string $fieldPrefix = 'modifiers'): array
    {
        if (empty($rawModifiers)) {
            return [];
        }

        if ($modifiersByCode === null) {
            $codes = array_values(array_unique(array_column($rawModifiers, 'code')));
            $modifiersByCode = FoodModifier::whereIn('code', $codes)->get()->keyBy('code')->all();
        }

        $resolved = [];
        foreach ($rawModifiers as $mIdx => $modInput) {
            $code = (string) ($modInput['code'] ?? '');
            if (! isset($modifiersByCode[$code])) {
                throw ValidationException::withMessages([
                    "{$fieldPrefix}.{$mIdx}.code" => ["Modifier '{$code}' tidak ditemukan."],
                ]);
            }

            /** @var FoodModifier $mod */
            $mod = $modifiersByCode[$code];
            $qty = (int) ($modInput['qty'] ?? 1);

            if ($mod->regime === 'binary_zero_tolerance' && $qty > 1) {
                throw ValidationException::withMessages([
                    "{$fieldPrefix}.{$mIdx}.qty" => ["Tambahan {$mod->name} bersifat biner (zero-tolerance) dan tidak menerima multiplier lebih dari 1."],
                ]);
            }

            if ($mod->regime === 'dose_stepper' && $qty > $mod->max_steps) {
                throw ValidationException::withMessages([
                    "{$fieldPrefix}.{$mIdx}.qty" => ["Maksimal takaran {$mod->name} adalah {$mod->max_steps} {$mod->unit_label}."],
                ]);
            }

            $resolved[] = [
                'modifier' => $mod,
                'qty' => $qty,
                'level' => $modInput['level'] ?? null,
            ];
        }

        return $resolved;
    }

    /**
     * Evaluasi GGL untuk entri Quick Add Mode Gym (termasuk proteksi Anti-Hijau Palsu).
     *
     * @param  array{sugar_g: float, sodium_mg: float, saturated_fat_g: float, fat_g: float}  $quickGgl
     * @param  array{sugar_g?: float, sodium_mg?: float, saturated_fat_g?: float, fat_g?: float}  $consumedBefore
     * @return array{status_color: string, trigger_codes: array<int, string>, clinical_notes: array<int, string>}
     */
    public function evaluateQuickAddGgl(
        Profile $profile,
        array $quickGgl,
        array $consumedBefore,
        string $quickType,
        bool $hasAllExplicitGgl
    ): array {
        $limits = $this->resolveLimits($profile);
        $conditions = array_values(array_unique((array) ($profile->conditions ?? [])));
        $hasCondition = ! empty($conditions) || $profile->has_ckd || $profile->uses_insulin;
        $isGymSurplus = $profile->view_mode === 'gym' && $profile->gym_goal === 'surplus';
        $nonSugarYellowPct = $profile->fasting_mode ? 0.55 : 0.40;
        $nonSugarRedPct = $profile->fasting_mode ? 0.75 : 0.60;

        $status = 'green';
        $triggers = [];
        $notes = [];

        $checks = [
            ['key' => 'sugar_g', 'limit' => $limits['daily_sugar_limit_g'], 'code' => 'sugar_high', 'label' => 'Gula', 'yellow_single' => 0.40, 'red_single' => 0.60],
            ['key' => 'sodium_mg', 'limit' => $limits['daily_sodium_limit_mg'], 'code' => 'sodium_high', 'label' => 'Natrium/Garam', 'yellow_single' => $nonSugarYellowPct, 'red_single' => $nonSugarRedPct],
            ['key' => 'saturated_fat_g', 'limit' => $limits['daily_sat_fat_limit_g'], 'code' => 'saturated_fat_high', 'label' => 'Lemak Jenuh', 'yellow_single' => $nonSugarYellowPct, 'red_single' => $nonSugarRedPct],
        ];
        if (! $isGymSurplus) {
            $checks[] = ['key' => 'fat_g', 'limit' => $limits['daily_fat_limit_g'], 'code' => 'fat_high', 'label' => 'Lemak Total', 'yellow_single' => $nonSugarYellowPct, 'red_single' => $nonSugarRedPct];
        }

        foreach ($checks as $check) {
            $limit = max(0.1, (float) $check['limit']);
            $itemVal = (float) ($quickGgl[$check['key']] ?? 0);
            $cumVal = (float) ($consumedBefore[$check['key']] ?? 0) + $itemVal;
            $singleRatio = $itemVal / $limit;
            $cumRatio = $cumVal / $limit;

            if ($cumRatio > 1.0 || ($hasCondition && $singleRatio > $check['red_single'])) {
                $status = 'red';
                $triggers[] = $check['code'];
                $notes[] = "{$check['label']} pada Quick Add melampaui batas aman harian/sesi untuk profil ini.";
            } elseif ($cumRatio >= 0.75 || $singleRatio > $check['yellow_single']) {
                if ($status === 'green') {
                    $status = 'yellow';
                }
                $triggers[] = $check['code'];
                $notes[] = "{$check['label']} pada Quick Add mendekati batas harian.";
            }
        }

        // Anti-Hijau Palsu: Gym komorbid + makanan_biasa tanpa angka GGL lengkap -> tidak boleh Hijau
        if ($status === 'green' && $hasCondition && $quickType === 'makanan_biasa' && ! $hasAllExplicitGgl) {
            $status = 'yellow';
            $triggers[] = 'ggl_unverified_quick_add';
            $notes[] = 'GGL (gula, natrium, lemak jenuh) tidak diisi lengkap untuk makanan biasa pada profil komorbid — status tidak dinilai Hijau demi keamanan kondisimu.';
        }

        return [
            'status_color' => $status,
            'trigger_codes' => array_values(array_unique($triggers)),
            'clinical_notes' => array_values(array_unique($notes)),
        ];
    }

    /**
     * Hitung kontribusi nutrisi 1 modifier (dose_stepper, sweetness_switch, binary_zero_tolerance).
     */
    public function computeModifierImpact(FoodModifier $mod, int $qty = 1, ?string $levelKey = null): array
    {
        if ($mod->regime === 'sweetness_switch' && is_array($mod->levels) && ! empty($mod->levels)) {
            $chosenKey = ($levelKey !== null && array_key_exists($levelKey, $mod->levels))
                ? $levelKey
                : array_key_last($mod->levels);

            $level = $mod->levels[$chosenKey];

            return [
                'calories' => (float) ($level['calorie_kcal'] ?? 0),
                'protein_g' => (float) ($level['protein_g'] ?? 0),
                'carbs_g' => (float) ($level['carbs_g'] ?? 0),
                'fat_g' => (float) ($level['fat_g'] ?? 0),
                'saturated_fat_g' => (float) ($level['saturated_fat_g'] ?? 0),
                'sugar_g' => (float) ($level['sugar_g'] ?? 0),
                'sodium_mg' => (float) ($level['sodium_mg'] ?? 0),
                'suppress_allergens' => (bool) ($level['suppress_allergens'] ?? false),
                'level_used' => (string) $chosenKey,
            ];
        }

        $mult = $mod->regime === 'binary_zero_tolerance' ? 1 : max(1, $qty);

        return [
            'calories' => (float) $mod->calorie_kcal * $mult,
            'protein_g' => (float) $mod->protein_g * $mult,
            'carbs_g' => (float) $mod->carbs_g * $mult,
            'fat_g' => (float) $mod->fat_g * $mult,
            'saturated_fat_g' => (float) $mod->saturated_fat_g * $mult,
            'sugar_g' => (float) $mod->sugar_g * $mult,
            'sodium_mg' => (float) $mod->sodium_mg * $mult,
            'suppress_allergens' => false,
            'level_used' => null,
        ];
    }

    private function filterPositiveTags(array $candidateTags, string $status, Profile $profile): array
    {
        // Anti-Health Halo: WAJIB kosong saat status MERAH
        if ($status === 'red') {
            return [];
        }

        $tags = array_values(array_unique($candidateTags));

        // CKD Guardrail: WAJIB sembunyikan tinggi_protein saat CKD aktif
        if ($profile->has_ckd) {
            $tags = array_values(array_filter($tags, fn (string $t) => $t !== 'tinggi_protein'));
        }

        $priorityOrder = match ($profile->view_mode) {
            'gym' => ['tinggi_protein', 'rendah_lemak_jenuh', 'tinggi_serat', 'hemat_bergizi', 'kaya_kalsium', 'mudah_dikunyah'],
            'tampilan_simpel' => ['mudah_dikunyah', 'kaya_kalsium', 'tinggi_serat', 'rendah_lemak_jenuh', 'tinggi_protein', 'hemat_bergizi'],
            default => ['hemat_bergizi', 'tinggi_serat', 'rendah_lemak_jenuh', 'tinggi_protein', 'kaya_kalsium', 'mudah_dikunyah'],
        };

        usort($tags, function (string $a, string $b) use ($priorityOrder): int {
            $pa = array_search($a, $priorityOrder, true);
            $pb = array_search($b, $priorityOrder, true);

            return ($pa === false ? 99 : $pa) <=> ($pb === false ? 99 : $pb);
        });

        return array_slice($tags, 0, 2);
    }

    private function computeModifierSafeLimits(array $activeStepModifiers, array $consumed, array $limits): array
    {
        $remSugar = max(0.0, $limits['daily_sugar_limit_g'] - $consumed['sugar_g']);
        $remSodium = max(0.0, $limits['daily_sodium_limit_mg'] - $consumed['sodium_mg']);

        $result = [];
        $seen = [];

        foreach ($activeStepModifiers as $entry) {
            /** @var FoodModifier $mod */
            $mod = $entry['modifier'];
            if (isset($seen[$mod->code])) {
                continue;
            }
            $seen[$mod->code] = true;

            $caps = [$mod->max_steps];
            if ($mod->sugar_g > 0) {
                $caps[] = (int) floor($remSugar / $mod->sugar_g);
            }
            if ($mod->sodium_mg > 0) {
                $caps[] = (int) floor($remSodium / $mod->sodium_mg);
            }

            $safeMax = max(0, min($caps));

            $result[] = [
                'modifier_code' => $mod->code,
                'modifier_name' => $mod->name,
                'unit_label' => $mod->unit_label,
                'selected_qty' => (int) $entry['qty'],
                'safe_max_steps_today' => $safeMax,
                'hint' => "Batas amanmu hari ini: {$safeMax} {$mod->unit_label}",
            ];
        }

        return $result;
    }

    private function buildMicroPreview(Profile $profile, array $plate, string $status, array $triggers): array
    {
        if ($profile->view_mode === 'tampilan_simpel') {
            $icons = [];
            $hasAllergen = collect($triggers)->contains(fn (string $t) => str_starts_with($t, 'allergen_'));

            if ($hasAllergen) {
                $icons[] = '🚫 Mengandung alergen — jangan dimakan';
            }
            if (in_array('gout_high_purine', $triggers, true)) {
                $icons[] = '🔴 Pemicu asam urat — hindari';
            }
            if (in_array('gerd_trigger', $triggers, true)) {
                $icons[] = '🔴 Pemicu GERD — hindari';
            }
            if (in_array('sugar_high', $triggers, true)) {
                $icons[] = '🍬 Gula terlalu tinggi';
            }
            if (in_array('sodium_high', $triggers, true)) {
                $icons[] = '🧂 Garam terlalu tinggi';
            }
            if (in_array('saturated_fat_high', $triggers, true) || in_array('fat_high', $triggers, true)) {
                $icons[] = '🫧 Minyak / santan tinggi';
            }
            if ($status === 'green') {
                $icons = ['🟢 Aman dimakan'];
            } elseif (empty($icons)) {
                $icons[] = $status === 'red' ? '🔴 Tidak disarankan' : '🟡 Makan sedikit saja';
            }

            return [
                'format' => 'visual_icons',
                'summary_line' => implode(' · ', $icons),
                'icons' => $icons,
            ];
        }

        if ($profile->view_mode === 'gym') {
            return [
                'format' => 'gym_macros',
                'summary_line' => "{$plate['calories']} kkal · {$plate['protein_g']}g protein (Gula {$plate['sugar_g']}g, Na {$plate['sodium_mg']}mg)",
                'calories' => $plate['calories'],
                'protein_g' => $plate['protein_g'],
                'sugar_g' => $plate['sugar_g'],
                'sodium_mg' => $plate['sodium_mg'],
            ];
        }

        return [
            'format' => 'general_ggl',
            'summary_line' => "Gula {$plate['sugar_g']}g · Natrium {$plate['sodium_mg']}mg · Lemak jenuh {$plate['saturated_fat_g']}g",
            'sugar_g' => $plate['sugar_g'],
            'sodium_mg' => $plate['sodium_mg'],
            'saturated_fat_g' => $plate['saturated_fat_g'],
        ];
    }

    private function buildEscalation(
        Profile $profile,
        string $status,
        array $triggers,
        bool $hasAllergenTrigger,
        array $resolvedItems,
        array $activeStepModifiers,
        array $activeSwitchModifiers,
        array $consumed,
        ?Food $primaryFood,
        array $itemFoodIds,
        bool $includeSafeTwins
    ): array {
        $tier1 = [];
        $tier2 = [];

        if ($status !== 'green') {
            // Tangga 1: Micro-Swap tanpa ganti menu
            foreach ($resolvedItems as $entry) {
                /** @var Food $food */
                $food = $entry['food'];
                foreach ((array) ($food->preparations ?? []) as $prep) {
                    if ((float) ($prep['sodium_delta'] ?? 0) < 0 || (float) ($prep['fat_delta'] ?? 0) < 0 || (float) ($prep['sugar_delta'] ?? 0) < 0) {
                        if (($entry['preparation_code'] ?? null) !== ($prep['code'] ?? null)) {
                            $tier1[] = "Ganti olahan {$food->food_name} ke \"{$prep['label']}\" tanpa ganti menu.";
                            break;
                        }
                    }
                }
            }

            foreach ($activeStepModifiers as $entry) {
                /** @var FoodModifier $mod */
                $mod = $entry['modifier'];
                $tier1[] = "Kurangi tambahan {$mod->name} menjadi paling banyak 1 {$mod->unit_label} atau tanpa tambahan.";
            }

            foreach ($activeSwitchModifiers as $entry) {
                /** @var FoodModifier $mod */
                $mod = $entry['modifier'];
                if ($mod->code === 'level_manis_minuman' && $entry['level'] !== 'tanpa_gula') {
                    $tier1[] = 'Ubah sakelar minuman ke "Less Sugar" atau "Tanpa Gula" untuk memangkas gula drastis.';
                } elseif ($mod->code === 'cuko_pempek' && $entry['level'] !== 'tanpa') {
                    $tier1[] = 'Pilih "Cocol Tipis" atau "Tanpa Cuko" untuk menekan gula, natrium, dan risiko alergen ebi.';
                }
            }

            if (empty($tier1) && ! $hasAllergenTrigger) {
                $tier1[] = $profile->fluid_restriction
                    ? 'Kurangi porsi menjadi 0.5 porsi biasa dan pilih lauk kukus/rebus sesuai anjuran batas cairan dokter.'
                    : 'Kurangi porsi menjadi 0.5 porsi biasa dan imbangi dengan air putih atau sayur bening non-santan.';
            }

            // Tangga 2: 2 Kembaran Aman saat MERAH
            if ($status === 'red' && $includeSafeTwins && $primaryFood !== null) {
                $candidates = Food::published()
                    ->where('category', $primaryFood->category)
                    ->whereNotIn('id', $itemFoodIds)
                    ->orderBy('sodium_mg')
                    ->get();

                if ($candidates->count() < 2) {
                    $more = Food::published()
                        ->whereNotIn('id', array_merge($itemFoodIds, $candidates->pluck('id')->all()))
                        ->orderBy('sodium_mg')
                        ->get();
                    $candidates = $candidates->concat($more);
                }

                $allModifiersByCode = FoodModifier::all()->keyBy('code')->all();

                /** @var Collection<int, Food> $candidates */
                foreach ($candidates as $candidate) {
                    if (count($tier2) >= 2) {
                        break;
                    }
                    $eval = $this->evaluatePlate($profile, [[
                        'food' => $candidate,
                        'serving_count' => 1.0,
                        'preparation_code' => null,
                        'modifiers' => $this->resolveDefaultModifiersForFood($candidate, $allModifiersByCode),
                    ]], $consumed, false);

                    if ($eval['status_color'] === 'green') {
                        $tier2[] = [
                            'food_id' => $candidate->id,
                            'food_name' => $candidate->food_name,
                            'category' => $candidate->category,
                            'estimated_price_idr' => (int) $candidate->estimated_price_idr,
                            'positive_tags' => $eval['positive_tags'],
                        ];
                    }
                }
            }
        }

        return [
            'tier_1_micro_swaps' => array_values(array_unique(array_slice($tier1, 0, 3))),
            'tier_2_safe_twins' => $tier2,
            'allow_honest_valve' => $status === 'red' && ! $hasAllergenTrigger,
        ];
    }
}
