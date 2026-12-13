# Security & Testing Evidence (Before–After Modul 13–15)

**Proyek:** Platform Donasi Barang & Tanggap Bencana Kota Tarakan  
**Versi Release Candidate:** `v1.0.0-rc1`  
**Tanggal Pembaruan:** 14 Desember 2026

---

## 1. Ringkasan Audit Keamanan (Before–After Modul 13–15)

| No | Area Keamanan | Kondisi Before (Modul 12–13) | Kondisi After (Modul 14–15) | Bukti Commit / Verifikasi |
| :-: | :--- | :--- | :--- | :--- |
| 1 | **Google OAuth & Avatar Host** | Fallback lokal OAuth belum *fail-closed*, belum memaksa `email_verified === true`, URL avatar belum dibatasi | Mewajibkan `email_verified === true`, membatasi host avatar (`*.googleusercontent.com`), fallback lokal dinonaktifkan secara default | Commit `1867b9a` (`api/google_oauth.php`) |
| 2 | **CSRF & Logout Cross-Site** | Logout dan mutasi tertentu belum seluruhnya divalidasi dengan CSRF + Fetch Metadata | Seluruh mutasi (`POST`/`PUT`/`DELETE`, termasuk `action=logout`) wajib `csrf_token` + cek `Sec-Fetch-Site: cross-site` | Commit `1867b9a` (`api/auth.php`, `api/verify_donation.php`, `api/update_delivery.php`) |
| 3 | **TOCTOU & Ownership (IDOR)** | Edit/hapus donasi berisiko *race condition* bila admin memverifikasi bersamaan | Penguncian baris transaksi (`SELECT ... FOR UPDATE`) + cek kepemilikan `WHERE id = ? AND user_id = ?` khusus status `menunggu` | Commit `1867b9a` (`classes/DonasiRepository.php`) |
| 4 | **Kebocoran PII & Kredensial** | Email pribadi, email admin hardcoded, dan petunjuk sandi sempat ada di kode/SQL/README | Seluruh PII, akun admin hardcoded, dan tabel akun uji dihapus; `.env.example` memakai dummy placeholder generik | Commit `9da7915`, `41019b9`, `6a61485` |
| 5 | **Apache `.htaccess` Hardening** | Direktori `docs/` dan file `.md` masih berpotensi diakses publik; header HSTS belum aktif | Blokir HTTP `403` pada `.env`, `config/`, `classes/`, `database/`, `vendor/`, `docs/`, `*.md`; nonaktifkan PHP di `uploads/donasi/`; tambah HSTS & `X-Content-Type-Options: nosniff` | Commit `5060677`, `a616e27` (uji `/.env` & `/config/database.php` → HTTP `403`) |
| 6 | **Proteksi Sesi Admin & Anti-Back/History** | Setelah logout, halaman admin berpotensi masih terlihat via *bfcache* / tombol *Back* atau tab baru | Diterapkan cookie *session-only*, header `Cache-Control: no-store`, deteksi *bfcache* (`pageshow`), dan *tab gate* penuh lintas browser | Commit `b82e279`, `273d36a`, `fd779c6` |
| 7 | **Kualitas & Duplikasi Kode API** | Boilerplate header JSON, payload parsing, dan CSRF diulang di endpoint verifikasi & delivery | Direfaktor ke helper terpusat `classes/ApiResponse.php` tanpa mengubah behavior eksternal | Modul 15 (`classes/ApiResponse.php`, `php -l` 23/23 PASS) |

---

## 2. Ringkasan Quality Audit Lighthouse Mobile (Before–After Modul 14)

Sumber: Pengujian Lighthouse CLI (Mode Navigation, Device Mobile, Brave Headless) dari [tugas-14-testing-audit-deployment.md](tugas-14-testing-audit-deployment.md).

| Halaman | Metrik | Before | After | Peningkatan |
| :--- | :--- | :---: | :---: | :--- |
| **`html/dashboard.html`** | Performance | 96 | **99** | `+3` (FCP `2.2s -> 1.7s`, LCP `2.2s -> 1.7s`, SI `2.7s -> 1.7s`) |
| | Accessibility | 96 | **100** | `+4` (Kontras warna lulus WCAG AA >= 4.5:1) |
| | Best Practices | 96 | **96** | Error `404 favicon.ico` teratasi |
| | SEO | 91 | **100** | `+9` (`<meta name="description">` ditambahkan) |
| **`html/login.html`** | Performance | 84 | **89** | `+5` (TBT `30ms -> 0ms`, FCP `2.0s -> 1.5s`) |
| | Accessibility | 96 | **100** | `+4` (Kontras tab & link lulus WCAG AA) |
| | Best Practices | 96 | **100** | `+4` (0 error console) |
| | SEO | 90 | **100** | `+10` |
| **`html/donasi.html`** | Performance | 73 | **74** | `+1` (FCP `3.5s -> 3.2s`, cache header `.htaccess` aktif) |
| | Accessibility | 100 | **100** | Terjaga sempurna |
| | Best Practices | 96 | **100** | `+4` (0 error console) |
| | SEO | 91 | **100** | `+9` |

Selain itu, pada commit `482fd46` dan `17e6c8c`, optimasi performa lanjutan dilakukan dengan menghapus *heavy blur*/Lenis penyebab lag, menambahkan *debounce* pada input pencarian, serta mengganti ScrollSpy menjadi `IntersectionObserver`.

---

## 3. Ringkasan Regression Check & Verifikasi Modul 15

| Jenis Pemeriksaan | Hasil | Status |
| :--- | :--- | :---: |
| **PHP Syntax Lint (`php -l`) seluruh file proyek** | 23 dari 23 file PHP (`api/`, `admin/`, `classes/`, `config/`, `index.php`) lulus tanpa error sintaks | **PASS** |
| **Fungsi Core & RBAC (Modul 14 Regression)** | Root redirect (`302 -> 200`), Login donatur (`200`), Validasi invalid (`422`), Duplikat email (`409`), Password salah (`401`), Guest -> `api/donasi.php` (`401`), Donatur -> `mode=admin` & `admin/index.php` (`403`), Logout (`200 -> 401`), SQLi login (`422`), Proteksi `/.env` & `config/database.php` (`403`) | **PASS** |
| **Guard Email Persetujuan (`EmailNotificationService`)** | Menolak kirim email untuk status `menunggu`/`ditolak` dan tidak menimbulkan error `500` bila kredensial SMTP `.env` kosong | **PASS** |
| **Refactoring Verification (`ApiResponse`)** | Endpoint `api/verify_donation.php` & `api/update_delivery.php` mempertahankan kontrak HTTP status (`405`, `401`, `403`, `422`, `404`, `200`, `500`) dan struktur JSON identik | **PASS** |
| **Verifikasi Deployment Hosting Publik** | Paket hosting belum diaktifkan; environment lokal Laragon 5 + fallback SQL `database/db_donasi_barang_fallback.sql` siap digunakan | **FALLBACK LOKAL SIAP** |
