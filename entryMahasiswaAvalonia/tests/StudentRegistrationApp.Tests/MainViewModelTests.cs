using StudentRegistrationApp.Models;
using StudentRegistrationApp.Tests.Fakes;
using StudentRegistrationApp.ViewModels;

namespace StudentRegistrationApp.Tests;

public sealed class MainViewModelTests
{
    [Fact]
    public async Task Keadaan_awal_adalah_mode_tambah()
    {
        var (viewModel, _, _) = await CreateAsync();

        Assert.False(viewModel.IsEditMode);
        Assert.Null(viewModel.EditingId);
        Assert.Equal("Tambahkan Data", viewModel.SubmitButtonText);
        Assert.Equal(0, viewModel.TotalStudents);
        Assert.Equal("Terhubung ke MySQL", viewModel.ConnectionStatus);
        Assert.True(viewModel.IsConnected);
        Assert.Equal(4, viewModel.ProdiOptions.Count);
    }

    [Fact]
    public async Task Memilih_item_mengisi_form_dan_masuk_mode_edit()
    {
        var student = MakeStudent(3, "A001", "Budi Santoso", "Sistem Informasi", "Perempuan");
        var (viewModel, _, _) = await CreateAsync(student);

        viewModel.SelectedStudent = viewModel.Students[0];

        Assert.True(viewModel.IsEditMode);
        Assert.Equal(3, viewModel.EditingId);
        Assert.Equal("A001", viewModel.Nim);
        Assert.Equal("Budi Santoso", viewModel.Nama);
        Assert.Equal("Sistem Informasi", viewModel.Prodi);
        Assert.Equal("Perempuan", viewModel.JenisKelamin);
        Assert.True(viewModel.IsPerempuan);
        Assert.False(viewModel.IsLakiLaki);
        Assert.Equal("Simpan Perubahan", viewModel.SubmitButtonText);
    }

    [Fact]
    public async Task EditCommand_dengan_parameter_mengisi_form()
    {
        var student = MakeStudent(7, "B002", "Siti Aminah", "Akuntansi", "Perempuan");
        var (viewModel, _, _) = await CreateAsync(student);

        viewModel.EditCommand.Execute(viewModel.Students[0]);

        Assert.Equal(7, viewModel.EditingId);
        Assert.Equal("B002", viewModel.Nim);
    }

    [Fact]
    public async Task Reset_mengosongkan_form_dan_keluar_dari_mode_edit()
    {
        var (viewModel, _, _) = await CreateAsync(MakeStudent(1, "A001"));
        viewModel.BeginEdit(viewModel.Students[0]);
        viewModel.Nim = "berubah";

        viewModel.ResetCommand.Execute(null);

        Assert.False(viewModel.IsEditMode);
        Assert.Null(viewModel.EditingId);
        Assert.Null(viewModel.SelectedStudent);
        Assert.Equal(string.Empty, viewModel.Nim);
        Assert.Equal(string.Empty, viewModel.Nama);
        Assert.Equal(string.Empty, viewModel.Prodi);
        Assert.Equal(string.Empty, viewModel.JenisKelamin);
        Assert.Equal("Tambahkan Data", viewModel.SubmitButtonText);
    }

    [Fact]
    public async Task Validasi_NIM_wajib()
    {
        var (viewModel, repository, dialogs) = await CreateAsync();
        FillValid(viewModel, nim: "   ");

        await viewModel.SaveAsync();

        Assert.Contains("NIM wajib", Assert.Single(dialogs.WarningMessages));
        Assert.Equal(0, repository.InsertCalls);
    }

    [Fact]
    public async Task Validasi_NIM_maksimal_32_karakter()
    {
        var (viewModel, repository, dialogs) = await CreateAsync();
        FillValid(viewModel, nim: new string('1', 33));

        await viewModel.SaveAsync();

        Assert.Contains("maksimal 32", Assert.Single(dialogs.WarningMessages));
        Assert.Equal(0, repository.InsertCalls);
    }

    [Fact]
    public async Task Validasi_nama_wajib()
    {
        var (viewModel, repository, dialogs) = await CreateAsync();
        FillValid(viewModel, nama: "  ");

        await viewModel.SaveAsync();

        Assert.Contains("Nama mahasiswa wajib", Assert.Single(dialogs.WarningMessages));
        Assert.Equal(0, repository.InsertCalls);
    }

    [Fact]
    public async Task Validasi_nama_maksimal_120_karakter()
    {
        var (viewModel, repository, dialogs) = await CreateAsync();
        FillValid(viewModel, nama: new string('a', 121));

        await viewModel.SaveAsync();

        Assert.Contains("maksimal 120", Assert.Single(dialogs.WarningMessages));
        Assert.Equal(0, repository.InsertCalls);
    }

    [Fact]
    public async Task Validasi_prodi_wajib_dan_harus_dari_pilihan()
    {
        var (viewModel, repository, dialogs) = await CreateAsync();
        FillValid(viewModel, prodi: string.Empty);
        await viewModel.SaveAsync();

        FillValid(viewModel, prodi: "Hukum");
        await viewModel.SaveAsync();

        Assert.Contains(dialogs.WarningMessages, message => message.Contains("Pilih program studi"));
        Assert.Contains(dialogs.WarningMessages, message => message.Contains("tidak valid"));
        Assert.Equal(0, repository.InsertCalls);
    }

    [Fact]
    public async Task Validasi_jenis_kelamin_wajib_dan_harus_valid()
    {
        var (viewModel, repository, dialogs) = await CreateAsync();
        FillValid(viewModel, jenisKelamin: string.Empty);
        await viewModel.SaveAsync();

        FillValid(viewModel, jenisKelamin: "Lainnya");
        await viewModel.SaveAsync();

        Assert.Contains(dialogs.WarningMessages, message => message.Contains("Pilih jenis kelamin"));
        Assert.Contains(dialogs.WarningMessages, message => message.Contains("tidak valid"));
        Assert.Equal(0, repository.InsertCalls);
    }

    [Fact]
    public async Task Tambah_data_memangkas_spasi_dan_menyimpan_ke_repository()
    {
        var (viewModel, repository, dialogs) = await CreateAsync();
        FillValid(viewModel, nim: "  A001  ", nama: "  Budi Santoso  ");

        await viewModel.SaveAsync();

        var stored = Assert.Single(repository.Items);
        Assert.Equal("A001", stored.Nim);
        Assert.Equal("Budi Santoso", stored.Nama);
        Assert.Equal(1, stored.Id);
        Assert.Equal(1, viewModel.TotalStudents);
        Assert.Single(viewModel.FilteredStudents);
        Assert.Equal("Terhubung ke MySQL", viewModel.ConnectionStatus);
        Assert.Contains("berhasil disimpan", Assert.Single(dialogs.InformationMessages));
        Assert.Equal(string.Empty, viewModel.Nim);
        Assert.False(viewModel.IsEditMode);
    }

    [Fact]
    public async Task NIM_duplikat_case_insensitive_ditolak_di_viewmodel()
    {
        var (viewModel, repository, dialogs) = await CreateAsync(MakeStudent(1, "A001"));
        FillValid(viewModel, nim: " a001 ");

        await viewModel.SaveAsync();

        Assert.Contains("sudah terdaftar", Assert.Single(dialogs.WarningMessages));
        Assert.Equal(0, repository.InsertCalls);
        Assert.Single(repository.Items);
    }

    [Fact]
    public async Task Edit_boleh_mempertahankan_nim_sendiri()
    {
        var (viewModel, repository, dialogs) = await CreateAsync(MakeStudent(1, "A001"));
        viewModel.BeginEdit(viewModel.Students[0]);
        FillValid(viewModel, nim: "A001", nama: "Budi Diperbarui");

        await viewModel.SaveAsync();

        Assert.Empty(dialogs.WarningMessages);
        var stored = Assert.Single(repository.Items);
        Assert.Equal("A001", stored.Nim);
        Assert.Equal("Budi Diperbarui", stored.Nama);
        Assert.Equal(1, repository.UpdateCalls);
    }

    [Fact]
    public async Task Edit_menolak_nim_milik_mahasiswa_lain()
    {
        var (viewModel, repository, dialogs) = await CreateAsync(
            MakeStudent(1, "A001", "Budi"),
            MakeStudent(2, "B002", "Siti"));

        viewModel.BeginEdit(viewModel.Students[0]);
        FillValid(viewModel, nim: "b002");

        await viewModel.SaveAsync();

        Assert.Contains("sudah terdaftar", Assert.Single(dialogs.WarningMessages));
        Assert.Equal(0, repository.UpdateCalls);
        Assert.Equal("A001", repository.Items[0].Nim);
    }

    [Fact]
    public async Task Update_memakai_Id_walau_NIM_diubah()
    {
        var (viewModel, repository, dialogs) = await CreateAsync(MakeStudent(10, "A001"));
        viewModel.BeginEdit(viewModel.Students[0]);
        FillValid(viewModel, nim: "A999", nama: "Nama Baru", prodi: "Manajemen", jenisKelamin: "Perempuan");

        await viewModel.SaveAsync();

        Assert.Empty(dialogs.WarningMessages);
        Assert.Equal(10, repository.LastUpdatedStudent!.Id);
        Assert.Equal("A999", repository.LastUpdatedStudent.Nim);
        Assert.Equal("Manajemen", repository.LastUpdatedStudent.Prodi);
        var stored = Assert.Single(viewModel.Students);
        Assert.Equal("A999", stored.Nim);
        Assert.Equal(1, viewModel.TotalStudents);
        Assert.Contains("berhasil diperbarui", Assert.Single(dialogs.InformationMessages));
    }

    [Fact]
    public async Task Hapus_dengan_konfirmasi_menghapus_data()
    {
        var (viewModel, repository, dialogs) = await CreateAsync(
            MakeStudent(1, "A001"),
            MakeStudent(2, "B002", "Siti"));

        await viewModel.DeleteAsync(viewModel.Students[0]);

        Assert.Single(dialogs.Confirmations);
        Assert.Equal(1, repository.DeleteCalls);
        Assert.Single(repository.Items);
        Assert.Single(viewModel.Students);
        Assert.Equal(1, viewModel.TotalStudents);
        Assert.Contains("berhasil dihapus", Assert.Single(dialogs.InformationMessages));
    }

    [Fact]
    public async Task Hapus_dibatalkan_tidak_menyentuh_repository()
    {
        var (viewModel, repository, dialogs) = await CreateAsync(MakeStudent(1, "A001"));
        dialogs.ConfirmResult = false;

        await viewModel.DeleteAsync(viewModel.Students[0]);

        Assert.Equal(0, repository.DeleteCalls);
        Assert.Single(repository.Items);
        Assert.Single(viewModel.Students);
        Assert.Empty(dialogs.InformationMessages);
    }

    [Fact]
    public async Task Hapus_menunggu_dialog_dan_menolak_operasi_paralel()
    {
        var (viewModel, repository, dialogs) = await CreateAsync(MakeStudent(1, "A001"));
        var confirmation = new TaskCompletionSource<bool>(TaskCreationOptions.RunContinuationsAsynchronously);
        dialogs.PendingConfirmation = confirmation.Task;
        var student = viewModel.Students[0];

        var deletion = viewModel.DeleteAsync(student);

        Assert.False(deletion.IsCompleted);
        Assert.True(viewModel.IsBusy);
        Assert.False(viewModel.DeleteCommand.CanExecute(student));
        Assert.False(viewModel.SaveCommand.CanExecute(null));
        await viewModel.DeleteAsync(student);
        Assert.Single(dialogs.Confirmations);
        Assert.Equal(0, repository.DeleteCalls);

        confirmation.SetResult(true);
        await deletion;

        Assert.Equal(1, repository.DeleteCalls);
        Assert.False(viewModel.IsBusy);
    }

    [Fact]
    public async Task Menghapus_data_yang_sedang_diedit_mengosongkan_form()
    {
        var (viewModel, _, _) = await CreateAsync(MakeStudent(1, "A001"));
        viewModel.BeginEdit(viewModel.Students[0]);

        await viewModel.DeleteAsync(viewModel.Students[0]);

        Assert.False(viewModel.IsEditMode);
        Assert.Equal(string.Empty, viewModel.Nim);
        Assert.Equal("Tambahkan Data", viewModel.SubmitButtonText);
        Assert.Empty(viewModel.Students);
    }

    [Fact]
    public async Task Pencarian_real_time_mencakup_semua_kolom_dan_case_insensitive()
    {
        var (viewModel, _, _) = await CreateAsync(
            MakeStudent(1, "A001", "Budi Santoso", "Teknik Informatika", "Laki-laki"),
            MakeStudent(2, "B002", "Siti Aminah", "Sistem Informasi", "Perempuan"),
            MakeStudent(3, "C003", "Andi", "Manajemen", "Laki-laki"),
            MakeStudent(4, "D004", "Rina", "Akuntansi", "Perempuan"));

        viewModel.SearchText = " a001 ";
        Assert.Single(viewModel.FilteredStudents);

        viewModel.SearchText = "budi";
        Assert.Single(viewModel.FilteredStudents);

        viewModel.SearchText = "SISTEM";
        Assert.Single(viewModel.FilteredStudents);

        viewModel.SearchText = "PEREMPUAN";
        Assert.Equal(2, viewModel.FilteredStudents.Count);

        viewModel.SearchText = "  ";
        Assert.Equal(4, viewModel.FilteredStudents.Count);
        Assert.Equal(4, viewModel.TotalStudents);
    }

    [Fact]
    public async Task Total_mahasiswa_tetap_utuh_saat_daftar_disaring()
    {
        var (viewModel, _, _) = await CreateAsync(
            MakeStudent(1, "A001", "Budi"),
            MakeStudent(2, "B002", "Siti"));

        viewModel.SearchText = "budi";

        Assert.Single(viewModel.FilteredStudents);
        Assert.Equal(2, viewModel.TotalStudents);
    }

    [Fact]
    public async Task Tambah_data_saat_pencarian_aktif_tetap_menambah_total()
    {
        var (viewModel, _, _) = await CreateAsync(MakeStudent(1, "A001", "Budi"));
        viewModel.SearchText = "siti";

        FillValid(viewModel, nim: "B002", nama: "Siti Aminah");
        await viewModel.SaveAsync();

        Assert.Equal(2, viewModel.TotalStudents);
        Assert.Single(viewModel.FilteredStudents);
        Assert.Equal("Siti Aminah", viewModel.FilteredStudents[0].Nama);
    }

    [Fact]
    public async Task Gagal_memuat_data_menampilkan_status_dan_tidak_crash()
    {
        var (viewModel, repository, dialogs) = await CreateAsync(MakeStudent(1, "A001"));
        repository.GetAllException = new InvalidOperationException("koneksi putus");

        await viewModel.RefreshAsync();

        Assert.False(viewModel.IsConnected);
        Assert.Equal("MySQL belum terhubung", viewModel.ConnectionStatus);
        Assert.Contains("Tidak dapat memuat data", Assert.Single(dialogs.ErrorMessages));
        Assert.Single(viewModel.Students);
    }

    [Fact]
    public async Task Aplikasi_bisa_pulih_setelah_MySQL_kembali()
    {
        var repository = new FakeStudentRepository
        {
            GetAllException = new InvalidOperationException("MySQL mati")
        };
        var dialogs = new FakeDialogService();
        var viewModel = new MainViewModel(repository, dialogs);
        await viewModel.Initialization;

        Assert.False(viewModel.IsConnected);
        Assert.Equal("MySQL belum terhubung", viewModel.ConnectionStatus);
        Assert.Empty(dialogs.ErrorMessages);

        repository.GetAllException = null;
        repository.Items.Add(MakeStudent(1, "A001"));
        await viewModel.RefreshAsync();

        Assert.True(viewModel.IsConnected);
        Assert.Equal("Terhubung ke MySQL", viewModel.ConnectionStatus);
        Assert.Single(viewModel.Students);
    }

    [Fact]
    public async Task Gagal_menyimpan_menampilkan_error_dan_tidak_crash()
    {
        var (viewModel, repository, dialogs) = await CreateAsync();
        repository.InsertException = new InvalidOperationException("server mati");
        FillValid(viewModel);

        await viewModel.SaveAsync();

        Assert.Contains("Gagal menyimpan", Assert.Single(dialogs.ErrorMessages));
        Assert.False(viewModel.IsConnected);
        Assert.Empty(viewModel.Students);
        Assert.Empty(repository.Items);
    }

    [Fact]
    public async Task Update_kena_nol_baris_memberi_notifikasi_dan_menyinkronkan_daftar()
    {
        var (viewModel, repository, dialogs) = await CreateAsync(MakeStudent(1, "A001"));
        viewModel.BeginEdit(viewModel.Students[0]);
        FillValid(viewModel, nim: "A002", nama: "Data Lama");

        repository.Items.Clear();
        await viewModel.SaveAsync();

        Assert.Contains("tidak ditemukan", Assert.Single(dialogs.WarningMessages));
        Assert.Empty(viewModel.Students);
        Assert.False(viewModel.IsEditMode);
        Assert.Equal(string.Empty, viewModel.Nim);
        Assert.Empty(dialogs.InformationMessages);
        Assert.False(viewModel.IsBusy);
        Assert.Equal(2, repository.GetAllCalls);
        Assert.True(viewModel.RefreshCommand.CanExecute(null));
    }

    [Fact]
    public async Task Delete_kena_nol_baris_memberi_notifikasi_dan_menyinkronkan_daftar()
    {
        var (viewModel, repository, dialogs) = await CreateAsync(MakeStudent(1, "A001"));
        var student = viewModel.Students[0];

        repository.Items.Clear();
        await viewModel.DeleteAsync(student);

        Assert.Contains("tidak ditemukan", Assert.Single(dialogs.WarningMessages));
        Assert.Empty(viewModel.Students);
        Assert.Equal(0, viewModel.TotalStudents);
        Assert.Equal(string.Empty, viewModel.Nim);
        Assert.False(viewModel.IsBusy);
        Assert.Equal(2, repository.GetAllCalls);
    }

    [Fact]
    public async Task Operasi_awal_tertahan_membuat_command_nonaktif_dan_refresh_diabaikan()
    {
        var gate = new TaskCompletionSource<bool>(TaskCreationOptions.RunContinuationsAsynchronously);
        var repository = new FakeStudentRepository { GetAllGate = gate };
        var viewModel = new MainViewModel(repository, new FakeDialogService());

        Assert.True(viewModel.IsBusy);
        Assert.False(viewModel.SaveCommand.CanExecute(null));
        Assert.False(viewModel.DeleteCommand.CanExecute(MakeStudent(1, "A001")));
        Assert.False(viewModel.RefreshCommand.CanExecute(null));

        await viewModel.RefreshAsync();
        Assert.Equal(1, repository.GetAllCalls);

        gate.SetResult(true);
        await viewModel.Initialization;

        Assert.False(viewModel.IsBusy);
        Assert.True(viewModel.SaveCommand.CanExecute(null));
        Assert.True(viewModel.DeleteCommand.CanExecute(MakeStudent(1, "A001")));
        Assert.True(viewModel.RefreshCommand.CanExecute(null));
    }

    [Fact]
    public async Task Save_paralel_hanya_menyisipkan_data_sekali()
    {
        var (viewModel, repository, _) = await CreateAsync();
        var gate = new TaskCompletionSource<bool>(TaskCreationOptions.RunContinuationsAsynchronously);
        repository.InsertGate = gate;
        FillValid(viewModel, nim: "A001");

        var first = viewModel.SaveAsync();
        Assert.True(viewModel.IsBusy);
        Assert.False(viewModel.SaveCommand.CanExecute(null));

        var second = viewModel.SaveAsync();
        Assert.Equal(1, repository.InsertCalls);

        gate.SetResult(true);
        await Task.WhenAll(first, second);

        Assert.Equal(1, repository.InsertCalls);
        Assert.Single(repository.Items);
        Assert.False(viewModel.IsBusy);
        Assert.True(viewModel.SaveCommand.CanExecute(null));
    }

    [Fact]
    public async Task Delete_paralel_hanya_menghapus_data_sekali()
    {
        var (viewModel, repository, _) = await CreateAsync(MakeStudent(1, "A001"));
        var gate = new TaskCompletionSource<bool>(TaskCreationOptions.RunContinuationsAsynchronously);
        repository.DeleteGate = gate;
        var student = viewModel.Students[0];

        var first = viewModel.DeleteAsync(student);
        Assert.True(viewModel.IsBusy);
        Assert.False(viewModel.DeleteCommand.CanExecute(student));

        var second = viewModel.DeleteAsync(student);
        Assert.Equal(1, repository.DeleteCalls);

        gate.SetResult(true);
        await Task.WhenAll(first, second);

        Assert.Equal(1, repository.DeleteCalls);
        Assert.Empty(repository.Items);
        Assert.False(viewModel.IsBusy);
        Assert.True(viewModel.DeleteCommand.CanExecute(student));
    }

    [Fact]
    public async Task Refresh_paralel_hanya_memuat_data_sekali()
    {
        var (viewModel, repository, _) = await CreateAsync(MakeStudent(1, "A001"));
        var gate = new TaskCompletionSource<bool>(TaskCreationOptions.RunContinuationsAsynchronously);
        repository.GetAllGate = gate;

        var first = viewModel.RefreshAsync();
        Assert.Equal(2, repository.GetAllCalls);
        Assert.True(viewModel.IsBusy);
        Assert.False(viewModel.RefreshCommand.CanExecute(null));

        await viewModel.RefreshAsync();
        Assert.Equal(2, repository.GetAllCalls);

        gate.SetResult(true);
        await first;

        Assert.Equal(2, repository.GetAllCalls);
        Assert.False(viewModel.IsBusy);
        Assert.True(viewModel.RefreshCommand.CanExecute(null));
        Assert.Single(viewModel.Students);
    }

    [Fact]
    public async Task IsBusy_memicu_can_execute_changed_pada_command_terkait()
    {
        var gate = new TaskCompletionSource<bool>(TaskCreationOptions.RunContinuationsAsynchronously);
        var repository = new FakeStudentRepository { GetAllGate = gate };
        var viewModel = new MainViewModel(repository, new FakeDialogService());

        var saveEvents = 0;
        var deleteEvents = 0;
        var refreshEvents = 0;
        viewModel.SaveCommand.CanExecuteChanged += (_, _) => saveEvents++;
        viewModel.DeleteCommand.CanExecuteChanged += (_, _) => deleteEvents++;
        viewModel.RefreshCommand.CanExecuteChanged += (_, _) => refreshEvents++;

        gate.SetResult(true);
        await viewModel.Initialization;

        Assert.True(saveEvents >= 1);
        Assert.True(deleteEvents >= 1);
        Assert.True(refreshEvents >= 1);
    }

    [Fact]
    public async Task Periode_tambah_dan_edit_memperbarui_teks_tombol()
    {
        var (viewModel, _, _) = await CreateAsync(MakeStudent(1, "A001"));
        Assert.Equal("Tambahkan Data", viewModel.SubmitButtonText);

        viewModel.SelectedStudent = viewModel.Students[0];
        Assert.Equal("Simpan Perubahan", viewModel.SubmitButtonText);

        viewModel.ResetForm();
        Assert.Equal("Tambahkan Data", viewModel.SubmitButtonText);
    }

    private static async Task<(MainViewModel ViewModel, FakeStudentRepository Repository, FakeDialogService Dialogs)>
        CreateAsync(params Student[] students)
    {
        var repository = new FakeStudentRepository();
        repository.Items.AddRange(students);
        var dialogs = new FakeDialogService();
        var viewModel = new MainViewModel(repository, dialogs);
        await viewModel.Initialization;

        return (viewModel, repository, dialogs);
    }

    private static Student MakeStudent(
        int id,
        string nim,
        string nama = "Budi Santoso",
        string prodi = "Teknik Informatika",
        string jenisKelamin = "Laki-laki")
    {
        return new Student
        {
            Id = id,
            Nim = nim,
            Nama = nama,
            Prodi = prodi,
            JenisKelamin = jenisKelamin
        };
    }

    private static void FillValid(
        MainViewModel viewModel,
        string nim = "A001",
        string nama = "Budi Santoso",
        string prodi = "Teknik Informatika",
        string jenisKelamin = "Laki-laki")
    {
        viewModel.Nim = nim;
        viewModel.Nama = nama;
        viewModel.Prodi = prodi;
        viewModel.JenisKelamin = jenisKelamin;
    }
}
