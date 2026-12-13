# Release Notes — Minggu 9 s.d. Minggu 15 (`v1.0.0-rc1`)

**Proyek:** Platform Donasi Barang & Tanggap Bencana — Kota Tarakan  
**Tag Release Candidate:** `v1.0.0-rc1`  
**Tanggal Rilis RC:** 14 Desember 2026

---

## Ringkasan Rilis `v1.0.0-rc1`

Rilis kandidat pertama (`v1.0.0-rc1`) menandai kesiapan penuh aplikasi **Platform Donasi Barang & Tanggap Bencana Kota Tarakan** secara *end-to-end* mulai dari beranda informasi kebencanaan (BMKG), autentikasi & otorisasi berbasis role, pengelolaan donasi barang dengan unggah foto bukti, panel verifikasi administrator beserta notifikasi email otomatis, audit keamanan & performa, hingga dokumentasi final lengkap.

---

## Perubahan Per Tahap (Minggu 9 – Minggu 15)

### Minggu 9–10 — Fondasi Backend PHP 8.x, Composer, & REST API Awal

- Inisialisasi struktur backend PHP (`api/health.php`, `api/alats.php`), validasi payload JSON, serta setup Composer (`vlucas/phpdotenv`) dan konfigurasi `.env` (`8ad0943`, `91cd2e6`, `b09ad8c`, `46c65e6`).

### Minggu 11 — Skema Database Relasional & Layer Repository OOP

- Perancangan database MySQL `db_donasi_barang` (`users`, `posko`, `donasi`, `detail_donasi`) dengan integritas foreign key (`database/schema.sql`, `4c9348b`).
- Implementasi koneksi PDO terpusat (`config/database.php`) serta layer OOP (`DonasiRepository`, `UserRepository`, `KebutuhanRepository`, `AdminLogRepository`, `f159f97`).

### Minggu 12 — Autentikasi, Otorisasi (RBAC), & Panel Admin

- Implementasi sistem autentikasi sesi aman (`HttpOnly`, `SameSite=Lax`, bcrypt, session regeneration) dan RBAC (`guest`, `donatur`, `admin`) pada `classes/AuthMiddleware.php` & `api/auth.php` (`45ab5be`).
- Integrasi opsional Google OAuth 2.0 (`api/google_oauth.php`), proxy gempa BMKG (`api/bmkg.php`), CRUD donasi dengan upload foto bukti (`api/donasi.php`), serta panel admin (`admin/` & `html/admin.html`, `dda5263`, `a959fa3`).

### Minggu 13 — Security Hardening & Mitigasi Kerentanan

- Menambal celah OAuth fallback (*fail-closed*), mewajibkan `email_verified === true`, membatasi host avatar, menambahkan CSRF pada logout, mitigasi TOCTOU dengan `FOR UPDATE`, serta membersihkan PII & kredensial hardcoded (`1867b9a`, `9da7915`, `41019b9`, `6a61485`).
- Apache `.htaccess` hardening: memblokir akses publik ke `.env`, `config/`, `classes/`, `database/`, `vendor/`, `docs/`, `*.md`, menonaktifkan PHP di `uploads/donasi/`, dan menambahkan header HSTS (`5060677`, `a616e27`).

### Minggu 14 — Testing, Quality Audit, Optimasi Performa, & Persiapan Deployment

- Penyusunan Test Plan, eksekusi pengujian fungsional/RBAC/keamanan, dan audit Lighthouse Mobile before-after (`docs/tugas-14-testing-audit-deployment.md`, `7f8e654`).
- Integrasi notifikasi email persetujuan otomatis via SMTP (`EmailNotificationService`) dan perbaikan pop-up sukses donasi horizontal.
- Optimasi performa frontend: perbaikan kontras WCAG AA (Accessibility 100), SEO 100, menghapus blur/Lenis berat, debounce input, dan migrasi ScrollSpy ke `IntersectionObserver` (`482fd46`, `17e6c8c`).
- Pemindahan struktur proyek ke root direktori untuk kesiapan deployment (`22558af`).

### Minggu 15 — Finalisasi Release Candidate (`v1.0.0-rc1`), Code Review, Refactoring, & Dokumentasi Final

- Penyempurnaan UX & keamanan panel admin: sidebar collapsible, tombol hapus riwayat donasi dengan modal konfirmasi kustom, logout langsung, serta proteksi anti-cache/anti-history/bfcache & *tab gate* lintas browser (`8549ce4` s.d. `fd779c6`).
- Refactoring duplikasi boilerplate JSON/header/payload/CSRF pada `api/verify_donation.php` dan `api/update_delivery.php` ke helper terpusat `classes/ApiResponse.php`.
- Penyediaan database fallback aman `database/db_donasi_barang_fallback.sql` untuk demo lokal Laragon 5.
- Penyusunan dokumentasi final lengkap (`README.md`, `docs/API_DOCS.md`, `docs/USER_GUIDE.md`, `docs/ERD.md`, `docs/SECURITY_TESTING_EVIDENCE.md`, `docs/CODE_REVIEW_AND_DOD.md`, `docs/FRAMEWORK_MAPPING.md`, `docs/REHEARSAL_DEMO_AND_GIT_VERIFICATION.md`, dan `AI_USAGE_LOG.md`).
