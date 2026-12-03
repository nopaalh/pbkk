using System.Collections.ObjectModel;
using System.Windows.Input;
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

        EditCommand = new RelayCommand(parameter => BeginEdit(parameter as Student), parameter => parameter is Student);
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

    public ICommand EditCommand { get; }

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

    private void RaiseCommandCanExecuteChanged()
    {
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
