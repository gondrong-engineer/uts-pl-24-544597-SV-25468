# PRD — Favorit Produk Pribadi

## Masalah
Petugas harus mencari ulang produk yang sering dibuka. Tambahkan satu daftar favorit pribadi pada katalog yang sudah ada agar produk pilihan mudah ditemukan. **Setiap pengguna boleh menyimpan maksimal 3 produk favorit**, terlepas dari stok/status produk; batas ini merupakan aturan bisnis eksplisit. Aksi favorit tidak mengubah produk atau stok.

## Penggunanya siapa
Pengguna katalog yang sudah login menggunakan Sanctum. Daftar dan aksi favorit selalu memakai identitas token aktif, tanpa menerima pemilik dari input klien. Dua pengguna boleh memfavoritkan produk yang sama.

## Out of scope
Berbagi favorit, urutan manual, notifikasi, favorit anonim, perubahan katalog/auth, redesign, dan konfigurasi batas lewat admin. Gunakan halaman produk Vue, database MySQL dan Compose yang sudah ada.

## Acceptance criteria
- **AC-01 — Tambah:** pengguna dengan kurang dari 3 favorit mengirim POST untuk produk yang ada dan belum difavoritkan: HTTP 201, `data.product_id` sesuai, satu relasi tersimpan dan produk/stok tidak berubah.
- **AC-02 — Batas bisnis / tes TDD utama:** setelah tiga produk berbeda berhasil difavoritkan, penambahan produk keempat ditolak HTTP 422 dengan `code=favorite_limit_reached`; jumlah tetap 3 dan produk keempat tidak masuk daftar. Dua permintaan bersamaan saat sudah ada 2 favorit juga tidak boleh membuat jumlah melebihi 3.
- **AC-03 — Duplikat:** produk yang sudah menjadi favorit ditolak HTTP 409, `code=favorite_already_exists`, tanpa duplikasi. Ini didahulukan daripada batas jumlah, termasuk ketika sudah ada 3 favorit.
- **AC-04 — Daftar privat:** GET mengembalikan HTTP 200, hanya favorit pengguna aktif (kosong berarti `data=[]`), berisi id/nama/SKU produk, urut relasi dibuat, serta `meta.count` dan `meta.limit=3`; favorit pengguna lain tidak ikut.
- **AC-05 — Hapus dan pakai ulang slot:** DELETE favorit sendiri mengembalikan 204 tanpa body; sesudahnya slot dapat dipakai untuk produk lain. Relasi milik pengguna lain tidak dihapus; jika tidak ada relasi sendiri, balas 404 `favorite_not_found`.
- **AC-06 — Auth dan produk hilang:** ketiga endpoint tanpa token valid membalas 401. POST/DELETE untuk ID produk positif yang tidak ada membalas 404 `product_not_found` tanpa perubahan data.
- **AC-07 — Frontend Compose:** di localhost:3000 pengguna dapat menambah/menghapus favorit, melihat penghitung `n/3` dan filter favorit. Penolakan produk keempat ditampilkan dari HTTP 422 backend; daftar tetap 3, termasuk setelah refresh. Pesan sukses/error dan status tombol mencerminkan hasil API.
