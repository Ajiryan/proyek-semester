# Platform Donasi Barang & Tanggap Bencana — Kota Tarakan

Aplikasi web *full-stack* untuk pengelolaan **donasi barang bantuan logistik** dan **informasi tanggap bencana** di Kota Tarakan. Sistem ini menghubungkan masyarakat (*donatur*) dengan posko resmi penerima bantuan melalui alur pengajuan donasi daring, verifikasi oleh *administrator*, pelacakan status pengiriman, notifikasi bukti persetujuan via email (SMTP Gmail), serta pemantauan peringatan dini gempa bumi *real-time* dari BMKG.

---

## Daftar Isi

- [Fitur Utama](#fitur-utama)
- [Tech Stack & Arsitektur](#tech-stack--arsitektur)
- [Struktur Direktori](#struktur-direktori)
- [Skema Database](#skema-database)
- [Dokumentasi Endpoint REST API](#dokumentasi-endpoint-rest-api)
- [Keamanan Aplikasi](#keamanan-aplikasi)
- [Panduan Instalasi Lokal](#panduan-instalasi-lokal)
- [Pengembang](#pengembang)

---

## Fitur Utama

### 1. Beranda Publik & Informasi Bencana (`html/dashboard.html`)
- **Peringatan Dini Gempa Real-Time (BMKG):** Mengambil data gempa terkini secara langsung melalui proxy backend (`api/bmkg.php`).
- **Berita & Edukasi Kebencanaan:** Daftar berita bencana nasional dan panduan prosedur penyerahan barang bantuan ke posko resmi.
- **Statistik Publik:** Ringkasan jumlah transaksi dan total unit barang bantuan yang telah terkumpul.

### 2. Autentikasi & Manajemen Akun (`html/login.html`)
- **Registrasi & Login Donatur:** Pendaftaran akun baru (peran dikunci sebagai `donatur` di sisi server) dan login berbasis sesi PHP yang aman.
- **Integrasi Google OAuth 2.0 (Opsional):** Mendukung masuk menggunakan akun Google melalui `api/google_oauth.php` apabila kredensial OAuth dikonfigurasi pada `.env`.
- **Manajemen Sesi & Profil:** Pemeriksaan status sesi otomatis, pembaruan data profil, serta invalidasi sesi penuh saat logout.

### 3. Pengajuan & Riwayat Donasi Barang (`html/donasi.html`)
- **Formulir Donasi Terstruktur:** Input data pengirim, pemilihan posko tujuan resmi Kota Tarakan, estimasi tanggal pengiriman, rincian barang bantuan (nama, jumlah, satuan, spesifikasi), serta unggah foto bukti barang.
- **Penyimpanan Draft Otomatis:** Menyimpan sementara isian formulir di sisi klien agar tidak hilang saat halaman dimuat ulang.
- **Riwayat & Kontrol Kepemilikan:** Donatur dapat melihat status donasi miliknya (`menunggu`, `disetujui`, `ditolak`), serta mengubah atau membatalkan pengajuan miliknya sendiri.

### 4. Panel Verifikasi Administrator (`html/admin.html` & `admin/index.php`)
- **Monitoring Donasi Terpusat:** Menampilkan seluruh pengajuan donasi masuk, detail barang, bukti foto, dan statistik operasional.
- **Verifikasi & Catatan Admin:** Administrator dapat menyetujui (`disetujui`) atau menolak (`ditolak`) pengajuan disertai catatan verifikasi.
- **Pelacakan Pengiriman:** Pembaruan status penerimaan/pengiriman logistik melalui `api/update_delivery.php`.
- **Notifikasi Email Otomatis (SMTP):** Mengirimkan bukti persetujuan donasi ke email donatur secara otomatis melalui `EmailNotificationService` khusus saat pengajuan berstatus `disetujui`.
- **Audit Log Aktivitas Admin:** Pencatatan histori aksi verifikasi administrator melalui `AdminLogRepository`.

---

## Tech Stack & Arsitektur

| Lapisan | Teknologi |
| :--- | :--- |
| **Frontend** | HTML5, CSS3 (termasuk versi minified `*.min.css`), Vanilla JavaScript (ES6+ Fetch API), Lenis Smooth Scroll |
| **Backend** | PHP 8.2 / 8.4 Native (OOP Repository Pattern, PDO Prepared Statements) |
| **Dependensi PHP** | Composer (`vlucas/phpdotenv` `^5.8`) |
| **Database** | MySQL / MariaDB (`db_donasi_barang`, InnoDB, `utf8mb4`) |
| **Web Server** | Apache (Laragon untuk pengembangan lokal, siap untuk shared hosting / hPanel) |
| **Integrasi Eksternal** | BMKG Open Data API, Google OAuth 2.0 (opsional), SMTP Gmail (opsional) |

---

## Struktur Direktori

```text
proyek individu/
├── admin/                      # Panel admin berbasis PHP session (index, login, logout, update_status)
├── api/                        # Endpoint REST API
│   ├── index.php               # Informasi layanan & statistik publik API
│   ├── health.php              # Health check server API
│   ├── auth.php                # Register, login, logout, check_session, update profil
│   ├── google_oauth.php        # Alur autentikasi Google OAuth 2.0
│   ├── donasi.php              # CRUD pengajuan & riwayat donasi (donatur & admin)
│   ├── verify_donation.php     # Verifikasi persetujuan/penolakan donasi (khusus admin)
│   ├── update_delivery.php     # Pembaruan status pengiriman logistik
│   ├── bmkg.php                # Proxy data peringatan gempa BMKG
│   └── alats.php               # Endpoint katalog/kebutuhan barang bantuan
├── classes/                    # Layer OOP Backend (dilindungi .htaccess)
│   ├── AuthMiddleware.php      # Manajemen sesi, RBAC, CSRF, & rate limiting
│   ├── UserRepository.php      # Akses data pengguna
│   ├── DonasiRepository.php    # Akses data donasi, detail barang, & statistik
│   ├── KebutuhanRepository.php # Akses data daftar kebutuhan posko
│   ├── AdminLogRepository.php  # Pencatatan log aktivitas administrator
│   └── EmailNotificationService.php # Layanan kirim email bukti persetujuan via SMTP
├── config/                     # Konfigurasi koneksi database PDO (dilindungi .htaccess)
│   └── database.php
├── database/                   # Skema & migrasi SQL (dilindungi .htaccess)
│   ├── schema.sql
│   ├── auth_migration.sql
│   └── admin_dashboard_migration.sql
├── docs/                       # Laporan pengujian, audit kualitas, & panduan deployment
│   └── tugas-14-testing-audit-deployment.md
├── html/                       # Antarmuka Frontend
│   ├── dashboard.html          # Beranda publik & info gempa BMKG
│   ├── donasi.html             # Formulir & riwayat donasi barang
│   ├── login.html              # Halaman login & registrasi
│   ├── admin.html              # Antarmuka panel administrator
│   ├── css/                    # Stylesheet utama & minified
│   ├── js/                     # Modul JavaScript (app, donasi, admin, login, navbar, validasi)
│   ├── fonts/                  # Aset tipografi lokal
│   └── img/berita/             # Aset gambar berita & ilustrasi bencana
├── uploads/donasi/             # Penyimpanan foto bukti donasi (eksekusi skrip diblokir .htaccess)
├── .env.example                # Template konfigurasi environment
├── .gitignore                  # Daftar file yang dikecualikan dari Git
├── .htaccess                   # Konfigurasi hardening & proteksi file sensitif Apache
├── composer.json               # Manifest dependensi Composer
└── index.php                   # Entry point (redirect ke html/dashboard.html)
```

---

## Skema Database

Database menggunakan nama **`db_donasi_barang`** (`utf8mb4_general_ci`) dengan relasi utama sebagai berikut:

1. **`users`** — Menyimpan akun `donatur` dan `admin` (`id`, `nama_lengkap`, `email`, `password` hash bcrypt, `alamat`, `foto_profil`, `role`, `created_at`).
2. **`posko`** — Daftar posko resmi penerima bantuan di Kota Tarakan (`id`, `nama_posko`, `alamat_posko`, `kota`, `status`).
3. **`donasi`** — Header pengajuan donasi (`id`, `user_id`, `posko_id`, `admin_id`, data pengirim, `estimasi_pengiriman`, `status`: `menunggu` / `disetujui` / `ditolak`, `catatan_admin`, timestamp).
4. **`detail_donasi`** — Rincian barang bantuan per transaksi (`id`, `donasi_id`, `nama_barang`, `jumlah`, `satuan`, `spesifikasi`, `foto_barang`).
5. **Migrasi Tambahan:** `database/auth_migration.sql` dan `database/admin_dashboard_migration.sql` menambahkan struktur pendukung autentikasi lanjutan, kebutuhan posko, dan audit log administrator.

---

## Dokumentasi Endpoint REST API

| Method | Endpoint | Akses | Deskripsi |
| :--- | :--- | :--- | :--- |
| `GET` | `/api/index.php` | Publik | Ringkasan status API, daftar endpoint, dan statistik publik |
| `GET` | `/api/health.php` | Publik | Pemeriksaan kesehatan (*health check*) server API |
| `GET` | `/api/bmkg.php` | Publik | Mengambil data gempa bumi terkini dari BMKG |
| `GET` / `POST` | `/api/alats.php` | Publik / Terlindungi | Mengambil dan mengelola daftar kebutuhan barang/alat bantuan |
| `POST` | `/api/auth.php` | Publik / Terlindungi | Aksi `register`, `login`, `logout`, dan pembaruan profil pengguna |
| `GET` | `/api/auth.php?action=check_session` | Terlindungi | Memeriksa sesi aktif (`200 OK` jika login, `401` jika belum) |
| `GET` | `/api/google_oauth.php` | Publik | Inisiasi dan callback login Google OAuth 2.0 |
| `GET` | `/api/donasi.php` | Donatur / Admin | Mengambil riwayat donasi milik donatur sendiri atau semua data (`?mode=admin`) |
| `POST` | `/api/donasi.php` | Donatur / Admin | Mengirim pengajuan donasi barang baru beserta unggah foto bukti |
| `PUT` | `/api/donasi.php` | Pemilik Data | Memperbarui pengajuan donasi milik sendiri (`WHERE id = ? AND user_id = ?`) |
| `DELETE` | `/api/donasi.php` | Pemilik Data | Membatalkan/menghapus pengajuan donasi milik sendiri |
| `POST` | `/api/verify_donation.php` | **Admin Only** | Menyetujui atau menolak donasi + memicu notifikasi email saat disetujui |
| `POST` | `/api/update_delivery.php` | **Admin Only** | Memperbarui status pengiriman/penerimaan barang donasi |
| `POST` | `/admin/update_status.php` | **Admin Only** | Pembaruan status verifikasi dari panel admin PHP |

---

## Keamanan Aplikasi

Proyek ini menerapkan beberapa lapis perlindungan keamanan aplikasi web:

- **Secure PHP Session:** Cookie sesi dikonfigurasi dengan `HttpOnly`, `SameSite=Lax`, regenerasi ID sesi saat login, dan batas waktu kedaluwarsa (`SESSION_LIFETIME`).
- **Password Hashing:** Seluruh kata sandi disimpan menggunakan algoritma `bcrypt` (`password_hash` / `password_verify`).
- **Role-Based Access Control (RBAC) & Anti-IDOR:** Pemisahan ketat hak akses antara `guest`, `donatur`, dan `admin` (`401`/`403`), serta validasi kepemilikan data pada operasi baca/ubah/hapus donatur.
- **Perlindungan CSRF & Fetch Metadata:** Validasi `csrf_token` pada aksi sensitif serta pemeriksaan header Fetch Metadata untuk mencegah permintaan lintas situs yang tidak sah.
- **Login Rate Limiting:** Membatasi percobaan login gagal berulang untuk mengurangi risiko *brute-force*.
- **Anti SQL Injection & XSS:** Seluruh query database menggunakan **PDO Prepared Statements**, dan output HTML/JSON disanitasi dengan benar.
- **Apache `.htaccess` Hardening:**
  - Memblokir akses HTTP langsung ke `.env`, `config/`, `classes/`, dan `database/`.
  - Menonaktifkan eksekusi skrip PHP pada direktori `uploads/donasi/` serta memvalidasi tipe MIME dan ukuran foto unggahan (< 5 MB).

---

## Panduan Instalasi Lokal

### Prasyarat
- [Laragon](https://laragon.org/) (Apache + MySQL/MariaDB + PHP 8.2/8.4 dengan ekstensi `pdo_mysql`)
- [Composer](https://getcomposer.org/)

### Langkah Instalasi

1. **Clone repositori** ke direktori web server Anda (misalnya `C:\laragon\www\`):
   ```bash
   git clone https://github.com/Ajiryan/proyek-semester.git
   cd "proyek-semester/proyek individu"
   ```

2. **Install dependensi PHP:**
   ```bash
   composer install
   ```

3. **Konfigurasi file environment:**
   Salin `.env.example` menjadi `.env`, lalu sesuaikan kredensial database lokal (dan konfigurasi opsional Google OAuth / SMTP Gmail jika ingin mengaktifkan fitur tersebut):
   ```bash
   cp .env.example .env
   ```

4. **Import database MySQL:**
   Buat database `db_donasi_barang` melalui phpMyAdmin / HeidiSQL / CLI, lalu jalankan skrip SQL secara berurutan:
   - `database/schema.sql`
   - `database/auth_migration.sql`
   - `database/admin_dashboard_migration.sql`

5. **Jalankan aplikasi:**
   Nyalakan Apache & MySQL di Laragon, lalu buka di browser:
   ```text
   http://localhost/proyek%20semester/proyek%20individu/
   ```
   *(Halaman root otomatis mengarahkan ke `html/dashboard.html`.)*

### Akun Uji Coba (Seeder Lokal)
> Hanya untuk pengujian di lingkungan lokal (`APP_ENV=local`). Pastikan mengganti kredensial sebelum deployment produksi.

| Peran | Email | Kata Sandi Default |
| :--- | :--- | :--- |
| **Donatur** | `donatur1@example.com` | `donatur123` |
| **Donatur** | `donatur2@example.com` | `donatur123` |
| **Admin** | `admin1@example.com` | `admin123` |

---

## Pengembang

**Aji Ryan Hikmah Albar**  
Program Studi Teknik Komputer — Universitas Borneo Tarakan
