using StudentRegistrationApp.Services;

namespace StudentRegistrationApp.Tests.Fakes;

public sealed class FakeDialogService : IDialogService
{
    public List<string> InformationMessages { get; } = new();

    public List<string> WarningMessages { get; } = new();

    public List<string> ErrorMessages { get; } = new();

    public List<string> Confirmations { get; } = new();

    public bool ConfirmResult { get; set; } = true;

    public void ShowInformation(string message, string title = "Informasi")
    {
        InformationMessages.Add(message);
    }

    public void ShowWarning(string message, string title = "Validasi")
    {
        WarningMessages.Add(message);
    }

    public void ShowError(string message, string title = "Kesalahan")
    {
        ErrorMessages.Add(message);
    }

    public bool Confirm(string message, string title = "Konfirmasi")
    {
        Confirmations.Add(message);
        return ConfirmResult;
    }
}
