using StudentRegistrationApp.Data;
using StudentRegistrationApp.Models;

namespace StudentRegistrationApp.Tests.Fakes;

public sealed class FakeStudentRepository : IStudentRepository
{
    public List<Student> Items { get; } = new();

    public Exception? GetAllException { get; set; }

    public Exception? InsertException { get; set; }

    public Exception? UpdateException { get; set; }

    public Exception? DeleteException { get; set; }

    public TaskCompletionSource<bool>? GetAllGate { get; set; }

    public TaskCompletionSource<bool>? InsertGate { get; set; }

    public TaskCompletionSource<bool>? UpdateGate { get; set; }

    public TaskCompletionSource<bool>? DeleteGate { get; set; }

    public int GetAllCalls { get; private set; }

    public int InsertCalls { get; private set; }

    public int UpdateCalls { get; private set; }

    public int DeleteCalls { get; private set; }

    public Student? LastUpdatedStudent { get; private set; }

    public int NextId { get; set; } = 1;

    public Task<bool> TestConnectionAsync(CancellationToken cancellationToken = default)
    {
        return Task.FromResult(GetAllException is null);
    }

    public async Task<IReadOnlyList<Student>> GetAllAsync(CancellationToken cancellationToken = default)
    {
        GetAllCalls++;

        if (GetAllGate is not null)
        {
            await GetAllGate.Task;
        }

        if (GetAllException is not null)
        {
            throw GetAllException;
        }

        IReadOnlyList<Student> snapshot = Items.Select(Clone).ToList();
        return snapshot;
    }

    public async Task<int> InsertAsync(Student student, CancellationToken cancellationToken = default)
    {
        InsertCalls++;

        if (InsertGate is not null)
        {
            await InsertGate.Task;
        }

        if (InsertException is not null)
        {
            throw InsertException;
        }

        if (Items.Any(item => string.Equals(item.Nim, student.Nim, StringComparison.OrdinalIgnoreCase)))
        {
            throw new InvalidOperationException("NIM duplikat pada fake repository.");
        }

        var stored = Clone(student);
        stored.Id = NextId++;
        Items.Add(stored);

        return stored.Id;
    }

    public async Task<int> UpdateAsync(Student student, CancellationToken cancellationToken = default)
    {
        UpdateCalls++;

        if (UpdateGate is not null)
        {
            await UpdateGate.Task;
        }

        if (UpdateException is not null)
        {
            throw UpdateException;
        }

        LastUpdatedStudent = Clone(student);
        var existing = Items.FirstOrDefault(item => item.Id == student.Id);

        if (existing is null)
        {
            return 0;
        }

        existing.Nim = student.Nim;
        existing.Nama = student.Nama;
        existing.Prodi = student.Prodi;
        existing.JenisKelamin = student.JenisKelamin;

        return 1;
    }

    public async Task<int> DeleteAsync(int id, CancellationToken cancellationToken = default)
    {
        DeleteCalls++;

        if (DeleteGate is not null)
        {
            await DeleteGate.Task;
        }

        if (DeleteException is not null)
        {
            throw DeleteException;
        }

        var existing = Items.FirstOrDefault(item => item.Id == id);

        if (existing is null)
        {
            return 0;
        }

        Items.Remove(existing);
        return 1;
    }

    private static Student Clone(Student student) => new()
    {
        Id = student.Id,
        Nim = student.Nim,
        Nama = student.Nama,
        Prodi = student.Prodi,
        JenisKelamin = student.JenisKelamin
    };
}
