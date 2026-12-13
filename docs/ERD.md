# Entity-Relationship Diagram (ERD) & Skema Database

**Database:** `db_donasi_barang`  
**Engine:** InnoDB (`utf8mb4_general_ci`)  
**Skrip SQL:** `database/schema.sql`, `database/auth_migration.sql`, `database/admin_dashboard_migration.sql`, dan fallback demo `database/db_donasi_barang_fallback.sql`.

---

## Diagram ERD

```mermaid
erDiagram
    USERS ||--o{ DONASI : "mengajukan (user_id)"
    USERS ||--o{ DONASI : "memverifikasi (admin_id)"
    POSKO ||--o{ DONASI : "menerima (posko_id)"
    DONASI ||--|{ DETAIL_DONASI : "memiliki (donasi_id)"

    USERS {
        int id PK
        varchar nama_lengkap
        varchar email UK
        varchar password
        text alamat
        varchar foto_profil
        enum role "donatur | admin"
        timestamp created_at
    }

    POSKO {
        int id PK
        varchar nama_posko
        text alamat_posko
        varchar kota
        enum status "aktif | nonaktif"
        timestamp created_at
    }

    DONASI {
        int id PK
        int user_id FK
        int posko_id FK
        int admin_id FK "NULLABLE"
        varchar nama_pengirim
        varchar email_pengirim
        text alamat_pengirim
        date estimasi_pengiriman
        enum status "menunggu | disetujui | ditolak"
        text catatan_admin
        timestamp created_at
        timestamp updated_at
    }

    DETAIL_DONASI {
        int id PK
        int donasi_id FK
        varchar nama_barang
        int jumlah
        varchar satuan
        text spesifikasi
        varchar foto_barang
    }
```

---

## Ringkasan Relasi & Integritas Referensial

1. **`donasi.user_id` -> `users.id` (`ON DELETE CASCADE`):** Setiap pengajuan donasi terikat kuat pada akun donatur pemiliknya untuk penegakan kontrol kepemilikan (anti-IDOR).
2. **`donasi.posko_id` -> `posko.id` (`RESTRICT`):** Menjamin donasi selalu mengarah ke posko resmi penerima bantuan yang valid di Kota Tarakan.
3. **`donasi.admin_id` -> `users.id` (`ON DELETE SET NULL`):** Mencatat administrator yang terakhir memverifikasi donasi tanpa menghapus riwayat donasi jika akun admin dinonaktifkan.
4. **`detail_donasi.donasi_id` -> `donasi.id` (`ON DELETE CASCADE`):** Rincian barang bantuan (nama, jumlah, satuan, spesifikasi, foto bukti) otomatis ikut terhapus jika header transaksi donasi dihapus.
