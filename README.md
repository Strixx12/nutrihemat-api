# NutriHemat REST API

**Aplikasi Mobile Pemantauan Gizi Menu Merakyat Berbasis Laravel 12 API, Sanctum & Machine Learning (SDGs No. 2 — Zero Hunger)**

> **Mata Kuliah:** Integrasi Sistem — Institut Teknologi dan Bisnis PalComTech  
> **Tim Pengembang:**
> 1. Muhammad Ade Suliwardana (`021240015`)
> 2. Natasya Syawalna
> 3. Sultan Jamaluddin

---

## Cara Cepat Menjalankan Proyek (Zero-Config SQLite)

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate:fresh --seed
php artisan serve
```

Server berjalan di `http://127.0.0.1:8000`.

### Akun Demo (Seeder)
* **Admin:** `ade.suliwardana@palcomtech.ac.id` | Password: `Rahasia123!`
* **User:** `natasya.syawalna@palcomtech.ac.id` | Password: `Rahasia123!`

---

## Ringkasan Endpoint (`/api/v1`)

| Method | Endpoint | Akses | Fungsi |
| :--- | :--- | :--- | :--- |
| `POST` | `/api/v1/auth/register` | Public | Registrasi pengguna & hitung otomatis target BMR/protein |
| `POST` | `/api/v1/auth/login` | Public | Login & penerbitan Bearer Token Sanctum |
| `POST` | `/api/v1/auth/logout` | Sanctum | Revoke token Sanctum aktif |
| `GET` | `/api/v1/auth/me` | Sanctum | Ambil profil & target gizi pengguna |
| `PUT` | `/api/v1/auth/profile` | Sanctum | Perbarui BB/TB/aktivitas & kalkulasi ulang target |
| `GET` | `/api/v1/foods` | Sanctum | Daftar & filter katalog makanan ekonomis (`?search=`, `?category=`) |
| `GET` | `/api/v1/foods/{id}` | Sanctum | Detail nutrisi makanan berdasarkan ID |
| `POST` | `/api/v1/foods` | Admin | Tambah master menu makanan ekonomis baru |
| `GET` | `/api/v1/logs` | Sanctum | Riwayat konsumsi harian & agregasi nutrisi (`?date=YYYY-MM-DD`) |
| `POST` | `/api/v1/logs` | Sanctum | Catat konsumsi makanan harian |
| `DELETE` | `/api/v1/logs/{id}` | Sanctum | Hapus catatan konsumsi harian |
| `POST` | `/api/v1/ml/recommend` | Sanctum | Analisis defisit protein & rekomendasi menu murah |

---

## Dokumentasi Wiki & Koleksi Postman
* **Draf Halaman GitHub Wiki:** Tersedia di folder `docs/wiki/` (`Home.md`, `Mulai-Cepat.md`, `Referensi-Endpoint.md`).
* **Postman Collection Siap Import:** Tersedia di `docs/postman/NutriHemat_Postman_Collection.json` (dilengkapi *auto-save* Bearer Token setelah Login).
