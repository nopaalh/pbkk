# Sistem Registrasi Mahasiswa dengan Avalonia UI, MVVM, dan MySQL

Aplikasi desktop berbasis Avalonia UI dan .NET 10 untuk melihat, mencari, menambah, memperbarui, dan menghapus data mahasiswa. Tampilan memakai pola MVVM, dengan validasi dan alur pengelolaan data di view model. Repository memakai MySqlConnector 2.6.2.

## Prasyarat

- .NET 10 SDK dan sesi desktop di Linux, Windows, atau macOS.
- MySQL 8.x atau MariaDB yang kompatibel untuk menyimpan data.
- Docker opsional untuk menjalankan MySQL terisolasi saat pengujian.

## Menyiapkan Database

1. Jalankan skrip skema dari folder `entryMahasiswaAvalonia`:

   ```bash
   mysql -u root -p < Database/schema.sql
   ```

   Skrip membuat database `student_management` dan tabel `students`:

   ```sql
   CREATE TABLE students (
       id INT AUTO_INCREMENT PRIMARY KEY,
       nim VARCHAR(32) NOT NULL UNIQUE,
       nama VARCHAR(120) NOT NULL,
       prodi VARCHAR(100) NOT NULL,
       jenis_kelamin VARCHAR(20) NOT NULL,
       created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
       updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
   );
   ```

2. Sesuaikan connection string. Nilai default ada di `appsettings.json`:

   ```json
   {
     "ConnectionStrings": {
       "StudentDatabase": "Server=localhost;Port=3306;Database=student_management;User ID=root;Password=;"
     }
   }
   ```

3. Untuk kredensial lokal, salin `appsettings.example.json` menjadi `appsettings.local.json` lalu isi password. File tersebut sudah masuk `.gitignore` sehingga tidak ikut ter-commit.

4. Alternatif tanpa file: set environment variable `STUDENT_APP_CONNECTION_STRING`.

Urutan pembacaan konfigurasi di `Data/DatabaseConfig.cs`:

1. Environment variable `STUDENT_APP_CONNECTION_STRING`.
2. `appsettings.local.json`.
3. `appsettings.json`.
4. Connection string default lokal.

Jika MySQL belum berjalan, aplikasi tetap terbuka. Status koneksi menampilkan `MySQL belum terhubung` dan tombol **Muat Ulang** dapat dipakai setelah server hidup.

## Menjalankan Aplikasi

Dari folder repositori, jalankan:

```bash
dotnet run --project entryMahasiswaAvalonia/StudentRegistrationAvalonia.csproj
```

Perintah ini berlaku di terminal Linux, Windows, dan macOS. Pada Linux, jalankan dari sesi desktop yang memiliki X11 atau XWayland.

## Struktur Folder

```text
entryMahasiswaAvalonia/
├── Program.cs
├── App.axaml
├── App.axaml.cs
├── StudentRegistrationAvalonia.csproj
├── appsettings.json
├── appsettings.example.json
├── Database/
│   └── schema.sql
├── Data/
│   ├── DatabaseConfig.cs
│   ├── DatabaseHelper.cs
│   └── IStudentRepository.cs
├── Models/
│   └── Student.cs
├── Services/
│   ├── IDialogService.cs
│   └── AvaloniaDialogService.cs
├── ViewModels/
│   ├── BaseViewModel.cs
│   ├── MainViewModel.cs
│   └── RelayCommand.cs
├── Views/
│   ├── MainWindow.axaml
│   ├── MainWindow.axaml.cs
│   ├── MessageDialog.axaml
│   └── MessageDialog.axaml.cs
├── LAPORAN.md
└── tests/
    └── StudentRegistrationApp.Tests/
        ├── StudentRegistrationApp.Tests.csproj
        ├── BaseViewModelTests.cs
        ├── DatabaseConfigTests.cs
        ├── MainViewModelTests.cs
        ├── RelayCommandTests.cs
        ├── StudentTests.cs
        ├── Fakes/
        │   ├── FakeDialogService.cs
        │   └── FakeStudentRepository.cs
        └── Integration/
            ├── MySqlFactAttribute.cs
            ├── MySqlFixture.cs
            └── MySqlIntegrationTests.cs
```

## Penjelasan Komponen

### `StudentRegistrationAvalonia.csproj`

- Target `net10.0` dengan paket `Avalonia.Desktop`, `Avalonia.Themes.Fluent`, dan `MySqlConnector`.
- Folder `tests` dikecualikan dari kompilasi aplikasi.
- `appsettings.json` dan `appsettings.local.json` disalin ke direktori output.

### `Program.cs`, `App.axaml`, dan `App.axaml.cs`

`Program.cs` mendeteksi platform desktop saat startup. `App.axaml` memasang tema Fluent, dan `App.axaml.cs` membuat jendela utama serta menghubungkannya ke view model saat jendela dibuka.

### `Models/Student.cs`

Model data mahasiswa dengan properti `Id`, `Nim`, `Nama`, `Prodi`, dan `JenisKelamin`. Mewarisi `BaseViewModel` sehingga perubahan properti memberi notifikasi ke UI.

- `Inisial` menghasilkan satu atau dua huruf untuk avatar.
- `Detail` menggabungkan prodi dan jenis kelamin.
- Perubahan `Nama`, `Prodi`, atau `JenisKelamin` juga memberi notifikasi untuk properti turunan.

### `ViewModels/BaseViewModel.cs`

Implementasi `INotifyPropertyChanged` dengan `OnPropertyChanged` dan `SetProperty<T>`. `SetProperty` hanya memberi notifikasi bila nilai benar-benar berubah.

### `ViewModels/RelayCommand.cs`

Implementasi `ICommand` standar BCL dengan dukungan `Action<object?>`, `Func<object?, bool>?`, dan `RaiseCanExecuteChanged()`. Dapat diuji di Linux tanpa membuka jendela.

### `ViewModels/MainViewModel.cs`

Pusat logika aplikasi:

- State form: `Nim`, `Nama`, `Prodi`, `JenisKelamin`, `ValidationMessage`.
- Pilihan `ProdiOptions` dan `GenderOptions`.
- Koleksi `Students` (seluruh data) dan `FilteredStudents` (hasil pencarian).
- Mode tambah/edit melalui `EditingId`, `IsEditMode`, dan `SubmitButtonText`.
- Status koneksi `ConnectionStatus` dan `IsConnected`, jumlah `TotalStudents`, serta `IsBusy`.
- Command: `SaveCommand`, `EditCommand`, `DeleteCommand`, `ResetCommand`, `RefreshCommand`.
- Pemuatan awal berjalan asinkron dan menangani kegagalan koneksi tanpa membuat aplikasi berhenti.

Aturan penting:

- Input di-`Trim()` sebelum divalidasi dan disimpan.
- NIM maksimal 32 karakter, nama maksimal 120 karakter.
- Prodi wajib salah satu dari empat pilihan; jenis kelamin wajib `Laki-laki` atau `Perempuan`.
- Duplikat NIM dicek case-insensitive di memori, dengan pengecualian data yang sedang diedit.
- Duplikat dari MySQL (`MySqlException` kode 1062) diubah menjadi pesan validasi yang ramah.
- `UPDATE` dan `DELETE` selalu memakai `Id`, bukan `NIM`, sehingga NIM boleh diubah saat edit.
- Jika `UPDATE`/`DELETE` memengaruhi 0 baris, pengguna diberi notifikasi dan daftar disinkronkan ulang.
- Menghapus data yang sedang diedit otomatis mereset form.
- Selama operasi database atau dialog masih berlangsung, `IsBusy` menonaktifkan simpan, hapus, dan muat ulang serta mengabaikan pemanggilan paralel.
- Refresh biasa dan sinkronisasi setelah data stale memakai helper pemuatan yang sama agar `IsBusy` tetap konsisten sampai operasi induk selesai.

### `Services/IDialogService.cs` dan `Services/AvaloniaDialogService.cs`

`IDialogService` mendefinisikan dialog informasi, validasi, kesalahan, dan konfirmasi asinkron. `AvaloniaDialogService` membuka `MessageDialog` sebagai dialog modal dengan jendela utama sebagai pemilik. Konfirmasi hapus berfokus pada **Batal**, dan menutup dialog membatalkan penghapusan.

### `Data/DatabaseHelper.cs`

Implementasi `IStudentRepository` memakai `MySqlConnector`:

- `TestConnectionAsync` menjalankan `SELECT 1`.
- `GetAllAsync` membaca seluruh mahasiswa.
- `InsertAsync` memakai parameter dan mengambil `LAST_INSERT_ID()`.
- `UpdateAsync` dan `DeleteAsync` memakai primary key `id`.
- Semua query memakai parameter (`@nim`, `@nama`, `@prodi`, `@jenis_kelamin`, `@id`) untuk mencegah SQL injection.

### `Views/MainWindow.axaml` dan `Views/MainWindow.axaml.cs`

Avalonia memeriksa binding data dan command saat kompilasi:

- Form terhubung ke properti view model.
- Tombol simpan menampilkan teks dinamis `Tambahkan Data` atau `Simpan Perubahan`.
- Tombol simpan tidak memakai `IsDefault`, sehingga menekan `Enter` di kotak pencarian tidak memicu penyimpanan.
- Pencarian memakai `UpdateSourceTrigger=PropertyChanged` sehingga filter berjalan real-time.
- `ListBox` memakai `HorizontalContentAlignment="Stretch"` agar item dan tombol aksi sejajar penuh.
- Tombol **Perbarui** dan **Hapus** pada setiap item memakai `CommandParameter` berupa objek `Student`.
- `MainWindow.axaml.cs` menginisialisasi komponen. `App.axaml.cs` memasang view model dengan repository MySQL dan layanan dialog.

## Alur Penggunaan

1. Isi NIM, nama, pilih prodi dan jenis kelamin.
2. Tekan **Tambahkan Data**. Data disimpan ke MySQL dan muncul di daftar.
3. Gunakan kolom pencarian untuk menyaring berdasarkan NIM, nama, prodi, atau jenis kelamin.
4. Pilih item atau tekan **Perbarui** untuk memuat data ke form dan masuk mode edit.
5. Ubah data lalu tekan **Simpan Perubahan**.
6. Tekan **Hapus** dan konfirmasi untuk menghapus data.
7. Tekan **Reset** untuk mengosongkan form dan kembali ke mode tambah.
8. Tekan **Muat Ulang** untuk mengambil ulang data dari MySQL.

## Pengujian

### Unit test

```bash
dotnet test entryMahasiswaAvalonia/tests/StudentRegistrationApp.Tests/StudentRegistrationApp.Tests.csproj
```

Proyek `tests/StudentRegistrationApp.Tests` menargetkan `net10.0` dan mengompilasi file logika aplikasi yang tidak bergantung pada UI (`Models`, `ViewModels`, `Data`, `Services/IDialogService.cs`). Dengan begitu logika nyata dapat dijalankan di Linux.

Cakupan unit test:

- `Student`: inisial, detail, dan notifikasi properti turunan.
- `BaseViewModel`: `SetProperty`, nilai sama, dan notifikasi manual.
- `RelayCommand`: eksekusi, `CanExecute`, event, dan validasi argumen.
- `DatabaseConfig`: prioritas environment variable, file lokal, file utama, default, JSON rusak, serta tipe JSON tidak sesuai (root array, `ConnectionStrings` null, nilai bukan string).
- `MainViewModel`: seluruh validasi, trim, tambah, edit, ubah NIM sendiri, duplikat NIM, hapus ya/batal, reset, pencarian semua kolom, total saat filter aktif, error koneksi, pemulihan koneksi, data stale (0 baris), re-entrancy `IsBusy`, dan status `CanExecute` command.

### Integration test MySQL

Integration test memakai database MySQL sungguhan dari container sementara, menjalankan `Database/schema.sql`, lalu menguji:

- `TestConnectionAsync`.
- CRUD lengkap dan verifikasi data tersimpan.
- Duplikat NIM menghasilkan `MySqlException` 1062.
- `UPDATE`/`DELETE` untuk `Id` yang tidak ada mengembalikan 0 baris.
- Jalur `MySqlException` 1062 di `MainViewModel` menjadi pesan validasi ramah.

Tanpa environment variable, integration test otomatis **dilewati**. Untuk menjalankannya:

```bash
docker run -d --name student-mvvm-test \
  -e MYSQL_ROOT_PASSWORD=testpass \
  -e MYSQL_DATABASE=student_management \
  -p 127.0.0.1:3307:3306 mysql:8.4

# Setelah MySQL siap menerima koneksi:
STUDENT_APP_TEST_CONNECTION_STRING='Server=127.0.0.1;Port=3307;Database=student_management;User ID=root;Password=testpass;SslMode=None;AllowPublicKeyRetrieval=true' \
  dotnet test entryMahasiswaAvalonia/tests/StudentRegistrationApp.Tests/StudentRegistrationApp.Tests.csproj

docker rm -f student-mvvm-test
```

Fixture membuat database dari skema, menjalankan seluruh test, lalu menghapus database uji. Container tetap harus dibersihkan secara manual seperti perintah terakhir.

Fixture menghapus lalu membuat ulang database yang disebut di connection string uji. Pakai database khusus uji.

## Batasan

- Aplikasi belum memiliki autentikasi pengguna.
- Belum ada pagination; seluruh data dimuat ke memori. Untuk jumlah data sangat besar, query perlu ditambah paging dan pencarian di sisi database.
- Skema belum memiliki foreign key karena satu tabel mahasiswa masih berdiri sendiri.
