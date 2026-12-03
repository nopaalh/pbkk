namespace StudentRegistrationApp.Services;

/// <summary>
/// Abstraksi dialog supaya view model bisa diuji tanpa WPF.
/// </summary>
public interface IDialogService
{
    void ShowInformation(string message, string title = "Informasi");

    void ShowWarning(string message, string title = "Validasi");

    void ShowError(string message, string title = "Kesalahan");

    bool Confirm(string message, string title = "Konfirmasi");
}
