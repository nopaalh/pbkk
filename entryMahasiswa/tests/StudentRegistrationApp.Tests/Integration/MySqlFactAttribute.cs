using Xunit;

namespace StudentRegistrationApp.Tests.Integration;

[AttributeUsage(AttributeTargets.Method)]
public sealed class MySqlFactAttribute : FactAttribute
{
    public MySqlFactAttribute()
    {
        if (string.IsNullOrWhiteSpace(MySqlTestEnvironment.ConnectionString))
        {
            Skip = $"Set environment variable {MySqlTestEnvironment.VariableName} untuk menjalankan integration test MySQL.";
        }
    }
}

public static class MySqlTestEnvironment
{
    public const string VariableName = "STUDENT_APP_TEST_CONNECTION_STRING";

    public static string? ConnectionString => Environment.GetEnvironmentVariable(VariableName);

    public static string SchemaPath => Path.Combine(AppContext.BaseDirectory, "Database", "schema.sql");
}
