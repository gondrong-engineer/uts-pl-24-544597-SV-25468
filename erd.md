# ERD — Favorit Produk Pribadi

Fitur menambah **product_favorites**; tabel baseline **users** dan **products** dipertahankan. Dokumen ini rancangan sebelum migrasi, bukan bukti skema sudah diterapkan.

```mermaid
erDiagram
    users ||--o{ product_favorites : memiliki
    products ||--o{ product_favorites : dirujuk
    users {
        bigint id PK
        varchar name
        varchar email UK
    }
    products {
        bigint id PK
        varchar name
        varchar sku UK
    }
    product_favorites {
        bigint id PK
        bigint user_id FK
        bigint product_id FK
        timestamp created_at
        timestamp updated_at
    }
```

## Kolom dan constraint

### users — baseline, tidak diubah

| Kolom | Tipe MySQL | Null/default/key |
|---|---|---|
| id | BIGINT UNSIGNED | NOT NULL, PK, auto increment |
| name | VARCHAR(255) | NOT NULL |
| email | VARCHAR(255) | NOT NULL, UNIQUE |
| email_verified_at | TIMESTAMP | NULL |
| password | VARCHAR(255) | NOT NULL; tidak dikembalikan fitur |
| remember_token | VARCHAR(100) | NULL; tidak dikembalikan fitur |
| created_at, updated_at | TIMESTAMP | NULL sesuai migrasi baseline |

### products — baseline, tidak diubah

| Kolom | Tipe MySQL | Null/default/key |
|---|---|---|
| id | BIGINT UNSIGNED | NOT NULL, PK, auto increment |
| name, category | VARCHAR(255) | NOT NULL |
| sku | VARCHAR(255) | NOT NULL, UNIQUE; validasi CRUD baseline membatasi input 50 karakter |
| price | DECIMAL(12,2) | NOT NULL |
| stock | INT | NOT NULL, default 0 |
| status | ENUM | available/low_stock/out_of_stock/discontinued; default available |
| description | TEXT | NULL |
| created_at, updated_at | TIMESTAMP | NULL sesuai migrasi baseline |

### product_favorites — baru pada langkah 3

| Kolom | Tipe MySQL | Null/default/key |
|---|---|---|
| id | BIGINT UNSIGNED | NOT NULL, PK, auto increment |
| user_id | BIGINT UNSIGNED | NOT NULL, FK → users.id, ON DELETE CASCADE |
| product_id | BIGINT UNSIGNED | NOT NULL, FK → products.id, ON DELETE CASCADE |
| created_at, updated_at | TIMESTAMP | NULL sesuai timestamps() Laravel; aplikasi mengisi saat attach |

- UNIQUE(user_id, product_id) mencegah duplikasi di database (AC-03), sekaligus memberi indeks berawalan user_id untuk daftar/jumlah favorit.
- Indeks product_id mendukung FK/penghapusan produk pada kedua driver tes/runtime.
- FK dan NOT NULL mencegah pemilik/produk kosong atau tidak ada. Cascade menghapus relasi bila user/produk dihapus, tanpa menghapus pasangan tabel lain.
- Relasi many-to-many User ↔ Product dapat memakai belongsToMany dengan pivot product_favorites dan timestamps; tidak memerlukan model, service atau dependency generik baru bila relasi tersebut sudah cukup.
- GET hanya memproyeksikan products.id, name dan sku. Pivot/user_id/timestamp tidak ikut respons. Urutan mengikuti product_favorites.id ASC.

## Invariant bisnis dan transaksi

Maksimal 3 baris per user adalah aturan lintas baris; UNIQUE/FK/NOT NULL tidak menegakkan batas itu. Backend harus menjalankan penambahan dalam transaksi MySQL dan mengambil lockForUpdate pada baris user **sebelum membaca favorit**. Setelah lock: cari/kunci produk, cek duplikat (409), hitung jumlah (422 bila 3), lalu insert. Missing product 404 didahulukan sebelum duplikat/batas. Semua mutasi favorit berasal dari user autentikasi dan memakai urutan lock user yang sama, termasuk delete. Jangan mengandalkan tombol disabled atau count lalu insert tanpa lock.

Lock baris user membuat dua penambahan untuk user sama terserialisasi; user berbeda tetap terpisah. Produk dikunci setelah user saat penambahan agar tidak dihapus di antara pemeriksaan dan insert. Batas dijaga untuk mutasi melalui API fitur; penulisan SQL manual di luar API tidak mendapat jaminan batas lintas baris ini.

## Migrasi dan pembuktian yang direncanakan

- Migrasi baru: backend/database/migrations/2026_12_08_000001_create_product_favorites_table.php. up hanya membuat tabel/constraint di atas; down hanya menjatuhkan tabel baru. Jangan mengubah migrasi baseline.
- Langkah 3 membuktikan up/down dan unique/FK/NOT NULL pada database **tes terisolasi**, termasuk MySQL karena runtime memakainya. SQLite dipakai pada suite lokal untuk alur API; jangan menganggap locking SQLite sama dengan MySQL.
- Langkah 4 membuktikan AC-02 pada MySQL terisolasi: mulai dari 2 favorit, kirim dua POST berbeda secara bersamaan; tepat satu 201 dan satu 422, count akhir 3. Jangan menggunakan database/volume demo untuk RefreshDatabase atau rollback.
- Tidak menjalankan migrasi atau mengubah skema pada commit dokumen langkah 1.
