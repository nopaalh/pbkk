using Avalonia.Controls;
using StudentRegistrationApp.Views;

namespace StudentRegistrationApp.Services;

public sealed class AvaloniaDialogService(Window owner) : IDialogService
{
    public Task ShowInformationAsync(string message, string title = "Informasi")
    {
        return ShowMessageAsync(message, title);
    }

    public Task ShowWarningAsync(string message, string title = "Validasi")
    {
        return ShowMessageAsync(message, title);
    }

    public Task ShowErrorAsync(string message, string title = "Kesalahan")
    {
        return ShowMessageAsync(message, title);
    }

    public async Task<bool> ConfirmAsync(string message, string title = "Konfirmasi")
    {
        var dialog = new MessageDialog(title, message, showConfirmation: true);
        return owner.IsVisible && await dialog.ShowDialog<bool?>(owner) == true;
    }

    private Task ShowMessageAsync(string message, string title)
    {
        return owner.IsVisible
            ? new MessageDialog(title, message).ShowDialog(owner)
            : Task.CompletedTask;
    }
}
