# Panduan Pengguna (User Guide)

**Aplikasi:** Platform Donasi Barang & Tanggap Bencana — Kota Tarakan  
**Versi:** `v1.0.0-rc1`

---

## 1. Peran Pengguna

| Role | Hak Akses Utama | Halaman Utama |
| :--- | :--- | :--- |
| **Publik (`guest`)** | Melihat peringatan dini gempa BMKG, berita bencana, panduan penyerahan donasi, dan statistik publik | `html/dashboard.html` |
| **Donatur (`donatur`)** | Registrasi/login, mengajukan donasi barang + unggah foto bukti, melihat riwayat, mengedit/membatalkan donasi miliknya yang masih berstatus `menunggu`, dan mengubah profil | `html/login.html`, `html/donasi.html` |
| **Administrator (`admin`)** | Memantau seluruh donasi masuk, menyaring berdasarkan status/pencarian, menyetujui (`disetujui`) atau menolak (`ditolak`) donasi dengan catatan, mengirim email bukti persetujuan otomatis, serta menghapus riwayat donasi | `html/admin.html`, `admin/index.php` |

---

## 2. Alur Penggunaan Aplikasi

### A. Pengguna Publik (Tanpa Login)

1. Buka alamat aplikasi (root `/` otomatis diarahkan ke `html/dashboard.html`).
2. Pantau informasi gempa bumi *real-time* dari BMKG pada panel peringatan dini (klik tombol segarkan jika ingin memuat ulang data terbaru).
3. Baca daftar berita kebencanaan serta panduan lokasi posko resmi penerima bantuan di Kota Tarakan.
4. Klik tombol **Masuk / Donasi** pada bilah navigasi untuk mulai berdonasi.

### B. Donatur (Mengajukan & Mengelola Donasi)

1. **Registrasi / Login (`html/login.html`):**
   - Pilih tab **Daftar** untuk membuat akun baru (nama lengkap, email valid, kata sandi minimal 8 karakter, alamat). Peran otomatis ditetapkan sebagai `donatur`.
   - Atau masuk dengan akun terdaftar pada tab **Masuk** (atau tombol **Masuk dengan Google** jika Google OAuth aktif di `.env`).
2. **Pengajuan Donasi Barang (`html/donasi.html`):**
   - Lengkapi data pengirim, pilih **Posko Tujuan Resmi Kota Tarakan**, tentukan estimasi tanggal pengiriman, isi nama barang, jumlah, satuan, dan spesifikasi.
   - Unggah foto bukti kondisi barang (format JPG/PNG/WebP/GIF, ukuran maksimal 5 MB).
   - Klik **Kirim Pengajuan Donasi**. Pop-up konfirmasi horizontal akan muncul menandakan pengajuan berhasil tersimpan dengan status `menunggu`.
3. **Riwayat & Kontrol Pengajuan:**
   - Lihat daftar donasi milik Anda sendiri di bagian riwayat.
   - Selama status masih `menunggu`, Anda dapat **mengubah** atau **membatalkan** pengajuan tersebut. Setelah diverifikasi admin (`disetujui` atau `ditolak`), data terkunci demi integritas audit.

### C. Administrator (Verifikasi & Monitoring Logistik)

1. **Login Admin:** Masuk melalui `html/login.html` atau `admin/login.php` menggunakan akun ber-role `admin`.
2. **Monitoring Donasi (`html/admin.html` / `admin/index.php`):**
   - Lihat ringkasan statistik donasi dan kartu/daftar pengajuan masuk lengkap dengan foto bukti barang.
   - Gunakan filter status (`semua`, `menunggu`, `disetujui`, `ditolak`) atau kolom pencarian untuk menemukan transaksi tertentu.
3. **Verifikasi Pengajuan:**
   - Pilih tombol **Setujui** atau **Tolak**, tambahkan catatan verifikasi (misalnya kondisi kemasan atau instruksi pengantaran).
   - Saat status diubah menjadi `disetujui`, sistem otomatis memicu pengiriman email bukti persetujuan ke email donatur (jika SMTP Gmail dikonfigurasi di `.env`).
4. **Hapus Riwayat & Logout Aman:**
   - Klik ikon hapus lalu konfirmasi **YES** pada modal untuk menghapus riwayat donasi uji/usang.
   - Klik **Logout** di sidebar untuk langsung mengakhiri sesi secara penuh. Halaman admin dilindungi *anti-cache* dan *tab gate* sehingga tidak dapat dibuka kembali melalui tombol *Back* atau history browser setelah logout.

---

## 3. Panduan Fallback Demo Lokal (Laragon 5 + PHP 8.4)

Jika jaringan internet atau server hosting/API eksternal mengalami gangguan saat presentasi/demo, gunakan mode fallback lokal berikut:

1. Jalankan **Laragon 5** dan pastikan layanan **Apache** serta **MySQL** aktif (PHP 8.4 aktif di Laragon).
2. Pastikan direktori proyek berada di `C:\laragon\www\proyek semester` (atau `C:\laragon\www\pemweb-obe`).
3. Salin `.env.example` menjadi `.env` lalu atur koneksi database lokal:
   - `DB_HOST=127.0.0.1`
   - `DB_NAME=db_donasi_barang`
   - `APP_ENV=local`
4. Import file fallback aman `database/db_donasi_barang_fallback.sql` ke MySQL (via phpMyAdmin / HeidiSQL / CLI) agar tersedia 3 posko resmi dan 4 transaksi donasi contoh.
5. Buka `http://localhost/proyek%20semester/` di browser.
6. *Catatan fallback BMKG:* Bila internet mati total, `api/bmkg.php` secara otomatis mengembalikan data cache terakhir jika tersedia, atau menampilkan pesan fallback yang ramah tanpa menyebabkan halaman error.
