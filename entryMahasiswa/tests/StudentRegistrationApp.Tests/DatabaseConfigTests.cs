using System.Text.Json;
using StudentRegistrationApp.Data;

namespace StudentRegistrationApp.Tests;

public sealed class DatabaseConfigTests : IDisposable
{
    private readonly string _directory = Path.Combine(
        Path.GetTempPath(),
        "student-registration-config-" + Guid.NewGuid().ToString("N"));

    public DatabaseConfigTests()
    {
        Directory.CreateDirectory(_directory);
    }

    [Fact]
    public void Environment_variable_menang_atas_semua_file()
    {
        WriteSettings("appsettings.json", "Server=base");
        WriteSettings("appsettings.local.json", "Server=local");

        var result = DatabaseConfig.GetConnectionString(_directory, "Server=environment");

        Assert.Equal("Server=environment", result);
    }

    [Fact]
    public void Appsettings_local_menang_atas_appsettings()
    {
        WriteSettings("appsettings.json", "Server=base");
        WriteSettings("appsettings.local.json", "Server=local");

        var result = DatabaseConfig.GetConnectionString(_directory, null);

        Assert.Equal("Server=local", result);
    }

    [Fact]
    public void Appsettings_dipakai_saat_file_lokal_tidak_ada()
    {
        WriteSettings("appsettings.json", "Server=base");

        var result = DatabaseConfig.GetConnectionString(_directory, "   ");

        Assert.Equal("Server=base", result);
    }

    [Fact]
    public void Default_dipakai_saat_tidak_ada_konfigurasi()
    {
        var result = DatabaseConfig.GetConnectionString(_directory, null);

        Assert.Equal(DatabaseConfig.DefaultConnectionString, result);
    }

    [Theory]
    [InlineData("[]")]
    [InlineData("{\"ConnectionStrings\": null}")]
    [InlineData("{\"ConnectionStrings\": {\"StudentDatabase\": 123}}")]
    [InlineData("{\"ConnectionStrings\": []}")]
    public void Tipe_json_tidak_sesuai_diabaikan(string json)
    {
        File.WriteAllText(Path.Combine(_directory, "appsettings.json"), json);

        var result = DatabaseConfig.GetConnectionString(_directory, null);

        Assert.Equal(DatabaseConfig.DefaultConnectionString, result);
    }

    [Fact]
    public void File_json_rusak_diabaikan()
    {
        File.WriteAllText(Path.Combine(_directory, "appsettings.json"), "{ bukan json }");

        var result = DatabaseConfig.GetConnectionString(_directory, null);

        Assert.Equal(DatabaseConfig.DefaultConnectionString, result);
    }

    private void WriteSettings(string fileName, string connectionString)
    {
        var json = JsonSerializer.Serialize(new
        {
            ConnectionStrings = new { StudentDatabase = connectionString }
        });

        File.WriteAllText(Path.Combine(_directory, fileName), json);
    }

    public void Dispose()
    {
        if (Directory.Exists(_directory))
        {
            Directory.Delete(_directory, recursive: true);
        }
    }
}
