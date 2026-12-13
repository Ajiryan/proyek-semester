# Platform Donasi Barang & Tanggap Bencana — Kota Tarakan

> **Release Candidate:** `v1.0.0-rc1` | **Mata Kuliah:** Pemrograman Web (26TJ453127) — Program Studi Sarjana Teknik Komputer, Fakultas Teknik, Universitas Borneo Tarakan (OBE 2026)

Aplikasi web *full-stack* untuk pengelolaan **donasi barang bantuan logistik** dan **informasi tanggap bencana** di Kota Tarakan. Sistem ini menghubungkan masyarakat (*donatur*) dengan posko resmi penerima bantuan melalui alur pengajuan donasi daring, verifikasi oleh *administrator*, pelacakan status pengiriman, notifikasi bukti persetujuan via email (SMTP Gmail), serta pemantauan peringatan dini gempa bumi *real-time* dari BMKG.

---

## Daftar Isi

- [1. Masalah & Pengguna Sasaran](#1-masalah--pengguna-sasaran)
- [2. Fitur Utama](#2-fitur-utama)
- [3. Arsitektur & Tech Stack](#3-arsitektur--tech-stack)
- [4. Struktur Direktori](#4-struktur-direktori)
- [5. Persyaratan, Instalasi, & Fallback Lokal (Laragon 5 + PHP 8.4)](#5-persyaratan-instalasi--fallback-lokal-laragon-5--php-84)
- [6. Konfigurasi Environment](#6-konfigurasi-environment)
- [7. Skema Database, ERD, & Migrasi](#7-skema-database-erd--migrasi)
- [8. Dokumentasi REST API](#8-dokumentasi-rest-api)
- [9. Peran Pengguna & Akun Demo Lokal](#9-peran-pengguna--akun-demo-lokal)
- [10. Testing, Security, Quality Audit, & Deployment](#10-testing-security-quality-audit--deployment)
- [11. Screenshot Aplikasi](#11-screenshot-aplikasi)
- [12. Kontributor](#12-kontributor)
- [13. AI Usage Disclosure](#13-ai-usage-disclosure)
- [14. Lisensi & Sumber Aset](#14-lisensi--sumber-aset)

---

## 1. Masalah & Pengguna Sasaran

- **Permasalahan:** Saat terjadi bencana di wilayah pesisir/perbatasan seperti Kota Tarakan, koordinasi donasi logistik sering tidak terstruktur—donatur kesulitan mengetahui posko resmi yang aktif, jenis bantuan yang dibutuhkan, serta status verifikasi barang yang dikirimkan.
- **Pengguna Sasaran:**
  1. **Masyarakat Umum (`guest`):** Membutuhkan informasi peringatan dini gempa BMKG, berita kebencanaan, dan daftar posko resmi.
  2. **Donatur (`donatur`):** Masyarakat/komunitas yang ingin menyalurkan bantuan barang secara transparan dan terpantau.
  3. **Administrator Posko / BPBD / PMI (`admin`):** Petugas yang memverifikasi kelayakan barang bantuan, mencatat persetujuan/penolakan, dan memantau distribusi logistik.

---

## 2. Fitur Utama

1. **Beranda Publik & Peringatan Dini BMKG (`html/dashboard.html`):**
   - Data gempa *real-time* melalui proxy backend (`api/bmkg.php`) dengan cache singkat 15 detik dan fallback aman.
   - Daftar berita kebencanaan, panduan prosedur penyerahan barang ke posko resmi, dan ringkasan statistik publik.
2. **Autentikasi & Manajemen Akun (`html/login.html`):**
   - Registrasi donatur (peran dikunci sebagai `donatur` di server), login berbasis sesi PHP aman, integrasi opsional Google OAuth 2.0 (`api/google_oauth.php`), pembaruan profil, dan logout penuh.
3. **Pengajuan & Riwayat Donasi Barang (`html/donasi.html`):**
   - Form donasi terstruktur (data pengirim, posko tujuan resmi Kota Tarakan, estimasi pengiriman, rincian barang, unggah foto bukti < 5 MB), penyimpanan draft lokal, pop-up konfirmasi horizontal, serta edit/batal khusus donasi milik sendiri yang masih berstatus `menunggu`.
4. **Panel Verifikasi Administrator (`html/admin.html` & `admin/index.php`):**
   - Monitoring seluruh donasi masuk dengan filter status dan pencarian, verifikasi `disetujui`/`ditolak` beserta catatan admin, notifikasi email bukti persetujuan otomatis via SMTP (`EmailNotificationService`), hapus riwayat donasi dengan modal konfirmasi kustom, serta proteksi sesi lintas browser (*anti-cache*, *anti-bfcache*, *tab gate*).

Panduan alur penggunaan lengkap tersedia di [docs/USER_GUIDE.md](docs/USER_GUIDE.md).

---

## 3. Arsitektur & Tech Stack

| Lapisan | Teknologi |
| :--- | :--- |
| **Frontend** | HTML5 Semantik, CSS3 (termasuk `*.min.css`), Vanilla JavaScript (ES6+ Fetch API, `IntersectionObserver`) |
| **Backend** | PHP 8.4 / 8.x Native (OOP Repository Pattern, Middleware, Helper `ApiResponse`, PDO Prepared Statements) |
| **Dependensi PHP** | Composer (`vlucas/phpdotenv` `^5.8`) |
| **Database** | MySQL / MariaDB (`db_donasi_barang`, InnoDB, `utf8mb4`) |
| **Web Server** | Apache (Laragon 5 untuk lokal & fallback demo, siap untuk shared hosting / hPanel) |
| **Integrasi Eksternal** | BMKG Open Data TEWS API, Google OAuth 2.0 (opsional), SMTP Gmail (opsional) |

Analisis pemetaan fitur proyek ke konsep framework modern (Laravel & React/Vue) beserta *trade-off*-nya tersedia di [docs/FRAMEWORK_MAPPING.md](docs/FRAMEWORK_MAPPING.md).

---

## 4. Struktur Direktori

```text
proyek-semester/
├── admin/                      # Panel admin PHP session (index, login, logout, update_status, delete_donasi)
├── api/                        # Endpoint REST API (auth, donasi, verify_donation, update_delivery, bmkg, alats, google_oauth, health, index)
├── classes/                    # Layer OOP Backend (dilindungi .htaccess)
│   ├── ApiResponse.php         # Helper terpusat header JSON, payload, CSRF, & respons API
│   ├── AuthMiddleware.php      # Manajemen sesi, RBAC, CSRF, & rate limiting
│   ├── UserRepository.php      # Akses data pengguna
│   ├── DonasiRepository.php    # Akses data donasi, detail barang, & statistik
│   ├── KebutuhanRepository.php # Akses data daftar kebutuhan posko
│   ├── AdminLogRepository.php  # Pencatatan log aktivitas administrator
│   └── EmailNotificationService.php # Layanan kirim email bukti persetujuan via SMTP
├── config/                     # Konfigurasi koneksi database PDO (dilindungi .htaccess)
├── database/                   # Skema, migrasi, & export fallback demo lokal (dilindungi .htaccess)
│   ├── schema.sql
│   ├── auth_migration.sql
│   ├── admin_dashboard_migration.sql
│   └── db_donasi_barang_fallback.sql
├── docs/                       # Dokumentasi Modul 14 & Modul 15 (dilindungi .htaccess dari publik)
│   ├── API_DOCS.md
│   ├── USER_GUIDE.md
│   ├── ERD.md
│   ├── SECURITY_TESTING_EVIDENCE.md
│   ├── CODE_REVIEW_AND_DOD.md
│   ├── FRAMEWORK_MAPPING.md
│   ├── RELEASE_NOTES.md
│   ├── REHEARSAL_DEMO_AND_GIT_VERIFICATION.md
│   └── tugas-14-testing-audit-deployment.md
├── html/                       # Antarmuka Frontend (dashboard, donasi, login, admin, css/, js/, fonts/, img/)
├── uploads/donasi/             # Foto bukti donasi (eksekusi skrip PHP diblokir .htaccess)
├── .env.example                # Template konfigurasi environment aman
├── .htaccess                   # Hardening Apache, cache control, & proteksi direktori sensitif
├── AI_USAGE_LOG.md             # Log transparansi & verifikasi penggunaan AI
├── composer.json               # Manifest dependensi Composer
├── index.php                   # Entry point (redirect 302 ke html/dashboard.html)
└── README.md                   # Dokumentasi utama proyek
```

---

## 5. Persyaratan, Instalasi, & Fallback Lokal (Laragon 5 + PHP 8.4)

### Prasyarat

- **Laragon 5** (Apache + MySQL/MariaDB + **PHP 8.4** aktif dengan ekstensi `pdo_mysql`, `curl`, `fileinfo`, `mbstring`)
- **Composer** (`>= 2.x`)

### Langkah Instalasi & Mode Fallback Demo Lokal

1. **Clone repositori** ke direktori web server Laragon (`C:\laragon\www\`):

   ```powershell
   git clone https://github.com/Ajiryan/proyek-semester.git
   cd proyek-semester
   ```

2. **Install dependensi PHP:**

   ```powershell
   composer install
   ```

3. **Salin dan sesuaikan file environment:**

   ```powershell
   Copy-Item .env.example .env
   ```

4. **Import database MySQL (`db_donasi_barang`):**
   - **Instalasi standar:** Jalankan berurutan `database/schema.sql`, `database/auth_migration.sql`, lalu `database/admin_dashboard_migration.sql`.
   - **Mode Fallback Demo Lokal (1 file siap pakai):** Import `database/db_donasi_barang_fallback.sql` via phpMyAdmin / HeidiSQL / CLI. File ini sudah berisi skema lengkap, 3 posko resmi Tarakan, dan 4 transaksi donasi contoh yang aman untuk demo tanpa internet.

5. **Jalankan pada Laragon 5:**
   Nyalakan Apache & MySQL di Laragon 5, lalu buka di browser:

   ```text
   http://localhost/proyek%20semester/
   ```

---

## 6. Konfigurasi Environment

File `.env` **tidak di-commit** ke Git (terdaftar di `.gitignore` dan diblokir HTTP `403` oleh `.htaccess`). Gunakan `.env.example` sebagai acuan:

| Variabel | Fungsi | Contoh Nilai Lokal |
| :--- | :--- | :--- |
| `DB_HOST`, `DB_PORT`, `DB_NAME` | Lokasi & nama database MySQL | `127.0.0.1`, `3306`, `db_donasi_barang` |
| `DB_USER`, `DB_PASS`, `DB_CHARSET` | Kredensial akun database (hak minimal) | `user_lokal`, `***`, `utf8mb4` |
| `SESSION_LIFETIME` | Masa berlaku sesi PHP (detik) | `3600` |
| `APP_ENV`, `ALLOW_DEMO_ADMIN` | Mode aplikasi (`local` / `production`) | `local`, `false` |
| `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET` | Kredensial opsional Google OAuth 2.0 | *(opsional)* |
| `SMTP_HOST`, `SMTP_PORT`, `SMTP_USER`, `SMTP_PASS`, `SMTP_FROM_NAME` | Kredensial opsional SMTP Gmail notifikasi persetujuan | *(opsional)* |

---

## 7. Skema Database, ERD, & Migrasi

Database **`db_donasi_barang`** (`InnoDB`, `utf8mb4_general_ci`) terdiri dari 4 tabel utama:

1. **`users`** — Akun `donatur` & `admin` (password `bcrypt`, email `UNIQUE`).
2. **`posko`** — Daftar posko resmi penerima bantuan bencana di Kota Tarakan.
3. **`donasi`** — Header pengajuan donasi (`user_id`, `posko_id`, `admin_id`, status `menunggu`/`disetujui`/`ditolak`, `catatan_admin`).
4. **`detail_donasi`** — Rincian barang bantuan (`nama_barang`, `jumlah`, `satuan`, `spesifikasi`, `foto_barang`).

Lihat diagram relasi lengkap pada [docs/ERD.md](docs/ERD.md).

---

## 8. Dokumentasi REST API

Ringkasan endpoint utama (detail lengkap sesuai template `Method | Endpoint | Tujuan | Auth/Role | Request | Response | Status Code` tersedia di [docs/API_DOCS.md](docs/API_DOCS.md)):

| Method | Endpoint | Auth/Role | Tujuan | Status Code |
| :--- | :--- | :--- | :--- | :--- |
| `GET` | `/api/health.php` | Publik | Pemeriksaan kesehatan server API | `200`, `405` |
| `GET` | `/api/index.php` | Publik | Info layanan API & statistik publik | `200`, `500` |
| `GET` | `/api/bmkg.php` | Publik | Proxy data gempa *real-time* BMKG | `200`, `502` |
| `POST` / `GET` | `/api/auth.php` | Publik / Terlindungi | `register`, `login`, `logout`, `update_profile`, `check_session` | `200`, `201`, `401`, `403`, `409`, `422`, `429` |
| `GET` | `/api/google_oauth.php` | Publik | Inisiasi & callback Google OAuth 2.0 | `302`, `400`, `403` |
| `GET`/`POST`/`PUT`/`DELETE` | `/api/donasi.php` | Donatur / Admin | CRUD donasi (ownership) & monitoring admin (`?mode=admin`) | `200`, `201`, `401`, `403`, `404`, `409`, `422` |
| `POST` | `/api/verify_donation.php` | **Admin Only** + CSRF | Verifikasi donasi (`disetujui`/`ditolak`) + email persetujuan | `200`, `401`, `403`, `404`, `405`, `422` |
| `POST` | `/api/update_delivery.php` | **Admin Only** + CSRF | Pembaruan status pengiriman/verifikasi logistik | `200`, `401`, `403`, `404`, `405`, `422` |
| `POST` | `/admin/update_status.php` | **Admin Only** + CSRF | Verifikasi status dari panel admin PHP | `200`, `303`, `401`, `403`, `422` |
| `POST` | `/admin/delete_donasi.php` | **Admin Only** + CSRF | Menghapus riwayat donasi & file bukti foto | `200`, `303`, `401`, `403`, `404`, `422` |

---

## 9. Peran Pengguna & Akun Demo Lokal

Demi keamanan, kata sandi plaintext tidak dipublikasikan pada repositori publik. Untuk keperluan pengujian dan rehearsal demo lokal pada Laragon 5:

- Import `database/db_donasi_barang_fallback.sql` yang menyediakan akun dummy `donatur1@example.com` s.d. `donatur3@example.com` (role `donatur`) serta `admin1@example.com` & `admin2@example.com` (role `admin`).
- Anda juga dapat mendaftar akun donatur baru secara langsung melalui halaman `html/login.html` (tab **Daftar**).

---

## 10. Testing, Security, Quality Audit, & Deployment

- **Keamanan Aplikasi:** Secure PHP Session (`HttpOnly`, `SameSite=Lax`, `Secure` saat HTTPS), `bcrypt`, RBAC (`401`/`403`), anti-IDOR dengan `FOR UPDATE`, CSRF token + `Sec-Fetch-Site`, login rate limiting, validasi upload MIME/size (< 5 MB), proteksi sesi admin anti-history/bfcache, PDO Prepared Statements, DOM API anti-XSS, dan Apache `.htaccess` hardening.
- **Ringkasan Bukti Before–After (Modul 13–15):**
  - Lighthouse Mobile `html/dashboard.html`: Performance `96 -> 99`, Accessibility `96 -> 100`, SEO `91 -> 100`.
  - Lighthouse Mobile `html/login.html`: Performance `84 -> 89`, Accessibility `96 -> 100`, Best Practices `96 -> 100`, SEO `90 -> 100`.
  - PHP Syntax Lint (`php -l`): **23/23 file PHP lulus (0 error)**.
  - Detail lengkap tersedia di [docs/SECURITY_TESTING_EVIDENCE.md](docs/SECURITY_TESTING_EVIDENCE.md), [docs/CODE_REVIEW_AND_DOD.md](docs/CODE_REVIEW_AND_DOD.md), dan [docs/tugas-14-testing-audit-deployment.md](docs/tugas-14-testing-audit-deployment.md).
- **Status Deployment:**
  - **URL Production (Hostinger — HTTPS Aktif):** [https://donasibarangku.my.id/](https://donasibarangku.my.id/)
  - **Environment Fallback Demo Lokal:** Laragon 5 + PHP 8.4 (`http://localhost/proyek%20semester/`) dengan dataset aman `database/db_donasi_barang_fallback.sql`.
- **Release Notes & Rehearsal Demo:** Lihat [docs/RELEASE_NOTES.md](docs/RELEASE_NOTES.md) dan [docs/REHEARSAL_DEMO_AND_GIT_VERIFICATION.md](docs/REHEARSAL_DEMO_AND_GIT_VERIFICATION.md).

---

## 11. Screenshot Aplikasi

### 1. Beranda Publik & Peta Guncangan ShakeMap BMKG Real-Time (After)

![Beranda Publik dan Peta Guncangan ShakeMap BMKG Real-Time](docs/screenshots/dashboard.jpg)

### 2. Mega-Menu Pantauan & Berita Kebencanaan

![Mega-Menu Pantauan dan Berita Kebencanaan](docs/screenshots/menu-pantauan.jpg)

### 3. Mega-Menu Layanan Donasi & Akses Donatur

![Mega-Menu Layanan Donasi dan Akses Donatur](docs/screenshots/menu-layanan.jpg)

### 4. Halaman Login & Registrasi Donatur (Email & Google OAuth)

![Halaman Login dan Registrasi Donatur](docs/screenshots/login.jpg)

### 5. Bukti Perbaikan Before–After Peta ShakeMap BMKG

Saat file gambar `.mmi.jpg` dari server BMKG mengembalikan `403 Forbidden`, sebelumnya kotak peta jatuh ke foto rumah (*Before*); setelah perbaikan, kotak peta menampilkan peta topografi statis bergaya ShakeMap BMKG dengan titik merah episentrum real-time (*After* pada gambar #1 di atas):

![Before: Fallback foto rumah saat ShakeMap BMKG 403](docs/screenshots/bmkg-before.jpg)

---

## 12. Kontributor

- **Aji Ryan Hikmah Albar** — Pengembang Individu (Full-Stack, Database, Security Hardening, Testing, & Dokumentasi)  
  Program Studi Sarjana Teknik Komputer, Fakultas Teknik — Universitas Borneo Tarakan  
  GitHub: [https://github.com/Ajiryan/proyek-semester](https://github.com/Ajiryan/proyek-semester)

---

## 13. AI Usage Disclosure

Sebagian proses pengembangan, audit keamanan, optimasi performa, refactoring, dan penyusunan dokumentasi dibantu oleh asisten AI secara bertanggung jawab. Seluruh keluaran AI telah melalui tinjauan kode, pengujian manual/otomatis, dan verifikasi keputusan oleh pengembang. Catatan lengkap penggunaan AI terdokumentasi pada [AI_USAGE_LOG.md](AI_USAGE_LOG.md).

---

## 14. Lisensi & Sumber Aset

- Proyek ini dikembangkan untuk keperluan akademik Mata Kuliah **Pemrograman Web (26TJ453127)** — Universitas Borneo Tarakan (2026).
- Data peringatan dini gempa bumi bersumber dari **BMKG Open Data TEWS** (`https://data.bmkg.go.id/DataMKG/TEWS/`).
- Dependensi pihak ketiga: `vlucas/phpdotenv` (BSD-3-Clause License).
