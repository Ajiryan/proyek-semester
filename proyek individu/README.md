# Platform Donasi & Tanggap Bencana - Back-End & Front-End

Proyek ini merupakan implementasi Back-End REST API dan Front-End Terintegrasi untuk sistem Pengelolaan Donasi & Tanggap Bencana Kota Tarakan.

---

## Persyaratan Lingkungan (Environment)
*   **Server Lokal:** [Laragon](https://laragon.org/)
*   **Web Server:** Apache
*   **Database:** MySQL / MariaDB (Database: `db_donasi_barang`)
*   **PHP:** Versi 8.2 / 8.4 (PDO Extension Aktif)
*   **Frontend:** HTML5, CSS3, Vanilla JavaScript (ES6+ Fetch API)
*   **Keamanan & Autentikasi:** PHP Secure Session (`HttpOnly`, `SameSite=Lax`, Session Regeneration & Expiration), Password Hashing (`bcrypt`), RBAC (`donatur` & `admin`), CSRF Token + Fetch Metadata Isolation, Login Rate Limiting, serta Hardening Apache `.htaccess`.

---

## Struktur Halaman Utama (`html/`)
1. **`html/dashboard.html`**: Beranda publik yang menampilkan peringatan dini gempa bumi *real-time* dari BMKG, berita bencana nasional, serta panduan berdonasi.
2. **`html/donasi.html`**: Formulir pengajuan donasi barang bantuan ke posko resmi Kota Tarakan dengan penyimpanan draft otomatis dan pengiriman ke REST API.
3. **`html/login.html`**: Portal autentikasi pengguna (Login & Pendaftaran Donatur) yang terhubung ke backend PHP MySQL PDO (`api/auth.php`).
4. **`html/admin.html` & `admin/index.php`**: Panel pemantauan & verifikasi administrator dengan proteksi sesi PHP (`$_SESSION['user_id']` & `role === 'admin'`) untuk menyetujui atau menolak pengajuan donasi.

---

## Endpoint REST API (`api/`)
* **`POST /api/auth.php`**: Autentikasi `login`, `register` (khusus peran `donatur`), `logout`, dan pembaruan profil.
* **`GET /api/auth.php?action=check_session`**: Pemeriksaan sesi login aktif (`401` jika belum login).
* **`GET /api/donasi.php`**: Protected route untuk mengambil riwayat donasi milik `donatur` sendiri (`WHERE user_id = ?`) atau seluruh data pemantauan bagi `admin` (`?mode=admin`).
* **`POST /api/donasi.php`**: Protected route untuk menyimpan pengajuan donasi baru (status awal `menunggu`).
* **`PUT` / `DELETE /api/donasi.php`**: Protected route dengan pengecekan kepemilikan (`WHERE id = ? AND user_id = ?`) bagi `donatur`.
* **`POST /api/verify_donation.php`** & **`POST /admin/update_status.php`**: Memverifikasi pengajuan donasi (`disetujui` / `ditolak`) khusus Administrator (`403` bagi `donatur`).
* **`GET /api/health.php`**: Pemeriksaan status kesehatan server API publik.

---

## Dokumentasi Keamanan Proyek
* **Tugas 12 (Authentication & Authorization):** **[docs/tugas-12-auth.md](docs/tugas-12-auth.md)** — Arsitektur autentikasi MySQL, skema tabel `users`, matriks RBAC (`donatur` vs `admin`), akun demo, serta laporan pengujian skenario akses.
* **Tugas 13 (Security Review & Remediation):** **[docs/tugas-13-security.md](docs/tugas-13-security.md)** — Audit menyeluruh OWASP Top 10:2025, audit dependensi/supply chain, bukti *Before* & *After* 4 temuan keamanan nyata, serta matriks hasil *retest* dan uji regresi.

---
*Dikelola oleh Aji Ryan Hikmah Albar - Program Studi Teknik Komputer, Universitas Borneo Tarakan*
