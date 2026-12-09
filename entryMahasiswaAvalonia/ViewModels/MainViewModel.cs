using System.Collections.ObjectModel;
using System.Windows.Input;
using MySqlConnector;
using StudentRegistrationApp.Data;
using StudentRegistrationApp.Models;
using StudentRegistrationApp.Services;

namespace StudentRegistrationApp.ViewModels;

/// <summary>
/// Logika utama form registrasi mahasiswa: validasi, mode tambah/edit, pencarian,
/// dan sinkronisasi dengan repository MySQL.
/// </summary>
public sealed class MainViewModel : BaseViewModel
{
    public const string MaleGender = "Laki-laki";
    public const string FemaleGender = "Perempuan";

    private static readonly string[] ProdiValues =
    {
        "Teknik Informatika",
        "Sistem Informasi",
        "Manajemen",
        "Akuntansi"
    };

    private static readonly string[] GenderValues =
    {
        MaleGender,
        FemaleGender
    };

    private readonly IStudentRepository _repository;
    private readonly IDialogService _dialogs;

    private int? _editingId;
    private Student? _selectedStudent;
    private string _nim = string.Empty;
    private string _nama = string.Empty;
    private string _prodi = string.Empty;
    private string _jenisKelamin = string.Empty;
    private string _searchText = string.Empty;
    private string _connectionStatus = "Menghubungkan ke MySQL";
    private string _validationMessage = string.Empty;
    private bool _isConnected;
    private bool _isBusy;

    public MainViewModel(IStudentRepository repository, IDialogService dialogs)
    {
        _repository = repository ?? throw new ArgumentNullException(nameof(repository));
        _dialogs = dialogs ?? throw new ArgumentNullException(nameof(dialogs));

        ProdiOptions = ProdiValues;
        GenderOptions = GenderValues;

        SaveCommand = new RelayCommand(_ => _ = SaveAsync(), _ => !IsBusy);
        EditCommand = new RelayCommand(parameter => BeginEdit(parameter as Student), parameter => parameter is Student);
        DeleteCommand = new RelayCommand(
            parameter => _ = DeleteAsync(parameter as Student),
            parameter => parameter is Student && !IsBusy);
        ResetCommand = new RelayCommand(_ => ResetForm());
        RefreshCommand = new RelayCommand(_ => _ = RefreshAsync(), _ => !IsBusy);

        Initialization = RefreshAsync(showError: false);
    }

    /// <summary>
    /// Task pemuatan awal. Berguna untuk pengujian; UI tidak perlu menunggunya.
    /// </summary>
    public Task Initialization { get; }

    public ObservableCollection<Student> Students { get; } = new();

    public ObservableCollection<Student> FilteredStudents { get; } = new();

    public IReadOnlyList<string> ProdiOptions { get; }

    public IReadOnlyList<string> GenderOptions { get; }

    public ICommand SaveCommand { get; }

    public ICommand EditCommand { get; }

    public ICommand DeleteCommand { get; }

    public ICommand ResetCommand { get; }

    public ICommand RefreshCommand { get; }

    public int? EditingId
    {
        get => _editingId;
        private set
        {
            if (_editingId == value)
            {
                return;
            }

            _editingId = value;
            OnPropertyChanged();
            OnPropertyChanged(nameof(IsEditMode));
            OnPropertyChanged(nameof(SubmitButtonText));
        }
    }

    public bool IsEditMode => EditingId.HasValue;

    public string SubmitButtonText => IsEditMode ? "Simpan Perubahan" : "Tambahkan Data";

    public Student? SelectedStudent
    {
        get => _selectedStudent;
        set
        {
            if (!SetProperty(ref _selectedStudent, value))
            {
                return;
            }

            if (value is not null)
            {
                LoadStudentIntoForm(value);
            }
        }
    }

    public string Nim
    {
        get => _nim;
        set => SetProperty(ref _nim, value);
    }

    public string Nama
    {
        get => _nama;
        set => SetProperty(ref _nama, value);
    }

    public string Prodi
    {
        get => _prodi;
        set => SetProperty(ref _prodi, value);
    }

    public string JenisKelamin
    {
        get => _jenisKelamin;
        set
        {
            if (SetProperty(ref _jenisKelamin, value))
            {
                OnPropertyChanged(nameof(IsLakiLaki));
                OnPropertyChanged(nameof(IsPerempuan));
            }
        }
    }

    public bool IsLakiLaki
    {
        get => string.Equals(JenisKelamin, MaleGender, StringComparison.Ordinal);
        set
        {
            if (value)
            {
                JenisKelamin = MaleGender;
            }
            else if (IsLakiLaki)
            {
                JenisKelamin = string.Empty;
            }
        }
    }

    public bool IsPerempuan
    {
        get => string.Equals(JenisKelamin, FemaleGender, StringComparison.Ordinal);
        set
        {
            if (value)
            {
                JenisKelamin = FemaleGender;
            }
            else if (IsPerempuan)
            {
                JenisKelamin = string.Empty;
            }
        }
    }

    public string SearchText
    {
        get => _searchText;
        set
        {
            if (SetProperty(ref _searchText, value ?? string.Empty))
            {
                ApplyFilter();
            }
        }
    }

    public string ValidationMessage
    {
        get => _validationMessage;
        private set => SetProperty(ref _validationMessage, value);
    }

    public string ConnectionStatus
    {
        get => _connectionStatus;
        private set => SetProperty(ref _connectionStatus, value);
    }

    public bool IsConnected
    {
        get => _isConnected;
        private set => SetProperty(ref _isConnected, value);
    }

    public bool IsBusy
    {
        get => _isBusy;
        private set
        {
            if (!SetProperty(ref _isBusy, value))
            {
                return;
            }

            RaiseCommandCanExecuteChanged();
        }
    }

    public int TotalStudents => Students.Count;

    /// <summary>
    /// Memuat ulang seluruh data dari MySQL. Kegagalan koneksi tidak boleh membuat aplikasi berhenti.
    /// </summary>
    public async Task RefreshAsync(bool showError = true)
    {
        if (IsBusy)
        {
            return;
        }

        IsBusy = true;

        try
        {
            await LoadStudentsCoreAsync(showError);
        }
        finally
        {
            IsBusy = false;
        }
    }

    /// <summary>
    /// Memuat data tanpa mengubah <see cref="IsBusy"/>. Dipakai oleh refresh biasa maupun
    /// jalur stale record agar status sibuk tetap konsisten sampai operasi induk selesai.
    /// </summary>
    private async Task<bool> LoadStudentsCoreAsync(bool showError)
    {
        try
        {
            var students = await _repository.GetAllAsync();
            ReplaceStudents(students);
            MarkConnected();
            return true;
        }
        catch (Exception ex)
        {
            MarkDisconnected();

            if (showError)
            {
                await _dialogs.ShowErrorAsync(
                    "Tidak dapat memuat data dari MySQL. Pastikan server MySQL berjalan dan " +
                    $"connection string sudah benar.\n\n{ex.Message}",
                    "Koneksi MySQL");
            }

            return false;
        }
    }

    /// <summary>
    /// Menyimpan data baru atau perubahan data yang sedang diedit.
    /// </summary>
    public async Task SaveAsync()
    {
        if (IsBusy)
        {
            return;
        }

        IsBusy = true;

        try
        {
            var nim = (Nim ?? string.Empty).Trim();
            var nama = (Nama ?? string.Empty).Trim();
            var prodi = (Prodi ?? string.Empty).Trim();
            var jenisKelamin = (JenisKelamin ?? string.Empty).Trim();

            Nim = nim;
            Nama = nama;
            Prodi = prodi;
            JenisKelamin = jenisKelamin;

            var validation = ValidateInput(nim, nama, prodi, jenisKelamin);
            if (validation is not null)
            {
                await ShowValidationAsync(validation);
                return;
            }

            var duplicate = Students.Any(student =>
                student.Id != (EditingId ?? 0) &&
                string.Equals(student.Nim.Trim(), nim, StringComparison.OrdinalIgnoreCase));

            if (duplicate)
            {
                await ShowValidationAsync("NIM tersebut sudah terdaftar. Gunakan NIM lain.");
                return;
            }

            if (IsEditMode)
            {
                var student = new Student
                {
                    Id = EditingId!.Value,
                    Nim = nim,
                    Nama = nama,
                    Prodi = prodi,
                    JenisKelamin = jenisKelamin
                };

                var affected = await _repository.UpdateAsync(student);

                if (affected == 0)
                {
                    await _dialogs.ShowWarningAsync(
                        "Data mahasiswa tidak ditemukan di database, mungkin sudah dihapus. " +
                        "Daftar akan disinkronkan ulang.",
                        "Data Tidak Ditemukan");

                    RemoveStudent(student.Id);
                    await LoadStudentsCoreAsync(showError: false);
                    ResetForm();
                    return;
                }

                ApplyStudentChange(student);
                MarkConnected();
                await _dialogs.ShowInformationAsync("Data mahasiswa berhasil diperbarui.", "Berhasil");
                ResetForm();
            }
            else
            {
                var student = new Student
                {
                    Nim = nim,
                    Nama = nama,
                    Prodi = prodi,
                    JenisKelamin = jenisKelamin
                };

                student.Id = await _repository.InsertAsync(student);
                Students.Insert(0, student);
                ApplyFilter();
                OnPropertyChanged(nameof(TotalStudents));
                MarkConnected();
                await _dialogs.ShowInformationAsync("Data mahasiswa berhasil disimpan.", "Berhasil");
                ResetForm();
            }
        }
        catch (MySqlException ex) when (ex.Number == 1062)
        {
            await ShowValidationAsync("NIM tersebut sudah terdaftar. Gunakan NIM lain.");
        }
        catch (Exception ex)
        {
            MarkDisconnected();
            await _dialogs.ShowErrorAsync(
                "Gagal menyimpan data mahasiswa. Periksa koneksi MySQL lalu coba lagi.\n\n" + ex.Message,
                "Kesalahan Database");
        }
        finally
        {
            IsBusy = false;
        }
    }

    /// <summary>
    /// Menghapus data setelah konfirmasi pengguna.
    /// </summary>
    public async Task DeleteAsync(Student? student)
    {
        if (IsBusy)
        {
            return;
        }

        student ??= SelectedStudent;

        if (student is null)
        {
            return;
        }

        IsBusy = true;

        try
        {
            var confirmed = await _dialogs.ConfirmAsync(
                $"Hapus data mahasiswa {student.Nama} ({student.Nim})?",
                "Konfirmasi Hapus");

            if (!confirmed)
            {
                return;
            }

            var affected = await _repository.DeleteAsync(student.Id);

            if (affected == 0)
            {
                await _dialogs.ShowWarningAsync(
                    "Data mahasiswa tidak ditemukan di database, mungkin sudah dihapus. " +
                    "Daftar akan disinkronkan ulang.",
                    "Data Tidak Ditemukan");

                RemoveStudent(student.Id);
                await LoadStudentsCoreAsync(showError: false);
                ResetForm();
                return;
            }

            var wasEditing = EditingId == student.Id;
            RemoveStudent(student.Id);
            MarkConnected();
            await _dialogs.ShowInformationAsync("Data mahasiswa berhasil dihapus.", "Berhasil");

            if (wasEditing)
            {
                ResetForm();
            }
        }
        catch (Exception ex)
        {
            MarkDisconnected();
            await _dialogs.ShowErrorAsync(
                "Gagal menghapus data mahasiswa. Periksa koneksi MySQL lalu coba lagi.\n\n" + ex.Message,
                "Kesalahan Database");
        }
        finally
        {
            IsBusy = false;
        }
    }

    /// <summary>
    /// Mengisi form dari item terpilih dan masuk mode edit.
    /// </summary>
    public void BeginEdit(Student? student)
    {
        if (student is null)
        {
            return;
        }

        SelectedStudent = student;
        LoadStudentIntoForm(student);
    }

    /// <summary>
    /// Mengosongkan form dan kembali ke mode tambah.
    /// </summary>
    public void ResetForm()
    {
        EditingId = null;
        SelectedStudent = null;
        Nim = string.Empty;
        Nama = string.Empty;
        Prodi = string.Empty;
        JenisKelamin = string.Empty;
        ValidationMessage = string.Empty;
    }

    private void LoadStudentIntoForm(Student student)
    {
        Nim = student.Nim;
        Nama = student.Nama;
        Prodi = student.Prodi;
        JenisKelamin = student.JenisKelamin;
        EditingId = student.Id;
        ValidationMessage = string.Empty;
    }

    private void ApplyStudentChange(Student updated)
    {
        var existing = Students.FirstOrDefault(student => student.Id == updated.Id);

        if (existing is null)
        {
            Students.Insert(0, updated);
        }
        else
        {
            existing.Nim = updated.Nim;
            existing.Nama = updated.Nama;
            existing.Prodi = updated.Prodi;
            existing.JenisKelamin = updated.JenisKelamin;
        }

        ApplyFilter();
        OnPropertyChanged(nameof(TotalStudents));
    }

    private void RemoveStudent(int id)
    {
        var existing = Students.FirstOrDefault(student => student.Id == id);

        if (existing is not null)
        {
            Students.Remove(existing);
        }

        var filtered = FilteredStudents.FirstOrDefault(student => student.Id == id);

        if (filtered is not null)
        {
            FilteredStudents.Remove(filtered);
        }

        OnPropertyChanged(nameof(TotalStudents));
    }

    private void ReplaceStudents(IReadOnlyList<Student> students)
    {
        Students.Clear();

        foreach (var student in students)
        {
            Students.Add(student);
        }

        ApplyFilter();
        OnPropertyChanged(nameof(TotalStudents));

        if (EditingId.HasValue && Students.All(student => student.Id != EditingId.Value))
        {
            ResetForm();
        }
    }

    private void ApplyFilter()
    {
        var query = SearchText.Trim();
        FilteredStudents.Clear();

        foreach (var student in Students)
        {
            if (query.Length == 0 || Matches(student, query))
            {
                FilteredStudents.Add(student);
            }
        }
    }

    private static bool Matches(Student student, string query)
    {
        return student.Nim.Contains(query, StringComparison.OrdinalIgnoreCase) ||
               student.Nama.Contains(query, StringComparison.OrdinalIgnoreCase) ||
               student.Prodi.Contains(query, StringComparison.OrdinalIgnoreCase) ||
               student.JenisKelamin.Contains(query, StringComparison.OrdinalIgnoreCase);
    }

    private static string? ValidateInput(string nim, string nama, string prodi, string jenisKelamin)
    {
        if (string.IsNullOrWhiteSpace(nim))
        {
            return "NIM wajib diisi.";
        }

        if (nim.Length > 32)
        {
            return "NIM maksimal 32 karakter.";
        }

        if (string.IsNullOrWhiteSpace(nama))
        {
            return "Nama mahasiswa wajib diisi.";
        }

        if (nama.Length > 120)
        {
            return "Nama mahasiswa maksimal 120 karakter.";
        }

        if (string.IsNullOrWhiteSpace(prodi))
        {
            return "Pilih program studi terlebih dahulu.";
        }

        if (!ProdiValues.Contains(prodi, StringComparer.Ordinal))
        {
            return "Program studi tidak valid.";
        }

        if (string.IsNullOrWhiteSpace(jenisKelamin))
        {
            return "Pilih jenis kelamin.";
        }

        if (!GenderValues.Contains(jenisKelamin, StringComparer.Ordinal))
        {
            return "Jenis kelamin tidak valid.";
        }

        return null;
    }

    private Task ShowValidationAsync(string message)
    {
        ValidationMessage = message;
        return _dialogs.ShowWarningAsync(message, "Validasi");
    }

    private void RaiseCommandCanExecuteChanged()
    {
        (SaveCommand as RelayCommand)?.RaiseCanExecuteChanged();
        (DeleteCommand as RelayCommand)?.RaiseCanExecuteChanged();
        (RefreshCommand as RelayCommand)?.RaiseCanExecuteChanged();
    }

    private void MarkConnected()
    {
        IsConnected = true;
        ConnectionStatus = "Terhubung ke MySQL";
    }

    private void MarkDisconnected()
    {
        IsConnected = false;
        ConnectionStatus = "MySQL belum terhubung";
    }
}
