# NutriHemat REST API (v2.1 — *"Cek Sebelum Sendok"* Aditif)

**REST API Pemantauan & Evaluasi Gizi Pra-Makan Berbasis Laravel 12, Laravel Sanctum, 1 Pagar Klinis Deterministik, dan Machine Learning — Primary SDG 3 (Target 3.4 Pencegahan PTM) + Secondary SDG 2 (Target 2.2 Gizi & Pangan Terjangkau)**

> **Mata Kuliah:** Integrasi Sistem — Institut Teknologi dan Bisnis PalComTech (Kelas IS-D, Kelompok 4)  
> **Tim Pengembang:**
> 1. Muhammad Ade Suliwardana (`021240015`) — Backend / REST API & Dokumentasi
> 2. Natasya Syawalna (`021240033`) — Machine Learning & Pengolahan Dataset
> 3. Sultan Jamaluddin Aziz (`021240066`) — Client Mobile (Flutter) & Pengujian API

---

## Ringkasan Pembaruan v2.1 (Selaras `01-ide-produk` & Standar Pertemuan 4)

- **100% Backwards-Compatible `/api/v1`:** Seluruh kontrak v1 (`auth/*`, `foods`, `logs`, `ml/recommend`) tetap berjalan utuh tanpa mematahkan klien eksisting.
- **Standar Integrasi Sistem Pertemuan 4:** CRUD penuh (`GET/POST/PATCH/DELETE`), `Policy` kepemilikan lintas akun (`403 Forbidden`), `API Resource` eksplisit, larangan spoof `user_id` (`missing`), respons `204 No Content` pada delete resource baru (`profiles`, `favorites`), serta error `404` bersih tanpa *stack trace* saat `APP_DEBUG=false`.
- **1 Akun Multi-Profil Keluarga:** 1 profil utama + maksimal 3 anggota keluarga (`simpel_harian`, `gym`, `tampilan_simpel`), persetujuan UU PDP, 5 kondisi penyakit, 10 tag alergen praktis PerBPOM 31/2018 jo. 20/2021, serta red-flag (`uses_insulin`, `has_ckd`, `fluid_restriction`, `fasting_mode`).
- **Mesin Flagship *"Cek Sebelum Sendok"* (`POST /api/v1/meal-check` & `GET /api/v1/foods/safe`):** 1 Pagar Klinis Deterministik (`ClinicalGuardService`) dengan 2 lapis GGL (*Strictest Safe Constraint Wins*), 24 item emas awal + 15 *modifiers* (2-rezim stepper, sakelar manis minuman, zero-tolerance biner), anti-mitos (Tempe/Tahu aman untuk Asam Urat; larangan garam KCl), anti-*health halo* (6 tag kelebihan kosong saat Merah & `tinggi_protein` tersembunyi saat CKD), dan eskalasi 2 tangga (*micro-swap* + 2 *Kembaran Aman*).
- **Rapor 7/30 Hari, 3 Titik Feedback Mikro & 4 Menu Admin Kurator:** Rapor mandiri non-SaMD, feedback terstruktur tanpa teks bebas keluhan medis (prioritas tinggi otomatis untuk `alergen_terlewat`), serta *Safety-Gated Publishing* dengan pagar kewajaran `sodium_mg > 0`.

---

## Cara Cepat Menjalankan Proyek (Zero-Config SQLite)

```powershell
composer install
copy .env.example .env
php artisan key:generate
php artisan migrate:fresh --seed
php artisan serve
```

Server berjalan di `http://127.0.0.1:8000` (40 endpoint aktif di `/api/v1`, 11 tabel SQLite otomatis).

### Menjalankan Pengujian Otomatis (PHPUnit)

```powershell
php artisan test
```

Status terverifikasi: **50 passed (414 assertions), 0 failed**.

### Akun Uji Siap Pakai (Hasil Seeder)

| Role | Nama | Email | Password |
| :--- | :--- | :--- | :--- |
| **Admin** | Muhammad Ade Suliwardana | `ade.suliwardana@palcomtech.ac.id` | `Rahasia123!` |
| **User** | Natasya Syawalna | `natasya.syawalna@palcomtech.ac.id` | `Rahasia123!` |
| **User** | Sultan Jamaluddin Aziz | `sultan.jamaluddin@palcomtech.ac.id` | `Rahasia123!` |

---

## Ringkasan Kelompok Endpoint (`/api/v1` — 40 Route Aktif)

| Kelompok | Endpoint Utama | Akses |
| :--- | :--- | :--- |
| **Autentikasi & Akun** | `POST /auth/register`, `POST /auth/login`, `POST /auth/logout`, `GET /auth/me`, `PUT\|PATCH /auth/profile` | Public / Sanctum |
| **Multi-Profil Keluarga** | `GET /profiles`, `POST /profiles`, `GET /profiles/{profile}`, `PATCH /profiles/{profile}`, `DELETE /profiles/{profile}` (`204`) | Sanctum + `ProfilePolicy` |
| **Katalog, Modifiers & Safe Explore** | `GET /foods`, `GET /foods/safe`, `GET /foods/{id}`, `POST /foods` (`role:admin`, default `draft`), `GET /modifiers` | Sanctum / Admin |
| **Cek Sebelum Sendok** | `POST /meal-check` | Sanctum |
| **Log Harian, Air & Rapor** | `GET/POST /logs`, `PATCH /logs/{log}`, `DELETE /logs/{id}`, `PATCH /daily-nutrition/water`, `GET /reports/summary` | Sanctum + `FoodLogPolicy` |
| **Menu Langganan / Rakit Cepat** | `GET/POST /favorites`, `GET/PATCH/DELETE /favorites/{favorite}` (`204`) | Sanctum + `ProfileFavoritePolicy` |
| **Rekomendasi ML Sadar Klinis** | `POST /ml/recommend` | Sanctum |
| **3 Titik Feedback Mikro** | `POST /feedback/menu-suggestions`, `POST /feedback/reports`, `POST /feedback/swap-reactions` | Sanctum |
| **4 Menu Admin Kurator** | `GET /admin/dashboard`, `GET/PATCH /admin/foods`, `POST /admin/foods/{food}/publish`, `PATCH /admin/foods/{food}/hide`, `GET/PATCH /admin/guidelines`, `GET/PATCH /admin/feedbacks` | Sanctum + `role:admin` |

---

## Dokumentasi, Koleksi Pengujian & Laporan Progres

- **Dokumentasi API Lengkap (VS Code & Thunder Client):** [`docs/wiki/API Documentation.md`](docs/wiki/API%20Documentation.md)
- **Koleksi Postman / Thunder Client (v2.1):** [`docs/postman/NutriHemat_Postman_Collection.json`](docs/postman/NutriHemat_Postman_Collection.json)
- **Laporan Progres Integrasi Sistem:** [`docs/LAPORAN_PROGRES_INTEGRASI.md`](docs/LAPORAN_PROGRES_INTEGRASI.md)
- **Spesifikasi Desain v2.1:** [`docs/superpowers/specs/2026-12-21-nutrihemat-v2-1-api-design.md`](docs/superpowers/specs/2026-12-21-nutrihemat-v2-1-api-design.md)
