# Product Management ShopEase

Admin dan Operator membuka pengelolaan produk dan kategori dari halaman akun masing-masing. Ringkasan di halaman produk mencakup seluruh katalog. Pencarian nama, filter kategori, dan filter stok berlaku untuk daftar di bawahnya. Stok rendah berarti 1–5 unit. Untuk menyembunyikan produk dari etalase, pilih **Tidak Tersedia**. Produk **Tersedia** dengan stok nol tetap tampil dan diberi label **Habis**.

[Hands-On Lab Product Management](https://docs.google.com/document/d/1yFY8n243v7iTKDGcZ9VYMF-XIAYwWEJz/edit)

## Relasi data

```mermaid
erDiagram
    categories ||--o{ products : mengelompokkan
    products ||--o{ product_images : memiliki
    categories {
        int id_category PK
        string name
        string slug UK
    }
    products {
        int id_product PK
        int id_category FK
        string name
        string slug UK
        decimal price
        int stock
        string status
    }
    product_images {
        int id_image PK
        int id_product FK
        string filename
        int is_primary
    }
```

Kategori yang masih punya produk tidak bisa dihapus. Menghapus produk menghapus data galerinya melalui relasi basis data. Foto pertama otomatis menjadi foto utama. Saat foto utama dihapus, foto tersimpan paling awal mengambil alih. Slug kategori dibuat dari nama awal dan dipertahankan saat nama berubah agar tautan katalog tetap berlaku. Slug produk berasal dari nama produk. Slug harus unik di tabel masing-masing.

Formulir edit produk mencatat versi saat dibuka. Jika orang lain sudah menyimpan versi yang lebih baru, simpan ditolak dan formulir menampilkan data terkini. Tinjau perubahan tersebut sebelum memasukkan kembali edit dan memilih ulang foto.

## Instalasi dan data awal

Siapkan koneksi MySQL seperti pada README, lalu jalankan dari direktori `shopease/`.

```bash
php spark migrate
php spark db:seed ProductCatalogSeeder
php spark routes
```

Seeder mengisi 3 kategori dan 7 produk demo dengan stok awal 10 per produk. Nama, harga, dan potongan gambar berasal dari DemoCatalog. Seeder melewati entri yang slug-nya sudah ada dan dapat dipakai pada instalasi yang sudah memiliki akun. Beranda dan katalog memakai tabel yang sama. Katalog kosong tetap bisa dibuka tanpa menjalankan seeder.

## Galeri

- Maksimal 8 foto per produk, masing-masing 2 MiB. Format yang diterima JPG/JPEG, PNG, dan WebP.
- Untuk mengunggah delapan foto sekaligus, set `upload_max_filesize = 2M`, `post_max_size = 20M`, dan `max_file_uploads` setidaknya `9`. PHP bisa memotong daftar sebelum aplikasi memeriksanya jika batas jumlah server terlalu rendah. Formulir menampilkan batas PHP yang aktif. Pada `post_max_size = 8M`, unggah bertahap agar foto, field, dan pembungkus multipart muat di bawah 8 MiB. Untuk peladen dengan proxy, beri ruang bagi permintaan yang sama pada batas body proxy. Jika batas PHP terlampaui, aplikasi mengembalikan HTTP 413 dan meminta pengguna mengurangi ukuran unggahan.
- Server menyimpan nama acak di `writable/uploads/products/`. Arahkan root server ke `public/` dan pastikan PHP bisa menulis di `writable/uploads/`. Unggahan dilayani lewat rute aplikasi dengan MIME gambar yang ditentukan server.
- Aplikasi membatalkan simpan produk dan membersihkan unggahan baru setelah basis data mengonfirmasi pembatalan transaksi. Saat menghapus, basis data diselesaikan sebelum file lama dibersihkan. Jika izin penyimpanan menghalangi pembersihan, pengelola mendapat pesan dan nama file tercatat di log. Setelah memperbaiki izin, hapus file tersebut hanya jika tidak lagi tercatat di `product_images`.

## Pemulihan foto yatim

Jika proses layanan berhenti di tengah simpan atau hapus, jalankan pratinjau dari direktori `shopease/` dengan koneksi basis data yang sama dengan aplikasi.

```bash
php spark products:clean-photos
```

Periksa daftar kandidat, lalu tambahkan `--apply` untuk benar-benar menghapusnya.

```bash
php spark products:clean-photos --apply
```

Perintah hanya mempertimbangkan file reguler dengan nama unggahan ShopEase yang berumur setidaknya 24 jam. Tautan simbolis, file di luar direktori unggahan, foto baru, dan nama dengan rujukan di `product_images` dilewati. Mode hapus memeriksa ulang berkas dan rujukannya sesaat sebelum menghapus. Penguncian bersama mencegah pemindaian berjalan saat unggahan sedang disimpan. Gunakan perintah pada penyimpanan dan basis data yang dipakai aplikasi. Jika penyimpanan sedang dipakai, coba lagi setelah operasi selesai. Berkas `.maintenance.lock` di folder foto dipakai aplikasi dan perintah pemeliharaan untuk berkoordinasi.

## Pengujian

```bash
vendor/bin/phpunit
```

Untuk pengecekan manual, masuk sebagai Operator, buat produk berstatus **Tersedia** dan unggah dua foto. Pilih foto utama dari galeri, cek kartu di katalog, lalu edit stok menjadi nol. Coba hapus foto utama dan kategori produk. Galeri memilih foto pengganti dan kategori tetap tersimpan selama masih dipakai.
