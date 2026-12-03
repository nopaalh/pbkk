namespace StudentRegistrationApp.Services;

/// <summary>
/// Abstraksi dialog supaya view model bisa diuji tanpa antarmuka desktop.
/// </summary>
public interface IDialogService
{
    Task ShowInformationAsync(string message, string title = "Informasi");

    Task ShowWarningAsync(string message, string title = "Validasi");

    Task ShowErrorAsync(string message, string title = "Kesalahan");

    Task<bool> ConfirmAsync(string message, string title = "Konfirmasi");
}
