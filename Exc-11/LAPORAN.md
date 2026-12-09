# Laporan Praktikum Laravel (`Exc-11`)

## 1. Preparation & Environment

| Komponen | Versi | Fungsi |
| --- | --- | --- |
| PHP | `8.5.4` | Bahasa pemrograman backend |
| Composer | `2.9.5` | Dependency manager PHP |
| Laravel | `v13.11.0` (`laravel/framework v13.46.0`) | Framework aplikasi web |
| Database | SQLite (`database/database.sqlite`) | Database default |

Perintah pengecekan versi:

```bash
php -v
composer -V
```

---

## 2. Pembuatan Project Laravel (`Exc-11`)

Project dibuat langsung di folder `Exc-11` menggunakan Composer:

```bash
composer create-project laravel/laravel Exc-11
```

Menjalankan server lokal:

```bash
cd Exc-11
php artisan serve
```

Server berjalan di `http://127.0.0.1:8000` (tekan `Ctrl + C` untuk menghentikan server).

---

## 3. Router (`routes/web.php`)

Router memetakan URL permintaan pengguna ke closure atau method Controller.

File: `Exc-11/routes/web.php`

```php
<?php

use App\Http\Controllers\SiteController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/halo', function () {
    return 'Halo, bro';
});

Route::get('/halo-juga', [SiteController::class, 'haloJuga']);
```

- `Route::get('/halo', ...)`: langsung mengembalikan teks `'Halo, bro'` tanpa Controller.
- `Route::get('/halo-juga', [SiteController::class, 'haloJuga'])`: meneruskan request ke method `haloJuga()` pada `SiteController`.

---

## 4. Controller (`app/Http/Controllers/SiteController.php`)

Controller mengatur logika aplikasi dan memanggil View agar struktur kode terpisah dari routing dan HTML.

File: `Exc-11/app/Http/Controllers/SiteController.php`

```php
<?php

namespace App\Http\Controllers;

class SiteController extends Controller
{
    public function haloJuga()
    {
        return view('halo_juga');
    }
}
```

- `view('halo_juga')` merender file `resources/views/halo_juga.blade.php`.

---

## 5. View Blade (`resources/views/halo_juga.blade.php`)

View menggunakan template engine Blade (`.blade.php`) untuk menyusun tampilan HTML.

File: `Exc-11/resources/views/halo_juga.blade.php`

```html
<!DOCTYPE html>
<html>
<head>
    <title>Halo Bro</title>
</head>
<body>
    <h1>Halo juga, bro!</h1>
    <p>Ini adalah halaman Laravel pertamaku.</p>
</body>
</html>
```

---

## 6. Verifikasi & Pengujian

1. Pengecekan daftar route:

```bash
php artisan route:list --path=halo
```

Route yang terdaftar:

- `GET|HEAD halo` → `routes/web.php:10`
- `GET|HEAD halo-juga` → `SiteController@haloJuga`

2. Pengujian otomatis (`tests/Feature/HelloBroTest.php`):

```bash
php artisan test tests/Feature/HelloBroTest.php
```

Hasil: **2 tests, 7 assertions, semua lulus** (`test_halo_route_returns_expected_text` dan `test_halo_juga_route_renders_blade_view`).

---

## 7. Hasil Implementasi

### Tampilan default Laravel (`/`)

![Tampilan default Laravel](screenshots/01-welcome.png)

### Tampilan endpoint `/halo`

![Tampilan endpoint /halo](screenshots/02-halo.png)

### Tampilan endpoint `/halo-juga`

![Tampilan endpoint /halo-juga](screenshots/03-halo-juga.png)
