# REST API Backend - Pemrograman Web OBE

Proyek ini merupakan implementasi Back-End REST API untuk memenuhi Tugas Modul 09 (Server-Side Programming, Routing, REST API) pada mata kuliah Pemrograman Web.

## 🛠️ Persyaratan Lingkungan (Environment)
*   **Server Lokal:** [Laragon 5](https://laragon.org/)
*   **Web Server:** Apache
*   **PHP:** Versi 8.4
*   **Package Manager:** Composer

## 🚀 Cara Menjalankan Server
1. Buka aplikasi Laragon 5.
2. Pastikan versi PHP yang aktif di Laragon adalah **PHP 8.4**.
3. Klik tombol **Start All** untuk menyalakan Apache.
4. Proyek ini dapat diakses melalui browser atau Postman pada URL basis: 
   `http://localhost/proyek-semester/proyek-individu/` *(sesuaikan dengan nama folder Anda jika berbeda)*.

## ⚙️ Konfigurasi Environment dan Composer
Proyek ini menggunakan dependensi Composer dan variabel lingkungan.
1. Buka terminal di dalam folder proyek, lalu jalankan `composer install` (jika menggunakan repo hasil clone) atau pastikan `composer.json` sudah tersedia.
2. Gandakan file `.env.example` dan ubah namanya menjadi `.env`.
3. Buka file `.env` dan sesuaikan kredensial lokal Anda (seperti konfigurasi database nantinya).
   > **Peringatan:** File `.env` sudah dimasukkan ke dalam `.gitignore` dan **TIDAK BOLEH** di-commit atau di-push ke repositori publik demi keamanan.

---

## 📡 Dokumentasi Endpoint API

Semua respons dari API ini menggunakan format `application/json; charset=utf-8`.

### 1. Health Check
Digunakan untuk mengecek apakah layanan API berjalan dengan normal.

*   **URL:** `/api/health.php`
*   **Method:** `GET`
*   **Success Response:**
    *   **Code:** `200 OK`
    *   **Content:**
        ```json
        {
            "status": "ok"
        }
        ```

### 2. Mengambil Data Alat
Digunakan untuk mengambil daftar alat sementara.

*   **URL:** `/api/alats.php`
*   **Method:** `GET`
*   **Success Response:**
    *   **Code:** `200 OK`
    *   **Content:**
        ```json
        {
            "data": [
                { "id": 1, "nama": "Router", "jumlah": 4 },
                { "id": 2, "nama": "Multimeter", "jumlah": 6 }
            ]
        }
        ```

### 3. Menambah Data Alat
Digunakan untuk menginput data alat baru menggunakan body JSON.

*   **URL:** `/api/alats.php`
*   **Method:** `POST`
*   **Body (JSON):**
    ```json
    {
        "nama": "Solder",
        "jumlah": 5
    }
    ```
*   **Success Response (Valid JSON):**
    *   **Code:** `201 Created`
    *   **Content:**
        ```json
        {
            "message": "Data diterima",
            "data": {
                "nama": "Solder",
                "jumlah": 5
            }
        }
        ```
*   **Error Responses:**
    *   **Format JSON Rusak / Tipe Data Salah:** 
        *   **Code:** `400 Bad Request`
        *   **Content:** `{"error": "Format JSON tidak valid"}` / `{"error": "Body JSON harus berupa object"}`
    *   **Gagal Validasi Bisnis (Misal: Nama kosong, karakter > 100, atau jumlah minus):**
        *   **Code:** `422 Unprocessable Content`
        *   **Content:** `{"error": "Data tidak valid"}`
    *   **Method Tidak Diizinkan (Misal menggunakan DELETE/PUT):**
        *   **Code:** `405 Method Not Allowed`
        *   **Content:** `{"error": "Method tidak diizinkan"}`

---
*Dikelola oleh [Nama Anda] - Program Studi Teknik Komputer, Universitas Borneo Tarakan*