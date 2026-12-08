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

Isi APP_KEY yang valid dan `GRAFANA_ADMIN_PASSWORD` unik pada `.env` lokal
sebelum startup. Password Grafana kosong akan ditolak oleh Compose. Simpan
file ini di luar commit dan jangan tampilkan nilainya dalam screenshot.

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

## Tugas 7 — Stack monitoring

Empat service monitoring dijalankan melalui `docker-compose.yml` yang sama:

| Service | Image | Akses |
|---|---|---|
| prometheus | `prom/prometheus:v3.16.0` | http://localhost:9090 |
| grafana | `grafana/grafana:13.3.2` | http://localhost:3001 |
| cadvisor | `ghcr.io/google/cadvisor:v0.61.1` | internal `cadvisor:8080` |
| node-exporter | `prom/node-exporter:v1.13.1` | internal `node-exporter:9100` |

UI monitoring hanya diterbitkan pada loopback host. Backend tetap 8000 dan
frontend tetap 3000. Prometheus menyimpan data tujuh hari pada named volume
`uts_toko_prometheus_data` (`/prometheus`); Grafana memakai
`uts_toko_grafana_data` (`/var/lib/grafana`). Volume monitoring proyek lain
dan database aplikasi tetap dipertahankan. Semua service memakai rotasi log
`json-file` 10m × 3.

```sh
docker compose config --quiet
docker compose up -d --build
docker compose exec -T prometheus /bin/promtool check config /etc/prometheus/prometheus.yml
docker compose ps
```

Buka [Prometheus Targets](http://localhost:9090/targets). Empat job yang
diharapkan UP: `prometheus`, `cadvisor`, `node-exporter`, `backend`.
Konfigurasi berada di `monitoring/prometheus/prometheus.yml`, dengan scrape
dan evaluation interval 15 detik, scrape timeout 5 detik. Target `backend`
mengakses `backend:9180/metrics`; port tersebut tidak diterbitkan ke host.
Admin API Caddy tetap lokal dalam container.

Grafana memakai username `admin` dan password unik pada
`GRAFANA_ADMIN_PASSWORD` di `.env` lokal. Pada volume baru, nilai ini dipakai
untuk inisialisasi akun. Pada volume lama, perubahan environment saja tidak
mengganti password akun yang sudah tersimpan; gunakan perubahan password
akun Grafana tanpa menghapus volume. Password default yang diketahui umum
memungkinkan orang lain menguasai dashboard/datasource. Login dengan password
lokal sudah diverifikasi dan `admin/admin` ditolak. Datasource Prometheus
diprovisi dari `monitoring/grafana/provisioning/datasources/prometheus.yml`,
dengan UID `uts-toko-prometheus` dan URL internal `http://prometheus:9090`.

### Metrik yang tersedia

cAdvisor mengamati cgroup host dengan mount read-only rootfs, sys, data Docker
dan socket Docker. Pada Docker Desktop dengan containerd snapshotter,
`--containerd=/rootfs/run/containerd/containerd.sock` memakai socket yang sudah
terlihat pada mount rootfs; tanpa path ini driver Docker gagal mendaftar dan
target bisa UP walaupun metrik per container belum ada. Konfigurasi bekerja
tanpa `privileged`. Hanya label Compose project/service yang diizinkan;
environment container tidak dipakai sebagai label.

node-exporter membaca proc/sys/rootfs melalui mount read-only dan host PID
namespace. Di Docker Desktop, metrik tersebut mencerminkan **Linux VM**,
bukan host macOS. Sampel kernel linuxkit dan memori VM telah diverifikasi.

Di halaman query Prometheus, sampel berikut menyediakan CPU dan memori untuk
container backend/database/frontend proyek ini:

```promql
rate(container_cpu_usage_seconds_total{job="cadvisor",container_label_com_docker_compose_project="uts-pl-24-544597-sv-25468",container_label_com_docker_compose_service=~"backend|database|frontend",cpu="total"}[5m]) * 100
```

```promql
container_memory_working_set_bytes{job="cadvisor",container_label_com_docker_compose_project="uts-pl-24-544597-sv-25468",container_label_com_docker_compose_service=~"backend|database|frontend"}
```

CPU dinyatakan sebagai persen satu core (dapat melebihi 100% jika memakai
beberapa core); memori dalam byte. Label `name` berisi nama container nyata.
RPS backend PHP menggunakan satu handler agar tidak menghitung request yang
sama berulang kali pada beberapa middleware Caddy:

```promql
sum(rate(caddy_http_requests_total{job="backend",server="app",handler="php"}[5m]))
```

RPS ini termasuk request PHP `/health`. Scrape metrik berada pada server
terpisah sehingga tidak masuk filter `server="app"`. Picu traffic nyata:

```sh
node scripts/verify-product-logs.mjs
```

Script memicu alur API, lalu menghapus produk uji dan logout. Tunggu scrape
berikutnya sebelum membandingkan counter/rate. Status `up` menunjukkan
keberhasilan scrape, sedangkan status database/cache tetap diperiksa melalui
`/health`. Dashboard dan aturan alarm dimuat dari berkas repository.

### Dashboard Grafana

Buka [UTS Katalog Toko — Monitoring](http://localhost:3001/d/uts-toko-monitoring/uts-katalog-toko-e28094-monitoring)
setelah login Grafana. Dashboard berada dalam folder **UTS Katalog Toko**,
memakai datasource UID `uts-toko-prometheus`, time range awal **Last 15 minutes**
dan refresh **15s**. Empat panel disusun dua kolom:

| Pertanyaan panel | Data dan satuan |
|---|---|
| Berapa CPU dipakai tiap container aplikasi? | Rate CPU total backend/database/frontend, persen satu core |
| Berapa memori dipakai tiap container aplikasi? | Working set tiga container, bytes IEC |
| Berapa permintaan PHP diterima backend per detik? | Rate 5 menit handler PHP server app, req/s termasuk `/health` |
| Apakah endpoint metrik tiap layanan dapat diakses? | Empat job scrape, status 1=UP hijau dan 0=DOWN merah |

Grafik CPU/memori memakai legenda nama container nyata; frontend idle boleh
menunjukkan CPU 0%. Status scrape tidak menggantikan pemeriksaan database/cache.
Deskripsi panel menjelaskan batas satu core, cakupan RPS, serta bahwa
node-exporter mengamati Linux VM Docker Desktop.

JSON dashboard final berada di `monitoring/grafana/dashboards/uts-toko.json`.
File ini diekspor dari model yang dimuat Grafana, dengan ID database `null`
agar dapat digunakan kembali dan UID dashboard tetap `uts-toko-monitoring`.
Provider `monitoring/grafana/provisioning/dashboards/default.yml` memuatnya
ke folder yang sama melalui mount read-only. Edit JSON sumber untuk perubahan
dashboard; perubahan UI tidak disimpan agar provisioning dan artefak tetap
selaras. Dashboard tidak mengambil template galeri.

Validasi tahap dashboard memakai API datasource Grafana: CPU 3 seri, memori
3 seri, RPS 1 seri dan status 4 seri, semuanya berisi sampel numerik tanpa
error. Traffic uji menggunakan API aplikasi asli dan membersihkan produk uji
serta token login setelah selesai.

Untuk screenshot wajib laporan, buka dashboard, pilih **Last 15 minutes**,
jalankan `node scripts/verify-product-logs.mjs` beberapa kali, lalu tunggu
dua scrape (sekitar 30 detik) dan refresh. Tampilkan empat judul pertanyaan,
legenda, unit, grafik yang berisi data, status layanan dan time range dalam
gambar. Gunakan dua gambar dengan time range sama bila layar tidak muat.
Screenshot disimpan manual di luar repo sebagai `T7-B03-dashboard.png`.

### Alarm layanan dan uji FIRING

`monitoring/prometheus/alerts.yml` dimuat melalui `rule_files` di konfigurasi
Prometheus. Grup `uts-toko.availability` dievaluasi setiap 15 detik. Alarm
`NodeExporterDown` memakai ekspresi `up{job="node-exporter"} == 0`, `for: 30s`,
dan severity `warning`. Anotasinya menyebutkan tindakan pertama: periksa
`docker compose ps node-exporter`, lalu log exporter dan mount Linux VM;
nyalakan kembali service bila berhenti.

```sh
docker compose exec -T prometheus /bin/promtool check rules /etc/prometheus/alerts.yml
```

Uji runtime 8 Desember 2026 membuktikan inactive → pending → firing. Target
menjadi DOWN sekitar 3 detik, alarm pending sekitar 13 detik dan firing
sekitar 43 detik setelah exporter dihentikan. Metrik
`ALERTS{alertname="NodeExporterDown",alertstate="firing"}` bernilai 1.
Endpoint aplikasi tetap healthy. Exporter segera dipulihkan; keempat target
kembali UP dan alarm inactive tanpa restart backend/database.

Untuk screenshot wajib `T7-B05-alert-firing.png`, buka
[Prometheus Alerts](http://localhost:9090/alerts), lalu ulangi gangguan singkat:

```sh
docker compose stop node-exporter
```

Refresh halaman hingga FIRING (umumnya sekitar 45–75 detik; batas 120 detik),
perluas alarm dan tampilkan nama, job/instance serta anotasi tindakan pertama.
Setelah gambar diambil, selalu pulihkan service, termasuk jika uji gagal:

```sh
docker compose start node-exporter
docker compose ps node-exporter
```

Tunggu target UP di `/targets` dan alarm inactive di `/alerts` (batas 90 detik).
Halaman ini menampilkan aturan yang dievaluasi Prometheus; pengiriman
notifikasi eksternal memerlukan konfigurasi tambahan dan tidak dipakai pada
tugas ini. Lihat [dokumentasi aturan alarm Prometheus](https://prometheus.io/docs/prometheus/latest/configuration/alerting_rules/).

Password Grafana nondefault pada volume baru sudah diverifikasi kembali:
login admin dengan password lokal berhasil, `admin/admin` ditolak HTTP 401,
dan akses tanpa autentikasi ke API pengguna juga ditolak. Nilai password
tetap di `.env` lokal. Jika mengambil bukti tambahan halaman profil Grafana,
sertakan keterangan penggantian credential default melalui konfigurasi awal
dan hasil login aktual; screenshot profil saja tidak membuktikan password
berubah. Jangan menampilkan field password atau `.env` dalam bukti.

Referensi: [Metrik Caddy](https://caddyserver.com/docs/metrics),
[driver Docker cAdvisor v0.61.1](https://github.com/google/cadvisor/blob/v0.61.1/container/docker/factory.go).
