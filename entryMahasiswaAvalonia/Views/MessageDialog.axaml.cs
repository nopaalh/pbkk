using Avalonia.Controls;
using Avalonia.Interactivity;

namespace StudentRegistrationApp.Views;

public partial class MessageDialog : Window
{
    public MessageDialog()
    {
        InitializeComponent();
    }

    public MessageDialog(string title, string message, bool showConfirmation = false) : this()
    {
        Title = title;
        MessageText.Text = message;
        if (showConfirmation)
        {
            DismissButton.Content = "Batal";
            ConfirmButton.IsVisible = true;
        }

        Opened += (_, _) => DismissButton.Focus();
    }

    private void Dismiss(object? sender, RoutedEventArgs e) => Close(false);

    private void Confirm(object? sender, RoutedEventArgs e) => Close(true);
}
