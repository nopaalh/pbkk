<?php

namespace Tests\Feature;

use App\Models\StudioModel;
use App\Models\UserModel;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;
use Config\Database;

/**
 * PRD Sprint 1 acceptance: UAT 1 (register as customer) and
 * UAT 2 (login valid/invalid + RBAC for the 4 roles).
 * Runs against SQLite3 in-memory (tests group) with real migrations.
 */
class CineVaultSprint1Test extends CIUnitTestCase
{
    use FeatureTestTrait;
    use DatabaseTestTrait;

    protected $refresh   = true;
    protected $namespace = 'App';

    protected function setUp(): void
    {
        parent::setUp();
        // Login attempts are throttled per IP for every request now, and
        // the bucket lives in the shared file cache. Reset it per test
        // (CLI requests share IP 0.0.0.0) so tests stay isolated.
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

    private function userByEmail(string $email): ?array
    {
        return (new UserModel())->findByEmail($email);
    }

    private function roleOf(array $user): ?string
    {
        return (new UserModel())->roleNameFor($user);
    }

    // ---------- UAT 1 ----------

    public function testRegisterCreatesCustomerWithHashedPassword(): void
    {
        $this->seedDemo();

        $result = $this->call('post', '/register', $this->csrf() + [
            'name'             => 'Penumpang Baru',
            'email'            => 'baru@cinevault.id',
            'phone'            => '0812000000',
            'password'         => 'Rahasia123!',
            'password_confirm' => 'Rahasia123!',
            // Privilege-escalation attempt: must be ignored.
            'role_name'        => 'admin',
            'role_id'          => 1,
            'role'             => 'admin',
        ]);

        $result->assertRedirectTo(route_to('login'));

        $user = $this->userByEmail('baru@cinevault.id');
        $this->assertNotNull($user, 'Registered user must be stored');
        $this->assertSame('customer', $this->roleOf($user));
        $this->assertTrue(password_verify('Rahasia123!', $user['password']));
        $this->assertStringStartsWith('$2y$', $user['password']);
    }

    public function testRegisterRejectsDuplicateEmailAndShortPassword(): void
    {
        $this->seedDemo();

        $this->call('post', '/register', $this->csrf() + [
            'name'             => 'Duplikat',
            'email'            => 'customer@cinevault.id',
            'password'         => 'pendek',
            'password_confirm' => 'pendek',
        ])->assertSessionHas('error');
    }

    // ---------- UAT 2: login ----------

    public function testLoginRejectsInvalidPassword(): void
    {
        $this->seedDemo();

        $result = $this->withSession()->call('post', '/login', $this->csrf() + [
            'email'    => 'customer@cinevault.id',
            'password' => 'Salah123!',
        ]);

        $result->assertSessionHas('error');
        $this->assertEmpty(session('user_id'));
    }

    public function testLoginAcceptsValidCustomerAndRedirectsToCustomerArea(): void
    {
        $this->seedDemo();

        $result = $this->withSession()->call('post', '/login', $this->csrf() + [
            'email'    => 'customer@cinevault.id',
            'password' => 'Customer123!',
        ]);

        $result->assertRedirectTo(route_to('customer_dashboard'));
        $this->assertNotEmpty(session('user_id'));
        $this->assertSame('customer', session('role_name'));
    }

    public function testLoginAdminRedirectsToAdminArea(): void
    {
        $this->seedDemo();

        $this->withSession()->call('post', '/login', $this->csrf() + [
            'email'    => 'admin@cinevault.id',
            'password' => 'Admin123!',
        ])->assertRedirectTo(route_to('admin_dashboard'));
    }

    // ---------- UAT 2: RBAC ----------

    public function testUnauthenticatedUserIsRedirectedToLogin(): void
    {
        $this->seedDemo();

        $this->call('get', '/admin/users')->assertRedirectTo(route_to('login'));
    }

    public function testCustomerIsForbiddenFromAdminAndUsherAreas(): void
    {
        $this->seedDemo();
        $customer = $this->userByEmail('customer@cinevault.id');

        $this->withSession(['user_id' => (int) $customer['id'], 'role_name' => 'customer', 'user_name' => $customer['name']])
            ->call('get', '/admin/users')->assertStatus(403);

        $this->withSession(['user_id' => (int) $customer['id'], 'role_name' => 'customer', 'user_name' => $customer['name']])
            ->call('get', '/usher/checkin')->assertStatus(403);
    }

    public function testUsherIsForbiddenFromAdminUsers(): void
    {
        $this->seedDemo();
        $usher = $this->userByEmail('usher@cinevault.id');

        $this->withSession(['user_id' => (int) $usher['id'], 'role_name' => 'usher', 'user_name' => $usher['name']])
            ->call('get', '/admin/users')->assertStatus(403);

        // Usher may open the (Sprint 4) check-in shell.
        $this->withSession(['user_id' => (int) $usher['id'], 'role_name' => 'usher', 'user_name' => $usher['name']])
            ->call('get', '/usher/checkin')->assertOK();
    }

    public function testManagerSeesOnlyOwnStudiosAdminSeesAll(): void
    {
        $this->seedDemo();
        $manager = $this->userByEmail('manager@cinevault.id');
        $otherId = (new UserModel())->createWithRole([
            'name'     => 'Manager Lain',
            'email'    => 'manager2@cinevault.id',
            'password' => 'Manager2Pass!',
            'status'   => 'active',
        ], 'cinema_manager');

        (new StudioModel())->insert([
            'studio_name' => 'Studio Milik Manager Lain',
            'branch_name' => 'Cabang Lain',
            'studio_type' => 'IMAX',
            'rows_count'  => 10,
            'cols_count'  => 12,
            'manager_id'  => $otherId,
            'status'      => 'active',
        ]);

        $managerResult = $this->withSession(['user_id' => (int) $manager['id'], 'role_name' => 'cinema_manager', 'user_name' => $manager['name']])
            ->call('get', '/admin/studios');
        $managerResult->assertOK();
        $managerResult->assertSee('Studio 1');
        $managerResult->assertDontSee('Studio Milik Manager Lain');

        $admin = $this->userByEmail('admin@cinevault.id');
        $adminResult = $this->withSession(['user_id' => (int) $admin['id'], 'role_name' => 'admin', 'user_name' => $admin['name']])
            ->call('get', '/admin/studios');
        $adminResult->assertOK();
        $adminResult->assertSee('Studio 1');
        $adminResult->assertSee('Studio Milik Manager Lain');
    }

    // ---------- FR-01 forgot password + seeder ----------

    public function testForgotPasswordGeneratesTokenAndExpiry(): void
    {
        $this->seedDemo();

        $this->call('post', '/forgot-password', $this->csrf() + [
            'email' => 'customer@cinevault.id',
        ])->assertRedirectTo(route_to('forgot'));

        $user = $this->userByEmail('customer@cinevault.id');
        $this->assertNotEmpty($user['reset_token']);
        $this->assertGreaterThanOrEqual(time(), strtotime($user['reset_expires_at']));
    }

    public function testSeederCreatesFourRolesDemoAccountsAndUsherAssignment(): void
    {
        $this->seedDemo();
        $this->seedDemo(); // idempotent: second run must not duplicate

        $db = Database::connect();

        $this->assertSame(4, (int) $db->table('roles')->countAllResults());
        $this->assertSame(4, (int) $db->table('users')->countAllResults());

        foreach ([
            'admin@cinevault.id'          => ['Admin123!', 'admin'],
            'manager@cinevault.id'        => ['Manager123!', 'cinema_manager'],
            'usher@cinevault.id'          => ['Usher123!', 'usher'],
            'customer@cinevault.id'       => ['Customer123!', 'customer'],
        ] as $email => [$password, $role]) {
            $user = $this->userByEmail($email);
            $this->assertNotNull($user, $email);
            $this->assertSame($role, $this->roleOf($user));
            $this->assertTrue(password_verify($password, $user['password']), $email);
        }

        $usher   = $this->userByEmail('usher@cinevault.id');
        $manager = $this->userByEmail('manager@cinevault.id');
        $studio  = (new StudioModel())->where('studio_name', 'Studio 1')->first();
        $this->assertNotNull($studio);
        $this->assertSame((int) $manager['id'], (int) $studio['manager_id']);

        $assignment = $db->table('studio_ushers')
            ->where('usher_id', (int) $usher['id'])
            ->where('studio_id', (int) $studio['id'])
            ->get()->getRowArray();
        $this->assertNotNull($assignment, 'Demo usher must be assigned to Studio 1');
    }

    public function testAllFifteenTablesExist(): void
    {
        $this->seedDemo();

        $db      = Database::connect();
        $tables  = array_map(static fn (string $t): string => preg_replace('/^db_/', '', $t), $db->listTables());
        $prefix  = '';
        $expect  = ['roles', 'users', 'genres', 'movies', 'studios', 'studio_seats', 'showtimes',
            'bookings', 'booking_seats', 'payments', 'payment_logs', 'e_tickets', 'check_ins',
            'studio_ushers', 'activity_logs'];

        foreach ($expect as $table) {
            $this->assertContains($prefix . $table, $tables, "Missing table {$table}");
        }
    }
}
