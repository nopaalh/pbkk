using StudentRegistrationApp.Models;

namespace StudentRegistrationApp.Data;

/// <summary>
/// Kontrak operasi data mahasiswa. View model hanya bergantung pada antarmuka ini.
/// </summary>
public interface IStudentRepository
{
    Task<bool> TestConnectionAsync(CancellationToken cancellationToken = default);

    Task<IReadOnlyList<Student>> GetAllAsync(CancellationToken cancellationToken = default);

    Task<int> InsertAsync(Student student, CancellationToken cancellationToken = default);

    Task<int> UpdateAsync(Student student, CancellationToken cancellationToken = default);

    Task<int> DeleteAsync(int id, CancellationToken cancellationToken = default);
}
