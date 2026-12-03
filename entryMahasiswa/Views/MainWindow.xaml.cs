using System.Windows;
using StudentRegistrationApp.Data;
using StudentRegistrationApp.Services;
using StudentRegistrationApp.ViewModels;

namespace StudentRegistrationApp.Views;

public partial class MainWindow : Window
{
    public MainWindow()
    {
        InitializeComponent();
        DataContext = new MainViewModel(new DatabaseHelper(), new WpfDialogService());
    }
}
