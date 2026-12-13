# Pengayaan Framework Modern — Pemetaan Fitur Proyek (Langkah D.8)

Proyek **Platform Donasi Barang & Tanggap Bencana Kota Tarakan** saat ini dibangun menggunakan stack **HTML5 + CSS3 + Vanilla JS + PHP 8.x Native (PDO + OOP Repository)** tanpa framework agar seluruh alur HTTP, session, RBAC, CSRF, dan SQL dapat dipahami secara transparan sesuai outcome RPS.

Berikut adalah pemetaan **4 fitur aktual** proyek ke konsep framework modern (mis. **Laravel** untuk backend dan **React/Vue** untuk frontend) beserta manfaat dan *trade-off*-nya (tanpa melakukan migrasi).

---

## Tabel Pemetaan Fitur ke Konsep Framework Modern

| No | Fitur Aktual di Proyek | Implementasi Saat Ini (Native) | Pemetaan Konsep Framework Modern | Manfaat Jika Memakai Framework | Trade-off / Risiko |
| :-: | :--- | :--- | :--- | :--- | :--- |
| 1 | **Autentikasi, RBAC, & Proteksi CSRF** | `classes/AuthMiddleware.php` dipanggil manual di awal setiap file `api/*.php` dan `admin/*.php` | **Routing & Middleware Pipeline** (mis. Laravel `Route::middleware(['auth', 'role:admin', 'throttle:5,1'])` + `VerifyCsrfToken`) | Proteksi deklaratif dan terpusat per grup route; mengurangi risiko lupa memanggil cek auth/CSRF pada endpoint baru | Abstraksi lebih tinggi; pengembang pemula bisa kesulitan mendebug urutan eksekusi middleware bila tidak paham siklus request HTTP |
| 2 | **Verifikasi & Pengelolaan Donasi** | File endpoint terpisah (`api/donasi.php`, `api/verify_donation.php`, `api/update_delivery.php`) dengan validasi manual | **Controller + Form Request Validation** (mis. `DonasiController@verify` + `VerifyDonationRequest`) | Pemisahan tanggung jawab (*separation of concerns*) lebih rapi; aturan validasi, pesan error, dan autorisasi tersentralisasi | Menambah jumlah file boilerplate (route, controller, request class) untuk aplikasi berskala kecil-menengah |
| 3 | **Akses Data Relasional (`users`, `posko`, `donasi`, `detail_donasi`)** | Query SQL PDO manual di `classes/DonasiRepository.php` dan `classes/UserRepository.php` | **ORM / Model & Migrations** (mis. Laravel Eloquent `Donasi::with(['posko', 'details', 'user'])` + schema migration PHP) | Relasi antar tabel mudah dibaca, *eager loading* mencegah query berulang, dan versioning skema database lintas environment lebih konsisten | Potensi *N+1 query* bila tidak hati-hati; performa sedikit di bawah raw PDO pada query agregasi kompleks |
| 4 | **Dashboard Publik, Form Donasi & Panel Admin Interaktif** | Manipulasi DOM manual via `html/js/app.js`, `donasi.js`, dan `admin.js` | **Component-Based UI & State Management** (mis. React/Vue components: `<EarthquakeCard />`, `<DonationForm />`, `<AdminVerificationModal />`) | Komponen UI dapat dipakai ulang (*reusable*), sinkronisasi tampilan dengan state data otomatis, dan minim manipulasi DOM imperatif | Membutuhkan toolchain build (Node.js/Vite), ukuran bundle JS bertambah, dan proses deployment di shared hosting butuh langkah build tambahan |

---

## Kesimpulan Keputusan Arsitektur

Untuk skala proyek semester individu ini, mempertahankan stack **PHP 8.x Native (PDO + OOP Repository) + Vanilla JS** adalah keputusan yang tepat karena:

1. Seluruh kebutuhan fungsional, keamanan (OWASP dasar), performa (Lighthouse 99), dan deployment di Laragon/shared hosting sudah terpenuhi tanpa ketergantungan build step yang berat.
2. Struktur OOP (`classes/*Repository.php`, `AuthMiddleware.php`, `ApiResponse.php`, `EmailNotificationService.php`) sudah menerapkan prinsip modularitas yang memudahkan migrasi ke Laravel di masa depan apabila skala pengguna berkembang.
