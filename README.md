# UTS Konstruksi & Evolusi Perangkat Lunak (SVPL261501)
**Nama:** Muhammad Abel Abhinaya Riananto  
**NIM:** 24/544597/SV/25468 (NIU: 544597)  
**Program Studi:** D4 Teknologi Rekayasa Perangkat Lunak  
**Departemen:** Teknik Elektro dan Informatika, Sekolah Vokasi, Universitas Gadjah Mada  
**Tema:** Sistem Manajemen Katalog Produk Toko (*Store Product Catalog System*)

---

## Deskripsi Sistem
Sistem manajemen katalog produk toko ritel berbasis arsitektur decoupled (SPA + RESTful API):
- **Backend:** Laravel 11 dengan autentikasi token Laravel Sanctum dan server aplikasi modern FrankenPHP (Caddy engine).
- **Frontend:** Vue.js 3 + Vite dengan Axios interceptor dan reverse proxy Nginx multi-stage build.
- **Database:** MySQL 8.0 dengan persistensi Docker named volume.
- **CI/CD:** GitHub Actions dengan automated test Laravel, build Vue.js, dan continuous deployment ke GitHub Container Registry (GHCR).

---

## Menjalankan Sistem (Docker Compose)

### 1. Salin Konfigurasi Environment
```bash
cp .env.example .env
```

### 2. Jalankan Seluruh Container
```bash
docker compose up -d --build
```
*(Seluruh migrasi basis data dan seeding 6 produk sampel otomatis dijalankan pada saat container backend melakukan booting pertama kali).*

### 3. Akses Aplikasi
- **Frontend Web UI:** [http://localhost:3000](http://localhost:3000)
- **Backend API:** [http://localhost:8000/api](http://localhost:8000/api)
- **Akun Default Petugas Toko:**
  - Email: `admin@toko.local`
  - Password: `password123`

---

## Pengujian Otomatis

### Backend Feature Tests
```bash
cd backend
php artisan test
```

### Frontend Build
```bash
cd frontend
npm ci
npm run build
```

## Tugas 6 — Log terstruktur ke stdout

Channel `stdout` menggunakan Monolog StreamHandler ke `php://stdout` dengan
JsonFormatter. Compose menetapkan `LOG_CHANNEL=stdout` dan `LOG_LEVEL=info`.
Log produk memuat `event`, ID internal `actor`, `action`, dan `reason`:

| Event | Level | Pemicu |
|---|---|---|
| `product_created` | info | POST produk berhasil disimpan |
| `product_updated` | info | PUT produk berhasil disimpan |
| `product_validation_failed` | warning | Validasi POST/PUT produk gagal (422) |

Log keberhasilan hanya menambahkan ID produk. Log validasi hanya menambahkan
nama field dan aturan yang gagal, tanpa nilai input, pesan validasi, password,
token, atau data pribadi.

Setelah stack berjalan, gunakan Node.js 20+ dari root repo untuk memicu tiga
event lewat API asli, kemudian baca log:

```sh
node scripts/verify-product-logs.mjs
docker compose logs --no-color --since=5m --tail=100 backend
```

Script memakai akun demo di atas, membuat produk uji dengan SKU unik, mengubah
stok, mengirim body kosong untuk membuktikan 422, lalu menghapus produk uji dan
logout. Credential, token dan body respons tidak dicetak. Jika akun demo telah
diubah, sediakan `DEMO_EMAIL` dan `DEMO_PASSWORD` melalui environment lokal;
`API_BASE_URL` juga dapat diubah (default `http://localhost:8000/api`).

Untuk tes alur logging dengan database SQLite in-memory:

```sh
cd backend
php artisan test --filter=ProductLoggingTest
```

Config cache perlu dibangun ulang jika lingkungan sebelumnya memakai konfigurasi
cached. Build Docker saat ini tidak membuat config cache dan entrypoint tidak
menjalankan `config:cache`; container yang direcreate memuat konfigurasi baru.

### Pemeriksaan kesehatan database dan cache

GET `http://localhost:8000/health` tersedia tanpa login atau session. Endpoint
menjalankan `SELECT 1` pada koneksi database aplikasi, lalu secara independen
menulis, membaca, mencocokkan, dan menghapus key probe cache unik dengan TTL
10 detik. Compose menetapkan file cache secara eksplisit; cache ini memeriksa
penyimpanan file container dan tidak bergantung pada MySQL. Store array/null
ditolak sebagai bukti kesehatan runtime.

```sh
curl --max-time 10 -i http://localhost:8000/health
docker compose ps
```

Semua komponen sehat membalas HTTP 200:

```json
{"status":"healthy","components":{"database":{"status":"healthy"},"cache":{"status":"healthy"}}}
```

Kegagalan salah satu atau kedua komponen membalas HTTP 503. Komponen gagal
berisi `status: unhealthy` dan `reason: database_unavailable` atau
`cache_unavailable`; komponen lain tetap diperiksa. Respons memakai
`Cache-Control: no-store`. Event error `health_dependency_failed` memuat
aktor `system`, aksi `check_health`, komponen dan sebab aman, tanpa pesan
exception, SQL, credential, atau stack trace.

Healthcheck backend di Compose memanggil endpoint tersebut dan hanya menerima
HTTP 200. Interval 10 detik, timeout Docker 7 detik, retries 3, start period
40 detik. Curl membatasi koneksi ke 2 detik dan waktu total ke 6 detik;
koneksi PDO MySQL memakai timeout 2 detik. Timeout HTTP tetap membuat probe
gagal jika respons dependensi menggantung. Probe ini menggantikan probe
metrics bawaan image untuk penilaian kesehatan aplikasi.

Seluruh layanan memakai logging `json-file` dengan `max-size: "10m"` dan
`max-file: "3"`. Terapkan perubahan pada container melalui recreate, tanpa
menghapus volume database:

```sh
docker compose config --quiet
docker compose up -d --build
docker compose ps -q | xargs docker inspect --format '{{.Name}} {{json .HostConfig.LogConfig}}'
```

Tes health mencakup SQLite dan file cache nyata, kegagalan database/cache
secara terpisah maupun bersamaan, serta kegagalan tulis, ketidakcocokan nilai,
dan kegagalan cleanup cache. Semua tes dapat dijalankan pada versi PHP image
dengan dependensi development lokal; database tes memakai SQLite in-memory:

```sh
docker run --rm --entrypoint php -v "$PWD/backend:/app" uts-pl-24-544597-sv-25468-backend artisan test
```

Referensi konfigurasi: [Laravel 11 Cache](https://laravel.com/docs/11.x/cache)
dan [Docker Compose](https://docs.docker.com/reference/compose-file/services/).

### Uji gangguan database dan pemulihan

Uji runtime 8 Desember 2026 membuktikan urutan backend healthy → unhealthy →
healthy. Saat database dihentikan, `/health` membalas 503 dengan komponen
database unhealthy dan reason `database_unavailable`; file cache tetap healthy.
Log error `health_dependency_failed` mencatat aktor system, aksi check_health,
komponen database dan sebab aman. Setelah database dinyalakan kembali,
endpoint kembali 200 dan backend healthy tanpa restart backend. Enam produk
awal tetap ada dan alur CRUD berhasil setelah pemulihan.

Untuk mengulang bukti manual, mulai dari stack 200/healthy, lalu:

```sh
docker compose stop database
sleep 35
curl --max-time 10 -sS -i http://localhost:8000/health
docker compose ps -a
docker compose logs --no-color --since=5m --tail=100 backend | grep '"event":"health_dependency_failed"'
```

Ambil screenshot HTTP 503, database berhenti, backend unhealthy dan log error.
Jika status belum berubah, ulangi pemeriksaan sampai batas tunggu 60 detik.
Segera pulihkan database setelah bukti diambil, termasuk bila uji gagal:

```sh
docker compose start database
sleep 15
docker compose ps
curl --max-time 10 -sS -i http://localhost:8000/health
```

Ulangi pemeriksaan sampai database/backend healthy dan HTTP 200 (batas 90 detik),
lalu ambil screenshot pemulihan. Pertahankan volume dan backend selama uji;
`depends_on` mengatur kesiapan awal, sedangkan probe backend mendeteksi
kegagalan dependensi saat aplikasi berjalan. Screenshot/laporan disimpan
manual di luar repo; keberhasilan teknis tidak berarti bukti manual sudah ada.
