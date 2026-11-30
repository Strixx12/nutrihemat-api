# NutriHemat REST API — Dokumentasi Resmi

Selamat datang di dokumentasi **NutriHemat API**, layanan *backend* berbasis **Laravel 12 & Laravel Sanctum** untuk pemantauan asupan gizi menu merakyat serta rekomendasi intervensi protein ekonomis berbasis *Machine Learning* (mendukung **SDGs No. 2: Tanpa Kelaparan / Zero Hunger**).

---

## Identitas Tim Pengembang
* **Institusi:** Institut Teknologi dan Bisnis PalComTech
* **Mata Kuliah:** Integrasi Sistem
* **Anggota Kelompok:**
  1. Muhammad Ade Suliwardana (`021240015`)
  2. Natasya Syawalna
  3. Sultan Jamaluddin

---

## Navigasi Dokumentasi Wiki
Gunakan dua halaman panduan berikut untuk menjalankan dan menguji API ini secara mandiri:

1. **[Mulai Cepat](Mulai-Cepat)** — Panduan konfigurasi awal, *Base URL*, *header* wajib, akun uji siap pakai (*seeder*), serta perintah *request* pertama untuk mengambil token dan mengakses API.
2. **[Referensi Endpoint](Referensi-Endpoint)** — Kontrak teknis lengkap per *endpoint* mencakup *header*, aturan validasi *field body*, contoh *request*, respons sukses (`200`/`201`), serta skenario respons gagal (`422`/`404`/`401`) beserta cara perbaikannya.

---

## Ringkasan Endpoint Utama

* **Base URL Lokal:** `http://127.0.0.1:8000`
* **Autentikasi:** `Bearer <TOKEN>` (Laravel Sanctum)

| Method & Path | Akses | Kegunaan Utama | Bukti Sukses |
| :--- | :--- | :--- | :--- |
| `POST /api/v1/auth/login` | Public | Autentikasi pengguna & penerbitan Bearer Token | `200`, objek `user` & `token` |
| `GET /api/v1/foods` | Sanctum | Melihat & mencari katalog makanan ekonomis | `200`, array `data` makanan |
| `GET /api/v1/foods/{id}` | Sanctum | Melihat detail nutrisi makanan berdasarkan ID | `200`, objek detail makanan |
| `POST /api/v1/logs` | Sanctum | Mencatat konsumsi makanan harian pengguna | `201`, objek `log_id` & kalkulasi gizi |
| `POST /api/v1/ml/recommend` | Sanctum | Analisis defisit protein & rekomendasi menu murah | `200`, objek `daily_summary` & `ml_recommendation` |

> **Catatan Pengujian Silang:** Seluruh data awal (akun pengguna, 12 menu warung/merakyat, dan riwayat konsumsi sampel tanggal `2026-11-02`) otomatis tersedia setelah menjalankan `php artisan migrate:fresh --seed`.
