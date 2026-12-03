using System.ComponentModel;
using StudentRegistrationApp.Models;

namespace StudentRegistrationApp.Tests;

public sealed class StudentTests
{
    [Theory]
    [InlineData("Budi", "B")]
    [InlineData("Budi Santoso", "BS")]
    [InlineData("  Budi   Santoso  ", "BS")]
    [InlineData("Budi Santoso Pratama", "BP")]
    [InlineData("   ", "?")]
    [InlineData("", "?")]
    public void Inisial_mengambil_huruf_pertama_dan_terakhir(string nama, string expected)
    {
        var student = new Student { Nama = nama };

        Assert.Equal(expected, student.Inisial);
    }

    [Fact]
    public void Detail_menggabungkan_prodi_dan_jenis_kelamin()
    {
        var student = new Student { Prodi = "Manajemen", JenisKelamin = "Perempuan" };

        Assert.Equal("Manajemen · Perempuan", student.Detail);
    }

    [Fact]
    public void Perubahan_nama_memberi_notifikasi_inisial_dan_detail()
    {
        var student = new Student { Nama = "Budi", Prodi = "Akuntansi", JenisKelamin = "Laki-laki" };
        var changed = new List<string?>();
        ((INotifyPropertyChanged)student).PropertyChanged += (_, args) => changed.Add(args.PropertyName);

        student.Nama = "Siti Aminah";

        Assert.Contains(nameof(Student.Nama), changed);
        Assert.Contains(nameof(Student.Inisial), changed);
        Assert.Contains(nameof(Student.Detail), changed);
        Assert.Equal("SA", student.Inisial);
    }

    [Fact]
    public void Perubahan_prodi_dan_jenis_kelamin_memberi_notifikasi_detail()
    {
        var student = new Student { Prodi = "Manajemen", JenisKelamin = "Laki-laki" };
        var changed = new List<string?>();
        ((INotifyPropertyChanged)student).PropertyChanged += (_, args) => changed.Add(args.PropertyName);

        student.Prodi = "Akuntansi";
        student.JenisKelamin = "Perempuan";

        Assert.Equal(2, changed.Count(name => name == nameof(Student.Detail)));
    }
}
