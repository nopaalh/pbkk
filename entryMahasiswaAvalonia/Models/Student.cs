using System.Runtime.CompilerServices;
using StudentRegistrationApp.ViewModels;

namespace StudentRegistrationApp.Models;

/// <summary>
/// Model data satu mahasiswa. Properti turunan ikut diperbarui saat data utama berubah.
/// </summary>
public sealed class Student : BaseViewModel
{
    private int _id;
    private string _nim = string.Empty;
    private string _nama = string.Empty;
    private string _prodi = string.Empty;
    private string _jenisKelamin = string.Empty;

    public int Id
    {
        get => _id;
        set => SetProperty(ref _id, value);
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
        set => SetProperty(ref _jenisKelamin, value);
    }

    public string Inisial
    {
        get
        {
            var parts = Nama.Trim().Split(' ', StringSplitOptions.RemoveEmptyEntries);

            return parts.Length switch
            {
                0 => "?",
                1 => parts[0][0].ToString().ToUpperInvariant(),
                _ => $"{parts[0][0]}{parts[^1][0]}".ToUpperInvariant()
            };
        }
    }

    public string Detail => $"{Prodi} · {JenisKelamin}";

    protected override void OnPropertyChanged([CallerMemberName] string? propertyName = null)
    {
        base.OnPropertyChanged(propertyName);

        if (propertyName is nameof(Nama) or nameof(Prodi) or nameof(JenisKelamin))
        {
            base.OnPropertyChanged(nameof(Detail));
        }

        if (propertyName is nameof(Nama))
        {
            base.OnPropertyChanged(nameof(Inisial));
        }
    }
}
