# Integrasi Sistem — Laporan Progres

> **Project / Kelompok:** NutriHemat REST API v3.0 (*"Cek Sebelum Sendok"* `FINAL LOCKED`) / Kelompok 4

---

## 01 / 04 — Identitas & Gambaran Integrasi

*Platform REST API pemantauan & evaluasi gizi pra-makan berbasis Laravel 12, Laravel Sanctum, 1 Pagar Klinis Deterministik, dan Machine Learning untuk membantu masyarakat Indonesia (mahasiswa/pekerja, pengguna gym, hingga keluarga/orang tua) mengecek keamanan gizi dalam 10 detik sebelum makan (**Primary SDG 3 Target 3.4 — Pencegahan PTM** + **Secondary SDG 2 Target 2.2 — Gizi, Anemia, Lansia & Pangan Terjangkau**). Acuan konsep Tahap 1 telah resmi **`v3.0 — FINAL LOCKED`** (Audit Besar **89/100**, Uji 14 Karakter **`6 😍 · 8 🙂 · 0 ⚠️ · 0 ❌`**, Audit 4 Dimensi **~91/100**).*

- **Nama Project:** NutriHemat REST API v3.0 (*"Cek Sebelum Sendok"* — `FINAL LOCKED` Tahap 1)
- **Kelompok / Kelas:** Kelompok 4 / Kelas IS-D — Institut Teknologi dan Bisnis PalComTech
- **Anggota:**
  1. Muhammad Ade Suliwardana – `021240015` – Backend / REST API, Pagar Klinis & Dokumentasi
  2. Natasya Syawalna – `021240033` – Machine Learning & Pengolahan Dataset
  3. Sultan Jamaluddin Aziz – `021240066` – Client Mobile (Flutter) & Pengujian API
- **Teknologi:**
  - **Backend:** PHP `8.2.12`, Laravel 12 REST API (`/api/v1`, **43 rute aktif**), Laravel Sanctum `^4.0`, Policy Pertemuan 4 (`ProfilePolicy`, `FoodLogPolicy`, `ProfileFavoritePolicy`), dan `ClinicalGuardService` v3.0
  - **Database:** SQLite (*zero-config* default; **11 tabel relasional aditif**, **20 migrasi**)
  - **Machine Learning:** Python (`scikit-learn`, `pandas`, `numpy`) — Baseline v1 (RF `91,1%`, KNN `0,948`, K-Means `0,9463/0,9755`) siap diadaptasi ke skema *non-circular* v3.0
  - **Client & Pengujian:** Flutter Mobile (target integrasi), Postman/Thunder Client Collection v3.0 (`docs/postman/NutriHemat_Postman_Collection.json`), PHPUnit Feature Tests (**7 suite utama, 55 test / 490 assertions**)

### Gambaran Integrasi Sistem

**Mode Tamu (2-Tap Public) & Client (Flutter / Postman) → REST API Laravel 12 (`/api/v1`, 43 rute, Sanctum + Policy + `ClinicalGuardService` v3.0) → SQLite (11 Tabel Aditif) ↔ Engine ML Python**

Alur integrasi end-to-end (100% *backwards-compatible* v1 + `v3.0 FINAL LOCKED`):
1. **Mode Tamu 2-Tap Tanpa Daftar:** Pengguna baru langsung mencoba 4 kartu pemicu populer (`GET /guest/featured` + `POST /guest/meal-check`) dengan pita jujur `ⓘ Acuan Umum · Belum cek penyakit/alergi`, label aman `Masuk batas harian umum`, & `carry_over_payload`.
2. **Daftar Cepat 5 Detik & Multi-Profil Keluarga:** `POST /auth/register` (BB/TB opsional) + 1 Akun Multi-Profil (`/profiles`, maks 4 profil, `Aa+` huruf besar independen, sembunyikan kalori, `gerd_bedtime`).
3. ***"Cek Sebelum Sendok"* v3.0 & Lampu Se-Meja Live:** `POST /meal-check` (3 Warna Murni + `⚪` CKD Hard Lock, Hukum 4 Blok `contextual_slot`, Visual Sendok Dapur `🥄 ≈ sdt`, `cup_size: reguler|besar`, kalimat sopan netral `💬 Bilang Gini ke Penjual`) + `POST /meal-check/family-preview`.
4. **Logs, Rapor Penghematan Jujur, ML & Admin Kurator:** `POST /logs` (`🥢 Trik Sendok Pertama`, `smart_message_slot`, Quick Add *Anti-Hijau Palsu*), `GET /reports/summary` (Penghematan Jujur & teks WA bebas diagnosis UU PDP), `POST /ml/recommend`, 3 titik feedback mikro, & 4 Menu Admin *Safety-Gated Publishing*.

---

## 02 / 04 — Progres API & Integrasi

*Catat endpoint dan integrasi yang benar-benar sudah berjalan dan teruji.*

| No. | Modul / Endpoint | Status | Hasil / Keterangan |
| :---: | :--- | :--- | :--- |
| 1 | **Mode Tamu 2-Tap, Daftar Cepat & Multi-Profil Keluarga (Pertemuan 4)**<br>`/guest/featured`, `/guest/meal-check`, `/auth/*`, `/profiles` | Selesai | Lulus **9/9** `ProfileApiContractTest` + **V3FinalLockedContractTest**: 4 kartu Tamu publik, label `Masuk batas harian umum`, daftar cepat 5 detik (BB/TB opsional), `ProfilePolicy` (`403`), larangan spoof `user_id`, CKD cap `0.8 g/kgBB`, `Aa+` huruf besar independen, & `DELETE 204`. |
| 2 | **Katalog 26 Item Emas, 3 Warna Murni + `⚪` CKD, Hukum 4 Blok & Lampu Se-Meja**<br>`/foods`, `/foods/safe`, `/modifiers`, `/meal-check`, `/meal-check/family-preview` | Selesai | Teruji live (26 item emas termasuk `Paket Warteg` & `Gorengan` + 15 modifiers + 9 pedoman): profil sehat/Gym mentok `yellow`, CKD `neutral` (override Merah jika alergen PerBPOM), `contextual_slot` tunggal, Visual Sendok `≈ sdt`, `cup_size: besar`, `💬 Bilang Gini`, & `family-preview` 3 pill live. |
| 3 | **Logs v3.0, Rapor Penghematan Jujur, Feedback Mikro & 4 Menu Admin**<br>`/logs`, `/reports/summary`, `/favorites`, `/feedback/*`, `/admin/*` | Selesai | Lulus `LogsReportFavoriteApiTest` (**7/7**) & `FeedbackAndAdminCuratorTest` (**5/5**): `🥢 Trik Sendok Pertama`, `smart_message_slot`, `honest_savings` gula/garam, WA bebas diagnosis UU PDP, feedback tanpa teks bebas, *Safety-Gated Publishing* (`sodium_mg > 0`), & `updateGuideline` sync Primary User. |
| 4 | **Integrasi Client / Sistem Lain (Machine Learning & Flutter)**<br>`POST /ml/recommend` + Pipeline ML Python + Client Flutter | Dalam pengerjaan | **Backend API:** `POST /ml/recommend` kompatibel v1 (`200 OK`, defisit `36.5g` → Telur+Tahu `Rp 4.500`) sekaligus berpagar alergen, CKD netral, & anti-KCl.<br>**Sisa pekerjaan:** Adaptasi & ekspor `.joblib` FastAPI ML *non-circular* v3.0 serta penyambungan antarmuka 3 Tab / 2 Tombol `Aa+` di Flutter. |
| 5 | **Pengujian Otomatis, Dokumentasi API, GitHub, Google Docs & PPT/PDF**<br>PHPUnit (`55/55`), Postman v3.0, `API Documentation.md`, Google Doc Tab v3.0 | Selesai | **55/55 test PHPUnit lulus (490 assertions, 0 failed)** + **20/20 live HTTP probe PASS** (termasuk 5/5 uji kontrak v3.0 & perbaikan Minor #12–#16). Seluruh repo GitHub, Wiki, Postman v3.0, Google Docs Tab v3.0, & PPT/PDF selaras penuh. |

**Ringkasan:** 4 modul selesai, 1 modul dalam pengerjaan (adaptasi FastAPI ML *non-circular* & klien Flutter) / 5 modul direncanakan | **Progres: 92%**  
*Status: Dalam pengerjaan (Backend REST API v3.0 FINAL LOCKED Selesai 100%)*

---

## 03 / 04 — Bukti API & Integrasi

### Bukti 1 — PHPUnit 55/55 (490 Assertions) & 20/20 Live HTTP Probe
![Bukti 1 - Pengujian API](screenshots/bukti-1-pengujian-api.png)

- **Sumber Pengujian:** `php artisan test` (**55 passed, 490 assertions, 0 failed**), `php artisan route:list --path=api` (**43 rute aktif**), dan 20 probe HTTP live ke server lokal (`http://127.0.0.1:8099/api/v1`).
- **Sorotan Live v3.0:** `GET /guest/featured` → `200` (4 kartu); `POST /guest/meal-check` (`tanpa_gula` → `green: Masuk batas harian umum`; `3x besar normal` → `yellow cap`); `POST /meal-check/family-preview` → `200` (3 pill live: `yellow !`, `red ✕`, `neutral ℹ`); `GET /profiles/{id}` akun B → `403`; `DELETE` → `204`.

### Bukti 2 — Pagar Klinis v3.0, Hukum 4 Blok & Integrasi Rekomendasi ML
![Bukti 2 - Konsumsi API & Integrasi ML](screenshots/bukti-2-integrasi-ml.png)

- **Sumber Pengujian:** Live `POST /meal-check` (Pempek+Cuko Ibu DM+HT+Alergi Ebi → `RED`, Kartu Alergi + `positive_tags: []`; Mie Instan Ayah CKD → `neutral ⚪`, kalimat netral `"Bumbu dipisah & nasi setengah ya."`) & `POST /ml/recommend` (`2026-11-02` → `200`, defisit `36.5g`, Telur Rebus + Tahu Bacem = `Rp 4.500`).

---

## 04 / 04 — Kendala & Target Integrasi

### Kendala Saat Ini
- **Adaptasi Model ML Python ke Skema *Non-Circular* v3.0:** Baseline ML v1 (RF `91,1%`, KNN `0,948`, K-Means `0,9463/0,9755`) masih di dataset lama 5 tabel; perlu ekspor `.joblib` + microservice FastAPI *non-circular*.
- **Kurasi Penuh Katalog Emas (26 → 60–80 Item):** Backend v3.0 memiliki 26 item emas + 15 modifiers; sisa 34–54 item dijadwalkan di Tahap 3 (`03-dataset-katalog-emas/`).
- **Integrasi Klien Mobile Flutter:** Kontrak 43 endpoint & Postman v3.0 siap penuh; implementasi UI 3 Tab / 2 Tombol `Aa+` belum tersambung.

### Solusi / Tindakan yang Sudah Diselesaikan
- **Kematangan Konsep & Backend `v3.0 FINAL LOCKED`:** Audit 4 Dimensi (~91/100) dan Uji 14 Karakter (`6 😍 · 8 🙂 · 0 ⚠️ · 0 ❌`) seluruhnya diwujudkan ke API (Mode Tamu, 3 Warna Murni + `⚪` CKD, Hukum 4 Blok, Lampu Se-Meja Live, Visual Sendok `sdt`, `Bilang Gini`, `Trik Sendok Pertama`, Penghematan Jujur).
- **Seluruh Temuan Review & Minor #12–#16 Tuntas:** `55/55` PHPUnit (490 assertions) + `20/20` live probe lulus tanpa error; bug `403` vs `422` dan *orphan* `_normalized_items` tuntas.

### Target Pertemuan Berikutnya
- **Tahap Penamaan Brand & Finalisasi Arsitektur (`02-identitas-dan-arsitektur/`):** Menetapkan identitas brand final di atas fondasi `nutrihemat-api` v3.0 — **PIC:** Muhammad Ade Suliwardana (`021240015`) — **Target:** 24 Desember 2026.
- **Adaptasi FastAPI ML *Non-Circular* v3.0 + Kurasi 60–80 Item Emas:** Ekspor `.joblib` & hubungkan ke `MlRecommendationController` — **PIC:** Natasya Syawalna (`021240033`) — **Target:** 27 Desember 2026.
- **Integrasi Flutter (Mode Tamu, 3 Tab & `Aa+` 2 Tombol):** Menyambungkan alur cek 10 detik, Lampu Se-Meja, Rapor Penghematan Jujur — **PIC:** Sultan Jamaluddin Aziz (`021240066`) — **Target:** 30 Desember 2026.

### Link Project
- **Repository GitHub (REST API v3.0):** https://github.com/Strixx12/nutrihemat-api
- **Dokumentasi API (GitHub Wiki):** https://github.com/Strixx12/nutrihemat-api/wiki/API-Documentation
- **Postman / Thunder Client Collection v3.0:** https://github.com/Strixx12/nutrihemat-api/blob/main/docs/postman/NutriHemat_Postman_Collection.json
- **Rancangan Konsep REST API (Google Docs — Tab Update v3.0):** https://docs.google.com/document/d/17LUp5umPACexQ27Ru4A2HFx-zJ6bl5vFFMjUSpeNkbU/edit?tab=t.6tvpd7vic3ie
- **Update & Dokumentasi Machine Learning Baseline:** https://share.gemini.google/WmgF8OsY6nLl
