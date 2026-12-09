using System.ComponentModel;
using StudentRegistrationApp.ViewModels;

namespace StudentRegistrationApp.Tests;

public sealed class BaseViewModelTests
{
    [Fact]
    public void SetProperty_mengembalikan_false_dan_tidak_bernotifikasi_saat_nilai_sama()
    {
        var viewModel = new TestViewModel();
        var changed = new List<string?>();
        viewModel.PropertyChanged += (_, args) => changed.Add(args.PropertyName);

        var result = viewModel.UpdateName("sama");

        Assert.False(result);
        Assert.Empty(changed);
    }

    [Fact]
    public void SetProperty_mengubah_nilai_dan_memberi_notifikasi_nama_properti()
    {
        var viewModel = new TestViewModel();
        string? changedProperty = null;
        viewModel.PropertyChanged += (_, args) => changedProperty = args.PropertyName;

        var result = viewModel.UpdateName("baru");

        Assert.True(result);
        Assert.Equal("baru", viewModel.Name);
        Assert.Equal(nameof(TestViewModel.Name), changedProperty);
    }

    [Fact]
    public void OnPropertyChanged_bisa_dipanggil_manual_untuk_properti_turunan()
    {
        var viewModel = new TestViewModel();
        string? changedProperty = null;
        viewModel.PropertyChanged += (_, args) => changedProperty = args.PropertyName;

        viewModel.NotifyDerived();

        Assert.Equal("Derived", changedProperty);
    }

    private sealed class TestViewModel : BaseViewModel
    {
        private string _name = "sama";

        public string Name
        {
            get => _name;
            set => SetProperty(ref _name, value);
        }

        public bool UpdateName(string value) => SetProperty(ref _name, value, nameof(Name));

        public void NotifyDerived() => OnPropertyChanged("Derived");
    }
}
