# LAPORAN Sprint 5 — Dashboard Analitik & Ekspor Laporan (FR-08, UAT 10)

**Sprint 5 selesai.** Review independen memverifikasi angka, lingkup
akses, kapasitas jadwal, dan ekspor CSV. Temuan terakhir pada rincian
transaksi PDF sudah diperbaiki dan diuji ulang. Dashboard, grafik,
laporan, serta kedua ekspor mengambil angka dari `ReportService`
dengan lingkup dari sesi login. Agregat dan migrasi diverifikasi di
MySQL 8.4 terisolasi. Tampilan dashboard dan laporan diperiksa di
browser pada lebar desktop dan HP dengan data simulasi.

## Isi Sprint 5

| Komponen | Lokasi |
| --- | --- |
| Service laporan (KPI, per film, transaksi, okupansi, CSV, PDF berpaginasi) | `app/Services/ReportService.php` |
| Controller laporan + ekspor | `app/Controllers/Admin/ReportController.php`, rute di `app/Config/Routes.php` (grup admin + cinema_manager) |
| Dashboard 4 KPI + grafik batang + transaksi terbaru | `app/Controllers/DashboardController.php`, `app/Views/dashboard/admin.php` |
| Halaman laporan berfilter | `app/Views/admin/reports/index.php` |
| Chart.js 4.4.3 lokal + lisensi MIT | `public/assets/js/chart.umd.min.js`, `public/assets/js/CHARTJS-LICENSE.md` (tanpa CDN) |
| Snapshot kapasitas + backfill | Migrasi `2026-12-10-000005_AddSprint5CapacitySnapshot`, `database/schema.sql`, callback `ShowtimeModel`, `Admin\ShowtimeController`, `CineVaultSprint3DemoSeeder` |
| Tes FR-08/UAT 10 + alur sistem | `tests/feature/CineVaultSprint5Test.php`, `tests/feature/CineVaultSystemTest.php` |

## Cara hitung (dua basis tanggal)

Periode selalu tanggal kalender Asia/Jakarta yang inklusif
(`from 00:00:00` s.d. `to 23:59:59`). Tanpa parameter, periode
default adalah 30 hari terakhir termasuk hari ini
(`today - 29 hari` s.d. `today`).

```mermaid
flowchart TD
    A["ReportService.report(sesi, from, to)"] --> B["KPI dashboard"]
    A --> C["Grafik batang per movie_id"]
    A --> D["Halaman /admin/reports"]
    A --> E["CSV: BOM UTF-8"]
    A --> F["PDF 1.4 berpaginasi"]
```

| KPI | Rumus | Basis tanggal |
| --- | --- | --- |
| Pendapatan bruto | `SUM(payments.amount)` hanya `payment_status = Paid` (nominal sudah termasuk biaya layanan), `paid_at` dalam periode. Review/Pending/Failed tidak pernah dihitung, walau Review ikut terisi `paid_at`. | Tanggal **bayar** |
| Kursi terjual | `COUNT(DISTINCT booking_seats.id)` berstatus `Sold` dari booking yang pembayaran Paid-nya masuk periode (kelompok pembayaran yang sama, tanpa hitung ganda). | Tanggal **bayar** |
| Rasio check-in | Tiket `Used / (Valid + Used)` dari kelompok pembayaran Paid yang sama; `Cancelled` di luar penyebut; 0 bila penyebut kosong. | Tanggal **bayar** |
| Okupansi | Semua kursi `Sold` pada showtime `scheduled` yang belum di-soft-delete dengan `show_date` dalam periode (termasuk yang dibayar sebelum periode), dibagi jumlah `capacity_snapshot` **seluruh** showtime itu, termasuk yang kosong; 0 bila kapasitas 0. | Tanggal **tayang** |

Aturan pendukung:

- **Lingkup dari sesi**: admin global; manajer hanya showtimes dengan
  `showtimes.manager_id` historis = dirinya (bukan pemilik film/studio
  saat ini). Customer dan usher mendapat 403 di dashboard, laporan,
  dan kedua unduhan. Parameter permintaan tidak pernah dipakai
  sebagai lingkup.
- **Histori tidak hilang**: join laporan tidak menyaring film
  terarsipkan/ter-soft-delete maupun showtime ter-soft-delete untuk
  basis pembayaran, sehingga pembayaran Paid lama tetap terhitung.
  Khusus okupansi, showtime terhapus sengaja tidak masuk
  (definisi "scheduled nondeleted").
- **Tanpa data pembeli**: dataset hanya memilih referensi pembayaran,
  kode booking, film, studio, jadwal, metode, kursi, dan nominal.
- **Tanggal tidak valid ditolak jelas**: format harus ISO
  `YYYY-MM-DD` tanggal nyata dan `from <= to`. Di halaman berupa
  redirect dengan pesan error; di unduhan berupa HTTP 400 teks pesan,
  tanpa berkas yang menyerupai laporan kosong.

### `capacity_snapshot`

- Dibekukan dari jumlah kursi aktif studio **saat jadwal dibuat**
  dan **saat studio jadwal diganti**, di bawah lock baris studio yang
  sudah ada pada `ShowtimeController`. Callback `ShowtimeModel`
  melakukan hal yang sama untuk panggilan model langsung (fixture
  tes lama tetap bekerja).
- Dipertahankan apa adanya setelah studio di-resize atau harga dasar
  berubah; resize studio tidak menulis ulang kapasitas jadwal lama.
- Migrasi Sprint 5 (reversibel; `down` melepas kolom) me-backfill
  data lama dengan `max(kursi aktif studio saat ini, jumlah kursi
  Sold pada showtime itu)`. **Sifatnya perkiraan**: denah asli saat
  tayang tidak tercatat sebelum Sprint 5, jadi angka lama hanya
  bisa didekati denah sekarang dengan lantai sebesar kursi yang
  benar-benar terjual. UI dan dokumen menyebut sifat ini.

### Ekspor

- **CSV** (`GET /admin/reports/export/csv`): diawali BOM UTF-8
  (`EF BB BF`), baris header, satu baris per pembayaran Paid, baris
  `TOTAL`, lalu ringkasan KPI dan catatan kedua basis tanggal.
  Sel teks yang diawali `= + - @` (atau tab/CR) diberi awalan `'`
  agar spreadsheet membacanya sebagai teks, bukan formula; koma dan
  tanda kutip pada judul film diamankan `fputcsv`.
- **PDF** (`GET /admin/reports/export/pdf`): PDF 1.4 berpaginasi
  berisi ringkasan KPI, pendapatan per film, dan rincian transaksi
  Paid dari dataset yang sama dengan layar. Rincian panjang berlanjut
  ke baris berikutnya. Judul laporan dan nomor halaman tampil di
  setiap halaman.

## Walkthrough

1. Login sebagai admin atau cinema_manager, buka
   `/admin/dashboard`. Empat KPI tampil untuk periode default
   30 hari (Jakarta): pendapatan Paid, kursi Sold, okupansi
   (`Sold / total capacity_snapshot`), rasio check-in
   (`Used / diterbitkan`).
2. Ubah tanggal *Dari/Sampai* lalu "Terapkan Periode" — grafik batang
   per film (`movie_id`, judul sebagai label) dan 10 transaksi Paid
   terbaru ikut berubah dari dataset yang sama.
3. Buka "Laporan Saya"/"Laporan Penjualan" (`/admin/reports`):
   ringkasan KPI, tabel pendapatan per film (dengan ID film), dan
   semua transaksi Paid pada periode.
4. Coba rentang terbalik atau tanggal tidak nyata (mis.
   `2026-02-30`): halaman menampilkan pesan penolakan; mengunduh
   dengan parameter yang sama menghasilkan HTTP 400, bukan berkas.
5. Unduh CSV/PDF dari tombol pada periode yang sama — totalnya sama
   dengan KPI layar untuk lingkup yang sama.
6. Login sebagai customer atau usher lalu buka URL yang sama:
   ditolak 403.

## Contoh angka terverifikasi (tes sistem)

Alur `CineVaultSystemTest` memakai data dummy: registrasi customer
baru → manajer membuat film, studio 48 kursi (6×8), dan **dua**
showtime pada tanggal tayang yang sama → customer memesan kursi
C4+C5 (2 × Rp45.000 + 2 × Rp4.000 = **Rp98.000**) → bayar simulasi
→ dua e-tiket (detail QR + PDF) → usher tertugaskan check-in satu
tiket. Hasil laporan untuk periode yang mencakup hari bayar dan
tanggal tayang:

| Angka | Nilai |
| --- | --- |
| Pendapatan Paid | Rp98.000 |
| Kursi Sold (basis pembayaran) | 2 |
| Okupansi | **2 / 96 = 2,08%** (dua showtime × snapshot 48, termasuk yang kosong) |
| Check-in | **1 / 2 = 50%** |
| Grafik per film | satu film, Rp98.000 |

QA browser memakai fixture dummy terpisah di salinan terisolasi
(2 pembayaran Paid: Rp98.000 + Rp49.000) dan menampilkan
Rp147.000, okupansi 3/96 = 3,13%, check-in 1/3 = 33,33% — konsisten
antara dashboard dan laporan pada periode yang sama.

## Bukti pengujian aktual

Pengujian memakai data dummy dan konfigurasi proses. Tes MySQL dan
browser memakai salinan terisolasi yang mengecualikan
`.env`/`.env.local`/`.env.*.local`. Uji ulang terakhir memakai SQLite
di memori dan memeriksa ketiadaan berkas tersebut sebelum mulai.

- **SQLite penuh**: `vendor/bin/phpunit --no-coverage` →
  **105 tes lulus, 1179 assertion** setelah perbaikan PDF (92 tes Sprint 1–4 +
  11 tes Sprint 5 + 2 tes sistem). Mencakup: Paid vs Review/
  Pending/Failed, batas tanggal inklusif 00:00:00/23:59:59 dan
  detik di luarnya, kedua basis waktu, default 30 hari, tanggal
  invalid/terbalik di halaman dan di unduhan, lingkup historis
  `showtimes.manager_id` + 403 customer/usher, histori film
  terarsipkan dan showtime ter-soft-delete, snapshot beku saat
  resize/ubah harga dan beku ulang saat pindah studio, fallback
  snapshot 0 (maksimum kursi aktif vs Sold), periode kosong
  (nol aman, ekspor tetap valid), BOM + keamanan formula CSV,
  paginasi PDF, dan kesamaan angka dashboard/laporan/ekspor.
- **MySQL 8.4.13 terisolasi** (kontainer sekali pakai, sudah
  dihapus): migrasi bersih 5 migrasi + seed; `migrate:rollback`
  lalu migrasi ulang bersih (kolom snapshot hilang lalu kembali);
  `database/schema.sql` menghasilkan kolom `capacity_snapshot`
  yang sama; **13 tes Sprint 5 + Sistem lulus di MySQL (315
  assertion)** sebelum perbaikan tata letak PDF. Pengisian kapasitas
  oleh migrasi dibuktikan
  pada data lama: studio 48 kursi aktif (2 Sold) → snapshot **48**,
  studio kecil 2 kursi aktif (3 Sold) → snapshot **3**.
- **PDF diuji ulang setelah perbaikan**. Tes sistem memeriksa tanggal
  tayang, kursi, dan nominal setelah referensi pembayaran asli dalam
  bagian transaksi. Pemeriksaan terpisah dengan `pdftotext` membaca
  rincian lengkap 100 transaksi dummy di 18 halaman dan memastikan
  seluruh teks berada di dalam margin. CSV terkonfirmasi diawali
  byte `EF BB BF`.
- **QA browser (salinan MySQL terisolasi, data dummy)**: login
  manajer sungguhan, dashboard dan laporan menampilkan KPI,
  grafik batang Chart.js 4.4.3 yang ter-render (canvas terisi),
  transaksi terbaru, dan tombol unduh; pada preset HP (375×844)
  KPI/Grafik tetap terbaca tanpa overflow horizontal
  (`scrollWidth` 375). Screenshot tanpa data pribadi (hanya
  akun demo dan referensi dummy `PAY-QA-####`):
  - `screenshots/sprint5-dashboard-desktop.png` — KPI, grafik per film, transaksi terbaru
  - `screenshots/sprint5-reports-desktop.png` — filter, KPI, per film, tabel transaksi
  - `screenshots/sprint5-dashboard-mobile.png` — tampilan HP 375×844

## Batas uji

- PDF laporan mengganti karakter di luar ASCII dengan `?`. Ekspor
  CSV tetap menyimpan teks dalam UTF-8.
- **Kamera fisik belum teruji end-to-end.** Koreksi Sprint 4
  `facingMode: 'environment'` huruf kecil dipertahankan apa
  adanya; yang terbukti adalah render QR, jalur scan token manual,
  dan fallback input manual. Pemindaian QR tercetak lewat kamera
  HP/browser nyata belum pernah dijalankan.
- **Stack QR tidak diubah** (versi aktual terdokumentasi di
  README; backlog penyamaan versi PRD bukan bagian Sprint 5).
- Klik alur booking→bayar→check-in lengkap dilakukan sebagai tes
  sistem HTTP di PHPUnit, bukan klik browser; QA browser memakai
  fixture dummy SQL di salinan terisolasi untuk mengisi
  dashboard/laporan/grafik.
- Kapasitas jadwal pra-Sprint 5 adalah **perkiraan** dari denah
  aktif saat ini (lantai = kursi Sold), bukan catatan historis
  asli — lihat bagian `capacity_snapshot`.
- Kontainer MySQL dan server QA sementara sudah dihapus/
  dimatikan; tidak ada stage/commit/push/merge/deploy yang
  dilakukan.
