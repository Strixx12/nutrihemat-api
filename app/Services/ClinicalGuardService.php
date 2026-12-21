<?php

namespace App\Services;

use App\Models\Food;
use App\Models\FoodModifier;
use App\Models\Profile;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class ClinicalGuardService
{
    public const KITCHEN_ALLERGEN_DERIVATIVES = [
        'ikan' => 'ikan, kaldu ikan, kecap ikan, pempek',
        'krustasea_udang_ebi' => 'udang, ebi, terasi, cuko pempek, petis',
        'moluska' => 'cumi, kerang, tiram, saus tiram',
        'kacang_tanah' => 'kacang tanah, bumbu kacang, saus pecel/gado-gado, sambal kacang',
        'kedelai' => 'tahu, tempe, kecap manis/asin, tauco, susu kedelai',
        'kacang_pohon' => 'almond, mete, kenari, hazelnut',
        'gluten_gandum' => 'tepung terigu, mie, roti, gorengan bertepung, kecap',
        'telur' => 'telur ayam/bebek, mayones, kue, adonan pempek/mie',
        'susu' => 'susu sapi, mentega, keju, krimer, kental manis',
        'sulfit' => 'buah kering, bahan pengawet minuman/saus tertentu',
    ];

    /**
     * Ambil batas harian efektif (Strictest Safe Constraint Wins).
     */
    public function resolveLimits(Profile $profile, ?array $guidelinesMap = null): array
    {
        $computed = Profile::calculateTargetsAndLimits($profile->toArray(), $guidelinesMap);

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
     * Format angka sendok teh ramah dapur Indonesia (mis. 0, ¼, ⅓, ½, ⅔, ¾, 1½, 5½).
     */
    public function formatTeaspoons(float $tsp): string
    {
        if ($tsp <= 0.05) {
            return '0';
        }
        $whole = (int) floor($tsp);
        $frac = $tsp - $whole;

        $fracSymbol = match (true) {
            $frac < 0.125 => '',
            $frac < 0.29 => '¼',
            $frac < 0.42 => '⅓',
            $frac < 0.58 => '½',
            $frac < 0.71 => '⅔',
            $frac < 0.88 => '¾',
            default => 'UP',
        };

        if ($fracSymbol === 'UP') {
            return (string) ($whole + 1);
        }

        if ($whole === 0) {
            return $fracSymbol !== '' ? $fracSymbol : '¼';
        }

        return $whole.$fracSymbol;
    }

    /**
     * Evaluasi 1 item atau multi-item (1 Piring Utuh) terhadap saldo harian dinamis profil (v3.0 — FINAL LOCKED).
     *
     * @param  array<int, array{food: Food, serving_count: float, preparation_code?: ?string, cup_size?: ?string, modifiers: array<int, array{modifier: FoodModifier, qty: int, level?: ?string}>}>  $resolvedItems
     * @param  array{calories?: float, protein_g?: float, carbs_g?: float, fat_g?: float, sugar_g?: float, sodium_mg?: float, saturated_fat_g?: float}  $consumedTotals
     */
    public function evaluatePlate(
        Profile $profile,
        array $resolvedItems,
        array $consumedTotals = [],
        bool $includeSafeTwins = true,
        ?array $guidelinesMap = null,
        bool $isGuest = false
    ): array {
        $limits = $this->resolveLimits($profile, $guidelinesMap);
        $conditions = array_values(array_unique((array) ($profile->conditions ?? [])));
        $allergens = array_values(array_unique((array) ($profile->allergens ?? [])));
        $hasClinicalCondition = ! empty($conditions) || (bool) $profile->uses_insulin;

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
        $hasPlantPurineSoy = false;
        $hasGoutModifier = false;
        $hasGerdTrigger = false;
        $hasSoupyFluid = false;
        $hasProtectiveVeg = false;
        $hasWarungCrossContamRisk = false;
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
            $cupSize = $entry['cup_size'] ?? null;
            $cupMult = ($food->food_type === 'drink' && $cupSize === 'besar') ? 1.5 : 1.0;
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

            $effMult = $servings * $cupMult;
            $plate['calories'] += $itemCal * $effMult;
            $plate['protein_g'] += $itemPro * $effMult;
            $plate['carbs_g'] += $itemCarbs * $effMult;
            $plate['fat_g'] += $itemFat * $effMult;
            $plate['saturated_fat_g'] += $itemSatFat * $effMult;
            $plate['sugar_g'] += $itemSugar * $effMult;
            $plate['sodium_mg'] += $itemSodium * $effMult;
            $plate['estimated_price_idr'] += (int) round($food->estimated_price_idr * $servings);

            $plateAllergens = array_merge($plateAllergens, $itemAllergens);
            $candidatePositiveTags = array_merge($candidatePositiveTags, (array) ($food->positive_tags ?? []));

            // Anti-mitos Gout: hanya purin hewani tinggi (is_plant_purine = false) yang memicu Gout
            if ($food->purine_level === 'high' && ! $food->is_plant_purine) {
                $hasAnimalHighPurine = true;
            }
            if ($food->is_plant_purine && in_array('kedelai', (array) ($food->allergen_tags ?? []), true)) {
                $hasPlantPurineSoy = true;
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
            if ($food->has_warung_cross_contam_risk) {
                $hasWarungCrossContamRisk = true;
            }
            if (($itemCarbs * $effMult) >= 20.0) {
                $hasCarbs = true;
            }

            foreach ($itemModifiers as $modEntry) {
                /** @var FoodModifier $mod */
                $mod = $modEntry['modifier'];
                $qty = max(1, (int) ($modEntry['qty'] ?? 1));
                $levelKey = $modEntry['level'] ?? null;

                $modNutrition = $this->computeModifierImpact($mod, $qty, $levelKey);

                $plate['calories'] = max(0, $plate['calories'] + ($modNutrition['calories'] * $cupMult));
                $plate['protein_g'] = max(0, $plate['protein_g'] + ($modNutrition['protein_g'] * $cupMult));
                $plate['carbs_g'] = max(0, $plate['carbs_g'] + ($modNutrition['carbs_g'] * $cupMult));
                $plate['fat_g'] = max(0, $plate['fat_g'] + ($modNutrition['fat_g'] * $cupMult));
                $plate['saturated_fat_g'] = max(0, $plate['saturated_fat_g'] + ($modNutrition['saturated_fat_g'] * $cupMult));
                $plate['sugar_g'] = max(0, $plate['sugar_g'] + ($modNutrition['sugar_g'] * $cupMult));
                $plate['sodium_mg'] = max(0, $plate['sodium_mg'] + ($modNutrition['sodium_mg'] * $cupMult));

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

        // Evaluate 3 Pure Colors (green/yellow/red) + neutral (CKD Hard Lock)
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

            if ($cumRatio > 1.0 || ($hasClinicalCondition && $singleRatio > $check['red_single'])) {
                $triggers[] = $check['code'];
                if ($hasClinicalCondition) {
                    $status = 'red';
                    $warnings[] = "{$check['label']} melampaui batas aman harian/sesi untuk profil ini.";
                } else {
                    // v3.0 3 Warna Murni: profil sehat / Gym non-klinis MENTOK di Kuning Hangat!
                    if ($status === 'green') {
                        $status = 'yellow';
                    }
                    $warnings[] = "{$check['label']} cukup padat — yuk imbangi di jam makan berikutnya.";
                }
            } elseif ($cumRatio >= 0.75 || $singleRatio > $check['yellow_single']) {
                if ($status === 'green') {
                    $status = 'yellow';
                }
                $triggers[] = $check['code'];
                $warnings[] = "{$check['label']} mendekati batas harian — pertimbangkan porsi atau tambahan lebih ringan.";
            }
        }

        // CKD Hard Lock (KDIGO 2024): alihkan evaluasi non-alergen ke Mode Transparansi Nutrien Netral (⚪)
        if ($profile->has_ckd && ! $hasAllergenTrigger) {
            $status = 'neutral';
        }

        // Red-flag clinical warnings (zero KCl recommendation!)
        if ($profile->fluid_restriction && $hasSoupyFluid) {
            $warnings[] = 'Pengingat Batasan Cairan: kuah dan minuman ikut dihitung ke dalam batas cairan harian dokter Anda.';
        }
        if ($profile->uses_insulin) {
            if ($profile->fasting_mode) {
                $warnings[] = 'Pola Puasa dengan Insulin (IDF-DAR 2021): wajib konsultasikan jadwal makan dan dosis obat dengan dokter Anda.';
            } else {
                $warnings[] = 'Sudah suntik insulin / minum obat gula? Jangan lewatkan makan — pilih pengganti/porsi aman (Prinsip 3J).';
            }
        }
        if ($profile->has_ckd) {
            $warnings[] = 'Pagar Ginjal (CKD — KDIGO 2024): Mode Transparansi Nutrien Netral, target protein dikunci konservatif (0.8 g/kgBB) & diskusikan dengan dokter/dietisien renal.';
        }
        if (in_array('gerd', $conditions, true) && ! empty($profile->gerd_bedtime)) {
            $warnings[] = "Jadwal tidur Anda {$profile->gerd_bedtime} — beri jeda 2–3 jam sebelum berbaring.";
        }

        // Food Sequencing positive note (DM only; WAJIB MATI saat CKD atau insulin aktif per v3.0!)
        $foodSequencingNote = null;
        if (in_array('diabetes', $conditions, true) && ! $profile->has_ckd && ! $profile->uses_insulin && $hasProtectiveVeg && $hasCarbs) {
            $foodSequencingNote = 'Efek Pelindung Sayur (Food Sequencing): santap sayur berserat dan lauk protein terlebih dahulu sebelum karbohidrat untuk membantu meredam lonjakan gula darah.';
        }

        // Anti-Health Halo positive tags (WAJIB kosong saat RED, sembunyikan tinggi_protein saat CKD, max 2)
        $positiveTags = $this->filterPositiveTags($candidatePositiveTags, $status, $profile);

        // Modifier safe limits ("Batas amanmu hari ini: X sdm")
        $modifierSafeLimits = $this->computeModifierSafeLimits($activeStepModifiers, $consumed, $limits);

        // Status badge & Balance split line (Hukum 4 Blok — Blok 1)
        $statusBadge = $this->buildStatusBadge($status, $isGuest, $hasAllergenTrigger, $hasClinicalCondition);
        $balanceSplitLine = $this->computeBalanceSplitLine($consumed, $limits);

        // Contextual Slot (Hukum 4 Blok — Blok 2: TEPAT 1 prioritas tertinggi)
        $contextualSlot = $this->buildContextualSlot(
            $profile,
            $status,
            $hasAllergenTrigger,
            $matchedAllergens,
            $plate,
            $limits,
            $hasWarungCrossContamRisk,
            $hasPlantPurineSoy,
            $allergens,
            $conditions,
            $positiveTags
        );

        // Adaptive Micro-Preview per view_mode with Visual Sendok Dapur (Hukum 4 Blok — Blok 3)
        $microPreview = $this->buildMicroPreview($profile, $plate, $status, $triggers, $modifierSafeLimits);

        // 2-Tier Escalation + 💬 Bilang Gini ke Penjual (Hukum 4 Blok — Blok 4)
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
            $includeSafeTwins,
            $guidelinesMap
        );

        return [
            'card_label' => '🔍 Sedang Dicek (Belum Dicatat)',
            'status_color' => $status,
            'status_badge' => $statusBadge,
            'balance_split_line' => $balanceSplitLine,
            'contextual_slot' => $contextualSlot,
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
     *
     * @param  array<string, FoodModifier>|null  $modifiersByCode
     */
    public function evaluateSingleFood(
        Profile $profile,
        Food $food,
        array $consumedTotals = [],
        ?array $modifiersByCode = null,
        ?array $guidelinesMap = null
    ): array {
        $defaultModifiers = $this->resolveDefaultModifiersForFood($food, $modifiersByCode);
        $item = [['food' => $food, 'serving_count' => 1.0, 'preparation_code' => null, 'cup_size' => null, 'modifiers' => $defaultModifiers]];

        $intrinsic = $this->evaluatePlate($profile, $item, [], false, $guidelinesMap);
        $remaining = $this->evaluatePlate($profile, $item, $consumedTotals, false, $guidelinesMap);

        return [
            'intrinsic_status' => $intrinsic['status_color'],
            'intrinsic_label' => $profile->has_ckd ? 'Info nutrien umum (CKD netral)' : 'Untuk kondisimu (sifat umum)',
            'remaining_balance_status' => $remaining['status_color'],
            'remaining_balance_label' => 'Sisa jatahmu hari ini',
            'positive_tags' => $remaining['positive_tags'],
            'trigger_codes' => $remaining['trigger_codes'],
        ];
    }

    /**
     * Hitung Penghematan Jujur (HANYA gula tambahan & garam dari selisih sajian default → catatan aktual).
     *
     * @param  array<int, array{modifier: FoodModifier, qty: int, level: ?string}>  $actualResolvedModifiers
     * @param  array<string, FoodModifier>|null  $modifiersByCode
     * @return array{saved_sugar_g: float, saved_sodium_mg: float}
     */
    public function computeHonestSavings(
        Food $food,
        float $servingCount,
        ?string $prepCode,
        array $actualResolvedModifiers,
        ?string $cupSize = null,
        ?array $modifiersByCode = null
    ): array {
        $defaultModifiers = $this->resolveDefaultModifiersForFood($food, $modifiersByCode);

        $baseSugar = (float) $food->sugar_g * $servingCount;
        $baseSodium = (float) $food->sodium_mg * $servingCount;
        foreach ($defaultModifiers as $entry) {
            $imp = $this->computeModifierImpact($entry['modifier'], $entry['qty'], $entry['level']);
            $baseSugar += $imp['sugar_g'];
            $baseSodium += $imp['sodium_mg'];
        }

        $cupMult = ($food->food_type === 'drink' && $cupSize === 'besar') ? 1.5 : 1.0;
        $actualItemSugar = (float) $food->sugar_g;
        $actualItemSodium = (float) $food->sodium_mg;
        if ($prepCode !== null && ! empty($food->preparations)) {
            foreach ($food->preparations as $prep) {
                if (($prep['code'] ?? null) === $prepCode) {
                    $actualItemSugar = max(0, $actualItemSugar + (float) ($prep['sugar_delta'] ?? 0));
                    $actualItemSodium = max(0, $actualItemSodium + (float) ($prep['sodium_delta'] ?? 0));
                    break;
                }
            }
        }

        $actualSugar = $actualItemSugar * $servingCount * $cupMult;
        $actualSodium = $actualItemSodium * $servingCount * $cupMult;
        foreach ($actualResolvedModifiers as $entry) {
            $imp = $this->computeModifierImpact($entry['modifier'], $entry['qty'], $entry['level']);
            $actualSugar += $imp['sugar_g'] * $cupMult;
            $actualSodium += $imp['sodium_mg'] * $cupMult;
        }

        return [
            'saved_sugar_g' => round(max(0.0, $baseSugar - $actualSugar), 1),
            'saved_sodium_mg' => round(max(0.0, $baseSodium - $actualSodium), 1),
        ];
    }

    /**
     * Trik Sendok Pertama (🥢) — strip tenang pasca-simpan, berpagar klinis insulin/CKD/cairan.
     */
    public function buildFirstBiteTip(Profile $profile, ?Food $food = null): ?array
    {
        if ($profile->has_ckd) {
            return null;
        }

        if ($profile->uses_insulin) {
            return [
                'icon' => '🥢',
                'title' => 'Trik Sendok Pertama',
                'message' => 'Makan teratur sesuai jadwal insulin/obat gula — jangan tunda karbohidrat pokok.',
                'requires_ack' => $profile->view_mode === 'tampilan_simpel',
            ];
        }

        if ($profile->view_mode === 'tampilan_simpel') {
            return [
                'icon' => '🥢',
                'title' => 'Trik Sendok Pertama',
                'message' => 'Habiskan lauk protein lunak duluan agar badan tetap kuat dan bertenaga.',
                'requires_ack' => true,
            ];
        }

        if ($profile->fluid_restriction) {
            return [
                'icon' => '🥢',
                'title' => 'Trik Sendok Pertama',
                'message' => 'Suap lalapan atau lauk protein terlebih dahulu sebelum nasi agar kenyang lebih lama.',
                'requires_ack' => false,
            ];
        }

        return [
            'icon' => '🥢',
            'title' => 'Trik Sendok Pertama',
            'message' => 'Suap sayur bening/lalapan & lauk dulu sebelum nasi agar gula dan nafsu makan lebih terjaga.',
            'requires_ack' => false,
        ];
    }

    /**
     * @param  array<string, FoodModifier>|null  $modifiersByCode
     * @return array<int, array{modifier: FoodModifier, qty: int, level: ?string}>
     */
    public function resolveDefaultModifiersForFood(Food $food, ?array $modifiersByCode = null): array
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
     * Evaluasi GGL untuk entri Quick Add Mode Gym (termasuk 3 Warna Murni + CKD Hard Lock + Anti-Hijau Palsu).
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
        $hasClinicalCondition = ! empty($conditions) || (bool) $profile->uses_insulin;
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

            if ($cumRatio > 1.0 || ($hasClinicalCondition && $singleRatio > $check['red_single'])) {
                $triggers[] = $check['code'];
                if ($hasClinicalCondition) {
                    $status = 'red';
                    $notes[] = "{$check['label']} pada Quick Add melampaui batas aman harian/sesi untuk profil ini.";
                } else {
                    if ($status === 'green') {
                        $status = 'yellow';
                    }
                    $notes[] = "{$check['label']} cukup padat — yuk imbangi di jam makan berikutnya.";
                }
            } elseif ($cumRatio >= 0.75 || $singleRatio > $check['yellow_single']) {
                if ($status === 'green') {
                    $status = 'yellow';
                }
                $triggers[] = $check['code'];
                $notes[] = "{$check['label']} pada Quick Add mendekati batas harian.";
            }
        }

        // Anti-Hijau Palsu: Gym komorbid + makanan_biasa tanpa angka GGL lengkap -> tidak boleh Hijau
        if ($status === 'green' && ($hasClinicalCondition || $profile->has_ckd) && $quickType === 'makanan_biasa' && ! $hasAllExplicitGgl) {
            $status = 'yellow';
            $triggers[] = 'ggl_unverified_quick_add';
            $notes[] = 'GGL (gula, natrium, lemak jenuh) tidak diisi lengkap untuk makanan biasa pada profil komorbid — status tidak dinilai Hijau demi keamanan kondisimu.';
        }

        if ($profile->has_ckd) {
            $status = 'neutral';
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

    public function buildStatusBadge(string $status, bool $isGuest, bool $hasAllergenTrigger, bool $hasClinicalCondition): array
    {
        if ($status === 'neutral') {
            return [
                'color' => 'neutral',
                'icon' => 'ℹ',
                'label' => 'Info Nutrien Netral (Mode Khusus Ginjal)',
            ];
        }
        if ($status === 'red') {
            return [
                'color' => 'red',
                'icon' => '✕',
                'label' => $hasAllergenTrigger ? 'Mengandung Alergen — Hindari' : 'Melewati Batas Klinis Aktif',
            ];
        }
        if ($status === 'yellow') {
            return [
                'color' => 'yellow',
                'icon' => '!',
                'label' => $hasClinicalCondition ? 'Perlu Penyesuaian Porsi/Tambahan' : 'Agak Padat — Yuk Imbangi',
            ];
        }

        return [
            'color' => 'green',
            'icon' => '✓',
            'label' => $isGuest ? 'Masuk batas harian umum' : 'Aman & pas dengan saldo hari ini',
        ];
    }

    private function computeBalanceSplitLine(array $consumed, array $limits): ?string
    {
        $sugarPct = $consumed['sugar_g'] / max(0.1, (float) $limits['daily_sugar_limit_g']);
        $sodiumPct = $consumed['sodium_mg'] / max(0.1, (float) $limits['daily_sodium_limit_mg']);
        $satPct = $consumed['saturated_fat_g'] / max(0.1, (float) $limits['daily_sat_fat_limit_g']);

        if ($sugarPct >= 0.60 || $sodiumPct >= 0.60 || $satPct >= 0.60) {
            return 'Sisa jatah harian menipis';
        }

        return null;
    }

    private function buildContextualSlot(
        Profile $profile,
        string $status,
        bool $hasAllergenTrigger,
        array $matchedAllergens,
        array $plate,
        array $limits,
        bool $hasWarungCrossContamRisk,
        bool $hasPlantPurineSoy,
        array $allergens,
        array $conditions,
        array $positiveTags
    ): array {
        // Prioritas 1: Merah Alergi + Kartu Alergi untuk Penjual
        if ($hasAllergenTrigger) {
            $derivatives = [];
            foreach ($matchedAllergens as $tag) {
                $derivatives[$tag] = self::KITCHEN_ALLERGEN_DERIVATIVES[$tag] ?? $tag;
            }

            return [
                'type' => 'allergen_red',
                'headline' => 'Peringatan Alergen (PerBPOM)',
                'message' => 'Mengandung alergen yang terdaftar pada profil Anda — jangan dikonsumsi.',
                'allergy_card' => [
                    'headline' => 'Saya alergi berat: '.implode(', ', array_map(fn ($t) => strtoupper(str_replace('_', ' ', $t)), $matchedAllergens)),
                    'matched_allergens' => $matchedAllergens,
                    'kitchen_derivatives' => $derivatives,
                    'cross_contamination_note' => 'Tetap konfirmasi risiko kontaminasi silang alat masak.',
                ],
            ];
        }

        // Prioritas 2: Kuning/Merah + Profil Insulin (Keselamatan Jiwa Anti-Hipoglikemia)
        if ($profile->uses_insulin && in_array($status, ['yellow', 'red'], true)) {
            return [
                'type' => 'insulin_safety',
                'headline' => 'Pengingat Keselamatan Insulin',
                'message' => '💉 Sudah suntik insulin / minum obat gula? Jangan lewatkan makan — pilih pengganti/porsi aman.',
            ];
        }

        // Prioritas 3: Profil CKD (Mode Transparansi Nutrien Netral ⚪)
        if ($profile->has_ckd) {
            $tier = function (float $val, float $limit): string {
                $r = $val / max(0.1, $limit);

                return $r < 0.25 ? 'Rendah' : ($r <= 0.50 ? 'Sedang' : 'Tinggi');
            };
            $gulaLvl = $tier($plate['sugar_g'], $limits['daily_sugar_limit_g']);
            $garamLvl = $tier($plate['sodium_mg'], $limits['daily_sodium_limit_mg']);
            $proLvl = $tier($plate['protein_g'], $limits['daily_protein_target']);

            return [
                'type' => 'ckd_neutral',
                'headline' => 'Mode Transparansi Nutrien Netral',
                'message' => "⚪ Gula {$gulaLvl} · Garam {$garamLvl} · Protein {$proLvl} — diskusikan kesesuaian menu dengan dokter/dietisien renal.",
                'nutrient_levels' => [
                    'sugar' => $gulaLvl,
                    'sodium' => $garamLvl,
                    'protein' => $proLvl,
                ],
            ];
        }

        // Prioritas 4: Hijau/Kuning + Profil Alergi pada Menu Warung Bervariasi Resep
        if (! empty($allergens) && in_array($status, ['green', 'yellow'], true) && $hasWarungCrossContamRisk) {
            return [
                'type' => 'allergen_warung_caution',
                'headline' => 'Waspada Resep Warung',
                'message' => '⚠️ Jika beli di luar: tanya penjual (rawan ebi/terasi/kacang/minyak campur).',
            ];
        }

        // Prioritas 5: Anti-Mitos Asam Urat (Tempe / Tahu Aman)
        if (in_array('asam_urat', $conditions, true) && $hasPlantPurineSoy && in_array($status, ['green', 'yellow'], true)) {
            return [
                'type' => 'anti_myth_gout',
                'headline' => 'Info Anti-Mitos Asam Urat',
                'message' => 'Tahu/tempe aman untuk asam urat (purin nabati).',
            ];
        }

        // Prioritas 6: Maks 2 Tag Gizi Esensial TKPI (+ Mudah Dikunyah pada Tampilan Simpel)
        return [
            'type' => 'positive_tags',
            'tags' => $positiveTags,
            'message' => empty($positiveTags) ? null : 'Kelebihan gizi menu ini sesuai acuan TKPI.',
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
            'gym' => ['tinggi_protein', 'kaya_zat_besi', 'tinggi_serat', 'kaya_kalsium', 'rendah_lemak_jenuh', 'hemat_bergizi', 'mudah_dikunyah'],
            'tampilan_simpel' => ['mudah_dikunyah', 'kaya_kalsium', 'kaya_zat_besi', 'tinggi_serat', 'tinggi_protein', 'rendah_lemak_jenuh', 'hemat_bergizi'],
            default => ['tinggi_protein', 'tinggi_serat', 'kaya_kalsium', 'kaya_zat_besi', 'hemat_bergizi', 'rendah_lemak_jenuh', 'mudah_dikunyah'],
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

    private function buildMicroPreview(Profile $profile, array $plate, string $status, array $triggers, array $modifierSafeLimits = []): array
    {
        $sugarTsp = round($plate['sugar_g'] / 4.0, 2);
        $saltTsp = round($plate['sodium_mg'] / 2000.0, 2);
        $sugarTspStr = $this->formatTeaspoons($sugarTsp);
        $saltTspStr = $this->formatTeaspoons($saltTsp);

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
            if ($status === 'neutral' && ! $hasAllergen) {
                $icons = ['⚪ Info gizi netral — ikuti anjuran dokter ginjal'];
            } else {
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
            }

            return [
                'format' => 'visual_icons',
                'summary_line' => implode(' · ', $icons),
                'sugar_tsp' => $sugarTsp,
                'salt_tsp' => $saltTsp,
                'icons' => $icons,
            ];
        }

        if ($profile->view_mode === 'gym') {
            $summary = $profile->hide_calories
                ? "{$plate['protein_g']}g P · {$plate['sugar_g']}g gula (≈{$sugarTspStr} sdt)"
                : "+{$plate['calories']} kkal · {$plate['protein_g']}g P · {$plate['sugar_g']}g gula (≈{$sugarTspStr} sdt)";

            return [
                'format' => 'gym_macros',
                'summary_line' => $summary,
                'calories' => $plate['calories'],
                'protein_g' => $plate['protein_g'],
                'sugar_g' => $plate['sugar_g'],
                'sodium_mg' => $plate['sodium_mg'],
                'sugar_tsp' => $sugarTsp,
                'salt_tsp' => $saltTsp,
            ];
        }

        $safeHint = '';
        if (! empty($modifierSafeLimits)) {
            $first = $modifierSafeLimits[0];
            $safeHint = " (Aman: {$first['safe_max_steps_today']} {$first['unit_label']})";
        }

        return [
            'format' => 'general_ggl',
            'summary_line' => "🥄 Setara {$sugarTspStr} sdt gula · 🧂 {$saltTspStr} sdt garam{$safeHint}",
            'sugar_g' => $plate['sugar_g'],
            'sodium_mg' => $plate['sodium_mg'],
            'saturated_fat_g' => $plate['saturated_fat_g'],
            'sugar_tsp' => $sugarTsp,
            'salt_tsp' => $saltTsp,
        ];
    }

    private function buildVendorScript(array $resolvedItems, array $activeStepModifiers, array $activeSwitchModifiers, ?Food $primaryFood): ?array
    {
        $clauses = [];

        foreach ($activeSwitchModifiers as $entry) {
            /** @var FoodModifier $mod */
            $mod = $entry['modifier'];
            if ($mod->code === 'level_manis_minuman' && $entry['level'] !== 'tanpa_gula') {
                $clauses[] = 'gula dikurangi ya';
            } elseif ($mod->code === 'cuko_pempek' && $entry['level'] !== 'tanpa') {
                $clauses[] = 'cuko dipisah & sedikit saja ya';
            }
        }

        foreach ($activeStepModifiers as $entry) {
            /** @var FoodModifier $mod */
            $mod = $entry['modifier'];
            if ($mod->code === 'kecap_manis') {
                $clauses[] = 'kecap dipisah atau sedikit saja ya';
            } elseif ($mod->code === 'saus_sambal_sachet' || $mod->code === 'sambal_terasi_sachet') {
                $clauses[] = 'sambalnya dipisah ya';
            } elseif ($mod->code === 'siram_kuah_gulai' || $mod->code === 'kuah_soto_ekstra') {
                $clauses[] = 'kuah dipisah ya';
            }
        }

        if (empty($clauses) && $primaryFood !== null) {
            if ($primaryFood->is_soupy_fluid) {
                $clauses[] = 'kuah dipisah & porsi sedang ya';
            } else {
                $clauses[] = 'bumbu dipisah & nasi setengah ya';
            }
        }

        $text = ucfirst(implode(', ', array_unique(array_slice($clauses, 0, 2))));
        if (! str_ends_with($text, '.')) {
            $text .= '.';
        }

        return [
            'label' => '💬 "'.$text.'"',
            'copy_text' => $text,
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
        bool $includeSafeTwins,
        ?array $guidelinesMap = null
    ): array {
        $tier1 = [];
        $tier2 = [];
        $vendorScript = null;

        if ($status !== 'green') {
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

            if (! $hasAllergenTrigger) {
                $vendorScript = $this->buildVendorScript($resolvedItems, $activeStepModifiers, $activeSwitchModifiers, $primaryFood);
            }

            // Tangga 2: 2 Kembaran Aman saat MERAH, atau 2 Pilihan Lebih Rendah Garam & Gula saat CKD neutral
            if (in_array($status, ['red', 'neutral'], true) && $includeSafeTwins && $primaryFood !== null) {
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
                        'cup_size' => null,
                        'modifiers' => $this->resolveDefaultModifiersForFood($candidate, $allModifiersByCode),
                    ]], $consumed, false, $guidelinesMap);

                    $isEligible = $status === 'neutral'
                        ? ($eval['status_color'] !== 'red' && (float) $candidate->sodium_mg <= 250 && (float) $candidate->sugar_g <= 5)
                        : ($eval['status_color'] === 'green');

                    if ($isEligible) {
                        $tier2[] = [
                            'food_id' => $candidate->id,
                            'food_name' => $candidate->food_name,
                            'category' => $candidate->category,
                            'estimated_price_idr' => (int) $candidate->estimated_price_idr,
                            'positive_tags' => $eval['positive_tags'],
                            'label' => $status === 'neutral' ? 'Pilihan Umum Lebih Rendah Garam & Gula' : 'Kembaran Aman',
                        ];
                    }
                }
            }
        }

        return [
            'tier_1_micro_swaps' => array_values(array_unique(array_slice($tier1, 0, 3))),
            'tier_2_safe_twins' => $tier2,
            'vendor_script' => $vendorScript,
            'allow_honest_valve' => $status === 'red' && ! $hasAllergenTrigger,
        ];
    }
}
