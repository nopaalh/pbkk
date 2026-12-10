# CineVault — Aplikasi Pemesanan Tiket Bioskop (FR-01 s.d. FR-08, Sprint 1–5)

Aplikasi web pemesanan tiket bioskop berbasis CodeIgniter 4 sesuai PRD
v1.0: scaffold CI4, Docker MySQL 8, 15 tabel + 15 model, seeder akun
demo, autentikasi empat peran (FR-01, Sprint 1), katalog dan jadwal
(Sprint 2), peta kursi dan reservasi atomik (Sprint 3), pembayaran
simulasi/webhook, e-tiket QR/PDF, dan check-in usher (Sprint 4), serta
dashboard analitik, laporan, dan ekspor CSV/PDF (FR-08, Sprint 5).
Rincian dan bukti pengujian Sprint 5 ada di `LAPORAN.md`.

## Versi (terverifikasi)

| Komponen | PRD | Aktual di proyek ini |
| --- | --- | --- |
| PHP | 8.5 | 8.5.4 (`composer.json`: `^8.5`) |
| CodeIgniter | `^4.7` | 4.7.7 |
| PHPUnit | 10.5 | 10.5.67 |
| MySQL | 8 | image `mysql:8.4` via Docker Compose |
| SQLite | 3 (tes) | SQLite3 in-memory untuk PHPUnit |
| Chart.js | 4.4.3 | 4.4.3 lokal `public/assets/js/chart.umd.min.js` (lisensi MIT di `public/assets/js/CHARTJS-LICENSE.md`), tanpa CDN |

## Cara menjalankan (lokal)

1. Salin konfigurasi contoh, lalu sesuaikan:

   ```bash
   cp .env.example .env
   ```

2. Jalankan MySQL 8:

   ```bash
   docker compose up -d
   ```

3. Migrasi 15 tabel dan data demo:

   ```bash
   php spark migrate
   php spark db:seed CineVaultSeeder
   ```

4. Jalankan aplikasi:

   ```bash
   php spark serve
   ```

Akun demo (dari PRD §4.2, khusus lokal):

| Peran | Email | Kata sandi |
| --- | --- | --- |
| admin | admin@cinevault.id | Admin123! |
| cinema_manager | manager@cinevault.id | Manager123! |
| usher | usher@cinevault.id | Usher123! |
| customer | customer@cinevault.id | Customer123! |

## Aturan akses Sprint 1

- **admin** global: melihat semua data dan mengelola semua pengguna (`/admin/users`).
- **cinema_manager** dibatasi ke datanya sendiri: daftar studio hanya
  menampilkan studio dengan `studios.manager_id` = akun yang login.
- **usher** hanya berhak atas studio yang ditugaskan lewat `studio_ushers`
  dan memakai `/usher/checkin` (pemindai kamera `facingMode:
  'environment'` huruf kecil + fallback input manual) khusus studio
  tugasnya. Kamera fisik belum pernah diuji end-to-end di perangkat
  nyata; yang teruji adalah jalur token manual dan render QR.
- **customer**: registrasi selalu menghasilkan peran `customer`. Input
  `role`/`role_id` dari form diabaikan, `role_id` tidak ada di
  `UserModel::$allowedFields`, password di-hash, sesi diregenerasi saat
  login, dan seluruh form POST dilindungi CSRF. Percobaan login gagal
  dibatasi 10 per menit per IP (Throttler CI4, kunci per IP sehingga
  rotasi email tidak meloloskan batas), dan token lupa sandi hanya
  disimpan sebagai digest SHA-256 beserta masa berlakunya.

## Skema basis data

`database/schema.sql` adalah DDL MySQL yang sama dengan migrasi CI4 di
`app/Database/Migrations/2026-12-09-000001_CreateCineVaultTables.php`
(15 tabel: roles, users, genres, studios, movies, studio_seats,
studio_ushers, showtimes, bookings, booking_seats, payments,
payment_logs, e_tickets, check_ins, activity_logs). Perbedaan sadar dari
PRD §4.2: tabel `studios` mendapat kolom tambahan `manager_id` agar
kepemilikan studio oleh manajer eksplisit, `users` mendapat
`reset_expires_at` agar token lupa sandi mempunyai masa berlaku, dan
Sprint 5 menambah `showtimes.capacity_snapshot` (kapasitas beku saat
jadwal dibuat; data lama di-backfill dari kursi aktif, minimal
sebesar kursi Sold — sifatnya perkiraan).

## Pengujian

```bash
# Seluruh tes (SQLite in-memory, termasuk UAT 1–2 Sprint 1)
vendor/bin/phpunit --no-coverage

# Tes Sprint 1 saja
vendor/bin/phpunit --no-coverage tests/feature/CineVaultSprint1Test.php
```

Hasil akhir Sprint 5 **105 tes lulus, 1179 assertion** (SQLite
in-memory, termasuk `CineVaultSprint5Test` 11 tes dan
`CineVaultSystemTest` 2 tes untuk FR-08/UAT 10). Migrasi, rollback,
`database/schema.sql`, dan agregat laporan juga diverifikasi pada
MySQL 8.4 terisolasi (kontainer sekali pakai, sudah dihapus); rincian
angka dan batas uji ada di `LAPORAN.md`.

## Sprint 2–3 (katalog, jadwal, reservasi)

Zona waktu bisnis aplikasi adalah `Asia/Jakarta`: nilai
`show_date`/`start_time` yang tersimpan dibaca sebagai jam dinding
Jakarta apa adanya. Sprint 2 menambah CRUD film/studio/jadwal dengan
kunci baris studio → film dan indeks
`idx_showtimes_studio_date_start` + `idx_movies_status_genre`.

Sprint 4 (FR-05/06/07) menambah pembayaran simulasi dan tiket:
pelanggan membuat referensi pembayaran Pending dari dashboard
(`POST /customer/bookings/{id}/payments`, lima metode PRD, jumlah
selalu dari snapshot server), lalu mengonfirmasikannya lewat simulasi
sandbox, verifikasi manual admin/manajer pemilik jadwal di
`/admin/payments`, atau webhook bertanda tangan HMAC-SHA256 di
`POST /webhooks/payment` (satu-satunya POST bebas CSRF; secret dari
`cinevault.webhookSecret`, kosong = gagal tertutup). Ketiga jalur
berakhir di `PaymentService` yang sama: kunci showtime → booking →
kursi → payment → tiket, booking menjadi Paid, kursi Sold, satu
payment terkonfirmasi dan satu e-tiket per kursi terbit atomik.
Pembayaran terkonfirmasi yang datang setelah booking Expired/
Cancelled atau sudah terbayar lewat pembayaran lain dicatat sebagai
`Review` untuk ditinjau (bukan pendapatan, tanpa tiket). E-tiket
pemilik tersedia di `/customer/tickets` dengan QR SVG ECC M dari
`chillerlan/php-qrcode` (5.0.5) dan unduhan PDF 1.4; check-in usher
di `/usher/checkin` memakai html5-qrcode 2.0.9 yang disimpan lokal
di `public/assets/js/html5-qrcode.min.js` dengan fallback input
manual, dan hanya untuk usher yang ditugaskan pada studio tiket.
Migrasi Sprint 4 menambah indeks `idx_payments_status_created`.
Tesnya: `tests/feature/CineVaultSprint4Test.php` (UAT 5/7/8/9).

Sprint 3 (FR-04) menambah peta kursi publik
`GET /showtimes/{id}/seats` untuk jadwal yang masih bisa dipesan,
reservasi atomik `POST /customer/bookings`, dan pembatalan pemilik
`POST /customer/bookings/{id}/cancel`. `BookingService` mengunci baris
showtime → booking → kursi dalam transaksi, melepaskan booking Pending
yang `expired_at`-nya sudah lewat (tepat 15 menit, `now >= expired_at`)
sebelum peta dirender atau keputusan diambil, dan selalu menghitung
harga di server (harga dasar + tier per kursi, biaya Rp4.000/kursi,
diskon 0). Reservasi baru ditutup saat jam tayang mulai. Jadwal tidak
dapat dihapus, dibatalkan, atau diubah materialnya (waktu/film/studio)
selama masih ada booking Pending hidup atau Paid; perubahan harga saja
tetap boleh dan snapshot kursi lama tidak berubah.

Untuk demo yang bisa langsung dipesan setelah seeder utama:

```bash
php spark db:seed CineVaultSprint3DemoSeeder
```

Seeder demo Sprint 3 ini idempotent: ia memakai ulang film demo dan
satu jadwal mendatang di Studio 1 tanpa menimpa data aktif. Migrasi
Sprint 3 (`2026-12-10-000003_AddSprint3BookingIndexes`) menambah indeks
`idx_booking_seats_showtime_status` dan `idx_bookings_status_expired`
(dan sinkron di `database/schema.sql`). Tes Sprint 3:
`tests/feature/CineVaultSprint3Test.php` (UAT 4 dan UAT 6); konkurensi
dua koneksi dibuktikan terpisah di MySQL 8.

## Sprint 5 (FR-08, UAT 10): dashboard analitik dan ekspor laporan

`GET /admin/dashboard` (admin + cinema_manager) menampilkan empat KPI,
grafik batang Chart.js 4.4.3 lokal per `movie_id` (judul sebagai
label), dan 10 transaksi Paid terbaru. `GET /admin/reports` menambah
filter periode serta tabel per film dan per transaksi; unduhannya
`GET /admin/reports/export/csv` dan `.../export/pdf`. Semua keluaran
membaca satu dataset `App\Services\ReportService` dengan lingkup dari
sesi: admin global, manajer hanya `showtimes.manager_id` historis
miliknya; customer/usher mendapat 403 dari filter rute. Data pembeli
(nama/email) tidak pernah ditampilkan atau diekspor.

Dua basis tanggal dipakai dan dijelaskan di UI serta kedua ekspor:

- **Basis pembayaran** — pendapatan bruto (termasuk biaya layanan)
  hanya dari `payment_status = Paid` dengan `paid_at` pada periode;
  kursi Sold dan rasio check-in (`Used / (Valid + Used)`, 0 bila
  kosong) dihitung dari booking kelompok pembayaran Paid yang sama.
  Payment Review/Pending/Failed tidak pernah dijumlahkan.
- **Basis tanggal tayang** — okupansi: semua kursi Sold pada
  showtime `scheduled` yang belum dihapus dengan `show_date` pada
  periode (termasuk yang dibayar sebelum periode), dibagi jumlah
  `capacity_snapshot` seluruh showtime itu termasuk yang kosong.

Periode default adalah 30 hari inklusif berakhir hari ini
(Asia/Jakarta). Tanggal harus ISO `YYYY-MM-DD` yang nyata dan
`from <= to`; yang tidak valid ditolak dengan pesan jelas — di
halaman berupa redirect berpesan error, di unduhan berupa HTTP 400
tanpa file. Riwayat Paid tetap terhitung bila film diarsipkan atau
jadwal di-soft-delete sesudahnya.

`capacity_snapshot` dibekukan saat jadwal dibuat dan saat studio
jadwal diganti (di bawah lock studio yang sudah ada di
`ShowtimeController`), dipertahankan setelah resize studio atau
ubah harga, dan diisi otomatis lewat callback `ShowtimeModel` untuk
panggilan model langsung. Migrasi Sprint 5
(`2026-12-10-000005_AddSprint5CapacitySnapshot`, reversibel dan
sinkron di `database/schema.sql`) me-backfill data lama dari kursi
aktif studio dengan lantai sebesar kursi Sold; angka lama itu
perkiraan karena denah asli saat tayang tidak tercatat.

CSV diawali BOM UTF-8, satu baris per pembayaran Paid plus baris
TOTAL dan ringkasan; sel teks yang menyerupai formula spreadsheet
(`=`, `+`, `-`, `@` di awal) diberi awalan `'` agar tetap teks.
PDF 1.4 dibangun manual dan berpaginasi (ringkasan KPI, per film,
lalu semua transaksi, dengan footer halaman). Tesnya:
`tests/feature/CineVaultSprint5Test.php` dan alur ujung-ke-ujung
registrasi → booking 2 kursi → bayar simulasi → tiket/PDF →
check-in → KPI/ekspor di `tests/feature/CineVaultSystemTest.php`
(contoh: Rp98.000, okupansi 2/96 = 2,08%, check-in 50%). Catatan:
kamera fisik tetap belum teruji (pengaturan `facingMode:
'environment'` huruf kecil dipertahankan, fallback manual selalu
ada) dan versi QR scanner/library Sprint 4 tidak diubah.
