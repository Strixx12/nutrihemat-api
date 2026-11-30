# Mulai Cepat (Quickstart)

Panduan ini dirancang agar kelompok penguji dapat menyalakan server **NutriHemat API** dan menjalankan *request* pertama kurang dari **3 menit**.

---

## 1. Menjalankan Proyek Secara Lokal

Jalankan perintah berikut secara berurutan di terminal pada folder proyek:

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate:fresh --seed
php artisan serve
```

> **Catatan Windows (CMD / PowerShell):** Jika perintah `cp` tidak dikenali di CMD, gunakan `copy .env.example .env`. Proyek sudah dikonfigurasi menggunakan **SQLite** secara *default* sehingga **tidak memerlukan setup database MySQL/XAMPP** terlebih dahulu.

Verifikasi daftar rute yang aktif dengan perintah:

```bash
php artisan route:list --path=api
```

---

## 2. Pengaturan Akses & Header Wajib

* **Base URL:** `http://127.0.0.1:8000`
* **Header Wajib:**
  * Semua *request*: `Accept: application/json`
  * Semua *request* `POST` / `PUT` dengan JSON body: `Content-Type: application/json`
  * Semua *endpoint* terproteksi Sanctum: `Authorization: Bearer <TOKEN>` *(ganti `<TOKEN>` dengan nilai `data.token` hasil login, jangan gunakan teks `<TOKEN>` secara harfiah)*.

### Akun Uji Siap Pakai (Hasil Seeder)
| Role | Email | Password | Target Protein |
| :--- | :--- | :--- | :--- |
| **Admin** | `ade.suliwardana@palcomtech.ac.id` | `Rahasia123!` | `65` gram/hari |
| **User** | `natasya.syawalna@palcomtech.ac.id` | `Rahasia123!` | `52` gram/hari |

---

## 3. Menjalankan Request Pertama

### Langkah A — Ambil `<TOKEN>` melalui Endpoint Login
Jalankan di terminal (**Git Bash / macOS / Linux**) atau masukkan ke **Postman**:

```bash
curl -i -X POST http://127.0.0.1:8000/api/v1/auth/login \
  -H "Accept: application/json" \
  -H "Content-Type: application/json" \
  -d '{"email":"ade.suliwardana@palcomtech.ac.id","password":"Rahasia123!"}'
```

Salin nilai `data.token` dari respons JSON (contoh bentuk: `1|abc123xyz...`), lalu gunakan sebagai `<TOKEN>` pada langkah berikutnya.

### Langkah B — Panggil Katalog Makanan Ekonomis (`GET /api/v1/foods`)

```bash
curl -i http://127.0.0.1:8000/api/v1/foods \
  -H "Accept: application/json" \
  -H "Authorization: Bearer <TOKEN>"
```

Jika berhasil, server mengembalikan status **`HTTP/1.1 200 OK`** beserta daftar 12 menu makanan merakyat dalam array `data`.

---

## Langkah Selanjutnya
Lanjutkan ke halaman **[Referensi Endpoint](Referensi-Endpoint)** untuk melihat detail parameter, contoh *payload* `POST`, serta skenario pengujian respons gagal (`HTTP 422` & `HTTP 404`).
