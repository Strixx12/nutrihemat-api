# Referensi Endpoint

Halaman ini memuat kontrak teknis *endpoint* **NutriHemat API** beserta contoh *request*, respons sukses, dan skenario gagal yang dapat diulang di **Postman** maupun **cURL**.

* **Base URL:** `http://127.0.0.1:8000`
* **Placeholder Token:** Ganti `<TOKEN>` dengan nilai `data.token` dari hasil `POST /api/v1/auth/login`.

---

## POST /api/v1/auth/login

### Fungsi, akses, dan header
* **Fungsi:** Mengautentikasi kredensial pengguna dan menerbitkan token akses Laravel Sanctum.
* **Akses:** Public (tanpa token).
* **Header:**
  * `Accept: application/json`
  * `Content-Type: application/json`

### Field body dan aturan

| Field | Tipe | Wajib | Aturan | Contoh |
| :--- | :--- | :--- | :--- | :--- |
| `email` | string | Ya | Format email valid | `"ade.suliwardana@palcomtech.ac.id"` |
| `password` | string | Ya | Minimal 8 karakter | `"Rahasia123!"` |

### Contoh request
* **URL:** `http://127.0.0.1:8000/api/v1/auth/login`
* **Body (`raw` / `JSON`):**
```json
{
  "email": "ade.suliwardana@palcomtech.ac.id",
  "password": "Rahasia123!"
}
```

### Respons sukses (200)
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
> Salin nilai `data.token` untuk dipasang pada header `Authorization: Bearer <TOKEN>` di seluruh *endpoint* berikutnya.

### Respons gagal (422/401) dan perbaikan
* **HTTP 422 (Validasi Gagal):** Kirim `password` kurang dari 8 karakter (misal `"123"`).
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
  * *Perbaikan:* Pastikan `email` berformat valid dan `password` minimal 8 karakter (`"Rahasia123!"`).
* **HTTP 401 (Kredensial Salah):** Password >= 8 karakter namun tidak cocok dengan akun terdaftar.
  * *Perbaikan:* Gunakan akun seeder `ade.suliwardana@palcomtech.ac.id` dengan password `Rahasia123!`.

---

## GET /api/v1/foods dan GET /api/v1/foods/{id}

### Fungsi, akses, dan header
* **Fungsi:** Mengambil daftar katalog menu makanan ekonomis (`GET /api/v1/foods`) atau melihat detail satu makanan berdasarkan ID (`GET /api/v1/foods/{id}`).
* **Akses:** Terproteksi Sanctum (`auth:sanctum`).
* **Header:**
  * `Accept: application/json`
  * `Authorization: Bearer <TOKEN>`

### Parameter query dan path

| Parameter | Lokasi | Tipe | Wajib | Aturan / Keterangan | Contoh |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `search` | Query (`GET /foods`) | string | Tidak | Filter kata kunci nama makanan | `?search=Tempe` |
| `category` | Query (`GET /foods`) | string | Tidak | `makanan_pokok`, `lauk_protein`, `sayuran`, `camilan` | `?category=lauk_protein` |
| `id` | Path (`GET /foods/{id}`) | integer | Ya | ID makanan yang terdaftar di tabel `foods` (`1`–`12`) | `12` |

### Contoh request
* **Daftar / Pencarian:** `GET http://127.0.0.1:8000/api/v1/foods?search=Tempe`
* **Detail berdasarkan ID:** `GET http://127.0.0.1:8000/api/v1/foods/12`

### Respons sukses (200)
Contoh respons `GET http://127.0.0.1:8000/api/v1/foods/12`:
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

### Respons gagal (404/401) dan perbaikan
* **HTTP 404 (ID Tidak Ditemukan):** Kirim `GET http://127.0.0.1:8000/api/v1/foods/9999` (ID `9999` tidak ada).
```json
{
  "success": false,
  "message": "Data makanan dengan ID 9999 tidak ditemukan."
}
```
  * *Perbaikan:* Gunakan ID makanan yang valid (`1` s.d. `12`) yang dapat dilihat melalui `GET /api/v1/foods`.
* **HTTP 401 (Tanpa Token):** Mengakses endpoint tanpa menyertakan header `Authorization: Bearer <TOKEN>`.
  * *Perbaikan:* Tambahkan header `Authorization: Bearer <TOKEN>` dari hasil login.

---

## POST /api/v1/logs

### Fungsi, akses, dan header
* **Fungsi:** Mencatat item makanan yang dikonsumsi pengguna beserta perhitungan otomatis kalori, protein, dan estimasi biaya harian.
* **Akses:** Terproteksi Sanctum (`auth:sanctum`).
* **Header:**
  * `Accept: application/json`
  * `Content-Type: application/json`
  * `Authorization: Bearer <TOKEN>`

### Field body dan aturan

| Field | Tipe | Wajib | Aturan | Contoh |
| :--- | :--- | :--- | :--- | :--- |
| `food_id` | integer | Ya | Harus terdaftar di tabel `foods` (`exists:foods,id`) | `12` |
| `serving_count` | numeric | Ya | Minimal `0.5`, maksimal `20` | `2.0` |
| `meal_type` | string | Ya | Salah satu: `sarapan`, `makan_siang`, `makan_malam`, `camilan` | `"makan_siang"` |
| `log_date` | string | Tidak | Format `YYYY-MM-DD` (default: tanggal hari ini) | `"2026-11-30"` |

### Contoh request
* **URL:** `http://127.0.0.1:8000/api/v1/logs`
* **Body (`raw` / `JSON`):**
```json
{
  "food_id": 12,
  "serving_count": 2.0,
  "meal_type": "makan_siang",
  "log_date": "2026-11-30"
}
```

### Respons sukses (201)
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

### Respons gagal (422) dan perbaikan
* **HTTP 422 (Validasi Gagal):** Ubah `serving_count` menjadi `0` atau isi `meal_type` di luar pilihan yang diizinkan.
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
  * *Perbaikan:* Pastikan `serving_count` bernilai minimal `0.5` dan `food_id` tersedia di katalog `GET /api/v1/foods`.

---

## POST /api/v1/ml/recommend

### Fungsi, akses, dan header
* **Fungsi:** Menganalisis akumulasi asupan protein harian pengguna terhadap target profil fisik, mendeteksi status defisit, dan merekomendasikan menu penyeimbang paling hemat biaya.
* **Akses:** Terproteksi Sanctum (`auth:sanctum`).
* **Header:**
  * `Accept: application/json`
  * `Content-Type: application/json`
  * `Authorization: Bearer <TOKEN>`

### Field body dan aturan

| Field | Tipe | Wajib | Aturan | Contoh |
| :--- | :--- | :--- | :--- | :--- |
| `date` | string | Tidak | Tanggal valid format `YYYY-MM-DD` (default: hari ini) | `"2026-11-02"` |
| `max_budget_idr` | integer | Tidak | Anggaran tambahan maksimal dalam Rupiah, minimal `1000` | `10000` |

### Contoh request
> Gunakan tanggal `"2026-11-02"` pada akun `ade.suliwardana@palcomtech.ac.id` untuk menguji data sampel hasil seeder (`28.5g` dari target `65g`).

* **URL:** `http://127.0.0.1:8000/api/v1/ml/recommend`
* **Body (`raw` / `JSON`):**
```json
{
  "date": "2026-11-02"
}
```

### Respons sukses (200)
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

### Respons gagal (422) dan perbaikan
* **HTTP 422 (Validasi Tanggal Gagal):** Kirim format `date` yang salah seperti `"02-11-2026"`.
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
  * *Perbaikan:* Ubah format `date` menjadi `YYYY-MM-DD`, misalnya `"2026-11-02"`.

---

## Daftar Lengkap Endpoint Lainnya

Selain endpoint utama di atas, proyek juga menyediakan endpoint pendukung berikut:

| Method & Path | Akses | Kegunaan |
| :--- | :--- | :--- |
| `POST /api/v1/auth/register` | Public | Registrasi akun baru & kalkulasi otomatis target kalori/protein |
| `GET /api/v1/auth/me` | Sanctum | Mengambil detail profil & target gizi pengguna aktif |
| `PUT /api/v1/auth/profile` | Sanctum | Memperbarui berat/tinggi/aktivitas & hitung ulang target gizi |
| `POST /api/v1/auth/logout` | Sanctum | Mencabut token Sanctum sesi aktif |
| `POST /api/v1/foods` | Sanctum + Admin | Menambahkan item makanan baru ke master katalog |
| `GET /api/v1/logs?date=YYYY-MM-DD` | Sanctum | Melihat daftar konsumsi harian beserta ringkasan `daily_nutrition` |
| `DELETE /api/v1/logs/{id}` | Sanctum | Menghapus catatan konsumsi harian milik pengguna |
