# Rehearsal Demo Individual & Verifikasi Commit History

**Pengembang:** Aji Ryan Hikmah Albar  
**Proyek:** Platform Donasi Barang & Tanggap Bencana — Kota Tarakan  
**Repositori:** `https://github.com/Ajiryan/proyek-semester`  
**Release Candidate Tag:** `v1.0.0-rc1`

---

## 1. Skenario Rehearsal Demo Individual (Durasi Target: 7–10 Menit)

### Persiapan Sebelum Demo (Checklist)

- [ ] Laragon 5 aktif (Apache + MySQL + PHP 8.4/8.x berjalan normal).
- [ ] Database `db_donasi_barang` sudah terisi data realistis dari `database/db_donasi_barang_fallback.sql`.
- [ ] File `.env` lokal terkonfigurasi (`APP_ENV=local`) dan URL `http://localhost/proyek%20semester/` terbuka normal.
- [ ] Siapkan 1 foto bukti barang (< 5 MB, format JPG/PNG) untuk demo unggah donasi.
- [ ] Buka 2 profil/jendela browser (mis. jendela normal untuk **Donatur**, jendela Incognito untuk **Admin**) agar transisi role lancar tanpa bentrok sesi.

### Alur Demo Bertahap

| Tahap | Durasi | Skenario & Hal yang Ditunjukkan | Bukti / Hasil yang Diharapkan |
| :--- | :---: | :--- | :--- |
| **1. Pembukaan & Konteks** | 1 mnt | Perkenalkan masalah koordinasi donasi logistik bencana di Kota Tarakan dan arsitektur full-stack (`HTML/CSS/JS + PHP PDO + MySQL`). | Audiens memahami konteks pesisir/perbatasan & nilai solusi. |
| **2. Beranda Publik (`dashboard.html`)** | 1 mnt | Tunjukkan redirect otomatis dari root `/`, data gempa *real-time* dari proxy `api/bmkg.php`, daftar berita kebencanaan, dan statistik publik. | Halaman tampil responsif, data gempa & statistik termuat tanpa error console. |
| **3. Autentikasi & RBAC (`login.html`)** | 1,5 mnt | Coba akses `api/donasi.php` tanpa login (`401`), lalu daftar/login sebagai **Donatur** (`donatur1@example.com`). Tunjukkan bahwa donatur ditolak (`403`) saat mencoba mengakses panel admin. | Sesi cookie aman terbentuk, pemisahan role `guest`/`donatur`/`admin` terbukti. |
| **4. Pengajuan & Riwayat Donasi (`donasi.html`)** | 2 mnt | Ajukan donasi barang realistis (mis. *Selimut & Paket Sembako* ke *Posko 1: Mako BPBD Kota Tarakan*), unggah foto bukti, dan tunjukkan pop-up sukses horizontal + kemunculan di tabel riwayat berstatus `menunggu`. Demo edit singkat pada data `menunggu`. | Data masuk ke tabel `donasi` & `detail_donasi`, foto tersimpan di `uploads/donasi/`, validasi berjalan. |
| **5. Verifikasi Admin (`admin.html`)** | 2 mnt | Di jendela Incognito, login sebagai **Admin**, lihat pengajuan baru dari donatur tadi, klik **Setujui** disertai catatan verifikasi, lalu tunjukkan status berubah menjadi `disetujui` (dan pemicu notifikasi email SMTP). | Status berubah *real-time*, statistik bertambah, riwayat donatur ikut terbarui. |
| **6. Keamanan & Logout Aman** | 1 mnt | Klik **Logout** di panel admin lalu tekan tombol **Back** browser untuk membuktikan proteksi anti-cache/anti-history. Tunjukkan blokir `403` saat mengakses `/.env` atau `/config/database.php`. | Sesi hancur penuh, halaman admin tidak bisa dibuka lewat tombol *Back*, file sensitif terlindungi. |
| **7. Penutup & Refleksi Teknis** | 1 mnt | Tunjukkan ringkasan `README.md`, `API_DOCS.md`, tag `v1.0.0-rc1`, dan kesiapan fallback lokal Laragon 5. | Seluruh bukti OBE Modul 15 terverifikasi. |

### Rencana Fallback Bila Internet / API Eksternal Gagal

- Aplikasi berjalan 100% lokal di Laragon 5 (`http://localhost/proyek%20semester/`) dengan dataset `database/db_donasi_barang_fallback.sql`.
- `api/bmkg.php` menggunakan cache lokal sementara jika server BMKG tidak dapat dijangkau.
- `EmailNotificationService` gagal secara aman (*graceful fallback*) tanpa memunculkan HTTP `500` bila koneksi internet/SMTP mati.

---

## 2. Verifikasi Commit History Individual

Berdasarkan pemeriksaan langsung pada repositori Git lokal (`git log` dan `git shortlog -sn`), seluruh pengembangan proyek dilakukan secara bertahap dan konsisten sejak awal semester:

- **Rentang Pengembangan:** `1 September 2026` s.d. `14 Desember 2026`
- **Jumlah Total Commit:** `47` commit inkremental (`46` atas nama *Aji Ryan Hikmah Albar*, `1` atas nama *Aji awas ombak*) mencakup:
  - **Minggu 1–4 (`Sep 2026`):** Setup repositori, `README.md`, HTML5 semantik, CSS responsif & aksesibel, modul JS `donasiService`, filter status & Web Storage (`b7d1638` – `6df9f51`).
  - **Minggu 5–8 (`Okt 2026`):** Validasi form, REST API awal, inisialisasi backend PHP, `health.php`, `alats.php`, Composer & `.env` (`03cd388` – `46c65e6`).
  - **Minggu 9–14 (`Des 2026`):** Skema DB & migrasi, OOP Repository & Middleware, seluruh endpoint REST API, panel admin, hardening keamanan OWASP & `.htaccess`, optimasi performa & audit Lighthouse (`5060677` – `a616e27`).
  - **Minggu 15 (`10–14 Des 2026`):** Penyempurnaan UX & proteksi sesi admin lintas browser (`8549ce4` – `fd779c6`), refactoring `ApiResponse`, dokumentasi final lengkap, dan tagging `v1.0.0-rc1`.
- **Verifikasi Penulis (Author):** Kontribusi konsisten atas nama **Aji Ryan Hikmah Albar** (`git log --author="Aji"`).

### Perintah Verifikasi Git yang Dapat Ditunjukkan Saat Evaluasi

```powershell
git shortlog -sn
git log --oneline -n 20
git tag -l -n9
git show v1.0.0-rc1 --stat
```
