namespace StudentRegistrationApp.Models;

public sealed class Student
{
    public int Id { get; set; }

    public string Nim { get; set; } = string.Empty;

    public string Nama { get; set; } = string.Empty;

    public string Prodi { get; set; } = string.Empty;

    public string JenisKelamin { get; set; } = string.Empty;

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
}
