# Integrasi Sistem — Laporan Progres

> **Project / Kelompok:** NutriHemat REST API v2.1 (*"Cek Sebelum Sendok"*) / Kelompok 4

---

## 01 / 04 — Identitas & Gambaran Integrasi

*Platform REST API pemantauan & evaluasi gizi pra-makan berbasis Laravel 12, Laravel Sanctum, 1 Pagar Klinis Deterministik, dan Machine Learning untuk membantu masyarakat Indonesia (dari anak kos/pekerja, pengguna gym, hingga keluarga/orang tua) mengecek keamanan gizi sebelum makan dan menjaga asupan seimbang dengan anggaran ekonomis (**Primary SDG 3 Target 3.4 — Pencegahan PTM** + **Secondary SDG 2 Target 2.2 — Gizi & Pangan Terjangkau**).*

- **Nama Project:** NutriHemat REST API v2.1 (*"Cek Sebelum Sendok"* — selaras spesifikasi terkunci `01-ide-produk` sebelum tahap penamaan brand)
- **Kelompok / Kelas:** Kelompok 4 / Kelas IS-D — Institut Teknologi dan Bisnis PalComTech
- **Anggota:**
  1. Muhammad Ade Suliwardana – `021240015` – Backend / REST API, Pagar Klinis & Dokumentasi
  2. Natasya Syawalna – `021240033` – Machine Learning & Pengolahan Dataset
  3. Sultan Jamaluddin Aziz – `021240066` – Client Mobile (Flutter) & Pengujian API
- **Teknologi:**
  - **Backend:** PHP `8.2.12`, Laravel 12 REST API (`/api/v1`, **40 rute aktif**), Laravel Sanctum `^4.0` (Bearer Token), Policy Kepemilikan Pertemuan 4 (`ProfilePolicy`, `FoodLogPolicy`, `ProfileFavoritePolicy`), dan `ClinicalGuardService`
  - **Database:** SQLite (*zero-config* default; **11 tabel relasional aditif**: `users`, `foods`, `food_logs`, `daily_nutrition`, `ml_recommendations` + `profiles`, `food_modifiers`, `nutrition_guidelines`, `profile_favorites`, `food_feedbacks`, `meal_check_events`)
  - **Machine Learning:** Python (`scikit-learn`, `pandas`, `numpy`) — Baseline v1 (Random Forest, KNN Cosine Similarity, K-Means Clustering) sedang dipersiapkan adaptasinya ke skema *non-circular* v2.1
  - **Client & Pengujian:** Aplikasi Mobile Flutter (target integrasi), Postman/Thunder Client Collection (`docs/postman/NutriHemat_Postman_Collection.json`), PHPUnit Feature Tests (**6 suite utama, 50 test / 414 assertions**)

### Gambaran Integrasi Sistem

**Client (Flutter / Postman / Thunder Client) → REST API Laravel 12 (`/api/v1`, Sanctum + Policy + `ClinicalGuardService`) → Database SQLite (11 Tabel Aditif) ↔ Komponen Machine Learning (Python / scikit-learn)**

Alur integrasi end-to-end (100% *backwards-compatible* dengan v1 dan diperluas ke v2.1):
1. Pengguna mendaftar/login via Sanctum (`POST /api/v1/auth/login`) dan mengelola **1 Akun Multi-Profil Keluarga** (`/api/v1/profiles`) lengkap dengan mode tampilan (`simpel_harian`, `gym`, `tampilan_simpel`), kondisi penyakit, 10 tag alergen praktis PerBPOM, serta red-flag (`uses_insulin`, `has_ckd`, `fluid_restriction`, `fasting_mode`).
2. Sebelum makan, client memanggil **`POST /api/v1/meal-check`** (*"Cek Sebelum Sendok"*) atau **`GET /api/v1/foods/safe`** (*Jelajah "Aman Untukmu"*) terhadap 24 item emas awal + 15 *modifiers* (stepper 1×–5×, sakelar manis minuman, zero-tolerance biner) untuk mendapatkan sinyal lampu lalu lintas 🟢/🟡/🔴, *Micro-Preview* adaptif, batas aman modifier harian, dan eskalasi 2 tangga.
3. Konsumsi dicatat melalui `/api/v1/logs` (mendukung `PATCH` pindah profil/porsi, Quick Add Gym *Anti-Hijau Palsu*, dan pelacakan adopsi *micro-swap*), dirangkum ke `daily_nutrition` & **Rapor 7/30 Hari** (`/api/v1/reports/summary`), serta dihubungkan ke `POST /api/v1/ml/recommend` yang sudah menyaring alergen, CKD, dan larangan KCl.
4. Pengguna mengirim 3 titik feedback mikro terstruktur (`/api/v1/feedback/*`) yang dikelola oleh **4 Menu Admin Kurator** (`/api/v1/admin/*`) lengkap dengan *Safety-Gated Publishing* dan pagar kewajaran `sodium_mg > 0`.

---

## 02 / 04 — Progres API & Integrasi

*Catat endpoint dan integrasi yang benar-benar sudah berjalan dan teruji.*

| No. | Modul / Endpoint | Status | Hasil / Keterangan |
| :---: | :--- | :--- | :--- |
| 1 | **Autentikasi, Multi-Profil Keluarga & Standar Pertemuan 4**<br>`/api/v1/auth/*`, `/api/v1/profiles` (`GET/POST/PATCH/DELETE 204`) | Selesai | Teruji langsung pada server lokal (`200/201/204/401/403/404/422`) serta lulus **9/9** `ProfileApiContractTest`: isolasi dua akun via `ProfilePolicy` (`403`), larangan spoof `user_id` (`missing`), batas maks 4 profil + persetujuan UU PDP, *cascade delete* data profil keluarga, sinkronisasi dua arah `users` ↔ Primary Profile dengan prioritas CKD cap `0.8 g/kgBB`, dan `404` bersih tanpa *stack trace* saat `APP_DEBUG=false`. |
| 2 | **Katalog Emas, Modifiers, Mesin *"Cek Sebelum Sendok"*, Logs v2.1, Rapor 7/30 Hari & Favorites**<br>`/api/v1/foods`, `/foods/safe`, `/modifiers`, `/meal-check`, `/logs` (`PATCH`), `/daily-nutrition/water`, `/reports/summary`, `/favorites` | Selesai | Teruji langsung pada server lokal (24 item emas awal + 15 modifiers terkurasi + 9 pedoman gizi) serta lulus **8/8** `MealCheckClinicalGuardTest`, **7/7** `LogsReportFavoriteApiTest`, dan **3/3** `SchemaAndSeederTest`: 2 lapis GGL (*Strictest Safe Wins*), zero-tolerance alergen PerBPOM (termasuk ebi di Cuko), anti-mitos Tempe/Tahu aman Asam Urat, anti-*health halo* (`positive_tags: []` saat Merah & `tinggi_protein` tersembunyi saat CKD), sakelar level manis minuman, Quick Add *Anti-Hijau Palsu*, dan Rapor 7/30 hari dari `trigger_codes` aktual. |
| 3 | **3 Titik Feedback Mikro & 4 Menu Admin Kurator**<br>`/api/v1/feedback/*`, `/api/v1/admin/dashboard`, `/admin/foods` (`/publish`, `/hide`), `/admin/guidelines`, `/admin/feedbacks` | Selesai | Lulus **5/5** `FeedbackAndAdminCuratorTest` dan teruji live: menolak teks bebas keluhan medis (`422`), prioritas `high` otomatis untuk `alergen_terlewat`, *Safety-Gated Publishing* (wajib 2 checklist + label sumber jujur + pagar `sodium_mg > 0`), blokir `403` pada pedoman red-flag `is_locked`, serta aksi transaksi `hide_food`, `create_draft`, dan `add_alias`. |
| 4 | **Integrasi Client / Sistem Lain (Machine Learning & Flutter)**<br>`POST /api/v1/ml/recommend` + Pipeline ML Python + Client Flutter | Dalam pengerjaan | **Backend API:** `POST /api/v1/ml/recommend` lulus kompatibilitas v1 (`200 OK` untuk `2026-11-02`, defisit `36.5g`, Telur Rebus + Tahu Bacem total `Rp 4.500`) sekaligus diperluas filter keamanan alergen, CKD, dan anti-KCl.<br>**Status Machine Learning:** Baseline v1 (`Dataset_NutriTrack_Clean.csv` 651 baris, 0 *nulls*; Random Forest **91,1%**, KNN Cosine Similarity `Tempeh 0,948`, K-Means Silhouette **0,9463** & **0,9755**) telah selesai; **sisa pekerjaan** adalah mengadaptasi pipeline ML menjadi model *non-circular* v2.1 (ekspor `.joblib` + layanan FastAPI) yang berjalan di atas katalog emas v2.1 serta integrasi tampilan 3 Tab / Tampilan Simpel pada aplikasi Flutter. |
| 5 | **Pengujian Otomatis, Dokumentasi API, GitHub Repo & Google Docs**<br>PHPUnit (`50/50`), Postman Collection v2.1, `API Documentation.md`, Google Doc Tab v2.1 | Selesai | Bug 1 test gagal sebelumnya (`403` vs `422` pada `NutriHematApiTest`) **telah teratasi tuntas** (`forgetGuards()`). Total **50/50 test PHPUnit lulus (414 assertions, 0 failed)** termasuk 9 uji regresi keselamatan pasca *code review*. Folder hasil bersih di `D:\Kuliah\SEMESTER 5\Integrasi Sistem\nutrihemat-api`, dokumentasi API, koleksi Postman v2.1, repo GitHub, dan tab baru Google Docs seluruhnya telah diselaraskan. |

**Ringkasan:** 4 modul selesai, 1 modul dalam pengerjaan (ekspor FastAPI ML *non-circular* & integrasi klien Flutter) / 5 modul direncanakan | **Progres: 90%**  
*Status: Dalam pengerjaan (Backend REST API & Kontrak v2.1 Selesai 100%)*

---

## 03 / 04 — Bukti API & Integrasi

*Tampilkan bukti pengujian API dan konsumsi API oleh sistem lain.*

### Bukti 1 — Pengujian Otomatis PHPUnit (50/50 Passed) & Live HTTP Probe
![Bukti 1 - Pengujian API](screenshots/bukti-1-pengujian-api.png)

- **Sumber Pengujian:** `php artisan test` (50 passed, 414 assertions, 0 failed), `php artisan route:list --path=api` (40 rute aktif), serta pengujian HTTP langsung ke server lokal Laravel (`http://127.0.0.1:8099/api/v1`) dan koleksi `docs/postman/NutriHemat_Postman_Collection.json`.
- **Detail Verifikasi Live:**
  - `GET /api/v1/foods` tanpa token → HTTP `401 Unauthorized`; `GET /api/v1/foods/9999` (`APP_DEBUG=false`) → HTTP `404 Not Found` tanpa *stack trace*.
  - `POST /api/v1/auth/login` → HTTP `200 OK` (Bearer Token + `primary_profile_id: 1`).
  - `GET /api/v1/foods` → HTTP `200 OK` (24 item emas `published`); `GET /api/v1/modifiers` → HTTP `200 OK` (15 tambahan terkurasi).
  - `POST /api/v1/profiles` (Ibu DM + HT + Alergi Ebi) → HTTP `201 Created` (`25g` gula, `1500mg` Na); akses silang oleh akun B → HTTP `403 Forbidden`; `DELETE /api/v1/profiles/{id}` → HTTP `204 No Content` (body kosong).
  - `GET /api/v1/reports/summary?days=7` & `GET /api/v1/admin/dashboard` → HTTP `200 OK`.

### Bukti 2 — Mesin Klinis *"Cek Sebelum Sendok"* & Integrasi Rekomendasi ML
![Bukti 2 - Konsumsi API & Integrasi ML](screenshots/bukti-2-integrasi-ml.png)

- **Sumber Pengujian:** Pengujian live `POST /api/v1/meal-check` (Pempek + Cuko pada Ibu DM+HT+Alergi Ebi → `RED`, `positive_tags: []`, `allow_honest_valve: false`, micro-preview `visual_icons`, eskalasi 2 tangga; Kopi Susu Gula Aren `tanpa_gula` → `GREEN`), `GET /api/v1/foods/safe?only_green=1`, dan `POST /api/v1/ml/recommend` (`date: "2026-11-02"` → `200 OK`, defisit `36.5g`, rekomendasi Telur Rebus + Tahu Bacem total `Rp 4.500`).
- **Detail Integrasi ML:** Seluruh pagar keamanan klinis (filter alergen, CKD cap, anti-mitos Tempe/Tahu, larangan KCl) telah aktif di layer orkestrasi Laravel sehingga respons JSON siap dikonsumsi Flutter dan menjadi kontrak resmi integrasi microservice FastAPI Python ML tahap berikutnya.

---

## 04 / 04 — Kendala & Target Integrasi

*Jelaskan kendala aktual, tindakan, dan target sebelum pertemuan berikutnya.*

### Kendala Saat Ini
- **Adaptasi Model ML Python ke Skema *Non-Circular* v2.1:** Model ML baseline v1 (Random Forest 91,1%, Cosine Similarity, K-Means Silhouette 0,9463/0,9755) masih melatih dataset lama 5 tabel NutriTrack; perlu penyesuaian fitur & ekspor `.joblib` ke microservice FastAPI agar tidak *circular* terhadap aturan deterministik `ClinicalGuardService` di Laravel.
- **Kurasi Penuh Katalog Emas (24 → 60–80 Item):** Backend v2.1 telah memiliki 24 item emas awal terverifikasi TKPI/BPOM dan 15 modifiers (beserta *Safety-Gated Publishing* di Admin); sisanya (36–56 item emas) akan dikurasi bersih pada Tahap 3 (`03-dataset-katalog-emas/`).
- **Integrasi Klien Mobile Flutter:** Kontrak 40 endpoint dan Postman Collection v2.1 sudah final & teruji, namun implementasi antarmuka 3 Tab / Tampilan Simpel di Flutter belum tersambung penuh.

### Solusi / Tindakan yang Sudah Diselesaikan
- **Bug PHPUnit `403` vs `422` Tuntas:** Menambahkan reset guard Sanctum (`$this->app['auth']->forgetGuards()`) pada helper pengujian multi-token di `NutriHematApiTest`, sehingga seluruh **50/50 test (414 assertions)** lulus 100% termasuk 9 uji regresi *final review* (peringatan alergen `tampilan_simpel`, persistensi makro modifier di `food_logs`/`daily_nutrition`, blokir *hidden food*, dan filter GGL pada `ml/recommend`).
- **Perapian Repo & Adopsi Penuh Standar Pertemuan 4:** Memisahkan folder kerja bersih `D:\Kuliah\SEMESTER 5\Integrasi Sistem\nutrihemat-api` (menghapus nested `laravel-sanctum/` & contoh `Permintaan*` sementara arsip lama tetap utuh) dan menerapkan `Policy`, `API Resource`, `user_id: missing`, `PATCH`, `DELETE 204`, dan `404` bersih ke resource NutriHemat.
- **Temuan Keamanan Live Probe Teratasi:** Memperbaiki `ClinicalGuardService::evaluateSingleFood()` dan `tier_2_safe_twins` agar menerapkan `default_modifier_codes` saat menilai minuman racik (`Es Kopi Susu Gula Aren`), sehingga minuman manis default tidak pernah tampil Hijau palsu bagi pengguna Diabetes di `GET /api/v1/foods/safe`.

### Target Pertemuan Berikutnya
- **Tahap Penamaan Brand & Finalisasi Arsitektur (`02-identitas-dan-arsitektur/`):** Menetapkan identitas brand final di atas fondasi aditif `nutrihemat-api` v2.1 — **PIC:** Muhammad Ade Suliwardana (`021240015`) — **Target:** 24 Desember 2026.
- **Adaptasi & Ekspor Live FastAPI ML (*Non-Circular* v2.1) + Kurasi 60–80 Item Emas:** Mengekspor model `.joblib` untuk personalisasi/rekomendasi menu hemat yang terhubung ke `MlRecommendationController` — **PIC:** Natasya Syawalna (`021240033`) — **Target:** 27 Desember 2026.
- **Integrasi Aplikasi Mobile Flutter (3 Tab + Tampilan Simpel):** Menyambungkan alur login Sanctum, Multi-Profil Keluarga, *Cek Sebelum Sendok* (`POST /meal-check`), Jelajah *"Aman Untukmu"*, Log Harian, dan Rapor 7/30 Hari ke REST API — **PIC:** Sultan Jamaluddin Aziz (`021240066`) — **Target:** 30 Desember 2026.

### Link Project
- **Repository GitHub (REST API v2.1):** https://github.com/Strixx12/nutrihemat-api
- **Dokumentasi API (Markdown / Wiki):** https://github.com/Strixx12/nutrihemat-api/blob/main/docs/wiki/API%20Documentation.md
- **Postman / Thunder Client Collection v2.1:** https://github.com/Strixx12/nutrihemat-api/blob/main/docs/postman/NutriHemat_Postman_Collection.json
- **Rancangan Konsep REST API (Google Docs — Tab 1 & Tab Update v2.1):** https://docs.google.com/document/d/17LUp5umPACexQ27Ru4A2HFx-zJ6bl5vFFMjUSpeNkbU/edit
- **Update & Dokumentasi Machine Learning Baseline:** https://share.gemini.google/WmgF8OsY6nLl
