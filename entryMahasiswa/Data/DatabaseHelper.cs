using MySqlConnector;
using StudentRegistrationApp.Models;

namespace StudentRegistrationApp.Data;

/// <summary>
/// Operasi MySQL memakai MySqlConnector dengan parameterized query.
/// </summary>
public sealed class DatabaseHelper : IStudentRepository
{
    private const string SelectColumns = "id, nim, nama, prodi, jenis_kelamin";

    private readonly string _connectionString;

    public DatabaseHelper()
        : this(DatabaseConfig.GetConnectionString())
    {
    }

    public DatabaseHelper(string connectionString)
    {
        if (string.IsNullOrWhiteSpace(connectionString))
        {
            throw new ArgumentException("Connection string tidak boleh kosong.", nameof(connectionString));
        }

        _connectionString = connectionString;
    }

    public async Task<bool> TestConnectionAsync(CancellationToken cancellationToken = default)
    {
        try
        {
            await using var connection = new MySqlConnection(_connectionString);
            await connection.OpenAsync(cancellationToken);

            await using var command = new MySqlCommand("SELECT 1", connection);
            var result = await command.ExecuteScalarAsync(cancellationToken);

            return Convert.ToInt32(result) == 1;
        }
        catch (MySqlException)
        {
            return false;
        }
    }

    public async Task<IReadOnlyList<Student>> GetAllAsync(CancellationToken cancellationToken = default)
    {
        var students = new List<Student>();

        await using var connection = new MySqlConnection(_connectionString);
        await connection.OpenAsync(cancellationToken);

        await using var command = new MySqlCommand(
            $"SELECT {SelectColumns} FROM students ORDER BY id DESC",
            connection);

        await using var reader = await command.ExecuteReaderAsync(cancellationToken);
        while (await reader.ReadAsync(cancellationToken))
        {
            students.Add(new Student
            {
                Id = reader.GetInt32(0),
                Nim = reader.GetString(1),
                Nama = reader.GetString(2),
                Prodi = reader.GetString(3),
                JenisKelamin = reader.GetString(4)
            });
        }

        return students;
    }

    public async Task<int> InsertAsync(Student student, CancellationToken cancellationToken = default)
    {
        ArgumentNullException.ThrowIfNull(student);

        await using var connection = new MySqlConnection(_connectionString);
        await connection.OpenAsync(cancellationToken);

        await using var command = new MySqlCommand(
            "INSERT INTO students (nim, nama, prodi, jenis_kelamin) " +
            "VALUES (@nim, @nama, @prodi, @jenis_kelamin)",
            connection);

        command.Parameters.AddWithValue("@nim", student.Nim);
        command.Parameters.AddWithValue("@nama", student.Nama);
        command.Parameters.AddWithValue("@prodi", student.Prodi);
        command.Parameters.AddWithValue("@jenis_kelamin", student.JenisKelamin);

        await command.ExecuteNonQueryAsync(cancellationToken);

        await using var idCommand = new MySqlCommand("SELECT LAST_INSERT_ID()", connection);
        var id = await idCommand.ExecuteScalarAsync(cancellationToken);

        return Convert.ToInt32(id);
    }

    public async Task<int> UpdateAsync(Student student, CancellationToken cancellationToken = default)
    {
        ArgumentNullException.ThrowIfNull(student);

        await using var connection = new MySqlConnection(_connectionString);
        await connection.OpenAsync(cancellationToken);

        await using var command = new MySqlCommand(
            "UPDATE students SET nim = @nim, nama = @nama, prodi = @prodi, jenis_kelamin = @jenis_kelamin " +
            "WHERE id = @id",
            connection);

        command.Parameters.AddWithValue("@nim", student.Nim);
        command.Parameters.AddWithValue("@nama", student.Nama);
        command.Parameters.AddWithValue("@prodi", student.Prodi);
        command.Parameters.AddWithValue("@jenis_kelamin", student.JenisKelamin);
        command.Parameters.AddWithValue("@id", student.Id);

        return await command.ExecuteNonQueryAsync(cancellationToken);
    }

    public async Task<int> DeleteAsync(int id, CancellationToken cancellationToken = default)
    {
        await using var connection = new MySqlConnection(_connectionString);
        await connection.OpenAsync(cancellationToken);

        await using var command = new MySqlCommand("DELETE FROM students WHERE id = @id", connection);
        command.Parameters.AddWithValue("@id", id);

        return await command.ExecuteNonQueryAsync(cancellationToken);
    }
}
