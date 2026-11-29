# ShopEase

ShopEase adalah aplikasi praktikum PBKK berbasis CodeIgniter 4. Katalog menampilkan tujuh produk contoh. Pengunjung bisa mendaftar dan masuk sebagai Customer. Admin dan Operator mempunyai halaman akun dengan hak akses terpisah.

[Acuan tugas Pak Fajar](https://fajarbaskoro.blogspot.com/2021/05/mvc-dan-routing-ci.html) · [Panduan praktikum](https://docs.google.com/document/d/1UeP6gfr6OMpOmESK3LJFENQwyrL5HnUQ/edit) · [Rencana perangkat lunak](docs/RENCANA-PERANGKAT-LUNAK.md) · [Laporan praktikum](docs/LAPORAN.md)

## Jalankan di komputer lokal

Siapkan PHP 8.2 atau lebih baru dengan ekstensi `intl` dan `mbstring`, serta Composer. Autentikasi memerlukan MySQL dan ekstensi `mysqli`. Untuk menjalankan PHPUnit, aktifkan juga `sqlite3` serta ekstensi XML PHP, termasuk `dom` dan `xmlwriter`.

```bash
composer install
php spark serve --host localhost --port 8081
```

Buka [ShopEase](http://localhost:8081/). Port 8081 dipilih karena Shopify berjalan di 8080. Jika memakai port lain, salin `env` ke `.env`, setel `app.baseURL` ke URL dengan port tersebut, lalu jalankan server dengan argumen `--port` yang sama.

Bootstrap 5.3.9, ikon, dan gambar disajikan dari `public/assets/`. Demo bisa dibuka tanpa koneksi internet setelah Composer selesai memasang dependensi.

### Siapkan autentikasi

1. Buat database `db_shopease` dan akun MySQL yang punya izin pada database tersebut.
2. Gunakan pengaturan `database.default.*` di template `env` sebagai acuan konfigurasi lokal. Tetapkan host, port, nama database, nama akun, dan sandinya di `.env`. Jika memakai environment proses PHP, gunakan nama dengan garis bawah seperti `database_default_hostname` agar `php spark serve` mewariskan konfigurasinya ke server.
3. Dari folder ShopEase, jalankan migrasi `php spark migrate` untuk membuat tabel `users`.
4. Buka [Daftar](http://localhost:8081/register), buat akun, lalu masuk lewat [Masuk](http://localhost:8081/login). Akun baru mendapat peran Customer.

Untuk menguji akses Admin atau Operator di database lokal, daftarkan akun uji lewat formulir, lalu ubah perannya di MySQL dengan akun pengelola database. Contoh berikut mengasumsikan kedua alamat contoh sudah terdaftar.

```sql
UPDATE users SET role = 'admin' WHERE email = 'admin@example.test';
UPDATE users SET role = 'operator' WHERE email = 'operator@example.test';
```

| URL | Fungsi |
| --- | --- |
| `GET /register` dan `POST /register` | Tampilkan formulir dan buat akun Customer |
| `GET /login` dan `POST /login` | Tampilkan formulir dan periksa kredensial |
| `POST /logout` | Akhiri sesi |
| `GET /customer` | Halaman akun Customer |
| `GET /admin` | Halaman akun Admin |
| `GET /operator` | Halaman akun Operator |

Login mengarahkan pengguna ke halaman sesuai peran. Pengunjung yang membuka halaman akun diarahkan ke login. Akun dengan peran lain mendapatkan respons `403`. Formulir memakai token CSRF berbasis sesi, dan login membatasi percobaan per alamat IP.

## Halaman katalog publik

| URL | Controller | View |
| --- | --- | --- |
| `GET /` | `HomeController::index` | `frontend/home` |
| `GET /katalog` | `CatalogController::index` | `frontend/catalog` |
| `GET /about` | `HomeController::about` | `frontend/about` |
| `GET /contact` | `HomeController::contact` | `frontend/contact` |

Pemetaan ada di `app/Config/Routes.php`. Auto routing nonaktif. Contoh alur demo dari `GET /katalog` adalah route → `CatalogController::index` → pengelompokan data dari `app/Config/DemoCatalog.php` → `frontend/catalog` yang memakai layout bersama `app/Views/layouts/store.php`. Beranda dan katalog memakai komponen kartu serta gambar yang sama.

## Verifikasi yang dijalankan

```bash
php spark routes
vendor/bin/phpunit --no-coverage
```

- **Server lokal.** Empat URL di atas mengembalikan HTTP 200. URL yang tidak dikenal mengembalikan 404.
- **Data katalog.** Tes mencakup route, auto-routing nonaktif, urutan berdasarkan tanggal penambahan dan jumlah penjualan contoh, urutan nama saat hasil seri, kecocokan nama dan harga dengan katalog, kecocokan tautan kategori dengan bagian katalog, data kosong, dan pemilihan gambar pengganti lokal.
- **Autentikasi.** Tes mencakup registrasi, validasi, email duplikat, penyimpanan hash, proteksi formulir, login dan logout, serta akses tiap peran.
- **Browser.** Menu menuju empat halaman pada lebar 1.280 px dan 375 px, tanpa gulir horizontal. Tiga tautan kategori beranda menuju bagian katalog yang tepat. Tombol **Lihat katalog** membuka katalog.
- **Keyboard.** Tombol Tab menampilkan fokus pada tautan lompat ke konten, tombol katalog, dan tombol menu ponsel. Enter membuka tujuan atau memperluas menu. Tab masuk ke tautan setelah menu terbuka.
- **Gambar gagal dimuat.** URL gambar banner yang sengaja dibikin tidak tersedia di tab uji diganti oleh gambar pengganti lokal.

Pengujian browser katalog menggunakan Chromium dengan ukuran layar yang disimulasikan. Produk, harga, penjualan, dan kontak adalah data demo. Basis data menyimpan akun pengguna.

## Aset

- `collection-studio.png` dan `collection-essentials.png` adalah gambar promosi dan contoh produk asli yang dibuat untuk ShopEase dengan generator gambar dan disimpan lokal. Tiap berkas memuat empat bingkai gambar yang ditampilkan sesuai kartu.
- Logo, ikon kategori, dan gambar pengganti dibuat untuk proyek ini.
- Bootstrap disertakan dengan [lisensi MIT](public/assets/bootstrap/LICENSE).
