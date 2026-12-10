<?php

namespace Tests\Feature;

use App\Models\UserModel;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;

/**
 * Regression tests for Agung's Sprint 1 review (#1 blocker admin 404,
 * #2 soft-deleted email, #3 login throttling, #4 admin validation holes,
 * #5 soft-deleted users in admin list, #7 raw reset token storage).
 */
class CineVaultReviewFixTest extends CIUnitTestCase
{
    use FeatureTestTrait;
    use DatabaseTestTrait;

    protected $refresh   = true;
    protected $namespace = 'App';

    protected function setUp(): void
    {
        parent::setUp();
        $this->resetLoginThrottle();
    }

    /**
     * The throttle bucket lives in the file cache and survives between
     * tests, while every test request comes from the same CLI IP
     * (0.0.0.0). Resetting it per test keeps each test isolated.
     */
    private function resetLoginThrottle(): void
    {
        service('throttler')->remove('login-0.0.0.0');
    }

    private function csrf(): array
    {
        $name = (new \Config\Security())->tokenName;

        return [$name => service('security')->generateHash()];
    }

    private function seedDemo(): void
    {
        $this->seed('CineVaultSeeder');
    }

    private function adminSession(): array
    {
        $admin = (new UserModel())->findByEmail('admin@cinevault.id');

        return ['user_id' => (int) $admin['id'], 'role_name' => 'admin', 'user_name' => $admin['name']];
    }

    private function userByEmail(string $email): ?array
    {
        return (new UserModel())->findByEmail($email);
    }

    // ---------- #1 Admin user management must be reachable ----------

    public function testAdminCanOpenUserListAndCreateForm(): void
    {
        $this->seedDemo();

        $list = $this->withSession($this->adminSession())->call('get', '/admin/users');
        $list->assertOK();
        $list->assertSee('admin@cinevault.id');

        $form = $this->withSession($this->adminSession())->call('get', '/admin/users/create');
        $form->assertOK();
        $form->assertSee('Tambah Pengguna');
    }

    public function testAdminCanCreateUpdateAndDeleteUser(): void
    {
        $this->seedDemo();
        $session = $this->adminSession();

        $this->withSession($session)
            ->call('post', '/admin/users', $this->csrf() + [
                'name'      => 'Customer Baru Admin',
                'email'     => 'admin-created@cinevault.id',
                'phone'     => '0812',
                'password'  => 'DibuatAdmin123!',
                'role_name' => 'usher',
            ])
            ->assertRedirectTo(route_to('admin_users'));

        $created = $this->userByEmail('admin-created@cinevault.id');
        $this->assertNotNull($created);
        $this->assertSame('usher', (new UserModel())->roleNameFor($created));
        $this->assertTrue(password_verify('DibuatAdmin123!', $created['password']));

        $this->withSession($session)
            ->call('post', '/admin/users/' . $created['id'] . '/update', $this->csrf() + [
                'name'      => 'Nama Berubah',
                'email'     => 'admin-created2@cinevault.id',
                'phone'     => '0813',
                'password'  => '',
                'role_name' => 'customer',
                'status'    => 'active',
            ])
            ->assertRedirectTo(route_to('admin_users'));

        $updated = (new UserModel())->find($created['id']);
        $this->assertSame('Nama Berubah', $updated['name']);
        $this->assertSame('admin-created2@cinevault.id', $updated['email'], 'Edited email must actually be saved');
        $this->assertSame('customer', (new UserModel())->roleNameFor($updated));

        $this->withSession($session)
            ->call('post', '/admin/users/' . $created['id'] . '/delete', $this->csrf())
            ->assertRedirectTo(route_to('admin_users'));

        $this->assertNull((new UserModel())->find($created['id']), 'Deleted user must be soft-deleted');
    }

    public function testNonAdminRolesAreRejectedFromAdminUserPages(): void
    {
        $this->seedDemo();

        foreach (['customer@cinevault.id', 'manager@cinevault.id', 'usher@cinevault.id'] as $email) {
            $user    = $this->userByEmail($email);
            $session = ['user_id' => (int) $user['id'], 'role_name' => (new UserModel())->roleNameFor($user), 'user_name' => $user['name']];

            $this->withSession($session)->call('get', '/admin/users')->assertStatus(403);
            $this->withSession($session)->call('get', '/admin/users/create')->assertStatus(403);
        }
    }

    // ---------- #5 Soft-deleted users leave the admin list ----------

    public function testAdminListExcludesSoftDeletedUsers(): void
    {
        $this->seedDemo();
        $customer = $this->userByEmail('customer@cinevault.id');
        (new UserModel())->delete((int) $customer['id']);

        $result = $this->withSession($this->adminSession())->call('get', '/admin/users');
        $result->assertOK();
        $result->assertDontSee('customer@cinevault.id');
        $result->assertSee('admin@cinevault.id');
    }

    // ---------- #2 Email of a soft-deleted account stays reserved ----------

    public function testPublicRegistrationRejectsSoftDeletedEmailWithoutException(): void
    {
        $this->seedDemo();
        (new UserModel())->delete((int) $this->userByEmail('customer@cinevault.id')['id']);

        $this->call('post', '/register', $this->csrf() + [
            'name'             => 'Pendaftar Ulang',
            'email'            => 'customer@cinevault.id',
            'password'         => 'Rahasia123!',
            'password_confirm' => 'Rahasia123!',
        ])->assertSessionHas('error');
    }

    public function testAdminCreateRejectsSoftDeletedEmail(): void
    {
        $this->seedDemo();
        (new UserModel())->delete((int) $this->userByEmail('customer@cinevault.id')['id']);

        $this->withSession($this->adminSession())
            ->call('post', '/admin/users', $this->csrf() + [
                'name'      => 'Duplikat Terhapus',
                'email'     => 'customer@cinevault.id',
                'password'  => 'Rahasia123!',
                'role_name' => 'customer',
            ])
            ->assertSessionHas('error');
    }

    public function testAdminEditRejectsEmailOwnedByAnotherIncludingSoftDeleted(): void
    {
        $this->seedDemo();
        $usher = $this->userByEmail('usher@cinevault.id');
        (new UserModel())->delete((int) $this->userByEmail('customer@cinevault.id')['id']);

        $this->withSession($this->adminSession())
            ->call('post', '/admin/users/' . $usher['id'] . '/update', $this->csrf() + [
                'name'      => 'Usher',
                'email'     => 'customer@cinevault.id',
                'password'  => '',
                'role_name' => 'usher',
                'status'    => 'active',
            ])
            ->assertSessionHas('error');

        $this->assertSame('usher@cinevault.id', (new UserModel())->find($usher['id'])['email']);
    }

    // ---------- #4 Admin validation parity and self-protection ----------

    public function testAdminCreateValidatesEmailAndPasswordLength(): void
    {
        $this->seedDemo();
        $session = $this->adminSession();

        $this->withSession($session)
            ->call('post', '/admin/users', $this->csrf() + [
                'name'      => '',
                'email'     => 'bukan-email',
                'password'  => 'x',
                'role_name' => 'customer',
            ])
            ->assertSessionHas('error');

        $this->assertSame(4, (new UserModel())->builder('users')->countAllResults());
        $this->assertNull($this->userByEmail('bukan-email'));
    }

    public function testAdminUpdateOfMissingUserReturns404(): void
    {
        $this->seedDemo();

        // FeatureTestTrait rethrows PageNotFoundException instead of
        // returning a 404 response; in production HTTP this is a 404.
        $this->expectException(\CodeIgniter\Exceptions\PageNotFoundException::class);

        $this->withSession($this->adminSession())
            ->call('post', '/admin/users/999999/update', $this->csrf() + [
                'name'      => 'Hantu',
                'email'     => 'hantu@cinevault.id',
                'password'  => '',
                'role_name' => 'customer',
                'status'    => 'active',
            ]);
    }

    public function testAdminCannotDeactivateOrChangeOwnRole(): void
    {
        $this->seedDemo();
        $admin   = $this->userByEmail('admin@cinevault.id');
        $session = $this->adminSession();

        $this->withSession($session)
            ->call('post', '/admin/users/' . $admin['id'] . '/update', $this->csrf() + [
                'name'      => $admin['name'],
                'email'     => 'admin@cinevault.id',
                'password'  => '',
                'role_name' => 'admin',
                'status'    => 'inactive',
            ])
            ->assertSessionHas('error');
        $this->assertSame('active', (new UserModel())->find($admin['id'])['status']);

        $this->withSession($session)
            ->call('post', '/admin/users/' . $admin['id'] . '/update', $this->csrf() + [
                'name'      => $admin['name'],
                'email'     => 'admin@cinevault.id',
                'password'  => '',
                'role_name' => 'customer',
                'status'    => 'active',
            ])
            ->assertSessionHas('error');
        $this->assertSame('admin', (new UserModel())->roleNameFor((new UserModel())->find($admin['id'])));
    }

    // ---------- #3 Login throttling per IP ----------

    public function testRepeatedFailedLoginsAreThrottledPerIp(): void
    {
        $this->seedDemo();

        $lastError = '';
        for ($i = 1; $i <= 12; $i++) {
            // Rotating emails must not bypass the per-IP limit.
            $result = $this->withSession()->call('post', '/login', $this->csrf() + [
                'email'    => 'rotasi' . $i . '@cinevault.id',
                'password' => 'Salah123!',
            ]);
            $lastError = (string) (session('error') ?? '');
        }

        $this->assertStringContainsString('Terlalu banyak percobaan', $lastError);
    }

    public function testValidCredentialsAreRejectedWhenIpIsThrottled(): void
    {
        $this->seedDemo();
        $this->resetLoginThrottle();

        // Exhaust the per-IP allowance (10/minute) with rotating emails
        // and wrong passwords; rotation must not bypass the limit.
        for ($i = 1; $i <= 11; $i++) {
            $this->withSession()->call('post', '/login', $this->csrf() + [
                'email'    => 'rotasi' . $i . '@cinevault.id',
                'password' => 'Salah123!',
            ]);
        }

        // Even a correct demo password must now be rejected, with no session.
        $result = $this->withSession()->call('post', '/login', $this->csrf() + [
            'email'    => 'customer@cinevault.id',
            'password' => 'Customer123!',
        ]);

        $result->assertSessionHas('error');
        $this->assertStringContainsString('Terlalu banyak percobaan', (string) session('error'));
        $this->assertEmpty(session('user_id'), 'Throttled IP must not get a user session, even with valid credentials');
    }

    public function testNormalLoginBelowLimitStillSucceeds(): void
    {
        $this->seedDemo();
        $this->resetLoginThrottle();

        $this->withSession()->call('post', '/login', $this->csrf() + [
            'email'    => 'customer@cinevault.id',
            'password' => 'Customer123!',
        ])->assertRedirectTo(route_to('customer_dashboard'));

        $this->assertNotEmpty(session('user_id'));
        $this->assertSame('customer', session('role_name'));
    }

    // ---------- #7 Reset token stored as digest ----------

    public function testForgotPasswordStoresDigestNotRawToken(): void
    {
        $this->seedDemo();

        $this->call('post', '/forgot-password', $this->csrf() + [
            'email' => 'customer@cinevault.id',
        ])->assertRedirectTo(route_to('forgot'));

        $user = $this->userByEmail('customer@cinevault.id');
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', (string) $user['reset_token']);
        $this->assertGreaterThanOrEqual(time(), strtotime($user['reset_expires_at']));
    }
}
