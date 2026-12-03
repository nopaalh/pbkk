using System.Windows;

namespace StudentRegistrationApp.Services;

/// <summary>
/// Implementasi dialog memakai MessageBox WPF.
/// </summary>
public sealed class WpfDialogService : IDialogService
{
    public void ShowInformation(string message, string title = "Informasi")
    {
        MessageBox.Show(message, title, MessageBoxButton.OK, MessageBoxImage.Information);
    }

    public void ShowWarning(string message, string title = "Validasi")
    {
        MessageBox.Show(message, title, MessageBoxButton.OK, MessageBoxImage.Warning);
    }

    public void ShowError(string message, string title = "Kesalahan")
    {
        MessageBox.Show(message, title, MessageBoxButton.OK, MessageBoxImage.Error);
    }

    public bool Confirm(string message, string title = "Konfirmasi")
    {
        return MessageBox.Show(message, title, MessageBoxButton.YesNo, MessageBoxImage.Question) == MessageBoxResult.Yes;
    }
}
