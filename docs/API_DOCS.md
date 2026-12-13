# Dokumentasi REST API — Platform Donasi Barang & Tanggap Bencana Kota Tarakan

**Versi:** `v1.0.0-rc1`  
**Base URL Lokal (Laragon 5):** `http://localhost/proyek%20semester`  
**Format Respons:** `application/json; charset=utf-8`  
**Autentikasi:** PHP Secure Session Cookie (`HttpOnly`, `SameSite=Lax`, `Secure` saat HTTPS) + CSRF Token (`csrf_token` pada payload atau header `X-CSRF-Token`) untuk seluruh aksi mutasi (`POST`, `PUT`, `DELETE`).

---

## Ringkasan Endpoint Aktual

| Method | Endpoint | Tujuan | Auth/Role | Request | Response | Status Code |
| :--- | :--- | :--- | :--- | :--- | :--- | :--- |
| `GET` | `/api/health.php` | Pemeriksaan kesehatan (*health check*) server API | Publik (`guest`) | Tanpa body/query | `{"status":"ok"}` | `200`, `405` |
| `GET` | `/api/index.php` | Info layanan API, daftar endpoint, status sesi, dan statistik publik | Publik (`guest` / terautentikasi) | Tanpa body/query | `{"status":"success","authenticated":bool,"role":"...","endpoints":{...},"statistik_publik":{...}}` | `200`, `500` |
| `GET` | `/api/bmkg.php` | Proxy data gempa bumi *real-time* dari BMKG TEWS (cache 15 dtk) | Publik (`guest`) | Opsional query `?force=1` | `{"status":"success","fetched_at":"...","autogempa":{...},"dirasakan":[...]}` | `200`, `405`, `500`, `502` |
| `GET` | `/api/alats.php` | Mengambil daftar data kebutuhan alat/logistik | Terlindungi (`donatur` / `admin`) | Cookie sesi aktif | `{"data":[{"id":1,"nama":"Router","jumlah":4},...]}` | `200`, `401`, `405` |
| `POST` | `/api/alats.php` | Validasi & penerimaan input data alat/logistik | Terlindungi (`donatur` / `admin`) + CSRF | JSON: `{"nama":"...","jumlah":5,"csrf_token":"..."}` | `{"message":"Data diterima","data":{"nama":"...","jumlah":5}}` | `201`, `400`, `401`, `403`, `422` |
| `POST` | `/api/auth.php` (`action=register`) | Pendaftaran akun baru (role dikunci `donatur` di server) | Publik (`guest`) + Rate Limit IP | JSON/Form: `{"action":"register","nama_lengkap":"...","email":"...","password":"...","alamat":"..."}` | `{"status":"success","message":"...","user":{...},"csrf_token":"..."}` | `201`, `403`, `409`, `422`, `429`, `500` |
| `POST` | `/api/auth.php` (`action=login`) | Login `donatur` atau `admin` + regenerasi session ID | Publik (`guest`) + Rate Limit (5x/300 dtk) | JSON/Form: `{"action":"login","email":"...","password":"..."}` | `{"status":"success","message":"...","user":{...},"csrf_token":"..."}` | `200`, `401`, `403`, `422`, `429`, `500` |
| `POST` | `/api/auth.php` (`action=logout`) | Logout & invalidasi penuh sesi server + cookie | Terlindungi (`donatur` / `admin`) + CSRF | JSON/Form: `{"action":"logout","csrf_token":"..."}` | `{"status":"success","message":"Anda telah berhasil keluar (logout). Sesi telah diakhiri."}` | `200`, `403` |
| `POST` | `/api/auth.php` (`action=update_profile`) | Memperbarui nama lengkap & alamat akun yang sedang login | Terlindungi (`donatur` / `admin`) + CSRF | JSON/Form: `{"action":"update_profile","nama_lengkap":"...","alamat":"...","csrf_token":"..."}` | `{"status":"success","message":"...","user":{...}}` | `200`, `401`, `403`, `422`, `500` |
| `GET` | `/api/auth.php?action=check_session` | Memeriksa validitas sesi aktif & mengambil profil + `csrf_token` | Terlindungi (`donatur` / `admin`) | Query `?action=check_session` + Cookie sesi | `{"status":"authenticated","user":{...},"csrf_token":"..."}` | `200`, `401` |
| `GET` | `/api/google_oauth.php` | Inisiasi redirect OAuth 2.0 (`?action=login`) & callback verifikasi Google | Publik (`guest`) | Query `?action=login` atau `?code=...&state=...` | Redirect `302` ke Google / halaman tujuan (`html/donasi.html` atau `html/login.html?error=...`) | `302`, `400`, `403`, `500` |
| `GET` | `/api/donasi.php` | Mengambil riwayat donasi milik donatur sendiri (`WHERE user_id = ?`) | Terlindungi (`donatur` / `admin`) | Cookie sesi aktif | `{"status":"success","csrf_token":"...","data":[...]}` | `200`, `401`, `500` |
| `GET` | `/api/donasi.php?mode=admin` | Monitoring seluruh donasi masuk + statistik operasional | **Admin Only** (`admin`) | Query `?mode=admin` + opsional `&status=...&q=...` | `{"status":"success","csrf_token":"...","admin":{...},"statistik":{...},"data":[...]}` | `200`, `401`, `403`, `500` |
| `POST` | `/api/donasi.php` | Mengajukan donasi barang baru + unggah foto bukti (< 5 MB) | Terlindungi (`donatur` / `admin`) + CSRF | JSON atau `multipart/form-data`: `posko_id`, `nama_pengirim`, `email_pengirim`, `alamat_pengirim`, `estimasi_pengiriman`, `nama_barang`, `jumlah`, `satuan`, `spesifikasi`, `foto_barang`, `csrf_token` | `{"status":"success","message":"...","data":{"id":...,"status":"menunggu",...}}` | `201`, `401`, `403`, `422`, `500` |
| `PUT` | `/api/donasi.php` | Mengubah pengajuan donasi milik sendiri (hanya jika status `menunggu`) | Pemilik Data (`donatur`) + CSRF | JSON: `id`, `posko_id`, `nama_barang`, `jumlah`, `satuan`, `estimasi_pengiriman`, `csrf_token` | `{"status":"success","message":"...","data":{...}}` | `200`, `401`, `403`, `404`, `409`, `422`, `500` |
| `DELETE` | `/api/donasi.php` | Membatalkan/menghapus pengajuan donasi milik sendiri (`menunggu`) | Pemilik Data (`donatur`) + CSRF | JSON / query `?id=...` + `csrf_token` | `{"status":"success","message":"Pengajuan donasi berhasil dibatalkan."}` | `200`, `401`, `403`, `404`, `409`, `500` |
| `POST` | `/api/verify_donation.php` | Verifikasi donasi (`disetujui` / `ditolak`) + notifikasi Gmail otomatis saat `disetujui` | **Admin Only** (`admin`) + CSRF | JSON/Form: `{"donasi_id":1,"status":"disetujui","catatan_admin":"...","csrf_token":"..."}` | `{"status":"success","message":"...","email_notification":{...},"data":{...}}` | `200`, `401`, `403`, `404`, `405`, `422`, `500` |
| `POST` | `/api/update_delivery.php` | Pembaruan status penerimaan/verifikasi logistik donasi + notifikasi Gmail saat `disetujui` | **Admin Only** (`admin`) + CSRF | JSON/Form: `{"donasi_id":1,"status":"disetujui","catatan_admin":"...","csrf_token":"..."}` | `{"status":"success","message":"...","email_notification":{...},"data":{...}}` | `200`, `401`, `403`, `404`, `405`, `422`, `500` |
| `POST` | `/admin/update_status.php` | Pembaruan status verifikasi donasi dari panel admin PHP | **Admin Only** (`admin`) + CSRF | Form POST: `donasi_id`, `status`, `catatan_admin`, `csrf_token` | Redirect `303` ke `admin/index.php` (atau JSON bila header `Accept: application/json`) | `200`, `303`, `401`, `403`, `405`, `422` |
| `POST` | `/admin/delete_donasi.php` | Menghapus riwayat donasi dari panel admin (beserta file bukti foto terkait) | **Admin Only** (`admin`) + CSRF | Form POST: `donasi_id`, `csrf_token` | JSON `{"status":"success","message":"..."}` atau Redirect `303` ke `admin/index.php` | `200`, `303`, `401`, `403`, `404`, `405`, `422` |

---

## Contoh Request & Response Utama

### 1. Login (`POST /api/auth.php`)

**Request:**

```json
{
  "action": "login",
  "email": "donatur1@example.com",
  "password": "PasswordDemoAnda"
}
```

**Response (`200 OK`):**

```json
{
  "status": "success",
  "message": "Login berhasil.",
  "user": {
    "id": 3,
    "nama_lengkap": "Budi Santoso",
    "email": "donatur1@example.com",
    "role": "donatur"
  },
  "csrf_token": "<64-char-hex-token>"
}
```

### 2. Verifikasi Donasi oleh Admin (`POST /api/verify_donation.php`)

**Request:**

```json
{
  "donasi_id": 1,
  "status": "disetujui",
  "catatan_admin": "Barang sesuai daftar kebutuhan Posko BPBD.",
  "csrf_token": "<64-char-hex-token>"
}
```

**Response (`200 OK`):**

```json
{
  "status": "success",
  "message": "Status donasi #1 (Budi Santoso) berhasil diperbarui menjadi \"Disetujui\".",
  "email_notification": {
    "sent": false,
    "reason": "SMTP belum dikonfigurasi pada .env"
  },
  "data": {
    "id": 1,
    "status": "disetujui",
    "catatan_admin": "Barang sesuai daftar kebutuhan Posko BPBD.",
    "dipantau_oleh": "Administrator Pusat",
    "updated_at": "14 Dec 2026 03:45",
    "statistik": {
      "total_transaksi": 4,
      "total_unit_terkumpul": 145
    }
  }
}
```

### 3. Penolakan Akses Tanpa Autentikasi / Role Salah

- **Guest mengakses `/api/donasi.php` (`401 Unauthorized`):**

```json
{
  "status": "unauthenticated",
  "message": "Autentikasi diperlukan (401 Unauthorized). Silakan login terlebih dahulu."
}
```

- **Donatur mengakses `/api/donasi.php?mode=admin` (`403 Forbidden`):**

```json
{
  "status": "forbidden",
  "message": "Akses ditolak (403 Forbidden). Role Anda tidak memiliki izin untuk aksi ini."
}
```
