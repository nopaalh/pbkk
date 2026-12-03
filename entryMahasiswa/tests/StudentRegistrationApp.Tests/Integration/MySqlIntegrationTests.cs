using MySqlConnector;
using StudentRegistrationApp.Data;
using StudentRegistrationApp.Models;
using StudentRegistrationApp.Tests.Fakes;
using StudentRegistrationApp.ViewModels;
using Xunit;

namespace StudentRegistrationApp.Tests.Integration;

[Collection("mysql-integration")]
public sealed class MySqlIntegrationTests
{
    private readonly MySqlFixture _fixture;

    public MySqlIntegrationTests(MySqlFixture fixture)
    {
        _fixture = fixture;
    }

    [MySqlFact]
    public async Task TestConnection_berhasil_pada_database_uji()
    {
        var helper = new DatabaseHelper(_fixture.ConnectionString);

        Assert.True(await helper.TestConnectionAsync());
    }

    [MySqlFact]
    public async Task CRUD_lengkap_berjalan_di_MySQL()
    {
        var helper = new DatabaseHelper(_fixture.ConnectionString);
        var nim = UniqueNim();

        var id = await helper.InsertAsync(NewStudent(nim));
        Assert.True(id > 0);

        var inserted = (await helper.GetAllAsync()).Single(student => student.Id == id);
        Assert.Equal(nim, inserted.Nim);
        Assert.Equal("Mahasiswa Uji", inserted.Nama);
        Assert.Equal("Teknik Informatika", inserted.Prodi);
        Assert.Equal("Laki-laki", inserted.JenisKelamin);

        var changedNim = UniqueNim();
        inserted.Nim = changedNim;
        inserted.Nama = "Mahasiswa Diperbarui";
        inserted.Prodi = "Sistem Informasi";
        inserted.JenisKelamin = "Perempuan";

        Assert.Equal(1, await helper.UpdateAsync(inserted));

        var updated = (await helper.GetAllAsync()).Single(student => student.Id == id);
        Assert.Equal(changedNim, updated.Nim);
        Assert.Equal("Mahasiswa Diperbarui", updated.Nama);
        Assert.Equal("Sistem Informasi", updated.Prodi);
        Assert.Equal("Perempuan", updated.JenisKelamin);

        Assert.Equal(1, await helper.DeleteAsync(id));
        Assert.DoesNotContain(await helper.GetAllAsync(), student => student.Id == id);
    }

    [MySqlFact]
    public async Task NIM_duplikat_menghasilkan_error_1062()
    {
        var helper = new DatabaseHelper(_fixture.ConnectionString);
        var nim = UniqueNim();
        await helper.InsertAsync(NewStudent(nim));

        var exception = await Assert.ThrowsAsync<MySqlException>(() => helper.InsertAsync(NewStudent(nim)));

        Assert.Equal(1062, exception.Number);
    }

    [MySqlFact]
    public async Task Update_dan_delete_Id_tidak_ada_mengembalikan_nol_baris()
    {
        var helper = new DatabaseHelper(_fixture.ConnectionString);
        var missingId = int.MaxValue;
        var student = NewStudent(UniqueNim());
        student.Id = missingId;

        Assert.Equal(0, await helper.UpdateAsync(student));
        Assert.Equal(0, await helper.DeleteAsync(missingId));
    }

    [MySqlFact]
    public async Task ViewModel_mengubah_duplikat_MySQL_1062_menjadi_pesan_validasi_ramah()
    {
        var helper = new DatabaseHelper(_fixture.ConnectionString);
        var dialogs = new FakeDialogService();
        var viewModel = new MainViewModel(helper, dialogs);
        await viewModel.Initialization;

        var nim = UniqueNim();

        // Baris disisipkan dari luar view model agar pengecekan duplikat di memori terlewati
        // dan jalur MySqlException 1062 benar-benar diuji.
        await helper.InsertAsync(NewStudent(nim));

        viewModel.Nim = nim;
        viewModel.Nama = "Mahasiswa Uji";
        viewModel.Prodi = "Teknik Informatika";
        viewModel.JenisKelamin = "Laki-laki";

        await viewModel.SaveAsync();

        Assert.Contains(dialogs.WarningMessages, message => message.Contains("sudah terdaftar"));
        Assert.Contains("sudah terdaftar", viewModel.ValidationMessage);

        var stored = (await helper.GetAllAsync()).Where(student => student.Nim == nim).ToList();
        Assert.Single(stored);
    }

    private static string UniqueNim()
    {
        return "T" + Guid.NewGuid().ToString("N")[..12];
    }

    private static Student NewStudent(string nim)
    {
        return new Student
        {
            Nim = nim,
            Nama = "Mahasiswa Uji",
            Prodi = "Teknik Informatika",
            JenisKelamin = "Laki-laki"
        };
    }
}
