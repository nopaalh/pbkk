<?php

declare(strict_types=1);

use App\Models\UserModel;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\Security\Exceptions\SecurityException;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;
use CodeIgniter\Test\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;

final class AuthenticationTest extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use FeatureTestTrait;

    private const PASSWORD = 'Belanja2026!';

    protected $namespace = 'App';

    public function testRegistrationHashesPasswordAndAlwaysCreatesCustomer(): void
    {
        $this->get('/register')->assertSee('Buat akun ShopEase', 'h1');
        $this->submit('/register', $this->registration(['role' => 'admin']))->assertRedirectTo('/login');

        $user = model(UserModel::class)->findByEmail('pelanggan@example.test');
        $this->assertNotNull($user);
        $this->assertSame('customer', $user['role']);
        $this->assertSame('Pelanggan Uji', $user['name']);
        $this->assertSame('+62 812-1234', $user['phone']);
        $this->assertSame('Surabaya', $user['address']);
        $this->assertNotSame(self::PASSWORD, $user['password']);
        $this->assertTrue(password_verify(self::PASSWORD, $user['password']));
    }

    public function testRegistrationRejectsInvalidFieldsWithoutKeepingPasswords(): void
    {
        $response = $this->submit('/register', $this->registration([
            'email' => 'alamat-tidak-valid', 'phone' => 'telefon', 'password' => 'pendek',
        ]));
        $response->assertRedirectTo('/register');
        $fields = session()->getFlashdata('authFields');
        $this->assertArrayNotHasKey('password', $fields);
        $this->assertArrayNotHasKey('password_confirm', $fields);
        $errors = session()->getFlashdata('authErrors');
        $this->assertSame(['email', 'phone', 'password', 'password_confirm'], array_keys($errors));
        $this->assertSame(0, model(UserModel::class)->countAllResults());
    }

    public function testRegistrationRejectsCaseVariantOfExistingEmail(): void
    {
        $this->submit('/register', $this->registration());

        $this->submit('/register', $this->registration(['email' => 'PELANGGAN@example.test']))
            ->assertRedirectTo('/register');
        $this->assertSame(['email' => 'Email ini sudah terdaftar.'], session()->getFlashdata('authErrors'));
        $this->assertSame(1, model(UserModel::class)->countAllResults());
    }

    #[DataProvider('roles')]
    public function testLoginAndAccessAreRestrictedByCurrentRole(string $role, string $other): void
    {
        $id = $this->createAccount($role);
        $this->get('/' . $role)->assertRedirectTo('/login');

        $response = $this->submit('/login', ['email' => 'PELANGGAN@example.test', 'password' => self::PASSWORD]);
        $response->assertRedirectTo('/' . $role);
        $response->assertSessionHas('isLoggedIn', true);
        $response->assertSessionHas('user_id', $id);
        $this->assertTrue(session()->didRegenerate);

        $this->withSession()->get('/' . $role)->assertSee('Akun ' . ucfirst($role), 'h1');
        $this->withSession()->get('/' . $other)->assertStatus(403);

        $this->db->table('users')->where('id_user', $id)->update(['role' => $other]);
        $this->withSession()->get('/' . $role)->assertStatus(403);
        $this->withSession()->get('/' . $other)->assertOK();
    }

    public static function roles(): array
    {
        return [
            'customer' => ['customer', 'admin'],
            'admin' => ['admin', 'operator'],
            'operator' => ['operator', 'admin'],
        ];
    }

    public function testInvalidLoginDoesNotStartAnAuthenticatedSession(): void
    {
        $this->createAccount('customer');

        $response = $this->submit('/login', ['email' => 'pelanggan@example.test', 'password' => 'salah']);
        $response->assertRedirectTo('/login');
        $response->assertSessionMissing('isLoggedIn');
        $this->assertSame(['login' => 'Email atau kata sandi salah.'], session()->getFlashdata('authErrors'));
    }

    public function testLogoutClearsAuthentication(): void
    {
        $this->createAccount('customer');
        $this->submit('/login', ['email' => 'pelanggan@example.test', 'password' => self::PASSWORD]);

        $response = $this->submit('/logout');
        $response->assertRedirectTo('/login');
        $response->assertSessionMissing('user_id');
        $this->withSession()->get('/customer')->assertRedirectTo('/login');
    }

    public function testLogoutRejectsGet(): void
    {
        $this->expectException(PageNotFoundException::class);
        $this->get('/logout');
    }

    #[DataProvider('authPosts')]
    public function testAuthPostRequiresCsrfToken(string $path): void
    {
        $this->expectException(SecurityException::class);
        $this->post($path, []);
    }

    public static function authPosts(): array
    {
        return [['/register'], ['/login'], ['/logout']];
    }

    private function registration(array $overrides = []): array
    {
        return $overrides + [
            'name' => 'Pelanggan Uji',
            'email' => 'pelanggan@example.test',
            'phone' => '+62 812-1234',
            'address' => 'Surabaya',
            'password' => self::PASSWORD,
            'password_confirm' => self::PASSWORD,
        ];
    }

    private function createAccount(string $role): int
    {
        $this->db->table('users')->insert([
            'name' => 'Pelanggan Uji',
            'email' => 'pelanggan@example.test',
            'password' => password_hash(self::PASSWORD, PASSWORD_DEFAULT),
            'role' => $role,
        ]);

        return (int) $this->db->insertID();
    }

    private function submit(string $path, array $fields = []): TestResponse
    {
        $token = service('security')->generateHash();

        return $this->withSession()->post($path, $fields + [csrf_token() => $token]);
    }
}
