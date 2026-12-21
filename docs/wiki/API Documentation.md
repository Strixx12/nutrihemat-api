# API Documentation — NutriHemat REST API (v3.0 — *"Cek Sebelum Sendok"* `FINAL LOCKED`)

> **Proyek:** NutriHemat REST API v3.0 (*"Cek Sebelum Sendok"* — Final Scope Freeze Tahap 1, Audit Besar 89/100, Uji 14 Karakter `6 😍 · 8 🙂 · 0 ⚠️ · 0 ❌`, Audit 4 Dimensi ~91/100) — Primary SDG 3 Target 3.4 + Secondary SDG 2 Target 2.2  
> **Institusi:** Institut Teknologi dan Bisnis PalComTech — Mata Kuliah Integrasi Sistem (Kelas IS-D, Kelompok 4)  
> **Anggota Kelompok:** 1. Muhammad Ade Suliwardana (`021240015`) · 2. Natasya Syawalna (`021240033`) · 3. Sultan Jamaluddin Aziz (`021240066`)

---

## Panduan Mulai Cepat (VS Code & Thunder Client / Postman)

Panduan ini dirancang agar penguji dapat menjalankan server lokal dan menguji seluruh **43 endpoint `/api/v1`** (kompatibel v1 + v3.0 `FINAL LOCKED` + standar Pertemuan 4) dalam kurang dari **3 menit**.

### A. Menyalakan Server di Terminal VS Code (Zero-Config SQLite)

```powershell
composer install
copy .env.example .env
php artisan key:generate
php artisan migrate:fresh --seed
php artisan serve
```

> **Catatan:** Untuk Git Bash / macOS / Linux ganti `copy` menjadi `cp`. Verifikasi daftar rute: `php artisan route:list --path=api` (**43 rute aktif**). Jalankan test otomatis: `php artisan test` (**55 passed, 490 assertions**).

### B. Pengaturan Dasar Header & Auth

- **Base URL:** `http://127.0.0.1:8000`
- **Headers wajib:** `Accept: application/json` (ditambah `Content-Type: application/json` untuk `POST`/`PUT`/`PATCH`)
- **Auth:** Tab **Auth → Bearer** diisi `<TOKEN>` dari `POST /api/v1/auth/login`
- **Standar Kode Error Kontrak (Pertemuan 4):**
  - `401 Unauthorized` — token hilang atau tidak valid
  - `403 Forbidden` — akses silang resource/profil milik akun lain (Policy), non-admin pada `/admin/*`, atau upaya mengubah pedoman `is_locked = true`
  - `404 Not Found` — ID tidak ditemukan (tanpa `exception` / *stack trace* saat `APP_DEBUG=false`)
  - `422 Unprocessable Entity` — validasi gagal, kehadiran key `user_id` (`missing`), melampaui maks 4 profil/akun, menghapus Primary Profile, atau pelanggaran *Safety-Gated Publishing*

### C. Akun Uji Siap Pakai (Hasil Seeder)

| Role | Nama | Email | Password | Target Protein |
| :--- | :--- | :--- | :--- | :--- |
| **Admin** | Muhammad Ade Suliwardana | `ade.suliwardana@palcomtech.ac.id` | `Rahasia123!` | `65` g |
| **User** | Natasya Syawalna | `natasya.syawalna@palcomtech.ac.id` | `Rahasia123!` | `52` g |
| **User** | Sultan Jamaluddin Aziz | `sultan.jamaluddin@palcomtech.ac.id` | `Rahasia123!` | `68` g |

---

## 0. Mode Tamu 2-Tap Tanpa Daftar (`/api/v1/guest/*` — Public v3.0)

| Method | Path | Akses | Fungsi & Aturan |
| :--- | :--- | :---: | :--- |
| `GET` | `/api/v1/guest/featured` | Public | 4 kartu pemicu populer (*Soto Ayam, Es Kopi Susu Gula Aren, Paket Warteg, Gorengan*), banner jujur `ⓘ Acuan Umum · Belum cek penyakit/alergi`, & batas Permenkes 30/2013. |
| `POST` | `/api/v1/guest/meal-check` | Public | Cek 10 detik tanpa daftar. Label aman **`Masuk batas harian umum`** (bukan *"Aman Untukmu"*), beban gaya hidup non-medis **mentok di `yellow`**, dan mengembalikan `carry_over_payload` pasca daftar. |

---

## 1. Autentikasi & Profil Akun (`/api/v1/auth/*`)

### 1.1 `POST /api/v1/auth/login` (Public)

**Request JSON:**
```json
{
  "email": "ade.suliwardana@palcomtech.ac.id",
  "password": "Rahasia123!"
}
```

**Response `200 OK`:**
```json
{
  "success": true,
  "message": "Login berhasil",
  "data": {
    "user": {
      "id": 1,
      "name": "Muhammad Ade Suliwardana",
      "email": "ade.suliwardana@palcomtech.ac.id",
      "role": "admin",
      "weight_kg": 65,
      "height_cm": 170,
      "daily_calorie_target": 2500,
      "daily_protein_target": 65
    },
    "primary_profile_id": 1,
    "profiles_count": 1,
    "token_type": "Bearer",
    "token": "<TOKEN>"
  }
}
```

### 1.2 Endpoint Autentikasi Pendukung

| Method & Path | Akses | Fungsi & Catatan |
| :--- | :--- | :--- |
| `POST /api/v1/auth/register` | Public | Registrasi cepat 5 detik (`weight_kg`/`height_cm` kini **opsional**, default `60`/`165`) + otomatis buat Primary Profile + opsional onboarding v3.0 (`general_goal`, `gym_pace`, `protein_ratio_per_kg`, `carb_fat_split`, `large_text_enabled`, `hide_calories`, `gerd_bedtime`) & consent (`201`). |
| `GET /api/v1/auth/me` | Sanctum | Ambil detail akun + `primary_profile_id` + `profiles_count` (`200`). |
| `PUT` / `PATCH /api/v1/auth/profile` | Sanctum | Perbarui data fisik akun dan sinkron 2-arah ke Primary Profile (tetap tunduk pada CKD cap `0.8 g/kgBB` bila aktif) (`200`). |
| `POST /api/v1/auth/logout` | Sanctum | Mencabut Bearer Token aktif (`200`). |

---

## 2. 1 Akun Multi-Profil Keluarga (`/api/v1/profiles` — Standar Pertemuan 4)

Setiap akun memiliki **1 Primary Profile** + opsional **maksimal 3 Profil Keluarga** (total maks 4). Kepemilikan ditetapkan server (`user_id` dilarang via aturan `missing`); akses silang akun mengembalikan `403 Forbidden`; `DELETE` mengembalikan `204 No Content` tanpa body serta melakukan `cascadeOnDelete` data kesehatan profil per UU PDP.

| Method | Path | Sukses | Aturan Utama |
| :--- | :--- | :---: | :--- |
| `GET` | `/api/v1/profiles` | `200` | Hanya menampilkan profil milik akun pemanggil. |
| `POST` | `/api/v1/profiles` | `201` | Wajib `family_pdp_consent: true`; maks 4 profil/akun; `user_id` dilarang (`missing`). |
| `GET` | `/api/v1/profiles/{profile}` | `200` | `ProfilePolicy@view` → `403` lintas akun, `404` tidak ada. |
| `PATCH` | `/api/v1/profiles/{profile}` | `200` | Parsial (`sometimes\|required`), `{}` no-op, `user_id` dilarang; target manual Gym aman `1200–5000 kkal` & `40–250 g` (dibatasi `0.8 g/kgBB` saat CKD). |
| `DELETE` | `/api/v1/profiles/{profile}` | `204` | Tanpa body; Primary Profile ditolak `422`. |

### Contoh `POST /api/v1/profiles` (Ibu — DM + Hipertensi + Alergi Ebi)

**Request JSON:**
```json
{
  "name": "Ibu Kartini",
  "relationship": "parent",
  "view_mode": "tampilan_simpel",
  "weight_kg": 58,
  "height_cm": 155,
  "age": 68,
  "gender": "female",
  "activity_level": "sedentary",
  "conditions": ["diabetes", "hipertensi"],
  "allergens": ["krustasea_udang_ebi"],
  "uses_insulin": true,
  "fluid_restriction": true,
  "family_pdp_consent": true
}
```

**Response `201 Created`:**
```json
{
  "success": true,
  "message": "Profil keluarga berhasil ditambahkan",
  "data": {
    "id": 4,
    "name": "Ibu Kartini",
    "relationship": "parent",
    "is_primary": false,
    "view_mode": "tampilan_simpel",
    "gym_goal": null,
    "conditions": ["diabetes", "hipertensi"],
    "allergens": ["krustasea_udang_ebi"],
    "uses_insulin": true,
    "has_ckd": false,
    "fluid_restriction": true,
    "fasting_mode": false,
    "daily_sugar_limit_g": 25,
    "daily_sodium_limit_mg": 1500,
    "daily_fat_limit_g": 67,
    "daily_sat_fat_limit_g": 20
  }
}
```

---

## 3. Katalog Makanan Emas, Modifiers & Jelajah *"Aman Untukmu"*

| Method | Path | Akses | Fungsi |
| :--- | :--- | :--- | :--- |
| `GET` | `/api/v1/foods` | Sanctum | Daftar **26 item emas** `published` (termasuk `Paket Warteg` ID 25 & `Gorengan` ID 26, `portion_grams_ml`, `has_warung_cross_contam_risk`, tag `kaya_zat_besi`). Pencarian `?search=Tempe` tetap mengembalikan tepat 2 item (ID 7 & 12). |
| `GET` | `/api/v1/foods/safe` | Sanctum | **Jelajah "Aman Untukmu"** / **CKD Netral** (`meta.mode: ckd_neutral`, `meta.list_heading: Pilihan Umum Lebih Rendah Garam & Gula`). Memisahkan `intrinsic_status` vs `remaining_balance_status`. |
| `GET` | `/api/v1/foods/{id}` | Sanctum | Detail makanan + `preparations` + `available_modifiers` kontekstual (menyembunyikan `hidden_modifier_codes`) + label sumber jujur. |
| `GET` | `/api/v1/modifiers` | Sanctum | Daftar 15 tambahan (*modifiers*) terkurasi (`dose_stepper`, `sweetness_switch`, `binary_zero_tolerance`). |
| `POST` | `/api/v1/foods` | Admin | Tambah master makanan baru (default `curation_status = 'draft'` agar tunduk pada *Safety-Gated Publishing*). |

---

## 4. Mesin Flagship *"Cek Sebelum Sendok"* (`POST /api/v1/meal-check` & `/family-preview`)

Menerapkan **3 Warna Murni (`green`/`yellow`/`red`) + `neutral` (`⚪` CKD Hard Lock)**, **Hukum 4 Blok** (`card_label`, `status_badge`, `balance_split_line`, `contextual_slot` tunggal saling menggantikan: `allergen_red` + Kartu Alergi → `insulin_safety` → `ckd_neutral` → `allergen_warung_caution` → `anti_myth_gout` → 4 tag TKPI + `🥣 Mudah Dikunyah`), **Visual Sendok Dapur (`🥄 Setara ≈ sdt gula · 🧂 sdt garam`)**, **`cup_size: reguler|besar` (1.5×)**, **`💬 Bilang Gini ke Penjual`** (kalimat sopan netral tanpa `"Bang"`), serta **`POST /api/v1/meal-check/family-preview`** (*Lampu Se-Meja Live* untuk seluruh profil dalam 1 akun sekaligus).

### Contoh Request — Cek Pempek Kapal Selam + Cuko Default untuk Ibu (DM + HT + Alergi Ebi)

```json
{
  "profile_id": 4,
  "food_id": 14,
  "serving_count": 1,
  "date": "2026-12-21"
}
```

**Response `200 OK` (terverifikasi langsung pada server lokal):**
```json
{
  "success": true,
  "message": "Evaluasi Cek Sebelum Sendok berhasil diproses",
  "data": {
    "meal_check_event_id": 1,
    "profile_id": 4,
    "profile_name": "Ibu Kartini",
    "view_mode": "tampilan_simpel",
    "date": "2026-12-21",
    "status_color": "red",
    "limits": {
      "daily_sugar_limit_g": 25,
      "daily_sodium_limit_mg": 1500
    },
    "plate_totals": {
      "calories": 222,
      "protein_g": 5.3,
      "sugar_g": 16,
      "sodium_mg": 1028
    },
    "trigger_codes": ["allergen_krustasea_udang_ebi", "sugar_high", "sodium_high"],
    "positive_tags": [],
    "micro_preview": {
      "format": "visual_icons",
      "summary_line": "🍬 Gula terlalu tinggi · 🧂 Garam terlalu tinggi"
    },
    "escalation": {
      "tier_1_micro_swaps": [
        "Pilih \"Cocol Tipis\" atau \"Tanpa Cuko\" untuk menekan gula, natrium, dan risiko alergen ebi."
      ],
      "tier_2_safe_twins": [
        { "food_id": 11, "food_name": "Pisang Ambon Lokal", "estimated_price_idr": 2000 }
      ],
      "allow_honest_valve": false
    }
  }
}
```

### Contoh Request — Sakelar Level Manis Minuman (`Es Kopi Susu Gula Aren`, Tanpa Gula)

```json
{
  "profile_id": 4,
  "food_id": 20,
  "serving_count": 1,
  "modifiers": [{ "code": "level_manis_minuman", "level": "tanpa_gula" }],
  "date": "2026-12-21",
  "dry_run": true
}
```

Hasil: `status_color: "green"`, `plate_totals.sugar_g: 0` (dibanding `normal`: `28g` → `red`, `less_sugar`: `14g` → `yellow`).

---

## 5. Catatan Konsumsi Harian, Pelacak Air, Rapor 7/30 Hari & Menu Langganan

| Method | Path | Sukses | Fungsi & Aturan |
| :--- | :--- | :---: | :--- |
| `GET` | `/api/v1/logs` | `200` | Riwayat harian + `daily_nutrition` GGL + `smart_message_slot` tunggal (*Mulai Segar* → *Trik Sendok Pertama* → *Penyeimbang*) + `cards.fasting_badge_visible`. |
| `POST` | `/api/v1/logs` | `201` | Kompatibel v1 + `cup_size`, `saved_sugar_g`/`saved_sodium_mg` (*Penghematan Jujur*), `first_bite_tip` (`🥢 Trik Sendok Pertama`, mati pada CKD/insulin carb-delay), Quick Add *Anti-Hijau Palsu*. |
| `PATCH` | `/api/v1/logs/{log}` | `200` | Edit porsi / `meal_type` / pindah profil milik sendiri (`FoodLogPolicy@update`, `403` lintas akun, `user_id: missing`). |
| `DELETE` | `/api/v1/logs/{id}` | `200` | Hapus catatan milik sendiri (`FoodLogPolicy@delete`, `200` demi kompatibilitas v1). |
| `PATCH` | `/api/v1/daily-nutrition/water` | `200` | Tambah/atur gelas air (`422` bila `fluid_restriction = true`). |
| `GET` | `/api/v1/reports/summary` | `200` | **Rapor Aman 7 & 30 Hari**: `neutral_days`, `honest_savings` (gula/garam sdt atau fokus protein pada Bulking/Tampilan Simpel), `share_summary_text` WA **bebas diagnosis medis (UU PDP)**, **Top 3 Pemicu Berulang**, & *disclaimer* non-medis. |
| `GET/POST/PATCH/DELETE` | `/api/v1/favorites` (`/{favorite}`) | `200/201/204` | CRUD Menu Langganan / Rakit Cepat 2-Tap (`ProfileFavoritePolicy`, `user_id: missing`, `DELETE` → `204`). |

---

## 6. Rekomendasi Machine Learning Sadar Klinis (`POST /api/v1/ml/recommend`)

Tetap **100% kompatibel dengan kontrak v1** (`date: "2026-11-02"` pada akun `ade` mengembalikan `DEFISIT_PROTEIN_SEDANG`, Telur Rebus + Tahu Bacem total `Rp 4.500`), ditambah `profile_context`, `ggl_remaining`, dan filter keamanan klinis otomatis (memblokir alergen profil, patuh batas CKD, Tempe/Tahu tetap aman untuk Asam Urat, nol saran KCl).

---

## 7. 3 Titik Feedback Mikro Terstruktur (Nol Teks Bebas Keluhan Medis)

| Method | Path | Sukses | Validasi Ketat |
| :--- | :--- | :---: | :--- |
| `POST` | `/api/v1/feedback/menu-suggestions` | `201` | `suggested_menu_name` (maks 40 karakter) + `suggested_category`. Field teks bebas (`notes`/`message`/`comment`/`description`) ditolak `422`. |
| `POST` | `/api/v1/feedback/reports` | `201` | `food_id` + 100% chip (`alergen_terlewat`, `takaran_janggal`, `gula_garam_keliru`, `tambahan_tidak_sesuai`). `alergen_terlewat` otomatis `priority = "high"`. |
| `POST` | `/api/v1/feedback/swap-reactions` | `201` | `reaction` (`up`\|`down`); jika `down`, wajib `downvote_reason` (`susah_dicari`\|`tidak_cocok_selera`\|`tidak_cocok_kondisi`). |

---

## 8. 4 Menu Admin Kurator (`/api/v1/admin/*`, Khusus `role:admin`)

| Menu | Method & Path | Fungsi & Pagar Keamanan |
| :--- | :--- | :--- |
| **1. Ringkasan Harian** | `GET /api/v1/admin/dashboard` | Profil per mode, rasio cek 🟢/🟡/🔴/`⚪ neutral`, persentase adopsi micro-swap, top pemicu tersembunyi, status katalog, & lencana antrean laporan alergen/usulan. |
| **2. Katalog & Safety-Gated Publishing** | `GET /api/v1/admin/foods`<br>`PATCH /api/v1/admin/foods/{food}`<br>`POST /api/v1/admin/foods/{food}/publish`<br>`PATCH /api/v1/admin/foods/{food}/hide` | `GET` mendukung `?curation_status=draft\|published\|hidden\|all`. `PATCH` melarang bypass `published` langsung dan menolak `422` bila item terbit diubah melanggar `sodium_mg > 0`. `/publish` mewajibkan 2 checklist + `source_label` valid + pagar Na > 0. `/hide` menyembunyikan menu dalam 1 klik. |
| **3. Pedoman Gizi** | `GET /api/v1/admin/guidelines`<br>`PATCH /api/v1/admin/guidelines/{guideline}` | Baris red-flag (`is_locked = true`: CKD/Insulin/Alergen/Anti-KCl) ditolak `403`. Pembaruan pedoman non-locked menyegarkan batas harian profil terdampak secara sinkron. |
| **4. Laporan & Usulan** | `GET /api/v1/admin/feedbacks`<br>`PATCH /api/v1/admin/feedbacks/{feedback}` | Antrean diurutkan `priority = high` teratas. Aksi transaksi nyata: `hide_food`, `create_draft` (otomatis membuat baris `draft` di `foods`), `add_alias` (menambahkan ke `aliases` target), dan `dismiss`. |

---

## 9. Matriks Pengujian Kegagalan (Verifikasi Kontrak Error)

| Skenario | Endpoint Uji | Status HTTP | Bukti Kontrak |
| :--- | :--- | :---: | :--- |
| Tanpa Bearer Token | `GET /api/v1/foods` | `401` | `{"success": false, "message": "Unauthenticated..."}` |
| Akses profil milik akun lain | `GET /api/v1/profiles/{id_akun_a}` (token B) | `403` | Ditolak `ProfilePolicy`, tanpa kebocoran/mutasi data |
| User biasa akses Admin | `GET /api/v1/admin/dashboard` (token user) | `403` | Ditolak middleware `role:admin` |
| Ubah pedoman red-flag terkunci | `PATCH /api/v1/admin/guidelines/{ckd}` | `403` | Pedoman `is_locked = true` tidak dapat diubah |
| ID tidak ditemukan (`APP_DEBUG=false`) | `GET /api/v1/foods/9999` / `/profiles/999999` | `404` | JSON bersih tanpa key `exception` / *stack trace* |
| Spoof `user_id` (`null`/`""`/ID lain) | `POST /api/v1/profiles` | `422` | Aturan `user_id => missing`, DB tidak berubah |
| Publish kuah/saus dengan `sodium_mg: 0` | `POST /api/v1/admin/foods/{id}/publish` | `422` | Pagar kewajaran natrium memblokir publikasi |
