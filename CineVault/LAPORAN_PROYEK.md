Link Source Code : [ISI LINK REPOSITORY KELOMPOK]

Kelompok :

- [ISI NAMA ANGGOTA 1 (NRP)]
- [ISI NAMA ANGGOTA 2 (NRP)]
- [ISI NAMA ANGGOTA 3 (NRP)]

> **Ringkasan :** **CineVault - Online Cinema Ticket Booking & Management System** adalah aplikasi web pemesanan tiket bioskop berbasis **CodeIgniter 4 (CI4)**, **PHP 8.5**, **MySQL 8**, dan **CSS custom gaya Oyenza Studio**. Aplikasi ini mengimplementasikan seluruh modul MVP pada PRD v1.0: autentikasi & RBAC 4 peran, manajemen film/genre/studio dengan auto-generate kursi, penjadwalan tayang anti-bentrok, pemilihan kursi interaktif & reservasi atomik, pembayaran simulasi 5 metode + webhook HMAC-SHA256 idempotent, penerbitan E-Ticket QR Code ISO/IEC 18004 + PDF 1.4, check-in usher anti-duplikasi, serta dashboard analitik Chart.js dan ekspor laporan CSV (UTF-8 BOM) & PDF 1.4 berpaginasi.

---

## **Daftar Isi**

1. Latar Belakang & Ruang Lingkup
2. Teknologi & Design System
3. Arsitektur Aplikasi & Alur End-to-End
4. Struktur Proyek (`CineVault/`)
5. Hak Akses & RBAC (4 Peran)
6. Rancangan Database (15 Tabel & ERD)
7. Implementasi Service Layer & Aturan Bisnis
8. Daftar Endpoint & Routing
9. Keamanan, Webhook HMAC, & Audit Log
10. Hasil Pengujian Otomatis (PHPUnit & 10 Skenario UAT)
11. Panduan Instalasi & Menjalankan Aplikasi
12. Screenshot Hasil Aplikasi

---

## **1. Latar Belakang & Ruang Lingkup**

Penjualan tiket bioskop secara manual rentan terhadap pencatatan yang tidak pasti, double-booking kursi pada jam tayang populer, antrean check-in yang lambat, serta kesulitan merekap pendapatan per film dan studio. **CineVault** menyelesaikan masalah tersebut dengan 8 modul utama (FR-01 s.d. FR-08):

| No | Modul | Ringkasan Fitur yang Diimplementasikan |
| --- | --- | --- |
| 1 | **Authentication & RBAC** | Registrasi (selalu `customer`), login, logout, permintaan reset password, manajemen user khusus admin, dan 4 peran (`admin`, `cinema_manager`, `usher`, `customer`) dengan filter `auth`/`role`. |
| 2 | **Manajemen Film, Genre & Studio** | Katalog publik dengan pencarian dan filter, CRUD film dengan poster tervalidasi dan status `coming_soon`/`now_showing`/`archived`, CRUD studio dengan auto-generate denah kursi (A1..F8) bertingkat Regular/Sweetbox/VIP. |
| 3 | **Penjadwalan Tayang** | CRUD showtime; `end_time` dihitung server (durasi film + jeda bersih 15 menit), kepemilikan selalu dari studio, dan penolakan jadwal yang bertabrakan waktu di studio yang sama (termasuk melewati tengah malam). |
| 4 | **Pemilihan Kursi & Reservasi Atomik** | Peta kursi interaktif, reservasi dengan transaksi + row locking anti-double-booking, harga snapshot server (`unit_price` = dasar + modifier kursi, biaya layanan Rp4.000/kursi), kedaluwarsa 15 menit, pembatalan oleh pemilik. |
| 5 | **Pembayaran & Webhook** | 5 metode simulasi (QRIS, BCA VA, GoPay, OVO, Kartu Kredit), tiga jalur verifikasi berbagi satu jalur finalisasi (sandbox, verifikasi manual admin/manajer pemilik, webhook HMAC), `Paid` + kursi `Sold` + tiket terbit secara atomik dan idempotent. |
| 6 | **E-Ticket & PDF** | Satu e-tiket per kursi setelah `Paid`, `ticket_code` unik, `qr_token` kriptografis 64-hex, QR Code SVG ISO/IEC 18004 ECC M, dan unduh PDF 1.4 — hanya untuk pemilik tiket. |
| 7 | **QR Validation & Check-In** | Halaman check-in usher dengan pemindai kamera browser (`html5-qrcode`, `facingMode: 'environment'`) dan fallback input manual, validasi penugasan studio, transisi `Valid → Used` atomik, scan ulang ditolak. |
| 8 | **Dashboard & Reporting** | 4 KPI (pendapatan Paid, kursi Sold, okupansi, rasio check-in), grafik batang Chart.js per film, transaksi terbaru, filter periode, serta ekspor CSV UTF-8 BOM dan PDF 1.4 berpaginasi dari satu dataset `ReportService`. |

---

## **2. Teknologi & Design System**

### **2.1 Technology Stack**

| Komponen | Teknologi / Versi |
| --- | --- |
| **Backend Framework** | CodeIgniter 4 (`codeigniter4/framework ^4.7`, terpasang 4.7.7) |
| **Bahasa Pemrograman** | PHP `^8.5` (terverifikasi 8.5.4) |
| **Database** | MySQL 8.4 via Docker Compose (`db_cinevault`), SQLite in-memory (PHPUnit) |
| **UI** | CSS custom (`public/assets/css/cinevault.css`), gaya Oyenza Studio — tanpa framework CSS |
| **Grafik** | Chart.js `4.4.3` lokal (`public/assets/js/chart.umd.min.js`, lisensi MIT disertakan), tanpa CDN |
| **QR Code Generator** | `chillerlan/php-qrcode` terpasang `5.0.5` (SVG ISO/IEC 18004, ECC Level M). Catatan: PRD menulis `^6.0`; versi aktual yang terpasang dan teruji adalah 5.0.5 |
| **QR Code Scanner** | `html5-qrcode` terpasang `2.0.9` lokal (`public/assets/js/html5-qrcode.min.js`). Catatan: PRD menulis v2.3.8; kamera fisik belum diuji end-to-end |
| **PDF & CSV Export** | Native PDF 1.4 generator (`TicketService` untuk tiket, `ReportService` untuk laporan) & UTF-8 BOM CSV (`ReportService`) |
| **Testing** | PHPUnit `10.5.67` |

### **2.2 Design System (`public/assets/css/cinevault.css`)**

| Elemen | Nilai | Penggunaan |
| --- | --- | --- |
| **Sidebar** | `#f2f2f4` | Sidebar kiri terang 260px gaya macOS |
| **CTA / Primary** | `#0071e3` | Tombol pill, menu aktif, kursi terpilih, seri grafik |
| **Stage** | `#000000` | Panggung peta kursi dan elemen khusus |
| **Warna hangat** | `#bf4800` / `#fff1e5` | Badge highlight (tier VIP, rating usia) |
| **Aksen kursi** | `#f0892e` | Kursi VIP/Sweetbox |
| **Background** | `#ffffff` / `#f5f5f7` | Kanvas dan band selang-seling, kartu radius 28px |
| **Typography** | SF Pro / Inter / Mono | Font utama; monospace untuk kode kursi/QR |

---

## **3. Arsitektur Aplikasi & Alur End-to-End**

Aplikasi memisahkan tanggung jawab menjadi **Controller** (request/response, validasi input, scoping aktor dari sesi), **Service Layer** (logika transaksi: booking, pembayaran, tiket, check-in, laporan), **Model** (akses data), **Filter** (autentikasi, RBAC, CSRF), dan **View** (antarmuka custom CSS responsif).

```
Browser (Customer / Admin / Cinema Manager / Usher)
      │
      ▼
Routes.php ──► Filters (CSRF, AuthFilter, RoleFilter)
      │
      ▼
Controllers (Auth, Catalog, Booking, Payment, Ticket, CheckIn,
             Dashboard, Admin\{Genre,Movie,Studio,Showtime,Payment,User,Report})
      │
      ▼
Service Layer (BookingService, PaymentService, TicketService,
               CheckInService, ReportService)
      │  [Database Transaction + Row Locking + Idempotency]
      ▼
Models (15 CI4 Models) ──► MySQL 8 (db_cinevault) / SQLite (tes)
```

### **Alur Transaksi End-to-End**

1. **Admin/Cinema Manager** membuat film, studio (denah kursi ter-generate otomatis), dan jadwal tayang.
2. **Customer** membuka katalog `/movies`, memilih film dan jadwal, lalu membuka peta kursi `/showtimes/{id}/seats`.
3. **`BookingService`** melepaskan booking `Pending` kedaluwarsa, mengunci baris showtime → booking → kursi dalam satu transaksi, memvalidasi kursi belum `Reserved`/`Sold`, dan membuat booking `Pending` dengan `expired_at = +15 menit` beserta harga snapshot server.
4. **Customer** membuat referensi pembayaran `Pending` (5 metode simulasi; nominal selalu dari snapshot booking, nominal kiriman klien diabaikan) di `/customer/bookings/{id}/payments`.
5. **Pembayaran terverifikasi** melalui salah satu dari tiga jalur yang berakhir di `PaymentService` yang sama (sandbox customer, verifikasi manual admin/manajer pemilik jadwal, atau webhook `POST /webhooks/payment`):
    - Di bawah lock showtime: booking menjadi `Paid`, kursi menjadi `Sold`, dan `TicketService` menerbitkan tepat satu e-tiket per kursi secara atomik.
    - Pembayaran sah yang tiba setelah booking `Expired`/`Cancelled` atau sudah dibayar pembayaran lain dicatat sebagai `Review` untuk ditinjau — tanpa tiket dan tidak pernah menjadi pendapatan.
6. **Customer** membuka `/customer/tickets` untuk melihat QR Code, atau mengunduh PDF tiket (`/customer/tickets/{code}/pdf`).
7. **Usher** membuka `/usher/checkin`, memindai QR dengan kamera atau mengetik kode/token → validasi atomik mengecek pembayaran `Paid` dan penugasan studio, mengubah tiket menjadi `Used`, dan mencatat `check_ins`. Scan ulang ditolak (`ALREADY_USED`); usher studio lain hanya mendapat `FORBIDDEN_STUDIO` tanpa membocorkan status tiket.
8. **Admin/Cinema Manager** memantau dashboard `/admin/dashboard` dan mengunduh laporan CSV/PDF di `/admin/reports` — semuanya dari dataset `ReportService` yang sama.

---

## **4. Struktur Proyek (`CineVault/`)**

```
CineVault/
├── app/
│   ├── Config/
│   │   ├── Filters.php                # CSRF global (kecuali webhooks/payment), auth, role
│   │   └── Routes.php                 # Routing publik, auth, customer, usher, admin, webhook
│   ├── Controllers/
│   │   ├── AuthController.php         # Login, register, logout, forgot-password
│   │   ├── BaseController.php         # Helper dasar
│   │   ├── BookingController.php      # Peta kursi publik, reservasi, cancel pemilik
│   │   ├── CatalogController.php      # Katalog film/studio publik + poster
│   │   ├── CheckInController.php      # Scanner & check-in usher
│   │   ├── DashboardController.php    # Dashboard customer & analitik admin/manajer
│   │   ├── PaymentController.php      # Buat pembayaran, sandbox, webhook
│   │   ├── TicketController.php       # Daftar/detail e-tiket pemilik, QR, PDF
│   │   └── Admin/
│   │       ├── GenreController.php, MovieController.php, StudioController.php
│   │       ├── ShowtimeController.php # Jadwal + anti-bentrok + snapshot kapasitas
│   │       ├── PaymentController.php  # Antrean verifikasi manual
│   │       ├── ReportController.php   # Laporan periode + ekspor CSV/PDF
│   │       ├── UserController.php     # CRUD pengguna (admin)
│   │       └── ActorTrait.php         # Helper aktor/kepemilikan dari sesi
│   ├── Database/
│   │   ├── Migrations/                # 5 migrasi: 15 tabel → indeks S2/S3/S4 → capacity_snapshot S5
│   │   └── Seeds/                     # CineVaultSeeder + CineVaultSprint3DemoSeeder
│   ├── Filters/
│   │   ├── AuthFilter.php
│   │   └── RoleFilter.php
│   ├── Models/                        # 15 model (satu per tabel)
│   ├── Services/
│   │   ├── BookingService.php         # Reservasi atomik + kedaluwarsa + harga server
│   │   ├── PaymentService.php         # Finalisasi Paid/Review + webhook HMAC idempotent
│   │   ├── TicketService.php          # QR SVG + PDF tiket 1.4
│   │   ├── CheckInService.php         # Validasi check-in atomik usher tertugaskan
│   │   └── ReportService.php          # Satu dataset KPI/grafik/laporan/CSV/PDF
│   └── Views/
│       ├── layouts/main.php           # Shell sidebar + topbar frosted per peran
│       ├── home/, catalog/            # Portal publik & katalog
│       ├── auth/                      # login, register, forgot
│       ├── booking/seatmap.php        # Panggung hitam peta kursi interaktif
│       ├── tickets/                   # E-tiket pemilik + QR
│       ├── usher/checkin.php          # Scanner kamera + input manual
│       ├── dashboard/                 # customer, admin (analitik), usher
│       └── admin/                     # genres, movies, studios, showtimes, payments, users, reports
├── database/schema.sql                # DDL MySQL yang sinkron dengan migrasi CI4
├── public/assets/css/cinevault.css
├── public/assets/js/                  # cinevault.js, html5-qrcode.min.js, chart.umd.min.js (+ lisensi Chart.js)
├── screenshots/                       # Bukti QA browser Sprint 5 (desktop & HP)
├── tests/feature/                     # CineVaultSprint1Test … Sprint5Test, CineVaultSystemTest
├── LAPORAN.md                         # Laporan Sprint 5 (FR-08): rumus, walkthrough, bukti, batas uji
├── LAPORAN_PROYEK.md                  # Dokumen ini
└── docker-compose.yml                 # MySQL 8.4 untuk pengembangan lokal
```

---

## **5. Hak Akses & RBAC (4 Peran)**

Lingkup data selalu diputuskan server-side dari sesi: admin global, cinema_manager hanya miliknya, usher hanya studio tugasnya.

| Fitur / Modul | Admin | Cinema Manager | Usher | Customer |
| --- | --- | --- | --- | --- |
| Jelajah katalog publik (`/`, `/movies`, `/studios`) | Ya | Ya | Ya | Ya |
| Peta kursi & reservasi (`/showtimes/{id}/seats`, `POST /customer/bookings`) | — | — | — | Ya (login) |
| Dashboard analitik & laporan/ekspor (`/admin/dashboard`, `/admin/reports`) | Global | Jadwal milik sendiri (`showtimes.manager_id` historis) | Tidak (403) | Tidak (403) |
| Kelola pengguna (`/admin/users`) | Ya | Tidak | Tidak | Tidak |
| CRUD film/genre/studio/jadwal | Semua | Milik sendiri | Tidak | Tidak |
| Verifikasi pembayaran manual | Semua | Jadwal miliknya saja | Tidak | Tidak |
| E-tiket & PDF tiket | — | — | — | Milik sendiri saja (orang lain 404) |
| Check-in (`/usher/checkin`) | Tidak | Tidak | Studio yang ditugaskan saja | Tidak |

### **Akun Demo (`CineVaultSeeder`)**

| Role | Email | Password | Halaman Awal |
| --- | --- | --- | --- |
| admin | `admin@cinevault.id` | `Admin123!` | `/admin/dashboard` |
| cinema_manager | `manager@cinevault.id` | `Manager123!` | `/admin/dashboard` |
| usher | `usher@cinevault.id` | `Usher123!` | `/usher/checkin` |
| customer | `customer@cinevault.id` | `Customer123!` | `/customer/dashboard` |

---

## **6. Rancangan Database (15 Tabel & ERD)**

### **6.1 Relasi ERD**

```
roles 1───N users
users 1───N studios (manager_id)        users 1───N movies (manager_id)
users 1───N showtimes (manager_id historis)
genres 1───N movies
studios 1───N studio_seats              studios 1───N studio_ushers
users (usher) 1───N studio_ushers
movies 1───N showtimes                  studios 1───N showtimes
users 1───N bookings                    showtimes 1───N bookings
bookings 1───N booking_seats            showtimes 1───N booking_seats
studio_seats 1───N booking_seats
bookings 1───N payments                 payments 1───N payment_logs
booking_seats 1───1 e_tickets           e_tickets 1───N check_ins
users (usher) 1───N check_ins           users 1───N activity_logs
```

### **6.2 Ringkasan 15 Tabel**

| No | Tabel | Kolom Utama & Constraint |
| --- | --- | --- |
| 1 | `roles` | `id (PK)`, `role_name (UNIQUE: admin, cinema_manager, usher, customer)`, `description` |
| 2 | `users` | `id (PK)`, `role_id (FK)`, `name`, `email (UNIQUE)`, `password` (hash), `phone`, `status`, `reset_token`, `reset_expires_at`, `deleted_at` |
| 3 | `genres` | `id (PK)`, `genre_name (UNIQUE)`, `slug (UNIQUE)`, `description` |
| 4 | `studios` | `id (PK)`, `studio_name`, `branch_name`, `studio_type`, `rows_count`, `cols_count`, `manager_id (FK)`, `status` |
| 5 | `movies` | `id (PK)`, `manager_id (FK)`, `genre_id (FK)`, `title`, `slug (UNIQUE)`, `synopsis`, `duration_minutes`, `age_rating`, `director`, `poster`, `release_date`, `status`, `deleted_at` |
| 6 | `studio_seats` | `id (PK)`, `studio_id (FK)`, `seat_code` (unik per studio), `row_label`, `col_number`, `seat_tier`, `price_modifier`, `is_active` |
| 7 | `showtimes` | `id (PK)`, `movie_id (FK)`, `studio_id (FK)`, `manager_id (FK, historis)`, `show_date`, `start_time`, `end_time`, `base_price`, `capacity_snapshot`, `max_seats_per_order`, `status`, `deleted_at` |
| 8 | `bookings` | `id (PK)`, `booking_code (UNIQUE)`, `user_id (FK)`, `showtime_id (FK)`, `subtotal`, `convenience_fee`, `discount`, `total_amount`, `status (Pending/Paid/Expired/Cancelled)`, `expired_at`, `customer_*` |
| 9 | `booking_seats` | `id (PK)`, `booking_id (FK)`, `showtime_id (FK)`, `studio_seat_id (FK)`, `seat_code`, `seat_tier`, `unit_price` (snapshot), `seat_status (Reserved/Sold/Released)` |
| 10 | `payments` | `id (PK)`, `booking_id (FK)`, `payment_reference (UNIQUE)`, `payment_method`, `amount`, `payment_status (Pending/Paid/Failed/Review)`, `proof_file`, `paid_at` |
| 11 | `payment_logs` | `id (PK)`, `payment_id (FK, nullable)`, `gateway_event_id (UNIQUE)`, `payload`, `signature_valid`, `processed_at` |
| 12 | `e_tickets` | `id (PK)`, `booking_seat_id (UNIQUE FK)`, `ticket_code (UNIQUE)`, `seat_code`, `attendee_name`, `attendee_email`, `qr_token (UNIQUE, 64-hex)`, `status (Valid/Used/Cancelled)`, `issued_at` |
| 13 | `check_ins` | `id (PK)`, `e_ticket_id (FK)`, `usher_id (FK)`, `checkin_time`, `status` |
| 14 | `studio_ushers` | `id (PK)`, `studio_id (FK)`, `usher_id (FK)`, `assigned_at` (unik pasangan studio+usher) |
| 15 | `activity_logs` | `id (PK)`, `user_id (FK, nullable)`, `activity`, `description`, `ip_address`, `created_at` |

Catatan sadar dari PRD: `studios.manager_id` dan `users.reset_expires_at` adalah tambahan Sprint 1 agar kepemilikan studio dan masa berlaku token reset eksplisit; `showtimes.capacity_snapshot` ditambah Sprint 5 (lihat §7.5).

### **6.3 Data Awal Seeder (`CineVaultSeeder`)**

- 4 peran, 4 akun demo (§5), 2 genre (Drama, Action), Studio 1 milik manajer demo (denah 6×8 = 48 kursi ter-generate), dan penugasan usher demo ke Studio 1.
- `CineVaultSprint3DemoSeeder` (terpisah, idempotent) menambah satu film demo dan satu jadwal mendatang yang bisa langsung dipesan, lengkap dengan `capacity_snapshot` Sprint 5.

---

## **7. Implementasi Service Layer & Aturan Bisnis**

1. **Reservasi Atomik & Anti-Double-Booking (`BookingService`)**
    - Sebelum peta kursi dirender atau keputusan diambil, booking `Pending` yang melewati `expired_at` (tepat 15 menit) dilepas kursinya (`Expired` + `Released`).
    - Reservasi mengunci baris showtime → booking → kursi dalam satu transaksi (`SELECT ... FOR UPDATE` di MySQL); hanya kursi `Reserved` baru yang dibuat bila belum ada `Reserved`/`Sold` pada kursi yang sama.
    - Harga selalu dihitung server: `unit_price = base_price + price_modifier`, `convenience_fee = Rp4.000 × jumlah kursi`, total = subtotal + fee − diskon (0).
    - Jadwal tidak dapat dihapus/dibatalkan/diubah materialnya selama masih ada booking `Pending` hidup atau `Paid`; perubahan harga saja boleh dan snapshot kursi lama tidak berubah.
2. **Anti-Bentrok Jadwal (`Admin\ShowtimeController`)**
    - Cek-bentrok membandingkan datetime nyata (`show_date` + jam), sehingga jadwal yang melewati tengah malam ikut memblokir jadwal dini hari; mulai tepat saat jadwal lain selesai diperbolehkan.
    - Check-and-save berjalan dalam satu transaksi dengan lock baris studio (→ film → showtime, urutan yang sama di semua jalur); pemilik jadwal selalu diambil dari studio secara server-side.
3. **Pembayaran & Idempotency (`PaymentService`)**
    - Satu jalur finalisasi untuk sandbox, verifikasi manual, dan webhook: kunci showtime → booking → kursi → payment → tiket; booking menjadi `Paid`, kursi `Sold`, tepat satu payment terkonfirmasi dan satu e-tiket per kursi, atomik.
    - Nominal selalu dari snapshot booking; amount kiriman klien/webhook yang tidak cocok ditolak. Klik/replay berulang tidak menggandakan tiket (satu-satunya payment `Paid` per booking dipertahankan).
    - Pembayaran sah setelah booking `Expired`/`Cancelled` atau setelah `Paid` oleh pembayaran lain dicatat `Review` (berisi `paid_at` sebagai waktu diterima) — bukan pendapatan, tanpa tiket. Inilah sebabnya aturan hitung Sprint 5 wajib menyaring `payment_status = Paid`.
4. **E-Ticket, QR & Check-In Atomik (`TicketService`, `CheckInService`)**
    - Setiap kursi `Sold` mendapat satu e-tiket dengan `ticket_code` unik (`TCK-…`) dan `qr_token` acak 64-hex; isi QR adalah token tersebut, dirender SVG ECC M. PDF tiket 1.4 memuat film, jadwal, studio, kursi, kode tiket, dan token untuk dibaca/diketik manual di pintu.
    - Akses tiket lewat `findOwnedByCode` per pengguna: milik orang lain selalu 404 (termasuk PDF-nya).
    - Check-in mengunci baris tiket, memverifikasi penugasan studio usher **sebelum** membuka status tiket (studio asing selalu `FORBIDDEN_STUDIO`), lalu mengubah `Valid → Used` + satu baris `check_ins` atomik; scan kedua ditolak `ALREADY_USED`.
5. **Laporan Satu Dataset (`ReportService`)**
    - Dashboard, grafik, halaman laporan, dan kedua ekspor memanggil satu method yang sama, supaya angka layar dan unduhan tidak mungkin berbeda.
    - **Pendapatan**: `SUM(amount)` hanya `Paid` berdasarkan `paid_at` (termasuk biaya layanan); Review/Pending/Failed tidak pernah masuk.
    - **Kursi Sold & rasio check-in** (`Used / (Valid + Used)`): dari booking kelompok pembayaran `Paid` yang sama (basis tanggal bayar), tanpa hitung ganda, nol bila kosong.
    - **Okupansi** (basis tanggal tayang yang terpisah): semua kursi `Sold` pada showtime `scheduled` yang belum dihapus dengan `show_date` dalam periode — termasuk yang dibayar sebelum periode — dibagi total `capacity_snapshot` seluruh showtime itu termasuk yang kosong.
    - Lingkup selalu dari sesi: admin global; manajer hanya `showtimes.manager_id` historis. Riwayat `Paid` tetap terhitung bila film diarsipkan atau jadwal di-soft-delete sesudahnya. Data pembeli tidak pernah dipilih/ditampilkan.
    - Periode default 30 hari inklusif Asia/Jakarta; tanggal harus ISO nyata dan `from <= to`, selain itu halaman menolak dengan pesan dan unduhan membalas HTTP 400 tanpa berkas.
    - **`capacity_snapshot`** dibekukan saat jadwal dibuat dan saat studio diganti (di bawah lock studio yang sudah ada), dipertahankan setelah resize/harga berubah, dan diisi callback model untuk panggilan langsung. Migrasi Sprint 5 me-backfill data lama dari kursi aktif dengan lantai sebesar kursi `Sold` — sifatnya **perkiraan** karena denah asli saat tayang tidak tercatat sebelum Sprint 5.
6. **Ekspor**
    - **CSV**: BOM UTF-8, header eksplisit, satu baris per pembayaran `Paid`, baris `TOTAL`, lalu ringkasan KPI dan catatan kedua basis tanggal. Sel teks yang menyerupai formula spreadsheet (diawali `= + - @`) diberi awalan `'` agar tetap terbaca sebagai teks; judul berkoma/berkutip diamankan `fputcsv`.
    - **PDF**: PDF 1.4 manual berpaginasi — ringkasan KPI, pendapatan per film, lalu seluruh transaksi; rincian panjang dibungkus ke baris berikutnya (tidak terpotong), dengan header berjalan dan footer halaman. Batas tercatat: karakter di luar ASCII diganti `?` pada PDF (CSV tetap UTF-8 utuh).

---

## **8. Daftar Endpoint & Routing (`app/Config/Routes.php`)**

| Method | Endpoint | Controller / Action | Filter |
| --- | --- | --- | --- |
| `GET` | `/`, `/movies`, `/movies/{slug}`, `/studios` | `Home`, `CatalogController` | Publik |
| `GET` | `/showtimes/{id}/seats` | `BookingController::seatMap` | Publik |
| `GET`/`POST` | `/login`, `/register`, `/logout`, `/forgot-password` | `AuthController` | Publik |
| `GET` | `/customer/dashboard` | `DashboardController::customer` | `auth, role:customer` |
| `POST` | `/customer/bookings`, `/customer/bookings/{id}/cancel` | `BookingController` | `auth, role:customer` |
| `POST` | `/customer/bookings/{id}/payments`, `/customer/payments/{id}/simulate` | `PaymentController` | `auth, role:customer` |
| `GET` | `/customer/tickets`, `/customer/tickets/{code}`, `/customer/tickets/{code}/pdf` | `TicketController` | `auth, role:customer` (pemilik saja) |
| `GET`/`POST` | `/usher/checkin`, `/usher/checkin/scan` | `CheckInController` | `auth, role:usher` |
| `GET` | `/admin/dashboard` | `DashboardController::admin` | `auth, role:admin,cinema_manager` |
| `GET`/`POST` | `/admin/genres*`, `/admin/movies*`, `/admin/studios*`, `/admin/showtimes*` | `Admin\{Genre,Movie,Studio,Showtime}Controller` | `auth, role:admin,cinema_manager` (kepemilikan di controller) |
| `GET`/`POST` | `/admin/payments`, `/admin/payments/{id}/verify` | `Admin\PaymentController` | `auth, role:admin,cinema_manager` (pemilik jadwal) |
| `GET` | `/admin/reports`, `/admin/reports/export/csv`, `/admin/reports/export/pdf` | `Admin\ReportController` | `auth, role:admin,cinema_manager` (lingkup sesi) |
| `GET`/`POST` | `/admin/users*` | `Admin\UserController` | `auth, role:admin` |
| `POST` | `/webhooks/payment` | `PaymentController::webhook` | Tanpa CSRF (HMAC-SHA256) |

---

## **9. Keamanan, Webhook HMAC, & Audit Log**

- **Password Hashing:** `password_hash($password, PASSWORD_DEFAULT)` + `password_verify()`; sesi diregenerasi saat login; percobaan login dibatasi 10/menit per IP (Throttler); token lupa sandi disimpan sebagai digest SHA-256 + masa berlaku.
- **CSRF Protection:** aktif global pada `app/Config/Filters.php`, dikecualikan khusus untuk `webhooks/payment` (satu-satunya POST bebas CSRF; autentisitasnya adalah tanda tangan HMAC itu sendiri).
- **XSS & SQL Injection:** seluruh output view dibungkus `esc()`, seluruh query memakai CI4 Query Builder; input peran saat registrasi diabaikan server (selalu `customer`).
- **Webhook:** verifikasi `hash_equals(hash_hmac('sha256', rawBody, secret), header)` **sebelum** payload dipercaya; secret kosong = gagal tertutup (HTTP 500, event tidak ter-klaim); signature invalid ditolak 401 tanpa membakar `gateway_event_id`; payload log hanya field kanonik (secret/signature tidak pernah tersimpan).
- **Unggah Poster Aman:** hanya `jpg/jpeg/png/webp` maks 2 MB, validasi MIME + `getimagesize()`; harga dasar negatif ditolak di server.
- **Audit Log:** aksi penting (CRUD admin, login, registrasi) tercatat di `activity_logs`.
- **Contoh Payload Webhook Payment (`POST /webhooks/payment`):**

```
json
{
  "payment_reference": "PAY-20261209-AB12CD34",
  "gateway_event_id": "GW-CV-001",
  "status": "Paid",
  "amount": 98000
}
```

Header wajib: `X-CineVault-Signature: <HMAC-SHA256(rawBody, cinevault.webhookSecret)>`.

---

## **10. Hasil Pengujian Otomatis (PHPUnit & 10 Skenario UAT)**

Pengujian dijalankan melalui:

```
bash
cd CineVault
vendor/bin/phpunit --no-coverage
```

**Hasil Terverifikasi:** `105 tests, 1179 assertions — semua lulus` (SQLite in-memory, termasuk perbaikan rincian transaksi PDF). Agregat kunci dan alur sistem juga diverifikasi sekali di MySQL 8.4 terisolasi (13 tes Sprint 5 + Sistem, 315 assertion, sebelum perbaikan tata letak PDF; perbaikannya diuji ulang di SQLite + `pdftotext`).

| No UAT | Skenario Pengujian | Status |
| --- | --- | --- |
| UAT 1 | Customer melakukan registrasi akun baru | Lulus — akun tersimpan sebagai `customer` dengan password ter-hash; input `role` dari form diabaikan |
| UAT 2 | Login valid/invalid & penegakan RBAC 4 peran | Lulus — customer/usher ditolak 403 dari rute admin; usher yang tidak ditugaskan tidak bisa check-in |
| UAT 3 | Admin/Manager tambah film, studio (auto-seat), & showtime | Lulus — data tersimpan; jadwal tumpang-tindih di studio & tanggal sama ditolak |
| UAT 4 | Customer pesan 2 kursi (C4, C5) + uji anti-double-booking | Lulus — kursi menjadi `Reserved`, total harga tepat (2×45000 + 2×4000), user lain yang memesan C4 ditolak |
| UAT 5 | Webhook signature invalid, valid, dan replay idempotent | Lulus — invalid → 401 dan tidak membakar event id; valid → kursi `Sold` & booking `Paid`; replay tidak menggandakan tiket |
| UAT 6 | Booking Pending melewati batas waktu 15 menit | Lulus — status berubah `Expired` dan kursi berubah `Released` (bisa dipesan kembali) |
| UAT 7 | Penerbitan 2 E-Ticket unik + QR SVG + unduh PDF | Lulus — tiap kursi punya `ticket_code` & `qr_token` 64-hex; PDF diawali `%PDF-1.4` |
| UAT 8 | Usher memindai tiket valid di studio yang ditugaskan | Lulus — status berubah atomik `Valid → Used` dan tercatat di `check_ins` |
| UAT 9 | Usher scan ulang tiket `Used` & tiket studio asing | Lulus — scan ulang ditolak (`ALREADY_USED`); studio tidak ditugaskan ditolak (`FORBIDDEN_STUDIO`) tanpa membocorkan status |
| UAT 10 | Admin mengunduh laporan penjualan PDF & CSV | Lulus — CSV ber-BOM UTF-8 valid dan aman formula; PDF diawali `%PDF-1.4` berpaginasi dengan rekap akurat dan angka sama dengan layar |

Contoh angka sistem terverifikasi (alur `CineVaultSystemTest`): dua jadwal 48 kursi, booking 2 kursi seharga **Rp98.000**, check-in satu tiket → pendapatan Rp98.000, okupansi **2/96 = 2,08%**, rasio check-in **50%**.

Cakupan tambahan Sprint 5 yang ikut teruji: Paid vs Review/Pending/Failed, batas tanggal inklusif dua basis waktu, lingkup historis manajer, histori film terarsipkan/showtime ter-soft-delete, snapshot saat resize/harga/pindah studio, periode kosong, tanggal invalid di halaman dan unduhan, serta kesamaan angka dashboard = laporan = CSV = PDF.

**Batas uji yang dinyatakan jujur:** kamera fisik belum diuji end-to-end (`facingMode: 'environment'` huruf kecil dipertahankan; yang terbukti adalah QR ter-render dan jalur token manual); alur booking→check-in dibuktikan lewat tes sistem HTTP, sedangkan QA browser memakai fixture dummy. Seluruh pengujian memakai data dummy dan konfigurasi/salinan terisolasi tanpa membaca berkas `.env*`; tidak ada gateway atau transaksi nyata.

---

## **11. Panduan Instalasi & Menjalankan Aplikasi**

```
bash
cd CineVault
cp .env.example .env        # sesuaikan bila perlu; lewati bila .env sudah ada
docker compose up -d --wait # --wait penting: tunggu MySQL benar-benar siap
php spark migrate           # hanya pertama kali / setelah ada migration baru
php spark db:seed CineVaultSeeder
php spark db:seed CineVaultSprint3DemoSeeder
php spark serve
```

Akses aplikasi di browser melalui `http://localhost:8080`. Tanpa `--wait`, `php spark migrate` bisa mendahului MySQL yang baru mulai dan gagal `MySQL server has gone away` — jalankan perintah **berurutan**, dan bila migrate gagal jangan lanjut ke seed/serve. Pada run harian cukup `docker compose up -d --wait` lalu `php spark serve` (data tersimpan di volume Docker; migrate/seed hanya sekali di awal).

---

## **12. Screenshot Hasil Aplikasi**

> **Petunjuk:** tiga screenshot Sprint 5 di bawah ini adalah tangkapan asli dari QA browser (data dummy, tanpa data pribadi). Placeholder bertanda `[ISI SCREENSHOT]` diganti dengan tangkapan layar masing-masing halaman saat penyusunan presentasi/demo.

### **12.1 Portal Publik & Katalog**

1. **Homepage & katalog film (`http://localhost:8080/`, `/movies`)** — hero, pencarian/filter, dan grid film.

    > [ISI SCREENSHOT]

2. **Peta kursi interaktif (`/showtimes/{id}/seats`)** — panggung hitam, kursi terpilih/tersedia/terjual bertanda, ringkasan harga real-time dan batas reservasi 15 menit.

    > [ISI SCREENSHOT]

### **12.2 Portal Customer**

1. **Dashboard pelanggan & pembayaran** — daftar booking, metode pembayaran simulasi, dan tombol bayar.

    > [ISI SCREENSHOT]

2. **E-tiket & QR Code (`/customer/tickets`)** — kartu tiket dengan QR SVG dan tombol unduh PDF.

    > [ISI SCREENSHOT]

3. **Halaman check-in usher (`/usher/checkin`)** — pemindai kamera (`facingMode: 'environment'`) + fallback input manual. Kamera fisik belum diuji end-to-end.

    > [ISI SCREENSHOT]

### **12.3 Panel Admin & Cinema Manager**

1. **Dashboard analitik & grafik Chart.js (`/admin/dashboard`)** — 4 KPI (pendapatan Paid, kursi Sold, okupansi, rasio check-in), grafik batang pendapatan per film, dan transaksi Paid terbaru. Terlihat: Rp147.000, okupansi 3/96 = 3,13%, check-in 1/3 = 33,33% (fixture QA).

    ![Dashboard analitik CineVault desktop](screenshots/sprint5-dashboard-desktop.png)

2. **Laporan penjualan & ekspor (`/admin/reports`)** — filter periode, ringkasan KPI, tabel per film (dengan ID film) dan per transaksi, tombol unduh CSV/PDF, serta penjelasan dua basis tanggal.

    ![Laporan penjualan CineVault desktop](screenshots/sprint5-reports-desktop.png)

3. **Dashboard pada lebar HP (375×844)** — KPI dan grafik tetap terbaca tanpa overflow horizontal.

    ![Dashboard analitik CineVault mobile](screenshots/sprint5-dashboard-mobile.png)
