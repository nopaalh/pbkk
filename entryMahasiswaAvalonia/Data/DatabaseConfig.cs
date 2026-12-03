using System.IO;
using System.Text.Json;

namespace StudentRegistrationApp.Data;

/// <summary>
/// Membaca connection string dengan prioritas:
/// environment variable STUDENT_APP_CONNECTION_STRING, appsettings.local.json, lalu appsettings.json.
/// </summary>
public static class DatabaseConfig
{
    public const string EnvironmentVariableName = "STUDENT_APP_CONNECTION_STRING";
    public const string DefaultConnectionString =
        "Server=localhost;Port=3306;Database=student_management;User ID=root;Password=;";

    private const string ConnectionStringsSection = "ConnectionStrings";
    private const string StudentDatabaseKey = "StudentDatabase";

    public static string GetConnectionString()
    {
        return GetConnectionString(AppContext.BaseDirectory, Environment.GetEnvironmentVariable(EnvironmentVariableName));
    }

    public static string GetConnectionString(string baseDirectory, string? environmentValue)
    {
        if (!string.IsNullOrWhiteSpace(environmentValue))
        {
            return environmentValue.Trim();
        }

        var local = ReadFromSettingsFile(Path.Combine(baseDirectory, "appsettings.local.json"));
        if (!string.IsNullOrWhiteSpace(local))
        {
            return local;
        }

        var shared = ReadFromSettingsFile(Path.Combine(baseDirectory, "appsettings.json"));
        if (!string.IsNullOrWhiteSpace(shared))
        {
            return shared;
        }

        return DefaultConnectionString;
    }

    private static string? ReadFromSettingsFile(string path)
    {
        if (!File.Exists(path))
        {
            return null;
        }

        try
        {
            using var stream = File.OpenRead(path);
            using var document = JsonDocument.Parse(stream);

            if (document.RootElement.ValueKind != JsonValueKind.Object)
            {
                return null;
            }

            if (!document.RootElement.TryGetProperty(ConnectionStringsSection, out var section) ||
                section.ValueKind != JsonValueKind.Object)
            {
                return null;
            }

            if (!section.TryGetProperty(StudentDatabaseKey, out var value) ||
                value.ValueKind != JsonValueKind.String)
            {
                return null;
            }

            return value.GetString()?.Trim();
        }
        catch (JsonException)
        {
            return null;
        }
        catch (IOException)
        {
            return null;
        }
        catch (UnauthorizedAccessException)
        {
            return null;
        }
    }
}
