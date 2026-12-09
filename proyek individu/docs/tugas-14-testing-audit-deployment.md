# Laporan Tugas 14: Testing, Quality Audit, dan Deployment

**Proyek:** Platform Donasi Barang & Tanggap Bencana Kota Tarakan  
**Teknologi:** HTML5, CSS3, Vanilla JavaScript (Fetch API), PHP 8.x (PDO + `vlucas/phpdotenv`), MySQL/MariaDB (`db_donasi_barang`), Apache (Laragon)  
**Target Deployment:** Hostinger (hPanel)  
**Versi Rilis:** `v1.4.0-qa`  
**Tanggal Penyusunan:** 8 Desember 2026  

---

## 1. Test Plan

### 1.1 Ruang Lingkup Pengujian (Scope)
* **In-Scope:**
  * Halaman publik (`html/dashboard.html`): redirect root, info gempa BMKG, berita bencana, navigasi.
  * Autentikasi (`html/login.html`, `api/auth.php`): registrasi donatur, login (`donatur` & `admin`), validasi sesi, logout.
  * Pengajuan & riwayat donasi (`html/donasi.html`, `api/donasi.php`): input donasi, unggah foto (< 5 MB, tipe gambar), pop-up sukses horizontal, edit/hapus milik sendiri.
  * Panel admin (`admin/index.php`, `html/admin.html`, `api/verify_donation.php`, `api/update_delivery.php`, `admin/update_status.php`): monitoring donasi, verifikasi (`disetujui`/`ditolak`), dan notifikasi Gmail khusus saat `disetujui`.
  * Hak akses (RBAC), keamanan dasar (XSS, SQL Injection, CSRF, proteksi `.htaccess`), dan responsivitas UI (Mobile, Tablet, Desktop).
* **Out-of-Scope:**
  * Load/stress testing berskala besar.
  * Login Google OAuth (opsional).

### 1.2 Lingkungan Uji (Test Environment)
| Komponen | Spesifikasi |
| :--- | :--- |
| Sistem Operasi | Windows |
| Web Server Lokal | Laragon (Apache) |
| Backend & Database | PHP 8.x (PDO) & MySQL/MariaDB (`db_donasi_barang`) |
| URL Uji Lokal | `http://localhost/proyek%20semester/proyek%20individu/` |
| Browser & Audit Tool | Brave Browser (DevTools + Lighthouse CLI Mobile) |
| Target Hosting | Hostinger (hPanel) — *belum dibeli / belum di-deploy* |

---

## 2. Tabel Test Case & Hasil Pelaksanaan Testing

> **Keterangan:** Hasil di bawah ini hanya menggunakan data pengujian nyata. Skenario yang belum dijalankan langsung ditandai `[BELUM DIUJI]`.

| ID | Kategori | Fitur | Data Uji | Hasil Diharapkan | Hasil Aktual | Status | Prioritas |
| :--- | :--- | :--- | :--- | :--- | :--- | :---: | :---: |
| **TC-01** | Normal | Beranda Publik & Redirect Root | Publik (tanpa login) | Root redirect ke `html/dashboard.html` (`200 OK`) | Root mengembalikan HTTP `302` → `html/dashboard.html`, halaman muat `200 OK` | **PASS** | Tinggi |
| **TC-02** | Normal | Registrasi Donatur Baru | Email baru valid, password ≥ 8 karakter | HTTP `201`, akun tersimpan sebagai `donatur` | `[BELUM DIUJI]` *(uji manual UI)* | `[BELUM DIUJI]` | Tinggi |
| **TC-03** | Normal | Login Donatur | `donatur1@example.com` / `donatur123` | Login berhasil (`200 OK`), sesi `donatur` terbentuk | HTTP `200 OK`, `role=donatur`, sesi cookie terbentuk | **PASS** | Tinggi |
| **TC-04** | Normal | Input Donasi + Upload Foto | Barang valid + foto JPG/PNG < 5 MB | Tersimpan dengan status `menunggu`, muncul pop-up horizontal | `[BELUM DIUJI]` *(uji manual UI)* | `[BELUM DIUJI]` | Tinggi |
| **TC-05** | Normal | Edit & Hapus Donasi Sendiri | Ubah jumlah donasi lalu hapus data uji | Data terbarui lalu terhapus dari DB & riwayat | `[BELUM DIUJI]` *(uji manual UI)* | `[BELUM DIUJI]` | Tinggi |
| **TC-06** | Normal | Login Admin & Verifikasi Donasi | Akun admin aktif, ubah status ke `disetujui` | Login admin berhasil, status berubah & Gmail bukti terkirim | `admin1@example.com` / `admin123` mengembalikan `401` pada DB lokal *(password DB lokal berbeda dari seeder)*; verifikasi admin `[BELUM DIUJI]` | `[BELUM DIUJI]` | Tinggi |
| **TC-07** | Normal | Logout Pengguna | Sesi login donatur aktif | Sesi dihapus, `check_session` mengembalikan `401` | Logout HTTP `200 OK`; `check_session` setelah logout mengembalikan HTTP `401` | **PASS** | Tinggi |
| **TC-08** | Invalid | Registrasi Input Invalid | Nama `A`, email `bukan-email`, password `12345` | Ditolak HTTP `422` dengan pesan validasi | HTTP `422`: pesan validasi nama, email, dan panjang sandi tampil lengkap | **PASS** | Tinggi |
| **TC-09** | Invalid | Registrasi Email Duplikat | `donatur1@example.com` | Ditolak HTTP `409 Conflict` | HTTP `409`: *"Alamat email sudah terdaftar..."* | **PASS** | Sedang |
| **TC-10** | Invalid | Login Password Salah | `donatur1@example.com` / `salahbanget` | Ditolak HTTP `401` tanpa bocor detail akun | HTTP `401`: *"Email atau kata sandi tidak valid."* | **PASS** | Tinggi |
| **TC-11** | Invalid | Input Donasi Kosong / File Non-Gambar | Field wajib kosong; file `.txt` atau > 5 MB | Ditolak validasi, file tidak tersimpan | `[BELUM DIUJI]` *(uji manual UI)* | `[BELUM DIUJI]` | Tinggi |
| **TC-12** | RBAC | Guest Akses Endpoint/Halaman Terlindungi | Tanpa sesi login | `api/donasi.php` `401`, `admin/index.php` redirect login | `api/donasi.php` HTTP `401`; `admin/index.php` HTTP `302` → `login.php?error=unauthorized` | **PASS** | Tinggi |
| **TC-13** | RBAC | Donatur Akses Area/API Admin | Sesi `donatur` (`donatur1@example.com`) | Ditolak HTTP `403 Forbidden` | `api/donasi.php?mode=admin` HTTP `403`; `admin/index.php` HTTP `403` | **PASS** | Tinggi |
| **TC-14** | RBAC | Proteksi Kepemilikan Data (IDOR) | Donatur 1 coba akses/hapus ID donasi user lain | Ditolak server, hanya tampil data milik sendiri | `[BELUM DIUJI]` *(butuh ID donasi lintas user)* | `[BELUM DIUJI]` | Tinggi |
| **TC-15** | Keamanan | Uji XSS pada Input Teks | `<script>alert('XSS')</script>` | Script tidak dieksekusi, tampil sebagai teks aman | `[BELUM DIUJI]` *(uji manual UI)* | `[BELUM DIUJI]` | Tinggi |
| **TC-16** | Keamanan | Uji SQL Injection pada Login | `' OR '1'='1' -- ` / `123` | Login gagal normal, tidak ada error SQL | Ditolak HTTP `422` (*Format alamat email tidak valid*) | **PASS** | Tinggi |
| **TC-17** | Keamanan | Proteksi File Sensitif (`.htaccess`) | Akses `/.env` & `/config/database.php` | Diblokir HTTP `403 Forbidden` | `/.env` HTTP `403`; `/config/database.php` HTTP `403` | **PASS** | Tinggi |
| **TC-18** | Keamanan | Proteksi CSRF Verifikasi Admin | POST `api/verify_donation.php` tanpa `csrf_token` | Ditolak HTTP `403` token CSRF tidak valid | `[BELUM DIUJI]` *(menunggu kredensial admin aktif DB lokal)* | `[BELUM DIUJI]` | Tinggi |
| **TC-19** | Responsif | Tampilan Mobile (`375px` / `390px`) | 4 halaman utama di DevTools Mobile | Tidak ada horizontal scroll, tombol & pop-up rapi | `[BELUM DIUJI]` *(uji visual manual di Brave)* | `[BELUM DIUJI]` | Sedang |
| **TC-20** | Responsif | Tampilan Tablet & Desktop (`768px` & `1280px`) | 4 halaman utama di DevTools Tablet/Desktop | Grid & tabel proporsional tanpa tumpang tindih | `[BELUM DIUJI]` *(uji visual manual di Brave)* | `[BELUM DIUJI]` | Rendah |

---

## 3. Hasil Audit Accessibility & Performance (Before vs After)

Audit dijalankan pada server lokal menggunakan **Lighthouse CLI (Mode Navigation, Device Mobile, Brave Headless)**.

| Halaman | Kategori / Metrik | Before | After | Perubahan |
| :--- | :--- | :---: | :---: | :--- |
| **`html/dashboard.html`** | Performance | 96 | **99** | **+3** (FCP `2.2s → 1.7s`, LCP `2.2s → 1.7s`, SI `2.7s → 1.7s`) |
| | Accessibility | 96 | **100** | **+4** (Kontras warna 100% lulus WCAG AA) |
| | Best Practices | 96 | **96** | Error `404 favicon` teratasi *(tersisa `401` normal dari `check_session` publik)* |
| | SEO | 91 | **100** | **+9** (`<meta name="description">` ditambahkan) |
| **`html/login.html`** | Performance | 84 | **89** | **+5** (FCP `2.0s → 1.5s`, LCP `4.2s → 3.8s`, TBT `30ms → 0ms`, SI `2.3s → 1.5s`) |
| | Accessibility | 96 | **100** | **+4** (Kontras warna 100% lulus WCAG AA) |
| | Best Practices | 96 | **100** | **+4** (0 error di console) |
| | SEO | 90 | **100** | **+10** |
| **`html/donasi.html`** *(login donatur)* | Performance | 73 | **74** | **+1** (FCP `3.5s → 3.2s`, SI `3.5s → 3.2s`; LCP `5.2s` karena gambar background & CSS eksternal) |
| | Accessibility | 100 | **100** | Terjaga sempurna |
| | Best Practices | 96 | **100** | **+4** (0 error di console) |
| | SEO | 91 | **100** | **+9** |
| **`html/admin.html`** *(terautentikasi)* | Lighthouse Mobile | `[BELUM DIUJI]` | `[BELUM DIUJI]` | Memerlukan sesi login admin aktif |
| **WAVE Extension** *(4 halaman)* | Errors / Contrast / Alerts | `[BELUM DIUJI]` | `[BELUM DIUJI]` | Memerlukan ekstensi WAVE di Brave |

---

## 4. Catatan Perbaikan & Uji Regresi

### 4.1 Daftar Perbaikan Berdasarkan Prioritas
1. **[Tinggi — Performance]** Menambahkan aturan `mod_expires`, `Cache-Control: public, max-age=2592000`, dan kompresi `mod_deflate` (GZIP) pada `.htaccess`, serta mengubah pemuatan Google Fonts menjadi non-render-blocking (`rel="preload" as="style"` + `onload` + `<noscript>`) pada 4 halaman HTML.
2. **[Tinggi — Accessibility]** Memperbaiki kontras warna WCAG AA (≥ 4.5:1) dengan mengganti emerald primer `#059669` (3.76:1) menjadi `#047857` (5.48:1) dan teks tab `#64748b` (4.34:1) menjadi `#475569` (6.8:1) di `html/css/dashboard.css`, `html/css/login.css`, dan `html/css/navbar.css`.
3. **[Sedang — Best Practices & SEO]** Menambahkan inline SVG `favicon` (menghilangkan error `404 favicon.ico`) dan tag `<meta name="description">` unik pada `dashboard.html`, `login.html`, `donasi.html`, dan `admin.html`.
4. **[Sedang — UX & Alur Bisnis Donasi]**
   * Merombak pop-up sukses donasi (`html/donasi.html` & `html/css/donasi.css`) menjadi **layout horizontal 2 kolom** (kiri: ikon centang + *"Terima kasih telah berdonasi"*, kanan: status pengajuan & info email) dengan fallback responsif 1 kolom pada layar `≤ 720px`, serta mengganti ikon dan kartu info email yang sebelumnya rusak/berwarna merah error.
   * Membuat `classes/EmailNotificationService.php` (SMTP Gmail TLS/SSL via `.env`) dan menghubungkannya ke `api/verify_donation.php`, `api/update_delivery.php`, dan `admin/update_status.php` sehingga email bukti persetujuan **hanya terkirim saat admin menyetujui donasi (`status === 'disetujui'`)**.

### 4.2 Hasil Regression Check
* Header `Cache-Control: public, max-age=2592000` dan `X-Content-Type-Options: nosniff` terverifikasi aktif.
* Proteksi `/.env` (`403`), login donatur (`200`), `GET api/donasi.php` (`200`), blokir RBAC donatur ke `mode=admin` (`403`), dan logout (`200`) seluruhnya **PASS**.
* Guard `EmailNotificationService::sendApprovalEmail()` terverifikasi menolak pengiriman untuk status `menunggu` dan `ditolak`, serta tidak menyebabkan error 500 bila kredensial SMTP `.env` belum diisi.
* Pemeriksaan syntax `php -l` pada seluruh file PHP baru/diubah lulus tanpa error.

---

## 5. Catatan Deployment

| Atribut | Keterangan |
| :--- | :--- |
| **Platform Target** | Hostinger (hPanel — PHP 8.2/8.4 + MySQL) |
| **URL Staging / Production** | `[BELUM DI-DEPLOY]` |
| **Tanggal Deployment** | `[BELUM DI-DEPLOY]` |
| **Versi Aplikasi** | `v1.4.0-qa` |
| **Status HTTPS / SSL** | `[BELUM DI-DEPLOY]` *(rencana: Auto SSL Let's Encrypt + Force HTTPS di Hostinger hPanel)* |
| **Keamanan Kredensial** | Menggunakan file `.env` di server (`chmod 600/640`), `APP_ENV=production`, `ALLOW_DEMO_ADMIN=false`, diblokir publik oleh `.htaccess` |
| **Strategi Backup** | Backup otomatis Hostinger hPanel + export manual `.sql` & arsip `public_html` sebelum rilis baru |
| **Kendala Saat Ini** | Paket hosting Hostinger belum dibeli, sehingga proses upload ke server publik dan verifikasi URL live belum dilakukan. |

### Checklist Verifikasi Pasca-Deploy
* [ ] Akses URL publik HTTPS aktif & redirect ke `html/dashboard.html` — `[BELUM DIUJI]`
* [ ] Endpoint `/api/health.php` mengembalikan HTTP `200` `{"status":"ok"}` — `[BELUM DIUJI]`
* [ ] Akses langsung `/.env` dan `/config/database.php` diblokir HTTP `403` — `[BELUM DIUJI]`
* [ ] Alur Register, Login, Input Donasi + Upload Foto, Verifikasi Admin, & Kirim Email Persetujuan berjalan normal — `[BELUM DIUJI]`
* [ ] Tampilan responsif & bebas *mixed-content warning* di HP asli — `[BELUM DIUJI]`

---

## 6. Tabel Bukti Before–After (Tempat Screenshot)

| No | Area / Halaman | Bukti Before (Screenshot) | Bukti After (Screenshot) | Ringkasan Perubahan |
| :---: | :--- | :--- | :--- | :--- |
| 1 | Lighthouse Mobile — `dashboard.html` | `[Tempel Screenshot Before: Perf 96, A11y 96, BP 96, SEO 91]` | `[Tempel Screenshot After: Perf 99, A11y 100, BP 96, SEO 100]` | Kontras warna lulus WCAG AA, preload font, meta description, favicon |
| 2 | Lighthouse Mobile — `login.html` | `[Tempel Screenshot Before: Perf 84, A11y 96, BP 96, SEO 90]` | `[Tempel Screenshot After: Perf 89, A11y 100, BP 100, SEO 100]` | Kontras tab & link lulus WCAG AA, 0 console error, FCP & LCP membaik |
| 3 | Lighthouse Mobile — `donasi.html` | `[Tempel Screenshot Before: Perf 73, A11y 100, BP 96, SEO 91]` | `[Tempel Screenshot After: Perf 74, A11y 100, BP 100, SEO 100]` | Cache header `.htaccess` aktif, 0 console error, SEO 100 |
| 4 | Pop-up Sukses Donasi (`donasi.html`) | `[Tempel Screenshot Before: Layout vertikal & ikon email merah rusak]` | `[Tempel Screenshot After: Layout horizontal 2 kolom & kartu info bersih]` | Kiri: centang + terima kasih; Kanan: status pengajuan + info email persetujuan admin |
| 5 | WAVE Accessibility Check | `[Tempel Screenshot WAVE Before / BELUM DIUJI]` | `[Tempel Screenshot WAVE After / BELUM DIUJI]` | Menunggu pengambilan screenshot ekstensi WAVE di Brave |
| 6 | Verifikasi Deployment Publik (Hostinger) | `[Tidak ada / masih localhost]` | `[Tempel Screenshot URL HTTPS Hostinger setelah deploy]` | `[BELUM DI-DEPLOY]` |
