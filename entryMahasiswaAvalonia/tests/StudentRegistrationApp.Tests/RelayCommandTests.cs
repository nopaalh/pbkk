using StudentRegistrationApp.ViewModels;

namespace StudentRegistrationApp.Tests;

public sealed class RelayCommandTests
{
    [Fact]
    public void Execute_menjalankan_action_dengan_parameter()
    {
        object? received = null;
        var command = new RelayCommand(parameter => received = parameter);

        command.Execute("data");

        Assert.Equal("data", received);
    }

    [Fact]
    public void CanExecute_memakai_predikat_yang_diberikan()
    {
        var command = new RelayCommand(_ => { }, parameter => parameter is int number && number > 0);

        Assert.True(command.CanExecute(5));
        Assert.False(command.CanExecute(0));
    }

    [Fact]
    public void CanExecute_default_true_tanpa_predikat()
    {
        var command = new RelayCommand(_ => { });

        Assert.True(command.CanExecute(null));
        Assert.True(command.CanExecute("apa saja"));
    }

    [Fact]
    public void RaiseCanExecuteChanged_memicu_event()
    {
        var command = new RelayCommand(_ => { });
        var raised = 0;
        command.CanExecuteChanged += (_, _) => raised++;

        command.RaiseCanExecuteChanged();

        Assert.Equal(1, raised);
    }

    [Fact]
    public void Constructor_menolak_action_null()
    {
        Assert.Throws<ArgumentNullException>(() => new RelayCommand(null!));
    }
}
