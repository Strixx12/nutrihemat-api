# API Documentation — NutriHemat REST API (v1)

> **Proyek:** NutriHemat — Aplikasi Pemantauan Gizi Menu Merakyat Berbasis Laravel 12 API, Sanctum & Machine Learning (SDGs No. 2)  
> **Institusi:** Institut Teknologi dan Bisnis PalComTech — Mata Kuliah Integrasi Sistem  
> **Anggota Kelompok:** 1. Muhammad Ade Suliwardana (`021240015`) · 2. Natasya Syawalna · 3. Sultan Jamaluddin

---

## Panduan Mulai Cepat (VS Code & Thunder Client)

Panduan ini dirancang agar penguji dapat langsung menjalankan server dan menguji seluruh endpoint di dalam **Visual Studio Code (VS Code)** menggunakan ekstensi **Thunder Client** kurang dari **3 menit**.

### A. Menyalakan Server di Terminal VS Code
1. Buka folder proyek di **VS Code** (**File → Open Folder**).
2. Buka terminal bawaan VS Code (**Terminal → New Terminal** atau tekan `` Ctrl + ` ``).
3. Jalankan perintah berikut berurutan *(proyek sudah memakai **SQLite** secara default sehingga **tidak perlu menyalakan XAMPP/MySQL**)*:

```powershell
composer install
copy .env.example .env
php artisan key:generate
php artisan migrate:fresh --seed
php artisan serve
```

> **Catatan:** Untuk pengguna Git Bash / macOS / Linux, ganti `copy .env.example .env` menjadi `cp .env.example .env`. Biarkan terminal `php artisan serve` tetap menyala (`http://127.0.0.1:8000`). Untuk mengecek daftar rute di terminal baru, jalankan: `php artisan route:list --path=api`.

### B. Persiapan Pengujian di Ekstensi Thunder Client
1. Klik menu **Extensions** (`Ctrl + Shift + X`) di sisi kiri VS Code → cari dan pasang **Thunder Client**.
2. Klik **ikon Petir (⚡) Thunder Client** di sidebar kiri → klik tombol **New Request**.
3. Gunakan pengaturan dasar berikut pada setiap pengujian:
   * **Base URL:** `http://127.0.0.1:8000`
   * **Tab Headers:** Tambahkan `Accept` = `application/json` (serta `Content-Type` = `application/json` khusus request `POST`/`PUT`).
   * **Tab Auth → Bearer:** Untuk endpoint terproteksi Sanctum, tempel nilai `<TOKEN>` dari hasil **Endpoint 1 (Login)** ke kolom **Bearer Token** *(Thunder Client otomatis mengirimkan header `Authorization: Bearer <TOKEN>`)*.

### C. Akun Uji Siap Pakai (Hasil Seeder)

| Role | Email | Password | Target Protein Harian |
| :--- | :--- | :--- | :--- |
| **Admin** | `ade.suliwardana@palcomtech.ac.id` | `Rahasia123!` | `65` gram |
| **User** | `natasya.syawalna@palcomtech.ac.id` | `Rahasia123!` | `52` gram |

### Daftar Endpoint Utama yang Didokumentasikan
1. [`POST /api/v1/auth/login`](#1-post-apiv1authlogin) — Autentikasi & pengambilan Bearer Token
2. [`GET /api/v1/foods`](#2-get-apiv1foods) — Melihat & memfilter katalog makanan ekonomis
3. [`GET /api/v1/foods/{id}`](#3-get-apiv1foodsid) — Melihat detail nutrisi satu makanan berdasarkan ID
4. [`POST /api/v1/logs`](#4-post-apiv1logs) — Mencatat konsumsi makanan harian pengguna
5. [`POST /api/v1/ml/recommend`](#5-post-apiv1mlrecommend) — Analisis defisit protein & rekomendasi menu murah (ML)

---

## 1. `POST /api/v1/auth/login`

### Method, path, dan fungsi
* **Method & Path:** `POST /api/v1/auth/login`
* **Fungsi:** Mengautentikasi email dan password pengguna serta menerbitkan *Bearer Token* Laravel Sanctum yang digunakan pada tab **Auth → Bearer** di Thunder Client.

### Akses dan input
* **Autentikasi:** Public (Tab **Auth** di Thunder Client dibiarkan `None`).
* **Tab Headers di Thunder Client:**
  * `Accept` : `application/json`
  * `Content-Type` : `application/json`
* **Field Body (Tab Body → JSON):**

| Field | Tipe | Wajib | Aturan Validasi | Contoh |
| :--- | :--- | :--- | :--- | :--- |
| `email` | string | Ya | Format email yang valid | `"ade.suliwardana@palcomtech.ac.id"` |
| `password` | string | Ya | String, minimal 8 karakter | `"Rahasia123!"` |

### Contoh request
Di **Thunder Client** (**New Request**):
* **Method:** Pilih `POST`
* **URL Lengkap:** `http://127.0.0.1:8000/api/v1/auth/login`
* **Tab Body → pilih `JSON`**, lalu tempel isi berikut dan klik **Send**:
```json
{
  "email": "ade.suliwardana@palcomtech.ac.id",
  "password": "Rahasia123!"
}
```

### Respons sukses
* **Status HTTP (Panel Kanan Thunder Client):** `200 OK`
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
    "token_type": "Bearer",
    "token": "<TOKEN>"
  }
}
```
> **Langkah Penting:** Blok dan salin isi `data.token` (tanpa tanda kutip `" "`) untuk ditempel ke tab **Auth → Bearer** pada endpoint nomor 2 sampai 5.

### Respons gagal
* **Skenario 1 — Validasi Input Gagal:**
  * **Pemicu:** Mengubah isi `"password"` di tab **Body → JSON** menjadi kurang dari 8 karakter (contoh: `"123"`).
  * **Status HTTP:** `422 Unprocessable Entity`
  * **Pesan JSON:**
    ```json
    {
      "success": false,
      "message": "Validasi data gagal",
      "errors": {
        "password": [
          "Password minimal 8 karakter."
        ]
      }
    }
    ```
  * **Cara Memperbaiki Request:** Isi `password` minimal 8 karakter dan pastikan format `email` benar.
* **Skenario 2 — Kredensial Tidak Cocok:**
  * **Pemicu:** Mengirim email atau password yang salah (contoh: `"SalahPassword123"`).
  * **Status HTTP:** `401 Unauthorized`
  * **Pesan JSON:** `{"success": false, "message": "Email atau password salah."}`
  * **Cara Memperbaiki Request:** Gunakan akun seeder `ade.suliwardana@palcomtech.ac.id` dengan password `Rahasia123!`.

---

## 2. `GET /api/v1/foods`

### Method, path, dan fungsi
* **Method & Path:** `GET /api/v1/foods`
* **Fungsi:** Mengambil daftar katalog makanan ekonomis/warteg beserta kandungan nutrisi dan estimasi harga, mendukung pencarian kata kunci dan filter kategori.

### Akses dan input
* **Autentikasi:** Terproteksi Laravel Sanctum. Di Thunder Client buka **Tab Auth → pilih `Bearer`** → tempel `<TOKEN>` pada kotak **Bearer Token** *(setara dengan header `Authorization: Bearer <TOKEN>`)*.
* **Tab Headers di Thunder Client:**
  * `Accept` : `application/json`
* **Parameter Query (Tab Query / langsung di URL — Opsional):**

| Parameter | Tipe | Wajib | Aturan / Pilihan Nilai | Contoh |
| :--- | :--- | :--- | :--- | :--- |
| `search` | string | Tidak | Kata kunci pencarian nama makanan | `Tempe` |
| `category` | string | Tidak | `makanan_pokok`, `lauk_protein`, `sayuran`, `camilan` | `lauk_protein` |
| `max_price` | integer | Tidak | Filter batas harga maksimum (Rupiah) | `3000` |

### Contoh request
Di **Thunder Client** (**New Request**):
* **Method:** Pilih `GET`
* **URL Lengkap:** `http://127.0.0.1:8000/api/v1/foods?search=Tempe`
* **Tab Auth → `Bearer`:** Tempel `<TOKEN>` hasil login
* **Tab Body:** Kosongkan, lalu klik **Send**.

### Respons sukses
* **Status HTTP:** `200 OK`
```json
{
  "success": true,
  "message": "Katalog makanan ekonomis berhasil diambil",
  "data": [
    {
      "id": 7,
      "food_name": "Tempe Orek Kering",
      "serving_unit": "porsi",
      "calorie_kcal": 175,
      "protein_g": 10.5,
      "carbs_g": 14,
      "fat_g": 8.5,
      "fiber_g": 3.5,
      "estimated_price_idr": 3000,
      "category": "lauk_protein"
    },
    {
      "id": 12,
      "food_name": "Tempe Goreng Tepung",
      "serving_unit": "potong",
      "calorie_kcal": 120,
      "protein_g": 7,
      "carbs_g": 9,
      "fat_g": 6.5,
      "fiber_g": 1.8,
      "estimated_price_idr": 1500,
      "category": "lauk_protein"
    }
  ]
}
```

### Respons gagal
* **Pemicu:** Mengosongkan tab **Auth → Bearer** (tidak menyertakan token) atau menempelkan token yang keliru saat klik **Send**.
* **Status HTTP:** `401 Unauthorized`
* **Pesan JSON:**
```json
{
  "success": false,
  "message": "Unauthenticated. Sertakan header Authorization: Bearer <TOKEN> yang valid."
}
```
* **Cara Memperbaiki Request:** Jalankan ulang `POST /api/v1/auth/login`, salin nilai `data.token` tanpa tanda kutip, lalu tempel di tab **Auth → Bearer** pada Thunder Client.

---

## 3. `GET /api/v1/foods/{id}`

### Method, path, dan fungsi
* **Method & Path:** `GET /api/v1/foods/{id}`
* **Fungsi:** Melihat rincian lengkap kandungan gizi (kalori, protein, karbohidrat, lemak, serat) dan estimasi harga satu makanan berdasarkan ID.

### Akses dan input
* **Autentikasi:** Terproteksi Laravel Sanctum (**Tab Auth → Bearer** diisi `<TOKEN>`).
* **Tab Headers di Thunder Client:**
  * `Accept` : `application/json`
* **Parameter Path:**

| Parameter | Tipe | Wajib | Aturan | Contoh |
| :--- | :--- | :--- | :--- | :--- |
| `id` | integer | Ya | Angka bulat positif ID makanan terdaftar (`1`–`12` pada data seeder) | `12` |

### Contoh request
Di **Thunder Client** (**New Request**):
* **Method:** Pilih `GET`
* **URL Lengkap:** `http://127.0.0.1:8000/api/v1/foods/12`
* **Tab Auth → `Bearer`:** Tempel `<TOKEN>` hasil login
* **Tab Body:** Kosongkan, lalu klik **Send**.

### Respons sukses
* **Status HTTP:** `200 OK`
```json
{
  "success": true,
  "message": "Detail makanan berhasil diambil",
  "data": {
    "id": 12,
    "food_name": "Tempe Goreng Tepung",
    "serving_unit": "potong",
    "calorie_kcal": 120,
    "protein_g": 7,
    "carbs_g": 9,
    "fat_g": 6.5,
    "fiber_g": 1.8,
    "estimated_price_idr": 1500,
    "category": "lauk_protein"
  }
}
```

### Respons gagal
* **Pemicu:** Mengganti angka `{id}` di ujung URL menjadi ID yang tidak terdaftar di database (contoh: `http://127.0.0.1:8000/api/v1/foods/9999`).
* **Status HTTP:** `404 Not Found`
* **Pesan JSON:**
```json
{
  "success": false,
  "message": "Data makanan dengan ID 9999 tidak ditemukan."
}
```
* **Cara Memperbaiki Request:** Ganti angka di ujung URL dengan ID makanan yang valid (`1` s.d. `12`) yang bisa dilihat dari respons `GET /api/v1/foods`.

---

## 4. `POST /api/v1/logs`

### Method, path, dan fungsi
* **Method & Path:** `POST /api/v1/logs`
* **Fungsi:** Mencatat makanan harian yang dikonsumsi pengguna berdasarkan satuan porsi warung serta menghitung otomatis total kalori, protein, dan estimasi biaya harian.

### Akses dan input
* **Autentikasi:** Terproteksi Laravel Sanctum (**Tab Auth → Bearer** diisi `<TOKEN>`).
* **Tab Headers di Thunder Client:**
  * `Accept` : `application/json`
  * `Content-Type` : `application/json`
* **Field Body (Tab Body → JSON):**

| Field | Tipe | Wajib | Aturan Validasi | Contoh |
| :--- | :--- | :--- | :--- | :--- |
| `food_id` | integer | Ya | Harus terdaftar di tabel `foods` (`exists:foods,id`) | `12` |
| `serving_count` | numeric | Ya | Minimal `0.5`, maksimal `20` | `2.0` |
| `meal_type` | string | Ya | Salah satu: `sarapan`, `makan_siang`, `makan_malam`, `camilan` | `"makan_siang"` |
| `log_date` | string | Tidak | Tanggal valid format `YYYY-MM-DD` (default: hari ini) | `"2026-11-30"` |

### Contoh request
Di **Thunder Client** (**New Request**):
* **Method:** Pilih `POST`
* **URL Lengkap:** `http://127.0.0.1:8000/api/v1/logs`
* **Tab Auth → `Bearer`:** Tempel `<TOKEN>` hasil login
* **Tab Body → pilih `JSON`**, tempel isi berikut lalu klik **Send**:
```json
{
  "food_id": 12,
  "serving_count": 2.0,
  "meal_type": "makan_siang",
  "log_date": "2026-11-30"
}
```

### Respons sukses
* **Status HTTP:** `201 Created`
```json
{
  "success": true,
  "message": "Catatan konsumsi berhasil ditambahkan",
  "data": {
    "log_id": 5,
    "food_id": 12,
    "food_name": "Tempe Goreng Tepung",
    "serving_count": 2,
    "unit": "potong",
    "meal_type": "makan_siang",
    "log_date": "2026-11-30",
    "total_calories": 240,
    "total_protein_g": 14,
    "total_estimated_cost": 3000
  }
}
```

### Respons gagal
* **Pemicu:** Mengubah nilai `"serving_count"` pada tab **Body → JSON** menjadi `0` (kurang dari batas minimal `0.5`), lalu klik **Send**.
* **Status HTTP:** `422 Unprocessable Entity`
* **Pesan JSON:**
```json
{
  "success": false,
  "message": "Validasi data gagal",
  "errors": {
    "serving_count": [
      "Jumlah porsi minimal 0.5."
    ]
  }
}
```
* **Cara Memperbaiki Request:** Ubah kembali nilai `"serving_count"` menjadi minimal `0.5` (misal `1.0` atau `2.0`), pastikan `food_id` valid (`1`–`12`), dan `meal_type` sesuai pilihan yang diizinkan.

---

## 5. `POST /api/v1/ml/recommend`

### Method, path, dan fungsi
* **Method & Path:** `POST /api/v1/ml/recommend`
* **Fungsi:** Menganalisis total asupan protein harian pengguna terhadap target fisik harian, menentukan status defisit gizi, dan memberikan rekomendasi tambahan menu protein paling ekonomis.

### Akses dan input
* **Autentikasi:** Terproteksi Laravel Sanctum (**Tab Auth → Bearer** diisi `<TOKEN>`).
* **Tab Headers di Thunder Client:**
  * `Accept` : `application/json`
  * `Content-Type` : `application/json`
* **Field Body (Tab Body → JSON):**

| Field | Tipe | Wajib | Aturan Validasi | Contoh |
| :--- | :--- | :--- | :--- | :--- |
| `date` | string | Tidak | Format tanggal `YYYY-MM-DD` (default: tanggal hari ini) | `"2026-11-02"` |
| `max_budget_idr` | integer | Tidak | Anggaran tambahan maksimal dalam Rupiah, minimal `1000` | `10000` |

### Contoh request
> Gunakan tanggal `"2026-11-02"` pada akun seeder `ade.suliwardana@palcomtech.ac.id` untuk menguji data riwayat konsumsi sampel (`28.5g` dari target `65g`).

Di **Thunder Client** (**New Request**):
* **Method:** Pilih `POST`
* **URL Lengkap:** `http://127.0.0.1:8000/api/v1/ml/recommend`
* **Tab Auth → `Bearer`:** Tempel `<TOKEN>` hasil login
* **Tab Body → pilih `JSON`**, tempel isi berikut lalu klik **Send**:
```json
{
  "date": "2026-11-02"
}
```

### Respons sukses
* **Status HTTP:** `200 OK`
```json
{
  "success": true,
  "message": "Analisis Machine Learning berhasil diproses",
  "data": {
    "date": "2026-11-02",
    "daily_summary": {
      "current_protein_g": 28.5,
      "target_protein_g": 65,
      "deficit_protein_g": 36.5
    },
    "status_gizi": "DEFISIT_PROTEIN_SEDANG",
    "ml_recommendation": {
      "summary_reasoning": "Asupan protein harian baru mencapai 43% dari target fisik Anda. Diperlukan opsi protein murah.",
      "suggested_items": [
        {
          "food_id": 5,
          "food_name": "Telur Rebus Matang",
          "portion": "1 butir",
          "protein_addition_g": 6.5,
          "estimated_cost_idr": 2500
        },
        {
          "food_id": 8,
          "food_name": "Tahu Bacem / Goreng",
          "portion": "2 potong",
          "protein_addition_g": 10,
          "estimated_cost_idr": 2000
        }
      ],
      "total_additional_budget_idr": 4500
    }
  }
}
```

### Respons gagal
* **Pemicu:** Mengisi `"date"` pada tab **Body → JSON** dengan format tanggal terbalik (contoh: `"02-11-2026"`).
* **Status HTTP:** `422 Unprocessable Entity`
* **Pesan JSON:**
```json
{
  "success": false,
  "message": "Validasi data gagal",
  "errors": {
    "date": [
      "Format tanggal wajib YYYY-MM-DD (contoh: 2026-11-02)."
    ]
  }
}
```
* **Cara Memperbaiki Request:** Ubah penulisan `"date"` ke format `YYYY-MM-DD`, misalnya `"2026-11-02"`.

---

## Lampiran: Daftar Endpoint Pendukung Lainnya

| Method & Path | Autentikasi | Fungsi |
| :--- | :--- | :--- |
| `POST /api/v1/auth/register` | Public | Registrasi akun baru & kalkulasi otomatis target BMR/protein |
| `GET /api/v1/auth/me` | Sanctum | Mengambil detail profil fisik & target gizi pengguna aktif |
| `PUT /api/v1/auth/profile` | Sanctum | Memperbarui berat/tinggi/aktivitas & hitung ulang target gizi |
| `POST /api/v1/auth/logout` | Sanctum | Mencabut token Sanctum sesi aktif |
| `POST /api/v1/foods` | Sanctum + Admin | Menambahkan item makanan baru ke master katalog |
| `GET /api/v1/logs?date=YYYY-MM-DD` | Sanctum | Melihat riwayat konsumsi harian & ringkasan `daily_nutrition` |
| `DELETE /api/v1/logs/{id}` | Sanctum | Menghapus catatan konsumsi harian berdasarkan ID |
