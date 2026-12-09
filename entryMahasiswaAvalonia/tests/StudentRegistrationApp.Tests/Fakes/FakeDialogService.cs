using StudentRegistrationApp.Services;

namespace StudentRegistrationApp.Tests.Fakes;

public sealed class FakeDialogService : IDialogService
{
    public List<string> InformationMessages { get; } = new();

    public List<string> WarningMessages { get; } = new();

    public List<string> ErrorMessages { get; } = new();

    public List<string> Confirmations { get; } = new();

    public bool ConfirmResult { get; set; } = true;

    public Task ShowInformationAsync(string message, string title = "Informasi")
    {
        InformationMessages.Add(message);
        return Task.CompletedTask;
    }

    public Task ShowWarningAsync(string message, string title = "Validasi")
    {
        WarningMessages.Add(message);
        return Task.CompletedTask;
    }

    public Task ShowErrorAsync(string message, string title = "Kesalahan")
    {
        ErrorMessages.Add(message);
        return Task.CompletedTask;
    }

    public Task<bool>? PendingConfirmation { get; set; }

    public Task<bool> ConfirmAsync(string message, string title = "Konfirmasi")
    {
        Confirmations.Add(message);
        return PendingConfirmation ?? Task.FromResult(ConfirmResult);
    }
}
