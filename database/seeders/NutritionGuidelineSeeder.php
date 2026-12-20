<?php

namespace Database\Seeders;

use App\Models\NutritionGuideline;
use Illuminate\Database\Seeder;

class NutritionGuidelineSeeder extends Seeder
{
    public function run(): void
    {
        $guidelines = [
            [
                'code' => 'umum_permenkes_30_2013',
                'name' => 'Batas GGL Umum (Permenkes 30/2013)',
                'scope' => 'general',
                'sugar_limit_g' => 50.0,
                'sodium_limit_mg' => 2000.0,
                'fat_limit_g' => 67.0,
                'saturated_fat_pct' => 10.0,
                'source_reference' => 'Permenkes RI No. 30/2013 jo. Permenkes No. 63/2015',
                'is_locked' => false,
                'clinical_notes' => 'Batas maksimal harian umum: Gula <= 50g (4 sdm), Natrium <= 2.000 mg (1 sdt garam), Lemak <= 67g (5 sdm).',
            ],
            [
                'code' => 'diabetes_perkeni',
                'name' => 'Ambang Gula Ketat Diabetes Melitus',
                'scope' => 'condition',
                'sugar_limit_g' => 25.0,
                'sodium_limit_mg' => null,
                'fat_limit_g' => null,
                'saturated_fat_pct' => null,
                'source_reference' => 'WHO Sugars Guideline & PERKENI (2021-2024)',
                'is_locked' => false,
                'clinical_notes' => 'Batas gula tambahan ketat <= 25g/hari. Gula aren dan SKM dihitung penuh sebagai gula tambahan.',
            ],
            [
                'code' => 'hipertensi_dash',
                'name' => 'Ambang Natrium Ketat Hipertensi (DASH)',
                'scope' => 'condition',
                'sugar_limit_g' => null,
                'sodium_limit_mg' => 1500.0,
                'fat_limit_g' => null,
                'saturated_fat_pct' => null,
                'source_reference' => 'PERHI / InaSH & DASH Sodium Guideline',
                'is_locked' => false,
                'clinical_notes' => 'Batas natrium ketat <= 1.500 mg/hari. Waspadai sumber natrium tersembunyi (kuah, kecap, saus sachet, kerupuk).',
            ],
            [
                'code' => 'kolesterol_perki',
                'name' => 'Ambang Lemak Jenuh Dislipidemia / Kolesterol',
                'scope' => 'condition',
                'sugar_limit_g' => null,
                'sodium_limit_mg' => null,
                'fat_limit_g' => null,
                'saturated_fat_pct' => 7.0,
                'source_reference' => 'PERKI (2022) Pedoman Tata Laksana Dislipidemia',
                'is_locked' => false,
                'clinical_notes' => 'Lemak jenuh dibatasi < 7% dari total kebutuhan kalori harian.',
            ],
            [
                'code' => 'asam_urat_acr_2020',
                'name' => 'Pagar Purin Asam Urat (Anti-Mitos Purin Nabati)',
                'scope' => 'condition',
                'sugar_limit_g' => null,
                'sodium_limit_mg' => null,
                'fat_limit_g' => null,
                'saturated_fat_pct' => null,
                'source_reference' => 'ACR 2020 Gout Guideline & Choi et al. (NEJM, 2004)',
                'is_locked' => false,
                'clinical_notes' => 'Purin nabati (Tempe/Tahu) AMAN dan dilarang ditandai Merah. Peringatan ketat difokuskan pada jeroan, purin hewani tinggi, fruktosa, dan emping melinjo saat gout aktif.',
            ],
            [
                'code' => 'ckd_kdigo_2024',
                'name' => 'Pagar Red-Flag Gangguan Ginjal (CKD)',
                'scope' => 'red_flag',
                'sugar_limit_g' => null,
                'sodium_limit_mg' => 1500.0,
                'fat_limit_g' => null,
                'saturated_fat_pct' => null,
                'source_reference' => 'KDIGO 2024 Clinical Practice Guideline for CKD',
                'is_locked' => true,
                'clinical_notes' => 'Terkunci: batasi target protein konservatif 0.8 g/kgBB, sembunyikan tag Tinggi Protein, dan nonaktifkan efek Food Sequencing otomatis.',
            ],
            [
                'code' => 'insulin_3j',
                'name' => 'Pagar Red-Flag Pengguna Insulin & Pola Puasa',
                'scope' => 'red_flag',
                'sugar_limit_g' => 25.0,
                'sodium_limit_mg' => null,
                'fat_limit_g' => null,
                'saturated_fat_pct' => null,
                'source_reference' => 'PERKENI 3J & IDF-DAR 2021 Practical Guidelines',
                'is_locked' => true,
                'clinical_notes' => 'Terkunci: dilarang menyarankan potong karbohidrat ekstrem; saat mode puasa aktif wajib menampilkan pengingat evaluasi dokter.',
            ],
            [
                'code' => 'allergen_perbpom',
                'name' => 'Zero-Tolerance Alergen Wajib PerBPOM',
                'scope' => 'red_flag',
                'sugar_limit_g' => null,
                'sodium_limit_mg' => null,
                'fat_limit_g' => null,
                'saturated_fat_pct' => null,
                'source_reference' => 'PerBPOM No. 31/2018 Pasal 49 jo. PerBPOM No. 20/2021',
                'is_locked' => true,
                'clinical_notes' => 'Terkunci: 7 kelompok alergen wajib PerBPOM dipecah menjadi 10 tag praktis. Irisan alergen selalu memicu status MERAH keras tanpa Katup Jujur.',
            ],
            [
                'code' => 'anti_kcl_hiperkalemia',
                'name' => 'Larangan Rekomendasi Garam KCl & Beban Kalium Generik',
                'scope' => 'red_flag',
                'sugar_limit_g' => null,
                'sodium_limit_mg' => null,
                'fat_limit_g' => null,
                'saturated_fat_pct' => null,
                'source_reference' => 'KDIGO 2024 — Pencegahan Hiperkalemia pada Pengguna ACEi/ARB & CKD Laten',
                'is_locked' => true,
                'clinical_notes' => 'Terkunci: sistem dilarang keras merekomendasikan garam pengganti Kalium Klorida (KCl) atau dorongan kalium/pisang generik.',
            ],
        ];

        foreach ($guidelines as $guideline) {
            NutritionGuideline::updateOrCreate(['code' => $guideline['code']], $guideline);
        }
    }
}
