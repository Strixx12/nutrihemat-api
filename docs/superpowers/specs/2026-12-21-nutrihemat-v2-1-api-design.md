# Design Specification — NutriHemat REST API v2.1 (*"Cek Sebelum Sendok"* Aditif + Standar Integrasi Sistem 04)

> **Tanggal:** 2026-12-21  
> **Status:** Siap Persetujuan Pengguna (*Passed Builder Check*)  
> **Repo Target:** `https://github.com/Strixx12/nutrihemat-api` (branch `main`)  
> **Folder Hasil Lokal:** `D:\Kuliah\SEMESTER 5\Integrasi Sistem\nutrihemat-api`  
> **Google Doc Target (Tab Baru):** `https://docs.google.com/document/d/17LUp5umPACexQ27Ru4A2HFx-zJ6bl5vFFMjUSpeNkbU/edit`  
> **Tim Pengembang (Kelompok 4 — Kelas IS-D, ITB PalComTech):**
> 1. Muhammad Ade Suliwardana (`021240015`) — Backend / REST API & Dokumentasi
> 2. Natasya Syawalna (`021240033`) — Machine Learning & Pengolahan Dataset
> 3. Sultan Jamaluddin Aziz (`021240066`) — Client Mobile (Flutter) & Pengujian API

---

## 1. Tujuan & Konteks (*Intent & Why*)

Sebelum proyek berlanjut ke tahap penamaan brand baru (`02-identitas-dan-arsitektur/`), backend REST API **NutriHemat** untuk mata kuliah **Integrasi Sistem** akan diselaraskan secara menyeluruh dalam 5 jalur:
1. **Perapian Folder & Repo:** Menyalin repository bersih dari `D:\Kuliah\SEMESTER 5\Integrasi Sistem\Latihan\IS_D` ke folder kerja baru **`D:\Kuliah\SEMESTER 5\Integrasi Sistem\nutrihemat-api`** (tetap terhubung ke `origin` `Strixx12/nutrihemat-api`), membersihkan file latihan campuran (`Permintaan*`, `routes/integrasi04.php`, migrasi `events`/`permintaan`, dan nested `laravel-sanctum/`), sambil membiarkan `Latihan\IS_D` dan `integrasi04-laravel12` utuh sebagai arsip.
2. **Standar Integrasi Sistem Pertemuan 4 (`integrasi04-laravel12`):** Menerapkan penuh pola CRUD (`GET/POST/PATCH/DELETE`), `Policy` kepemilikan lintas akun (`403`), `API Resource` eksplisit, larangan spoof `user_id` via aturan `missing`, respons `204 No Content` pada delete resource baru, error `404` bersih tanpa stack trace saat `APP_DEBUG=false`, serta perbaikan bug `forgetGuards()` agar `NutriHematApiTest` lulus 7/7 + matriks uji baru 15+ skenario.
3. **Penyelarasan Aditif ke Konsep Terkunci v2.1 (`01-ide-produk`, Skor Audit 89/100):** Memperluas `/api/v1` secara *backwards-compatible* dari sekadar defisit protein (SDG 2) menjadi **Primary SDG 3 (Target 3.4 — Pencegahan PTM) + Secondary SDG 2 (Target 2.2 — Gizi & Lansia / Pangan Terjangkau)** dengan fitur inti: **1 Akun Multi-Profil**, **Katalog Emas Awal (24 item) + 15 Modifiers**, **Mesin *"Cek Sebelum Sendok"***, **Jelajah *"Aman Untukmu"***, **Log Harian + Rapor 7/30 Hari**, **3 Titik Feedback Mikro Terstruktur**, dan **4 Menu Admin Kurator (*Safety-Gated Publishing*)**.
4. **Pembaruan Dokumentasi & Laporan Progres:** Memperbarui `README.md`, `docs/wiki/API Documentation.md`, `docs/postman/NutriHemat_Postman_Collection.json`, serta menyusun `LAPORAN_PROGRES_INTEGRASI.md` (format `01 / 04` sampai `04 / 04`) berdasarkan hasil verifikasi aktual, lalu melakukan commit & push ke GitHub `Strixx12/nutrihemat-api` (dan sinkronisasi GitHub Wiki bila aktif).
5. **Pembaruan Google Docs di Tab Baru:** Membuat tab/sheet baru (**`Update v2.1 — Cek Sebelum Sendok`**) pada Google Doc Rancangan Konsep REST API (`17LUp5umPACexQ27Ru4A2HFx-zJ6bl5vFFMjUSpeNkbU`) tanpa mengubah Tab 1 (`t.0`), mengikuti struktur akademik 5 bagian PalComTech dengan data, endpoint, kontrak JSON, dan keamanan v2.1 terbaru.

---

## 2. Goals, Non-Goals & Anti-Goals

### Goals
- **100% Backwards-Compatible v1:** Seluruh 7 test pada `NutriHematApiTest` lulus penuh (termasuk `GET /api/v1/foods?search=Tempe` mengembalikan tepat 2 item, `POST /api/v1/logs` tanpa `modifiers` tetap menghasilkan nilai tepat v1, `DELETE /api/v1/logs/{id}` tetap `200`, dan `POST /api/v1/ml/recommend` untuk `2026-11-02` tetap cocok kontrak v1).
- **1 Pagar Klinis Deterministik Tunggal (`App\Services\ClinicalGuardService`):** Dipakai bersama oleh `meal-check`, `foods/safe`, pencatatan `logs`, dan filter keamanan `ml/recommend`.
- **Standar Kontrak Pertemuan 4:** Otorisasi lintas akun `403` sebelum mutasi, `user_id => missing`, `PATCH` parsial & no-op `{}`, `404` tanpa stack trace saat `APP_DEBUG=false`.
- **Deliverable Lengkap & Terverifikasi:** Kode, test suite, Postman Collection, API Documentation, Laporan Progres, GitHub Push, dan Google Docs Tab Baru.

### Non-Goals
- Belum melakukan rename brand/repo (tetap `nutrihemat-api` hingga tahap `02-identitas-dan-arsitektur/`).
- Belum membangun UI Flutter atau Web Blade Admin.
- Belum mengurasi penuh 60–80 item emas (Tahap 3 `03-dataset-katalog-emas/`); rilis ini menyiapkan **24 item emas awal + 15 modifiers** yang terverifikasi TKPI/BPOM.
- Belum menjalankan microservice FastAPI Python live (dicatat jujur di Laporan Progres bahwa pipeline ML lama perlu adaptasi *non-circular* v2.1 pada tahap berikutnya bersama PIC ML).

### Anti-Goals
- Merusak folder arsip `Latihan\IS_D` atau `integrasi04-laravel12`, atau mengubah isi Tab 1 (`t.0`) di Google Docs.
- Melanggar pagar klinis audit: menandai Tempe/Tahu Merah untuk Asam Urat; merekomendasikan garam KCl / beban kalium generik; menampilkan `positive_tags` pada status Merah; menampilkan `tinggi_protein` saat CKD aktif; menerima teks bebas keluhan medis di endpoint feedback; atau mengizinkan publikasi makanan kuah/saus dengan `sodium_mg = 0`.
- Mengunggah `.env`, token aktif, `vendor/`, atau folder sampah ke GitHub.

---

## 3. Pendekatan yang Dipertimbangkan & Keputusan Terpilih

| Pendekatan | Ringkasan | Trade-Off | Keputusan |
| :--- | :--- | :--- | :---: |
| **Opsi A — Fondasi v2.1 Aditif Penuh + Standar Pertemuan 4** | Kompatibilitas v1 + seluruh pilar `01-ide-produk` (Multi-Profil, Katalog+Modifiers, Meal-Check, Safe Explore, Logs/Rapor, Feedback Mikro, Admin Safety-Gated) + standar Pertemuan 4 + Google Docs tab baru | Paling lengkap dan langsung siap untuk integrasi Flutter, Web Admin, & tahap ML berikutnya | **DIPILIH** |
| **Opsi B — Inti Pengguna Dulu (MVP Ramping)** | Tanpa Feedback Mikro & Admin Safety-Gated Publishing | Lebih cepat, tetapi kontrak Admin & antrean alergen tertunda | Ditolak |
| **Opsi C — Perapian Ringan Saja** | Hanya rapikan repo, fix bug test, & update teks dokumen | API nyata tetap tertinggal di konsep lama NutriHemat v1 | Ditolak |

---

## 4. Arsitektur Data (Skema Aditif — 11 Tabel SQLite)

### A. 5 Tabel Eksisting (Diperluas Aditif)

1. **`users`** (+ kolom aditif):
   - `non_samd_consent_at` (`timestamp nullable`), `pdp_consent_at` (`timestamp nullable`).
   - Sinkronisasi **2 arah** dengan Primary Profile (`is_primary = true`): pembaruan via `PUT/PATCH /api/v1/auth/profile` menyinkronkan Primary Profile, dan pembaruan Primary Profile via `PATCH /api/v1/profiles/{primary}` menyinkronkan `weight_kg`, `height_cm`, `age`, `gender`, `activity_level`, `daily_calorie_target`, `daily_protein_target` kembali ke `users`. Jika Primary Profile memiliki `has_ckd = true`, batas protein konservatif `0.8 g/kgBB` **selalu menang** atas rumus dasar v1. *(Engineering Call)*

2. **`foods`** (+ kolom aditif):
   - **Konvensi Akuntansi Nutrisi *(Engineering Call)*:** Kolom dasar `foods` menyimpan nutrisi **hidangan polos tanpa modifier tambahan**. Untuk `drink` racik (`Es Kopi Susu Gula Aren`, `Es Teh Manis Warung`), kolom dasar menyimpan basis tanpa gula (`sugar_g = 0`), dan kadar gula/kalori berasal dari modifier `level_manis_minuman` (`sweetness_switch`).
   - Kolom aditif: `sugar_g`, `sodium_mg`, `saturated_fat_g`, `purine_level` (`low`|`moderate`|`high`), `is_plant_purine` (bool), `is_soupy_fluid` (bool), `is_protective_veg` (bool), `is_gerd_trigger` (bool), `is_soft_texture` (bool), `food_type` (`single_dish`|`composite`|`drink`|`preset`), `aliases` (json), `preparations` (json), `default_modifier_codes` (json), `hidden_modifier_codes` (json), `allergen_tags` (json — 10 tag praktis PerBPOM), `positive_tags` (json — 6 tag kelebihan), `source_label` (`tkpi_kemenkes`|`label_kemasan_bpom`|`estimasi_porsi_rumah_tangga`), `curation_status` (`draft`|`published`|`hidden`, default migrasi `'published'` untuk kompatibilitas baris lama, namun item baru lewat API mengikuti aturan Safety-Gated di Bagian 5G), `source_reference_checked` (bool), `allergen_bpom_checked` (bool), `requires_nonzero_sodium` (bool).

3. **`food_logs`** (+ kolom aditif):
   - `profile_id` (nullable FK `profiles.id` **`cascadeOnDelete`** — mencegah *orphan health data* saat profil keluarga dihapus per UU PDP *(Engineering Call)*).
   - `food_id` dijadikan `nullable` (untuk mendukung `is_quick_add = true` pada Mode Gym).
   - `preparation_code` (nullable), `applied_modifiers` (json nullable), `total_sugar_g`, `total_sodium_mg`, `total_saturated_fat_g`, `status_color` (`green`|`yellow`|`red`), `trigger_codes` (json nullable — sumber akurat untuk **`Top 3 Pemicu Berulang`** di Rapor 7/30 Hari *(Engineering Call)*), `is_quick_add` (bool), `quick_add_name` (nullable), `quick_add_type` (`suplemen_polos`|`makanan_biasa`, nullable), `quick_add_calories`, `quick_add_protein_g`, `quick_add_carbs_g`, `quick_add_fat_g`.
   - **Kompatibilitas v1 pada `modifiers` *(Engineering Call)*:** Saat `POST /api/v1/logs` dipanggil tanpa key `modifiers`, sistem **tidak** menyisipkan modifier otomatis (menjaga exact `240 kcal / 14g protein` pada `NutriHematApiTest`). Sebaliknya, pada `POST /api/v1/meal-check`, jika `modifiers` tidak dikirim (omitted), sistem otomatis menerapkan `default_modifier_codes` (siap *un-tap* dengan mengirim `"modifiers": []`).

4. **`daily_nutrition`** (+ kolom aditif):
   - `profile_id` (nullable FK `profiles.id` **`cascadeOnDelete`**), `total_sugar_g`, `total_sodium_mg`, `total_saturated_fat_g`, `water_glasses`, `overall_status` (`green`|`yellow`|`red`).
   - Unique index diganti dari `(user_id, date)` menjadi `(user_id, profile_id, date)` agar saldo tiap profil terpisah 100%; panggilan v1 tanpa `profile_id` otomatis menggunakan Primary Profile user.

5. **`ml_recommendations`** (+ kolom aditif):
   - `profile_id` (nullable FK `profiles.id` **`cascadeOnDelete`**), `clinical_flags` (json nullable).

### B. 6 Tabel Baru (Aditif v2.1)

6. **`profiles`** (1 Akun Multi-Profil — maks 4 profil/akun: 1 utama + maks 3 anggota keluarga):
   - `id`, `user_id` (FK `cascadeOnDelete`), `name`, `relationship` (`self`|`parent`|`spouse`|`child`|`other`), `is_primary`, `view_mode` (`simpel_harian`|`gym`|`tampilan_simpel`), `gym_goal` (`deficit`|`surplus`|`maintenance`, nullable), `weight_kg`, `height_cm`, `age`, `gender`, `activity_level`, `conditions` (json: `diabetes`, `hipertensi`, `kolesterol`, `asam_urat`, `gerd`), `allergens` (json — 10 tag PerBPOM: `ikan`, `krustasea_udang_ebi`, `moluska`, `kacang_tanah`, `kedelai`, `kacang_pohon`, `gluten_gandum`, `telur`, `susu`, `sulfit`), `uses_insulin`, `has_ckd`, `fluid_restriction`, `fasting_mode`, `family_pdp_consent_at` (wajib saat `is_primary = false`), `daily_calorie_target`, `daily_protein_target`, `daily_sugar_limit_g`, `daily_sodium_limit_mg`, `daily_fat_limit_g`, `daily_sat_fat_limit_g`, `manual_calorie_target` (nullable), `manual_protein_target` (nullable).

7. **`food_modifiers`** (15 Tambahan Terkurasi):
   - `id`, `code` (unique), `name`, `regime` (`dose_stepper`|`sweetness_switch`|`binary_zero_tolerance`), `unit_label`, `max_steps` (1–5), `levels` (json — untuk `sweetness_switch` / `cuko_pempek`, setiap entry level menyimpan **nilai absolut nutrisi tambahan** `{label, calorie_kcal, protein_g, carbs_g, fat_g, saturated_fat_g, sugar_g, sodium_mg}` sehingga aritmetika deterministik tanpa ambiguitas *(Engineering Call)*), `calorie_kcal`, `protein_g`, `carbs_g`, `fat_g`, `saturated_fat_g`, `sugar_g`, `sodium_mg`, `allergen_tags` (json), `triggers_gout`, `triggers_gerd`, `is_fluid`, `source_label`, `notes`.

8. **`nutrition_guidelines`** (Pedoman Gizi dengan Sumber Resmi & Kunci Red-Flag):
   - `id`, `code` (unique), `name`, `scope` (`general`|`condition`|`red_flag`), `sugar_limit_g`, `sodium_limit_mg`, `fat_limit_g`, `saturated_fat_pct`, `source_reference`, `is_locked` (bool), `clinical_notes`.
   - `ClinicalGuardService` membaca ambang dari tabel ini (dengan fallback aman), dan saat admin memperbarui pedoman non-locked via `PATCH /api/v1/admin/guidelines/{guideline}`, batas `daily_*_limit_*` pada profil terdampak ikut dihitung ulang secara sinkron. *(Engineering Call)*

9. **`profile_favorites`** (Menu Langganan / Rakit Cepat 2-Tap / Quick Add Tersimpan):
   - `id`, `user_id` (FK), `profile_id` (FK `cascadeOnDelete`), `food_id` (nullable FK `nullOnDelete`), `custom_name`, `base_ingredient`, `cooking_style`, `preparation_code`, `default_modifiers` (json), `calorie_kcal`, `protein_g`, `carbs_g`, `fat_g`, `sugar_g`, `sodium_mg`, `is_quick_add`, `quick_add_type`.

10. **`food_feedbacks`** (3 Titik Feedback Mikro Terstruktur — Nol Teks Bebas Keluhan Medis):
    - `id`, `user_id` (FK), `profile_id` (nullable FK **`nullOnDelete`** agar laporan katalog/alergen teranonimkan tetap ada bagi admin tanpa menyimpan PII profil terhapus *(Engineering Call)*), `feedback_type` (`menu_suggestion`|`allergen_nutrition_report`|`swap_reaction`), `food_id` (nullable FK), `suggested_menu_name` (string max 40), `suggested_category`, `report_chip` (`alergen_terlewat`|`takaran_janggal`|`gula_garam_keliru`|`tambahan_tidak_sesuai`), `reaction` (`up`|`down`), `downvote_reason` (`susah_dicari`|`tidak_cocok_selera`|`tidak_cocok_kondisi`), `priority` (`high`|`normal`), `status` (`open`|`reviewed`|`resolved`|`dismissed`), `resolved_food_id` (nullable FK `foods.id`), `admin_action`.

11. **`meal_check_events`** (Analitik Ringkas Admin Menu 1):
    - `id`, `user_id` (FK), `profile_id` (FK `cascadeOnDelete`), `status_color`, `trigger_codes` (json), `micro_swap_offered` (bool), `micro_swap_adopted` (bool), `checked_at`.

---

## 5. Kontrak REST API (`/api/v1`)

### Aturan Lintas-Endpoint Standar Pertemuan 4 *(Engineering Call)*
- **Cross-Account `profile_id`:** Pada seluruh endpoint non-route-bound yang menerima `profile_id` di query/body (`foods/safe`, `meal-check`, `logs`, `daily-nutrition/water`, `reports/summary`, `favorites`, `ml/recommend`, `feedback/*`), jika `profile_id` ada di database tetapi milik akun lain → **`403 Forbidden`** (via shared `resolveAuthorizedProfile()` + `ProfilePolicy`); jika `profile_id` tidak ada sama sekali → **`422 Unprocessable Entity`**.
- **Anti-Spoofing:** Key `user_id` dilarang hadir di payload create/PATCH (`['missing']`, menolak meski `null`/`""`/`[]`).
- **Error `404`:** Saat `APP_DEBUG=false`, tidak pernah menyertakan `exception`/`trace`.

### A. Autentikasi & Akun
- `POST /api/v1/auth/register` (Public → `201`) — buat akun + Primary Profile otomatis + opsional field onboarding & persetujuan non-SaMD/UU PDP.
- `POST /api/v1/auth/login` (Public → `200`) — kembalikan `user`, `primary_profile_id`, `profiles_count`, `token_type`, `token`.
- `POST /api/v1/auth/logout`, `GET /api/v1/auth/me`, `PUT|PATCH /api/v1/auth/profile` (Sanctum → `200`).

### B. Multi-Profil Keluarga (*Standar Penuh Pertemuan 4*)
- `GET /api/v1/profiles` (`200`), `POST /api/v1/profiles` (`201`, maks 4 profil/akun, wajib `family_pdp_consent: true`, `user_id: missing`).
- `GET /api/v1/profiles/{profile}` (`200`, `ProfilePolicy@view` → `403` lintas akun).
- `PATCH /api/v1/profiles/{profile}` (`200`, `ProfilePolicy@update`, parsial `sometimes|required`, no-op `{}`, `user_id: missing`, validasi target manual Gym `1200–5000 kkal` & `40–250 g` protein atau maks `0.8 g/kgBB` saat CKD → `422` bila melampaui).
- `DELETE /api/v1/profiles/{profile}` (`204 No Content` tanpa body, `ProfilePolicy@delete`; Primary Profile ditolak `422`).

### C. Katalog Makanan Emas, Modifiers & Jelajah *"Aman Untukmu"*
- `GET /api/v1/foods` (`200`) — katalog `published` (`?search=`, `?category=`, `?max_price=`, `?food_type=`, `?positive_tag=`). 12 ID lama utuh (`?search=Tempe` tetap tepat 2 item).
- `GET /api/v1/foods/safe` (`200`) — **Mode Jelajah "Aman Untukmu"** (`?profile_id=`, `?date=`, `?positive_tag=`, `?search=`, `?only_green=1`, `?green_scope=both|intrinsic|remaining`): mengembalikan `intrinsic_status` (evaluasi 1 porsi dengan `consumed = 0`) terpisah dari `remaining_balance_status` (evaluasi terhadap saldo tersisa `date`), + maksimal 2 `positive_tags` pasca-filter *anti-health halo*.
- `GET /api/v1/foods/{id}` (`200` / `404`) — detail makanan + olahan + modifiers kontekstual yang diizinkan (menyembunyikan `hidden_modifier_codes`).
- `GET /api/v1/modifiers` (`200`) — daftar 15 tambahan (*modifiers*) terkurasi.
- `POST /api/v1/foods` (`role:admin` → `201`) — membuat item katalog baru (default `curation_status = 'draft'` agar tidak membypass *Safety-Gated Publishing*; bila mengirim `curation_status = 'published'`, wajib lulus penuh 2 checklist + `source_label` + pagar kewajaran `sodium_mg > 0` bila `requires_nonzero_sodium = true`, jika tidak → `422`). *(Engineering Call)*

### D. Mesin Flagship *"Cek Sebelum Sendok"*
- `POST /api/v1/meal-check` (`200`) — evaluasi 1 item atau multi-item (1 Piring Utuh) + `preparation_code` + `modifiers` (auto-apply `default_modifier_codes` bila key `modifiers` omitted; `"modifiers": []` = un-tap semua) untuk `profile_id` & `date`. Mengembalikan: `meal_check_event_id` (kecuali `dry_run: true`), `status_color`, breakdown nutrisi piring, **Saldo Gizi Harian Dinamis** (sebelum & proyeksi sesudah), **Micro-Preview adaptif per mode** + `safe_max_steps_today` (*"Batas amanmu hari ini: X sdm"*), `positive_tags` pasca-filter anti-health halo, **Eskalasi 2-Tangga** (Tangga 1 micro-swap + Tangga 2 2 Kembaran Aman + `allow_honest_valve`), dan peringatan klinis.

### E. Catatan Konsumsi, Air, Langganan, Rapor 7/30 Hari & ML Recommend
- `GET /api/v1/logs` (`200`) — riwayat + `daily_nutrition` + kartu kondisional (`needs_fresh_start_card` jika bolong ≥2 hari, `balancing_card` jika ada makan Kuning/Merah hari ini, `water_tracker_visible = !profile.fluid_restriction`).
- `POST /api/v1/logs` (`201`) — kompatibel penuh payload v1 + opsional `profile_id`, `preparation_code`, `modifiers`, `meal_check_event_id`, `micro_swap_adopted` (melacak adopsi micro-swap ke `meal_check_events` *(Engineering Call)*), serta `is_quick_add` (khusus `view_mode = 'gym'` → `422` pada mode lain; mendukung opsional `quick_add_sugar_g`/`quick_add_sodium_mg`/`quick_add_saturated_fat_g`; bagi Gym komorbid dengan `quick_add_type = 'makanan_biasa'` tanpa GGL, paksa `status_color = 'yellow'` + catatan *Anti-Hijau Palsu* *(Engineering Call)*). `meal_type` menerima `sarapan`, `makan_siang`, `makan_malam`, `camilan`, `sahur`, `berbuka`, `malam`.
- `PATCH /api/v1/logs/{log}` (`200`, `FoodLogPolicy@update`, `user_id: missing`) — edit porsi, `meal_type`, atau pindah ke profil lain milik akun sendiri (`403` jika profil target milik akun lain), hitung ulang `daily_nutrition` di profil/tanggal lama & baru.
- `DELETE /api/v1/logs/{id}` (`200`, `FoodLogPolicy@delete`) — respons `200` dipertahankan demi kompatibilitas `NutriHematApiTest`.
- `PATCH /api/v1/daily-nutrition/water` (`200`, ditolak `422` bila `fluid_restriction = true`).
- `GET /api/v1/reports/summary` (`200`) — **Rapor Aman 7 & 30 Hari** (`?profile_id=`, `?days=7|30`): kelengkapan hari, hari Hijau + rentang harian, **Top 3 Pemicu Berulang dari `food_logs.trigger_codes` aktual**, konteks kondisi aktif, & *disclaimer* tetap non-medis.
- `GET/POST/PATCH/DELETE /api/v1/favorites` (`/{favorite}`) — CRUD Menu Langganan / Rakit Cepat 2-Tap / Quick Add (`ProfileFavoritePolicy`, `user_id: missing`, `DELETE` → `204 No Content`).
- `POST /api/v1/ml/recommend` (`200`) — kompatibel 100% kontrak v1 + konteks profil & filter keamanan klinis (bebas alergen, patuh CKD & anti-KCl, Tempe/Tahu tetap aman untuk Asam Urat).

### F. 3 Titik Feedback Mikro Terstruktur (Nol Teks Bebas Keluhan Medis)
- `POST /api/v1/feedback/menu-suggestions` (`201`) — `suggested_menu_name` (maks 40 karakter) + `suggested_category`.
- `POST /api/v1/feedback/reports` (`201`) — `food_id` + `report_chip` wajib salah satu dari 4 chip (tanpa teks bebas; `alergen_terlewat` otomatis `priority = 'high'`).
- `POST /api/v1/feedback/swap-reactions` (`201`) — `reaction` (`up`|`down`), bila `down` wajib 1 `downvote_reason`, opsional `meal_check_event_id`.

### G. 4 Menu Admin Kurator (`role:admin`)
- `GET /api/v1/admin/dashboard` (`200`) — profil aktif per mode, rasio cek 🟢/🟡/🔴, tingkat adopsi micro-swap, top pemicu tersembunyi, & jumlah antrean laporan alergen/usulan.
- `GET /api/v1/admin/foods` (`200`) — daftar katalog untuk admin termasuk filter `?curation_status=draft|published|hidden|all`. *(Engineering Call)*
- `PATCH /api/v1/admin/foods/{food}` (`200`) — edit data makanan; melarang set `curation_status = 'published'` langsung (wajib lewat `/publish`), dan menolak `422` jika edit membuat item `published` melanggar pagar kewajaran `sodium_mg > 0` atau checklist wajib. *(Engineering Call)*
- `POST /api/v1/admin/foods/{food}/publish` (`200`) — **Safety-Gated Publishing** (wajib 2 checklist true, `source_label` valid, & `sodium_mg > 0` bila `requires_nonzero_sodium = true`; gagal → `422`).
- `PATCH /api/v1/admin/foods/{food}/hide` (`200`) — 1-klik sembunyikan menu sementara (`curation_status = 'hidden'`).
- `GET /api/v1/admin/guidelines` (`200`) & `PATCH /api/v1/admin/guidelines/{guideline}` (`200`; baris `is_locked = true` ditolak **`403 Forbidden`** *(Engineering Call)*; update non-locked ikut menyegarkan batas GGL profil terdampak).
- `GET /api/v1/admin/feedbacks` (`200`, urut prioritas `high` teratas) & `PATCH /api/v1/admin/feedbacks/{feedback}` (`200` — aksi transaksi nyata: `hide_food` menyembunyikan `food_id`, `create_draft` membuat baris `foods` baru berstatus `draft` dengan placeholder nutrisi 0 hingga dilengkapi, `add_alias` menambahkan `suggested_menu_name` ke `aliases` pada `resolved_food_id`, `dismiss` menutup tiket *(Engineering Call)*).

---

## 6. Spesifikasi Aturan Klinis Deterministik (`ClinicalGuardService`)

1. **Batas GGL Harian (*Strictest Safe Constraint Wins*, dibaca dari `nutrition_guidelines`):**
   - Umum (`Permenkes 30/2013`): `sugar ≤ 50g`, `sodium ≤ 2000mg`, `fat ≤ 67g`, `sat_fat ≤ 20g`.
   - `diabetes` → `sugar ≤ 25g` (Gula Aren & SKM dihitung penuh).
   - `hipertensi` → `sodium ≤ 1500mg`.
   - `kolesterol` → `sat_fat ≤ round(daily_calorie_target * 0.07 / 9, 1)`.
   - `has_ckd` → target protein terkunci konservatif `round(weight_kg * 0.8)` g.
   - Mode `gym`: `deficit` (`TDEE - 350`, protein `1.6×BB`), `surplus` (`TDEE + 300`, protein `1.8×BB`, batas total `fat_g` & kalori dilonggarkan agar piring bulking tetap Hijau selama gula/Na/lemak jenuh aman), `maintenance` (`TDEE`, protein `1.4×BB`).
2. **Penentuan Warna Lampu Lalu Lintas (`green` / `yellow` / `red`):**
   - **MERAH keras (Zero-Tolerance):** irisan alergen PerBPOM (item/olahan/modifier); `asam_urat` + `purine_level = 'high'` dengan `is_plant_purine = false` atau modifier `triggers_gout`; `gerd` + pemicu GERD; proyeksi harian (`consumed + plate`) menembus `>100%` batas GGL aktif; atau piring tunggal melampaui ambang sesi (`>60%` jika profil punya **`>= 1` kondisi penyakit**; pada `fasting_mode = true`, ambang sesi non-gula dilonggarkan menjadi `>75%` sementara gula tetap ketat `>60%` *(Engineering Call)*).
   - **KUNING:** proyeksi harian `75%–100%` batas GGL aktif, atau piring tunggal `>40%` batas GGL (`>55%` non-gula saat `fasting_mode = true`, gula tetap `>40%`).
   - **HIJAU:** bebas seluruh pemicu di atas.
3. **Aturan Anti-Mitos, Anti-Health Halo & Pengaman Wajib:**
   - **Tempe/Tahu (`is_plant_purine = true`):** Selalu bebas penalti Gout.
   - **SKM:** Dilabeli `topping_pemanis` (bukan susu).
   - **Larangan Hiperkalemia / KCl:** Tidak ada saran garam pengganti KCl atau dorongan kalium/pisang generik.
   - **Anti-Health Halo:** `positive_tags` selalu `[]` saat `status_color === 'red'`; `tinggi_protein` selalu dihapus saat `has_ckd = true`; maks 2 tag ditampilkan.
   - **Food Sequencing:** Sayur pelindung (`is_protective_veg = true`) + karbohidrat pada DM (non-CKD) memunculkan catatan edukasi pelindung (tidak memutihkan status MERAH).
   - **Red-Flag:** `fluid_restriction = true` memunculkan pengingat kuah = cairan pada menu berkuah/modifier cair; `fasting_mode = true` + `uses_insulin = true` memunculkan catatan evaluasi dokter (IDF-DAR 2021).
   - **Eskalasi 2-Tangga:** Tangga 1 menyarankan micro-swap konkret (ganti olahan/kurangi modifier/turunkan level manis); Tangga 2 saat Merah mengembalikan 2 item `green` sekategori (*Kembaran Aman*) + `allow_honest_valve` (`false` bila pemicu alergi!).

---

## 7. Deliverables, Verifikasi & Sinkronisasi

1. **Folder Hasil Bersih:** `D:\Kuliah\SEMESTER 5\Integrasi Sistem\nutrihemat-api` (git remote `origin` → `https://github.com/Strixx12/nutrihemat-api.git`).
2. **Test Suite PHPUnit (Target 100% Lulus):**
   - `tests/Feature/NutriHematApiTest.php` (7/7 lulus — fix `forgetGuards()`).
   - `tests/Feature/ProfileApiContractTest.php` (15+ skenario standar Pertemuan 4: 401/403/404/422, isolasi dua akun, `user_id: missing`, PATCH parsial & no-op, DELETE 204, 404 tanpa stack trace saat `APP_DEBUG=false`, maks 4 profil, izin keluarga UU PDP).
   - `tests/Feature/MealCheckClinicalGuardTest.php` (seluruh aturan klinis `01-ide-produk`, Jelajah Aman Untukmu, Rapor 7/30 hari, Quick Add Anti-Hijau Palsu, 3 Titik Feedback Mikro, & Admin Safety-Gated Publishing + pagar kewajaran Na=0).
3. **Verifikasi Live HTTP:** Menjalankan `php artisan migrate:fresh --seed`, `php artisan test`, dan pengujian langsung ke server lokal untuk memverifikasi respons nyata.
4. **Dokumentasi & Koleksi Uji:**
   - `README.md`, `docs/wiki/API Documentation.md`, `docs/postman/NutriHemat_Postman_Collection.json`, serta salinan spec ini di `docs/superpowers/specs/2026-12-21-nutrihemat-v2-1-api-design.md`.
   - **File Laporan Progres (format `01 / 04` – `04 / 04`):** `D:\Kuliah\SEMESTER 5\Integrasi Sistem\nutrihemat-api\docs\LAPORAN_PROGRES_INTEGRASI.md` dan salinan mudah-akses di `D:\Kuliah\SEMESTER 5\Integrasi Sistem\LAPORAN_PROGRES_INTEGRASI.md` (lengkap dengan hasil test aktual terbaru dan pembaruan gambar bukti di `docs/screenshots/`).
5. **GitHub & Google Docs Sync:**
   - Commit bersih & `git push origin main` ke `https://github.com/Strixx12/nutrihemat-api` (+ sync GitHub Wiki jika aktif).
   - Buat tab baru **`Update v2.1 — Cek Sebelum Sendok`** di Google Doc `17LUp5umPACexQ27Ru4A2HFx-zJ6bl5vFFMjUSpeNkbU` (Tab 1 tetap utuh) dengan format 5 bagian PalComTech dan berikan link langsung tab baru tersebut.
