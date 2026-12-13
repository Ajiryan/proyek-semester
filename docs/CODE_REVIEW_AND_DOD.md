# Definition of Done (DoD), Code Review, & Refactoring Evidence

**Proyek:** Platform Donasi Barang & Tanggap Bencana Kota Tarakan  
**Versi:** `v1.0.0-rc1`

---

## 1. Checklist Definition of Done (DoD) Proyek (Langkah D.1)

- [x] **Integrasi Full-Stack:** Frontend (`html/`), REST API (`api/`), OOP Repository & Middleware (`classes/`), Panel Admin (`admin/`), dan Database MySQL (`db_donasi_barang`) terintegrasi konsisten.
- [x] **Autentikasi, Otorisasi, & Keamanan:** Secure PHP Session, bcrypt, RBAC (`guest`, `donatur`, `admin`), proteksi IDOR (`FOR UPDATE` + `user_id`), CSRF token + `Sec-Fetch-Site`, login rate limiting, validasi upload foto, proteksi sesi admin anti-history/bfcache, dan Apache `.htaccess` hardening.
- [x] **Code Review & Refactoring:** Dilakukan review mandiri dan peer review berbasis checklist, perbaikan isu prioritas, serta refactor duplikasi boilerplate API ke `classes/ApiResponse.php` tanpa mengubah behavior.
- [x] **Regression & Quality Check:** 23/23 file PHP lulus `php -l` (0 error), pengujian fungsional/RBAC/keamanan Modul 14 lulus, dan skor Lighthouse Mobile (Accessibility 100, SEO 100, Performance 99 di beranda) terverifikasi.
- [x] **Dokumentasi Final Lengkap:** `README.md`, `docs/API_DOCS.md`, `docs/USER_GUIDE.md`, `docs/ERD.md`, `docs/SECURITY_TESTING_EVIDENCE.md`, `docs/FRAMEWORK_MAPPING.md`, `docs/RELEASE_NOTES.md`, `docs/REHEARSAL_DEMO_AND_GIT_VERIFICATION.md`, dan `AI_USAGE_LOG.md`.
- [x] **Fallback Demo Lokal Laragon 5:** Skrip database fallback aman `database/db_donasi_barang_fallback.sql` dan panduan konfigurasi lokal `.env.example` tersedia.
- [x] **Release Candidate Tag & Git History:** Tag `v1.0.0-rc1` dibuat pada commit stabil dengan riwayat commit individual yang jelas dan terverifikasi.

---

## 2. Bukti Code Review & Peer Review (Langkah D.2 & Latihan E.1)

### A. Temuan Self-Review & Perbaikan Prioritas pada Proyek Sendiri (Langkah D.3)

| ID Issue | Area / File | Temuan Review | Tindakan Perbaikan | Referensi Commit |
| :--- | :--- | :--- | :--- | :--- |
| **CR-01** | `api/google_oauth.php`, `api/auth.php`, `classes/DonasiRepository.php` | Celah OAuth fallback lokal, belum cek `email_verified`, logout belum wajib CSRF, dan potensi TOCTOU saat edit/hapus donasi | Tutup fallback OAuth (*fail-closed*), wajibkan `email_verified === true`, tambahkan CSRF pada logout, dan gunakan `FOR UPDATE` pada transaksi | `1867b9a` |
| **CR-02** | `README.md`, `database/*.sql`, `.env.example` | Terdapat email pribadi/hardcoded dan petunjuk sandi pada repositori | Hapus seluruh PII & tabel akun uji, ganti seluruh template `.env.example` dengan dummy generik | `9da7915`, `41019b9`, `6a61485` |
| **CR-03** | `.htaccess` | File dokumentasi `docs/` dan `*.md` masih berpotensi terbaca publik di web root | Blokir akses publik ke `docs/` dan `*.md` dengan HTTP `403`, tambahkan header HSTS | `a616e27` |
| **CR-04** | `html/admin.html`, `admin/index.php`, `html/js/admin.js` | Halaman admin berpotensi terbuka kembali dari history/bfcache atau tab baru setelah logout | Terapkan cookie *session-only*, anti-cache ketat, dan *tab gate* penuh lintas browser | `b82e279`, `273d36a`, `fd779c6` |
| **CR-05** | `api/verify_donation.php`, `api/update_delivery.php` | Duplikasi kode penulisan header JSON, cek HTTP method, ekstraksi payload JSON/`$_POST`, dan ekstraksi token CSRF | Ekstrak ke helper `classes/ApiResponse.php` tanpa mengubah status HTTP maupun format respons | Refactor Modul 15 (`v1.0.0-rc1`) |

### B. Contoh Checklist & 3 Komentar Peer Review Actionable (Latihan E.1)

> **Catatan untuk Mahasiswa:** Jika Anda melakukan review pada repositori/PR teman sejawat di GitHub, sertakan tautan PR/commit teman sejawat tersebut beserta 3 komentar actionable yang Anda tulis (format referensi di bawah siap dipakai langsung di PR GitHub).

1. **[Keamanan — Validasi Role Registrasi]:** *"Pada endpoint registrasi publik, hindari membaca field `role` langsung dari `$_POST`/`$payload` karena membuka celah privilege escalation menjadi admin. Sebaiknya hardcode nilai role menjadi `'user'`/`'pelanggan'` di sisi server sebelum query `INSERT`."*
2. **[Keamanan — Error Leakage Production]:** *"Pada blok `catch (Throwable $e)`, hindari mengembalikan `$e->getMessage()` langsung ke response JSON klien karena dapat membocorkan struktur tabel atau path server. Simpan detail error ke `error_log()` dan kirim pesan generik ke klien."*
3. **[Maintainability — Duplikasi Boilerplate API]:** *"Pengaturan header JSON, ekstraksi `php://input`, dan pengiriman response error `http_response_code()` + `json_encode()` berulang di banyak file `api/*.php`. Sebaiknya diekstrak ke satu helper function/class agar konsisten dan mudah dirawat."*

---

## 3. Bukti Refactoring Tanpa Mengubah Behavior (Latihan E.2)

- **Duplikasi Ditemukan:** File `api/verify_donation.php` dan `api/update_delivery.php` sama-sama mengulang ~25 baris boilerplate untuk:
  1. Mengatur header `Content-Type`, `X-Content-Type-Options`, dan `Cache-Control`.
  2. Memvalidasi metode `POST` dan mengembalikan `405 Method Not Allowed`.
  3. Membaca `php://input` JSON dengan fallback ke `$_POST`.
  4. Mengekstrak `csrf_token` dari payload atau header `X-CSRF-Token` dan mengembalikan `403`.
- **Hasil Refactor:** Dibuat `classes/ApiResponse.php` (`setJsonHeaders`, `requireMethod`, `getRequestPayload`, `extractCsrfToken`, `json`), lalu dipanggil di `api/verify_donation.php` (-24/+9 baris) dan `api/update_delivery.php` (-25/+8 baris).
- **Verifikasi:** `php -l` pada seluruh 23 file PHP lulus (0 error); kontrak method, status HTTP (`405`, `401`, `403`, `422`, `404`, `200`, `500`), dan skema JSON tidak berubah.
