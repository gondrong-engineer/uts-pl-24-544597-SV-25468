# Plan — Favorit Produk Pribadi (Tugas 8)

Baseline: origin/dev **a31314ac7523092c831ac2b85c812011f08d0464**. Branch: feature/tugas8-product-favorites. Scope dan AC ada di PRD.md; struktur/constraint di erd.md; kontrak di openapi.yaml. Rencana ini ditulis sebelum tes, migrasi atau kode fitur. **Enam langkah, tepat satu commit lokal per langkah; commit RED dipertahankan sebelum implementasi.** Push/PR mengikuti instruksi pengguna, merge harus mempertahankan commit individual.

## 1. Kunci kebutuhan, model, kontrak dan rencana
- Input: baseline dan pilihan pengguna “favorit produk, maksimal 3 per pengguna”.
- Output: PRD.md (empat bagian, satu halaman), erd.md, openapi.yaml dan plan.md ini; tidak ada kode/tes/migrasi fitur.
- Verifikasi: `ruby -r yaml -e 'YAML.safe_load(File.read("openapi.yaml")); puts "YAML valid"'`; cek referensi lokal, status, auth dan pemetaan AC; `git diff --check`.
- Selesai jika empat dokumen konsisten, PRD ringkas dan seluruh langkah punya output/verifikasi konkret. Gagal jika aturan bisnis/kontrak ambigu atau kode fitur sudah dibuat.
- Commit: `docs(favorites): define requirements data model API and plan`.

## 2. Commit tes AC-02 saat RED di laptop
- Input: dokumen langkah 1, User/Product factory dan environment tes baseline yang sudah berjalan.
- Output: backend/tests/Feature/FavoriteLimitTest.php. Metode utama `test_fourth_distinct_favorite_is_rejected_without_changing_the_list`: login via actingAs Sanctum, buat empat Product baseline, POST tiga pertama (201), POST keempat (422 + code), GET memastikan count 3 dan ID keempat tidak ada. Fixture hanya memakai tabel baseline; tidak membuat tabel baru dalam setup.
- Verifikasi dari backend: `php artisan test --filter=FavoriteLimitTest`. Awalnya endpoint belum ada sehingga assertion pertama mendapat 404, bukan 201; ini RED karena fitur belum diimplementasikan, bukan error dependency/database.
- Catat SHA commit, perintah/hasil dan SHA-256 berkas tes utama pada checkpoint lokal; berikan kesempatan screenshot RED sebelum kode dibuat.
- Selesai jika kegagalan fitur nyata terlihat dan tes sudah di-commit tanpa kode produksi. Gagal jika tes lewat, skip, atau gagal karena environment.
- Commit: `test(favorites): cover three-product limit before implementation`.

## 3. Tambahkan migrasi dan constraint database
- Input: ERD dan tes RED yang sudah di-commit.
- Output: backend/database/migrations/2026_12_08_000001_create_product_favorites_table.php, unique pasangan user/product, kedua FK cascade, NOT NULL dan indeks product_id.
- Verifikasi: migrasi up, pelanggaran unique/FK/NOT NULL dan down hanya pada database tes sementara; buktikan user/product tetap ada. Jalankan pada MySQL terisolasi dan periksa kompatibilitas SQLite. Agent memberi perintah aktual yang menyebut database tes, bukan volume demo.
- Tes utama tetap byte-identik; route/logika favorit belum diimplementasikan dan test RED belum diwajibkan hijau pada langkah ini.
- Selesai jika constraint nyata dan rollback terisolasi berhasil. Gagal jika data baseline rusak, constraint hanya di aplikasi, atau berkas tes utama diubah.
- Commit: `feat(favorites): add relational schema and database constraints`.

## 4. Implementasikan API hingga tes utama GREEN
- Input: kontrak, skema dan tes RED yang dibekukan.
- Output: relasi favorit User, controller khusus FavoriteController, tiga route terproteksi Sanctum, transaksi/lock user serta product, urutan error deterministik dan log konteks aman. Tes AC tambahan di backend/tests/Feature/ProductFavoritesApiTest.php; jangan mengubah FavoriteLimitTest.php.
- Verifikasi dari backend: **perintah sama** `php artisan test --filter=FavoriteLimitTest`, lalu `php artisan test`; bandingkan SHA-256 dan diff tes utama terhadap commit RED. Buktikan AC-01–AC-06. Pada MySQL tes terisolasi, dua POST bersamaan dari count 2 harus memberi satu 201/satu 422 dan count 3 (AC-02); simpan prosedur/hasil tanpa credential untuk dokumentasi.
- Selesai jika tes utama GREEN tanpa perubahan, auth/privasi/error sesuai kontrak, constraint dan batas konsisten. Gagal bila respons tidak sesuai atau limit dapat terlewati.
- Commit: `feat(favorites): implement private API and atomic user limit`.

## 5. Integrasikan UI dan buktikan fitur lewat Compose
- Input: API GREEN dan ProductView.vue yang sudah ada.
- Output: tombol tambah/hapus favorit pada produk, penghitung n/3, filter favorit, pesan sukses/error dan refresh daftar berbasis API pada halaman yang sama. Saat penuh, percobaan produk keempat tetap dapat mencapai backend agar penolakan 422 terlihat; boleh menampilkan keterangan limit. Tidak redesign katalog.
- Verifikasi dari frontend: `npm test` dan `npm run build` (pasang dependency lockfile bila belum tersedia). Validasi `docker compose config --quiet`, rebuild backend/frontend sesuai perubahan, pertahankan semua volume. Dari localhost:3000 buktikan add 1–3, penolakan keempat, daftar setelah refresh, hapus dan pemakaian ulang slot. /health 200 dan empat target monitoring tetap UP.
- Agent memberi langkah UI/input demo dan screenshot manual; pengujian curl saja tidak disebut verifikasi visual. Catat jika visual belum dikonfirmasi.
- Selesai jika alur AC-07 berjalan pada stack Compose dan fungsi baseline tetap bekerja. Gagal bila UI memakai mock/aturan browser saja atau data lama hilang.
- Commit: `feat(favorites): add favorite controls to product catalog`.

## 6. Catat validasi, riwayat dan perubahan usulan AI
- Input: hasil tes tetap, constraint, konkurensi, kontrak dan demo frontend dari langkah sebelumnya.
- Output: bagian README favorit berisi cara menjalankan, hasil AC, prosedur MySQL terisolasi, RED/GREEN, batas desain dan usulan AI yang diubah. Tidak mengubah lingkup/langkah rencana awal agar cocok dengan riwayat.
- Verifikasi: `git diff --check`; daftar file wajib; `git log --reverse --oneline a31314ac7523092c831ac2b85c812011f08d0464..HEAD` setelah commit harus tepat enam commit yang cocok langkah; hash tes utama identik dengan RED. Gunakan kembali hasil yang masih berlaku; ulangi tes hanya jika ada perubahan/kekhawatiran baru.
- Selesai jika seluruh AC punya bukti aktual, artefak ter-commit, enam commit sesuai rencana dan sumber keputusan AI jelas. Laporan/screenshot yang belum dikonfirmasi dilaporkan terpisah, tidak dianggap sudah ada.
- Commit: `docs(favorites): record validation and revised AI proposal`.

## Pemetaan AC → tes → kontrak → bukti

| AC | Tes/verifikasi yang direncanakan | Endpoint/UI | Bukti |
|---|---|---|---|
| AC-01 | can_add_favorite_without_changing_product, langkah 4 | POST /api/products/{product}/favorite | suite GREEN dan UI add |
| AC-02 | FavoriteLimitTest utama RED → GREEN; dua POST MySQL bersamaan | POST + GET /api/favorites | screenshot RED/GREEN, hash tetap, hasil konkurensi dan penolakan keempat |
| AC-03 | duplicate_precedes_limit, unique DB | POST favorite | HTTP 409 dan tidak ada duplikasi |
| AC-04 | list_is_private_and_ordered, empty_list | GET /api/favorites | HTTP 200, ID produk, count/limit, dua user terisolasi |
| AC-05 | remove_own_favorite_and_reuse_slot, cannot_remove_others_favorite | DELETE favorite | 204/404 dan perubahan daftar sendiri saja |
| AC-06 | authentication_required, missing_product | semua endpoint terkait | 401/404 sesuai OpenAPI |
| AC-07 | tes/build frontend dan demo Compose | localhost:3000 | screenshot sukses, keempat ditolak, refresh dan pakai ulang slot |

Nama metode tes tambahan boleh disesuaikan sebelum berkas tes itu dibuat; AC dan hasil yang dijanjikan tetap. Nama/isi tes TDD utama dibekukan pada commit langkah 2. Dokumen langkah 1 tidak mengklaim hasil RED/GREEN atau migrasi sudah terjadi.

## Perubahan usulan AI saat perencanaan

Alternatif awal yang dipertimbangkan agent: periksa jumlah favorit lalu insert tanpa lock pengguna. Rancangan itu diubah pada Tahap 1 karena dua request bersamaan dapat sama-sama membaca jumlah 2 lalu masing-masing menambah satu, melampaui batas 3. Penggantinya adalah transaksi dengan lock baris user sebelum membaca jumlah/duplikat, ditambah UNIQUE(user_id, product_id). Keputusan ini disampaikan dalam percakapan perencanaan dan dicatat sekarang, sebelum implementasi; tidak mengklaim pengguna pernah menolak kode yang belum dibuat. Langkah 4 akan membuktikan dampaknya pada MySQL dan langkah 6 merangkum hasil untuk laporan manual.
