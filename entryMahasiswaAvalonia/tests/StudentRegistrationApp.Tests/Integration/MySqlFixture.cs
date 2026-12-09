using System.Text.RegularExpressions;
using MySqlConnector;
using Xunit;

namespace StudentRegistrationApp.Tests.Integration;

/// <summary>
/// Menyiapkan database MySQL uji dari Database/schema.sql dan membersihkannya setelah selesai.
/// Seluruh integration test dilewati bila STUDENT_APP_TEST_CONNECTION_STRING tidak diisi.
/// </summary>
public sealed class MySqlFixture : IAsyncLifetime
{
    public string ConnectionString { get; private set; } = string.Empty;

    private string _databaseName = string.Empty;
    private string _serverConnectionString = string.Empty;

    public async Task InitializeAsync()
    {
        var raw = MySqlTestEnvironment.ConnectionString;

        if (string.IsNullOrWhiteSpace(raw))
        {
            return;
        }

        var builder = new MySqlConnectionStringBuilder(raw);
        _databaseName = builder.Database;

        if (string.IsNullOrWhiteSpace(_databaseName))
        {
            throw new InvalidOperationException("Connection string uji harus menyebutkan nama database.");
        }

        if (!Regex.IsMatch(_databaseName, "^[A-Za-z0-9_]+$"))
        {
            throw new InvalidOperationException("Nama database uji hanya boleh berisi huruf, angka, dan garis bawah.");
        }

        ConnectionString = raw;
        _serverConnectionString = new MySqlConnectionStringBuilder(raw) { Database = string.Empty }.ConnectionString;

        await using var connection = new MySqlConnection(_serverConnectionString);
        await connection.OpenAsync();

        await ExecuteAsync(connection, $"DROP DATABASE IF EXISTS `{_databaseName}`");

        var schemaPath = MySqlTestEnvironment.SchemaPath;
        if (!File.Exists(schemaPath))
        {
            throw new FileNotFoundException("Skema database tidak ditemukan.", schemaPath);
        }

        var schema = await File.ReadAllTextAsync(schemaPath);
        schema = schema.Replace("student_management", _databaseName, StringComparison.OrdinalIgnoreCase);

        foreach (var statement in schema.Split(';', StringSplitOptions.RemoveEmptyEntries | StringSplitOptions.TrimEntries))
        {
            if (!string.IsNullOrWhiteSpace(statement))
            {
                await ExecuteAsync(connection, statement);
            }
        }
    }

    public async Task DisposeAsync()
    {
        if (string.IsNullOrWhiteSpace(_databaseName))
        {
            return;
        }

        await using var connection = new MySqlConnection(_serverConnectionString);
        await connection.OpenAsync();
        await ExecuteAsync(connection, $"DROP DATABASE IF EXISTS `{_databaseName}`");
    }

    private static async Task ExecuteAsync(MySqlConnection connection, string sql)
    {
        await using var command = new MySqlCommand(sql, connection);
        await command.ExecuteNonQueryAsync();
    }
}

[CollectionDefinition("mysql-integration")]
public sealed class MySqlCollection : ICollectionFixture<MySqlFixture>
{
}
