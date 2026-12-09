<div align="center">

# Resepify (Resify)

**Sistem Manajemen Inventaris Dapur Cerdas & Generator Resep Berbasis AI**

[![Laravel](https://img.shields.io/badge/Laravel-12-FF2D20?style=for-the-badge&logo=laravel&logoColor=white)](https://laravel.com)
[![PHP](https://img.shields.io/badge/PHP-%5E8.2-777BB4?style=for-the-badge&logo=php&logoColor=white)](https://www.php.net)
[![MySQL](https://img.shields.io/badge/MySQL-8.x-4479A1?style=for-the-badge&logo=mysql&logoColor=white)](https://www.mysql.com)
[![Supabase](https://img.shields.io/badge/Supabase-Cloud%20%26%20Storage-3ECF8E?style=for-the-badge&logo=supabase&logoColor=white)](https://supabase.com)
[![Google Gemini](https://img.shields.io/badge/Google%20Gemini-AI%20%26%20Vision-4285F4?style=for-the-badge&logo=googlegemini&logoColor=white)](https://ai.google.dev)
[![License: MIT](https://img.shields.io/badge/License-MIT-green.svg?style=for-the-badge)](LICENSE)

*Mengurangi limbah makanan rumah tangga (*zero-waste kitchen*) melalui pemantauan stok kulkas, deteksi bahan via Computer Vision, peringatan kedaluwarsa otomatis, dan rekomendasi resep Nusantara maupun modern berbasis AI.*

</div>

---

## Daftar Isi

1. [Ringkasan Proyek](#-ringkasan-proyek)
2. [Fitur Utama](#-fitur-utama)
3. [Arsitektur & Standar Rekayasa (RPL)](#-arsitektur--standar-rekayasa-rpl)
4. [Teknologi yang Digunakan](#-teknologi-yang-digunakan)
5. [Desain Basis Data & ERD](#-desain-basis-data--erd)
6. [Struktur Direktori Penting](#-struktur-direktori-penting)
7. [Panduan Instalasi Cepat](#-panduan-instalasi-cepat)
8. [Konfigurasi API & Cloud](#-konfigurasi-api--cloud)
9. [Pengujian Otomatis (Automated Testing)](#-pengujian-otomatis-automated-testing)
10. [Atribusi Aset Visual](#-atribusi-aset-visual)

---

## Ringkasan Proyek

**Resepify** adalah aplikasi web berbasis **Laravel 12** yang dirancang sebagai proyek Rekayasa Perangkat Lunak (RPL) untuk membantu pengguna mengelola stok bahan makanan di dapur secara cerdas. Aplikasi ini menggabungkan basis data lokal (**MySQL**) dan cloud (**Supabase**) dengan kecerdasan buatan **Google Gemini API** untuk:

- Mengenali bahan makanan langsung dari foto kamera atau berkas gambar.
- Memantau masa simpan bahan dan memprioritaskan bahan yang hampir kedaluwarsa.
- Menyusun resep masakan Indonesia (tradisional Nusantara maupun modern) secara terstruktur lengkap dengan takaran, langkah kerja, estimasi waktu, dan informasi nutrisi.
- Mencatat setiap pemakaian token dan latensi API AI untuk audit performa dan efisiensi biaya.

---

## Fitur Utama

### 1. AI Recipe Generator & Caching Bertingkat
- Pengguna memilih kombinasi bahan dari inventaris aktif di kulkas beserta preferensi jenis masakan, waktu makan, batas durasi, dan tingkat keahlian memasak.
- Menggunakan **Caching Bertingkat** (`RecipeService`):
  - **L1 — Laravel Cache** (akses cepat berbasis `ingredient_hash`).
  - **L2 — MySQL `recipes_cache`** (menyimpan hasil resep sebelumnya untuk menghemat kuota token Gemini API).
- Dilengkapi pencari foto hidangan otomatis dari **Wikimedia Commons** (`HidanganFotoService`) dengan penyaringan relevansi judul dan fallback placeholder apabila tidak ditemukan.
- State pemrosesan AI dilengkapi indikator progres interaktif (`partials/ai-wait.blade.php` & `public/js/ai-wait.js`).

### 2. Vision AI Deteksi Bahan & Live Camera Capture
- Mendukung **pengambilan foto langsung dari kamera** (`getUserMedia`) maupun **unggah berkas gambar** serta 4 foto sampel demo siap uji (`/vision`).
- Gemini Vision mengenali daftar bahan makanan, kategori, perkiraan jumlah, satuan, lokasi penyimpanan, dan masa simpan dalam format JSON terstruktur, lalu menyimpannya secara massal ke inventaris.

### 3. Smart Expiration Alert & Arsip Otomatis
- **Pengarsipan Otomatis (`InventoryService`)**: Bahan yang lewat tanggal kedaluwarsa melebihi batas toleransi (`> 1 hari`) otomatis ditandai `archived_at` agar tetap terdokumentasi di bagian belakang daftar inventaris tanpa ikut terpilih di Generator Resep.
- **Tombol Selamatkan Bahan**: Memprioritaskan bahan dengan sisa masa simpan ≤ 3 hari untuk segera diolah menjadi resep.
- **Laravel Scheduler**: Command `resepify:check-expirations` dijadwalkan berjalan setiap hari pukul `07:00` (`routes/console.php`).

### 4. AI Substitute Suggestion (Bahan Pengganti)
- Pada halaman detail resep (`/recipes/{id}`) dan generator, pengguna dapat meminta saran bahan pengganti terdekat apabila kekurangan salah satu bahan.
- Gemini mengembalikan alternatif bahan, rasio penyesuaian takaran, profil rasa, serta catatan memasak, dan menyimpannya ke tabel `recipe_substitutions`.

### 5. Katalog Kuliner Nusantara & Bahan Lokal
- Dilengkapi seeder berisi **83 bahan dapur Nusantara** (`IngredientSeeder`) dan **ratusan resep kuliner Indonesia** (`RecipeSeeder` + 13 berkas dataset di `database/seeders/data/`) yang mencakup masakan Jawa, Sumatera, Kalimantan, Sulawesi, Bali, NTB/NTT, Maluku, Papua, jajanan pasar, kue/dessert, minuman tradisional, serta menu modern kekinian.

### 6. Hybrid Database (MySQL + Supabase Cloud)
- **MySQL Lokal** menangani autentikasi, katalog resep cache, master bahan, pengaturan, dan log AI.
- **Supabase Cloud & Storage** mencerminkan 9 tabel relasional untuk sinkronisasi inventaris (`SyncInventoryToSupabaseJob` via Laravel Queue) serta penyimpanan foto bahan unggahan (`ingredients` bucket).
- Tersedia halaman **Pengaturan** (`/settings`) untuk menguji koneksi, memeriksa status tabel cloud, menyalin skrip SQL (`supabase/sql/setup.sql`), atau membangun skema otomatis via Management API.

### 7. Autentikasi Manual & Google OAuth
- Mendukung registrasi/login standar (email & kata sandi) serta **Daftar & Masuk dengan Akun Google** menggunakan **Laravel Socialite**.
- Sistem mencatat `google_id`, email, dan avatar Google; akun yang sebelumnya mendaftar manual dengan email yang sama otomatis tertaut saat masuk menggunakan Google.

### 8. Monitoring Token & Log AI
- Halaman **Log AI** (`/logs`) menampilkan riwayat panggilan Gemini API (`recipe_generation`, `vision_detection`, `substitute_suggestion`, dan lainnya) lengkap dengan `prompt_tokens`, `response_tokens`, `total_tokens`, `execution_time_ms`, tingkat keberhasilan, serta estimasi penghematan token dari cache.

---

## Arsitektur & Standar Rekayasa (RPL)

Proyek ini menerapkan beberapa praktik rekayasa perangkat lunak berikut:

- **Service Pattern**: Seluruh logika integrasi API eksternal dan kalkulasi domain dipisahkan dari Controller ke dalam kelas layanan di `app/Services/` (`GeminiService`, `SupabaseService`, `InventoryService`, `RecipeService`, `HidanganFotoService`).
- **Strict JSON Prompting**: Prompt ke Gemini API diarahkan menghasilkan JSON terstruktur agar dapat diparsing dengan aman menjadi komponen antarmuka Blade/Alpine.js.
- **Asynchronous Processing & Scheduler**: Sinkronisasi item ke Supabase dibungkus dalam queued job `App\Jobs\SyncInventoryToSupabaseJob`, dan pengecekan bahan kedaluwarsa dijalankan terjadwal lewat `App\Console\Commands\CheckExpirationsCommand`.
- **Credential Hygiene**: Data sensitif seperti `password`, `remember_token`, API key di `system_settings`, dan `SUPABASE_ACCESS_TOKEN` dikecualikan dari sinkronisasi cloud (`SupabaseService`).

---

## Teknologi yang Digunakan

| Layer | Teknologi | Keterangan |
| --- | --- | --- |
| **Backend Framework** | Laravel 12 (PHP `^8.2`) | MVC, Service Pattern, Queue Jobs, Task Scheduler |
| **Autentikasi OAuth** | Laravel Socialite (`^5.33`) | Integrasi Login & Registrasi Akun Google |
| **Database Utama** | MySQL 8.x | Penyimpanan relasional lokal, cache resep, dan log AI |
| **Cloud DB & Storage** | Supabase (PostgREST + Bucket) | Sinkronisasi 9 tabel cloud dan penyimpanan foto bahan |
| **Artificial Intelligence** | Google Gemini API (Text & Vision) | Deteksi foto bahan, generator resep, nutrisi, & substitusi |
| **Referensi Foto Hidangan** | Wikimedia Commons API | Pencarian foto hidangan open-source berdasar relevansi |
| **Frontend UI** | Blade, CSS Custom (`resepify.css`), Alpine.js, Lucide Icons, SweetAlert2 | Antarmuka responsif dan interaktif |
| **Testing** | PHPUnit 11 (`php artisan test`) | 78 test case mencakup autentikasi, AI, foto, cloud, & alur pengguna |

---

## Desain Basis Data & ERD

Skema database lokal (`database/migrations/`) dan cloud (`supabase/sql/setup.sql`) terdiri dari **9 tabel utama** yang saling berelasi:

```mermaid
erDiagram
    users ||--o{ kitchen_inventories : "memiliki stok"
    users ||--o{ ingredient_requests : "mengirim deteksi"
    users ||--o{ recipes_cache : "menyimpan resep"
    users ||--o{ recipes : "membuat resep"
    users ||--o{ recipe_substitutions : "meminta substitusi"
    users ||--o{ ai_logs : "mencatat hit AI"
    ingredients ||--o{ kitchen_inventories : "referensi master"
    ingredient_requests ||--o{ recipes : "menghasilkan"
    recipes_cache ||--o{ recipe_substitutions : "memiliki pengganti"

    users {
        bigint id PK
        string name
        string email UK
        string google_id UK
        string password "nullable untuk Google OAuth"
        json diet_preferences
        string cooking_skill
    }

    ingredients {
        bigint id PK
        string name UK
        string category
        string region_origin
        string default_unit
        int typical_shelf_life_days
        int calories_per_100g
    }

    kitchen_inventories {
        bigint id PK
        bigint user_id FK
        bigint ingredient_id FK
        string item_name
        decimal quantity
        string unit
        date expiration_date
        string status
        timestamp archived_at
        string supabase_id
    }

    recipes_cache {
        bigint id PK
        bigint user_id FK
        string title
        string cuisine_type
        string region
        string ingredient_hash
        json used_ingredients
        json instructions
        json nutrition_facts
        boolean is_favorite
    }

    recipe_substitutions {
        bigint id PK
        bigint user_id FK
        bigint recipe_id FK
        string original_ingredient
        string substitute_ingredient
        string ratio_adjustment
    }

    ai_logs {
        bigint id PK
        bigint user_id FK
        string action_type
        string model_used
        int total_tokens
        int execution_time_ms
        string status
    }

    system_settings {
        bigint id PK
        string key UK
        text value
        string description
    }
```

---

## Struktur Direktori Penting

```text
├── app/
│   ├── Console/Commands/
│   │   ├── CheckExpirationsCommand.php   # Scheduler cek bahan kedaluwarsa & resep penyelamat
│   │   └── FetchRecipeImagesCommand.php  # Ambil foto hidangan katalog dari Wikimedia Commons
│   ├── Http/Controllers/
│   │   ├── AuthController.php            # Login manual, registrasi, & Google OAuth Socialite
│   │   ├── DashboardController.php       # Ringkasan stok, bahan kedaluwarsa, & statistik AI
│   │   ├── InventoryController.php       # CRUD inventaris, filter/arsip, cetak laporan, & sync
│   │   ├── VisionController.php          # Kamera/unggah foto -> Gemini Vision -> simpan massal
│   │   ├── RecipeController.php          # Generator resep AI, katalog Nusantara, & rescue
│   │   ├── SubstituteController.php      # Rekomendasi bahan pengganti berbasis AI
│   │   ├── AiLogController.php           # Monitoring pemakaian token & latensi AI
│   │   └── SettingController.php         # Pengaturan Gemini, Supabase, ERD, & Login Google
│   ├── Jobs/
│   │   └── SyncInventoryToSupabaseJob.php
│   ├── Models/                           # User, Ingredient, KitchenInventory, RecipeCache, dll.
│   └── Services/                         # GeminiService, SupabaseService, RecipeService, dll.
├── database/
│   ├── migrations/                       # Skema tabel MySQL + kolom arsip & google_id
│   └── seeders/                          # Seeder akun demo, 83 bahan, & data kuliner Nusantara
├── public/
│   ├── css/resepify.css
│   ├── js/ai-wait.js
│   └── images/                           # Latar halaman auth & sampel foto Deteksi Foto
├── resources/views/                      # Antarmuka Blade (auth, dashboard, inventory, vision, recipes, logs, settings)
├── routes/
│   ├── web.php                           # Routing aplikasi & endpoint Google OAuth
│   └── console.php                       # Penjadwalan harian resepify:check-expirations
├── supabase/sql/
│   └── setup.sql                         # Skrip DDL idempoten 9 tabel + FK ERD + RLS + Storage bucket
└── tests/Feature/                        # 7 suite Feature Test PHPUnit
```

---

## Panduan Instalasi Cepat

### Prasyarat
- **PHP** `^8.2` (dengan ekstensi `pdo_mysql`, `curl`, `openssl`, `mbstring`, `fileinfo`)
- **Composer**
- **MySQL** (misalnya melalui Laragon / XAMPP)

### Langkah Instalasi

```bash
# 1. Clone repository
git clone https://github.com/Zavifay17/Resify.git
cd Resify

# 2. Pasang dependensi PHP
composer install

# 3. Salin konfigurasi environment & buat application key
cp .env.example .env
php artisan key:generate

# 4. Sesuaikan koneksi database di .env (DB_DATABASE=resepify, dll.), lalu jalankan migrasi & seeder
php artisan migrate --seed

# 5. Buat symbolic link storage (wajib agar foto unggahan Deteksi Foto dapat diakses)
php artisan storage:link

# 6. Jalankan server lokal
php artisan serve
```

> **Catatan `storage:link`:** Tanpa menjalankan `php artisan storage:link`, folder `public/storage` tidak tertaut ke `storage/app/public` sehingga foto hasil unggahan atau tangkapan kamera di halaman **Deteksi Foto** tidak dapat ditampilkan.

---

## Konfigurasi API & Cloud

### 1. Google Gemini API
1. Buat API Key di [Google AI Studio](https://aistudio.google.com/).
2. Masukkan ke `.env`:
   ```dotenv
   GEMINI_API_KEY=AIzaSy...
   GEMINI_MODEL=gemini-3.5-flash
   ```
   atau simpan langsung melalui halaman **Pengaturan → Google Gemini API** lalu klik **Uji koneksi Gemini**.

### 2. Supabase Cloud & Skema ERD (9 Tabel)
1. Isi `SUPABASE_URL`, `SUPABASE_KEY`, `SUPABASE_SERVICE_KEY`, dan `SUPABASE_BUCKET=ingredients` di `.env` atau halaman **Pengaturan → Supabase Cloud**.
2. Bangun skema 9 tabel beserta relasi ERD & Storage bucket dengan salah satu cara berikut:
   - **Manual lewat SQL Editor**: klik **Salin Script SQL Setup** di halaman **Pengaturan** (berkas [`supabase/sql/setup.sql`](supabase/sql/setup.sql)), tempel ke **Supabase → SQL Editor**, klik **RUN**, lalu klik **Sinkronkan data cloud**.
   - **Otomatis dari aplikasi**: tambahkan `SUPABASE_ACCESS_TOKEN` dari [supabase.com/dashboard/account/tokens](https://supabase.com/dashboard/account/tokens) ke `.env`, lalu klik **Bangun semua tabel otomatis**.

   ```dotenv
   SUPABASE_ACCESS_TOKEN=sbp_xxxxxxxx
   ```
   *(Token ini hanya dibaca dari `.env` dan tidak pernah disimpan ke database atau dikirim ke cloud).*

### 3. Login & Daftar dengan Akun Google (OAuth 2.0)

#### A. Buat Kredensial di Google Cloud Console
1. Buka [Google Cloud Console](https://console.cloud.google.com/) dan pilih project aplikasi Anda.
2. Buka **Google Auth Platform → Branding**: isi *App name* (`Resepify`), *User support email*, dan *Developer contact email* lalu **Save**.
3. Buka **Google Auth Platform → Audience**: pilih *User type* **External**. Selama status masih **Testing**, tambahkan email penguji di bagian **Test users** agar tidak ditolak dengan `access_denied`.
4. Buka **Google Auth Platform → Clients → Create Clients** → pilih tipe **Web application**.
5. Isi **Authorized JavaScript origins**: `http://localhost:8000` (dan `http://127.0.0.1:8000` bila diperlukan).
6. Isi **Authorized redirect URIs**: `http://localhost:8000/auth/google/callback` (harus sama persis dengan URI callback di halaman **Pengaturan**).
7. Salin **Client ID** (`*.apps.googleusercontent.com`) dan **Client Secret** (`GOCSPX-*`).

#### B. Masukkan Kredensial ke Aplikasi
- **Cara 1 (melalui UI):** Buka **Pengaturan → Login Google**, tempel *Client ID* dan *Client Secret*, lalu klik **Simpan konfigurasi API**.
- **Cara 2 (melalui `.env`):**
  ```dotenv
  GOOGLE_CLIENT_ID=xxxxxxxx.apps.googleusercontent.com
  GOOGLE_CLIENT_SECRET=GOCSPX-xxxxxxxx
  GOOGLE_REDIRECT_URI=http://localhost:8000/auth/google/callback
  ```
  Setelah mengubah `.env`, jalankan `php artisan config:clear`.

> Selama kredensial Google belum diisi, tombol **Daftar/Masuk dengan Google** otomatis disembunyikan agar tampilan autentikasi tetap bersih tanpa error.

---

## Pengujian Otomatis (Automated Testing)

Pastikan layanan MySQL aktif dan database pengujian tersedia, lalu jalankan seluruh suite pengujian:

```bash
php artisan test
```

Cakupan pengujian saat ini (**78 test case / 296 assertions**):
- `AlurPenggunaanTest` — Akses seluruh halaman utama, CRUD inventaris, pengarsipan bahan kedaluwarsa, generator resep, substitusi bahan, rescue, laporan cetak, dan uji koneksi API.
- `AnimasiLoadingAiTest` — Verifikasi komponen animator tunggu AI dan pengait progres realtime.
- `AutentikasiGoogleTest` — Validasi alur registrasi/login manual & Google OAuth, penautan akun berdasarkan email, validasi format kredensial, dan penanganan pesan error OAuth.
- `DeteksiFotoTest` — Pengujian unggah foto, tangkapan kamera, sampel foto publik, pembersihan hasil deteksi, dan error handling Vision AI.
- `FotoHidanganResepTest` — Pencocokan foto hidangan Wikimedia Commons, penyaringan judul yang tidak relevan, dan fallback placeholder.
- `SupabaseSkemaCloudTest` — Pengujian manajemen skema cloud, urutan sinkronisasi tabel induk–anak, perlindungan kolom rahasia, dan ketahanan skema parsial.
- `UjiKoneksiGeminiTest` — Validasi format API key Gemini dan fallback ke kunci `.env`.

---

## Atribusi Aset Visual

- **Latar halaman Masuk & Daftar**: [`bahan-dapur-unsplash.jpg`](public/images/auth/bahan-dapur-unsplash.jpg) karya [Andre Benz (@trapnation)](https://unsplash.com/@trapnation) melalui Unsplash (lisensi bebas Unsplash).
- **Foto sampel halaman Deteksi Foto** (`public/images/samples/`):

| Berkas | Isi | Sumber | Lisensi |
| --- | --- | --- | --- |
| `kulkas-sayur.jpg` | Sayur & buah di dalam kulkas | Wikimedia Commons — *Fruits and Vegetables in Refrigerator* (Alabama Extension) | CC0 |
| `belanja-pasar.jpg` | Los pasar tradisional (timun, wortel, serai, rimpang) | Wikimedia Commons — *Pasar Rakyat Kedungmaling 075305* (Abdul Hanif Arromy) | CC BY 4.0 |
| `bumbu-dapur.jpg` | Rempah & bumbu dapur Nusantara | Wikimedia Commons — *Ragam Rempah dan Bumbu Dapur* (M Joko Apriyo Putro) | CC BY-SA 4.0 |
| `bumbu-sachet.jpg` | Bumbu instan sachet (merek fiktif "Racik Nusa") | Aset gambar sintetis (non-merek dagang nyata) | Bebas pakai |

---

## Lisensi

Proyek ini menggunakan lisensi [MIT](LICENSE).
