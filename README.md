# NutriHemat REST API (v3.0 — *"Cek Sebelum Sendok"* `FINAL LOCKED`)

**REST API Pemantauan & Evaluasi Gizi Pra-Makan Berbasis Laravel 12, Laravel Sanctum, 1 Pagar Klinis Deterministik, dan Machine Learning — Primary SDG 3 (Target 3.4 Pencegahan PTM) + Secondary SDG 2 (Target 2.2 Gizi, Anemia, Lansia & Pangan Terjangkau)**

> **Mata Kuliah:** Integrasi Sistem — Institut Teknologi dan Bisnis PalComTech (Kelas IS-D, Kelompok 4)  
> **Acuan Konsep:** Stage 1 `01-ide-produk/` **`v3.0 — FINAL LOCKED`** (Audit Besar **89/100**, Uji 14 Karakter **`6 😍 · 8 🙂 · 0 ⚠️ · 0 ❌`**, Audit 4 Dimensi **~91/100**)  
> **Tim Pengembang:**
> 1. Muhammad Ade Suliwardana (`021240015`) — Backend / REST API, Pagar Klinis & Dokumentasi
> 2. Natasya Syawalna (`021240033`) — Machine Learning & Pengolahan Dataset
> 3. Sultan Jamaluddin Aziz (`021240066`) — Client Mobile (Flutter) & Pengujian API

---

## Ringkasan Pembaruan v3.0 (Selaras `01-ide-produk` FINAL LOCKED & Standar Pertemuan 4)

- **100% Backwards-Compatible `/api/v1`:** Seluruh kontrak v1 (`auth/*`, `foods`, `logs`, `ml/recommend`) tetap berjalan utuh tanpa mematahkan klien eksisting.
- **Mode Tamu 2-Tap Tanpa Daftar (`GET /api/v1/guest/featured` & `POST /api/v1/guest/meal-check`):** 4 kartu pemicu populer (*Soto Ayam, Es Kopi Susu Gula Aren, Paket Warteg, Gorengan*), pita jujur `ⓘ Acuan Umum · Belum cek penyakit/alergi`, label aman `Masuk batas harian umum`, dan `carry_over_payload` otomatis pasca daftar.
- **3 Warna Murni (`green`/`yellow`/`red`) + `neutral` (`⚪` CKD Hard Lock):** Profil sehat/Gym non-klinis **mentok di Kuning Hangat** (tidak pernah Merah); CKD non-alergen beralih ke Mode Transparansi Nutrien Netral (`⚪`); alergen PerBPOM **selalu** memaksa Merah (`allow_honest_valve: false`, `positive_tags: []`).
- **Hukum 4 Blok, Lampu Se-Meja Live & Fitur Mikro v3.0:**
  - `POST /api/v1/meal-check/family-preview` — titik warna + ikon ramah buta warna untuk seluruh profil keluarga sekaligus.
  - `contextual_slot` tunggal saling menggantikan (`allergen_red` + Kartu Alergi → `insulin_safety` → `ckd_neutral` → `allergen_warung_caution` → `anti_myth_gout` → 4 Tag Gizi TKPI + `🥣 Mudah Dikunyah`).
  - `micro_preview` berbasis **Visual Sendok Dapur (`🥄 Setara ≈ sdt gula · 🧂 sdt garam`)**, sakelar ukuran gelas (`cup_size: reguler|besar`), kalimat sopan netral **`💬 Bilang Gini ke Penjual`**, **`🥢 Trik Sendok Pertama`** berpagar insulin/CKD/cairan, `gerd_bedtime`, dan **Penghematan Jujur** + berbagi WA bebas diagnosis medis (UU PDP).
- **Standar Integrasi Sistem Pertemuan 4:** CRUD penuh (`GET/POST/PATCH/DELETE`), `Policy` kepemilikan lintas akun (`403 Forbidden`), `API Resource` eksplisit, larangan spoof `user_id` (`missing`), `204 No Content` (`profiles`, `favorites`), serta `404` bersih tanpa *stack trace*.
- **26 Item Emas Awal + 15 Modifiers + 9 Pedoman Gizi:** Termasuk `Paket Warteg` (ID 25), `Gorengan` (ID 26), tag `kaya_zat_besi`, estimasi `portion_grams_ml`, dan risiko kontaminasi silang warung.

---

## Cara Cepat Menjalankan Proyek (Zero-Config SQLite)

```powershell
composer install
copy .env.example .env
php artisan key:generate
php artisan migrate:fresh --seed
php artisan serve
```

Server berjalan di `http://127.0.0.1:8000` (**43 endpoint aktif** di `/api/v1`, **11 tabel aditif SQLite**, **20 migrasi**).

### Menjalankan Pengujian Otomatis (PHPUnit)

```powershell
php artisan test
```

Status terverifikasi: **55 passed (490 assertions), 0 failed**.

### Akun Uji Siap Pakai (Hasil Seeder)

| Role | Nama | Email | Password |
| :--- | :--- | :--- | :--- |
| **Admin** | Muhammad Ade Suliwardana | `ade.suliwardana@palcomtech.ac.id` | `Rahasia123!` |
| **User** | Natasya Syawalna | `natasya.syawalna@palcomtech.ac.id` | `Rahasia123!` |
| **User** | Sultan Jamaluddin Aziz | `sultan.jamaluddin@palcomtech.ac.id` | `Rahasia123!` |

---

## Ringkasan Kelompok Endpoint (`/api/v1` — 43 Route Aktif)

| Kelompok | Endpoint Utama | Akses |
| :--- | :--- | :--- |
| **Mode Tamu 2-Tap (v3.0)** | `GET /guest/featured`, `POST /guest/meal-check` | Public |
| **Autentikasi & Akun** | `POST /auth/register` (daftar cepat opsional BB/TB), `POST /auth/login`, `POST /auth/logout`, `GET /auth/me`, `PUT\|PATCH /auth/profile` | Public / Sanctum |
| **Multi-Profil Keluarga** | `GET /profiles`, `POST /profiles`, `GET /profiles/{profile}`, `PATCH /profiles/{profile}`, `DELETE /profiles/{profile}` (`204`) | Sanctum + `ProfilePolicy` |
| **Katalog, Modifiers & Safe Explore** | `GET /foods`, `GET /foods/safe`, `GET /foods/{id}`, `POST /foods` (`role:admin`, default `draft`), `GET /modifiers` | Sanctum / Admin |
| **Cek Sebelum Sendok & Lampu Se-Meja** | `POST /meal-check`, `POST /meal-check/family-preview` | Sanctum |
| **Log Harian, Air & Rapor** | `GET/POST /logs` (+ `first_bite_tip`, `smart_message_slot`), `PATCH /logs/{log}`, `DELETE /logs/{id}`, `PATCH /daily-nutrition/water`, `GET /reports/summary` (+ `honest_savings`, `share_summary_text`) | Sanctum + `FoodLogPolicy` |
| **Menu Langganan / Rakit Cepat** | `GET/POST /favorites`, `GET/PATCH/DELETE /favorites/{favorite}` (`204`) | Sanctum + `ProfileFavoritePolicy` |
| **Rekomendasi ML Sadar Klinis** | `POST /ml/recommend` | Sanctum |
| **3 Titik Feedback Mikro** | `POST /feedback/menu-suggestions`, `POST /feedback/reports`, `POST /feedback/swap-reactions` | Sanctum |
| **4 Menu Admin Kurator** | `GET /admin/dashboard` (+ `neutral`), `GET/PATCH /admin/foods`, `POST /admin/foods/{food}/publish`, `PATCH /admin/foods/{food}/hide`, `GET/PATCH /admin/guidelines`, `GET/PATCH /admin/feedbacks` | Sanctum + `role:admin` |

---

## Dokumentasi, Koleksi Pengujian & Laporan Progres

- **Dokumentasi API Lengkap (VS Code & Thunder Client):** [`docs/wiki/API Documentation.md`](docs/wiki/API%20Documentation.md)
- **Koleksi Postman / Thunder Client (v3.0):** [`docs/postman/NutriHemat_Postman_Collection.json`](docs/postman/NutriHemat_Postman_Collection.json)
- **Laporan Progres Integrasi Sistem (Markdown / PPTX / PDF):** [`docs/LAPORAN_PROGRES_INTEGRASI.md`](docs/LAPORAN_PROGRES_INTEGRASI.md) · [`docs/Laporan_Progres_Integrasi_NutriHemat_Kelompok4.pptx`](docs/Laporan_Progres_Integrasi_NutriHemat_Kelompok4.pptx) · [`docs/Laporan_Progres_Integrasi_NutriHemat_Kelompok4.pdf`](docs/Laporan_Progres_Integrasi_NutriHemat_Kelompok4.pdf)
- **Google Docs Konsep REST API (Tab 1 & Tab Update v3.0):** https://docs.google.com/document/d/17LUp5umPACexQ27Ru4A2HFx-zJ6bl5vFFMjUSpeNkbU/edit?tab=t.6tvpd7vic3ie
