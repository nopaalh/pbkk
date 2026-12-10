<?php

namespace Tests\Feature;

use App\Models\GenreModel;
use App\Models\MovieModel;
use App\Models\ShowtimeModel;
use App\Models\StudioModel;
use App\Models\StudioSeatModel;
use App\Models\UserModel;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;
use Config\Database;

/**
 * Sprint 2 acceptance (FR-02, FR-03, UAT 3): public catalog, genre /
 * movie / studio CRUD with server-side ownership, poster validation,
 * auto-seat layout with tiers, and showtime conflict rules including
 * past-midnight ranges and the exact cleaning-gap boundary.
 * Runs against SQLite3 in-memory (tests group) with real migrations.
 */
class CineVaultSprint2Test extends CIUnitTestCase
{
    use FeatureTestTrait;
    use DatabaseTestTrait;

    protected $refresh   = true;
    protected $namespace = 'App';

    protected function setUp(): void
    {
        parent::setUp();
        // Login throttle bucket lives in the shared file cache; reset it
        // per test (CLI requests share IP 0.0.0.0) for isolation.
        service('throttler')->remove('login-0.0.0.0');
    }

    // ---------- helpers ----------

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

    private function sessionFor(array $user): array
    {
        return [
            'user_id'   => (int) $user['id'],
            'role_name' => (new UserModel())->roleNameFor($user),
            'user_name' => $user['name'],
        ];
    }

    private function adminSession(): array
    {
        return $this->sessionFor($this->userByEmail('admin@cinevault.id'));
    }

    private function managerSession(string $email = 'manager@cinevault.id'): array
    {
        return $this->sessionFor($this->userByEmail($email));
    }

    private function secondManager(): array
    {
        $id = (new UserModel())->createWithRole([
            'name'     => 'Manager Kedua',
            'email'    => 'manager2@cinevault.id',
            'password' => 'Manager2Pass!',
            'status'   => 'active',
        ], 'cinema_manager');

        return (new UserModel())->find($id);
    }

    private function makeGenre(string $name): array
    {
        $model = new GenreModel();
        $id    = $model->insert([
            'genre_name'  => $name,
            'slug'        => $model->uniqueSlug($name),
            'description' => null,
        ], true);

        return $model->find($id);
    }

    private function makeMovie(int $ownerId, int $genreId, array $overrides = []): array
    {
        $model = new MovieModel();
        $title = $overrides['title'] ?? 'Film Uji ' . uniqid();
        $data  = array_merge([
            'manager_id'       => $ownerId,
            'genre_id'         => $genreId,
            'title'            => $title,
            'synopsis'         => null,
            'duration_minutes' => 120,
            'age_rating'       => '13+',
            'director'         => null,
            'poster'           => null,
            'release_date'     => null,
            'status'           => 'now_showing',
        ], $overrides);
        $data['slug'] = $model->uniqueSlug($title);
        $id           = $model->insert($data, true);

        return $model->find($id);
    }

    private function makeStudio(int $ownerId, int $rows = 6, int $cols = 8, array $overrides = []): array
    {
        $model = new StudioModel();
        $data  = array_merge([
            'studio_name' => 'Studio Uji ' . uniqid(),
            'branch_name' => 'Cabang Uji',
            'studio_type' => 'Regular',
            'rows_count'  => $rows,
            'cols_count'  => $cols,
            'manager_id'  => $ownerId,
            'status'      => 'active',
        ], $overrides);
        $id = $model->insert($data, true);
        (new StudioSeatModel())->syncLayout((int) $id, $rows, $cols);

        return $model->find($id);
    }

    private function makeShowtime(array $movie, array $studio, string $date, string $start, string $status = 'scheduled'): array
    {
        $startDt = new \DateTimeImmutable($date . ' ' . $start);
        $endDt   = ShowtimeModel::endDateTime($startDt, (int) $movie['duration_minutes']);
        $model   = new ShowtimeModel();
        $id      = $model->insert([
            'movie_id'            => (int) $movie['id'],
            'studio_id'           => (int) $studio['id'],
            'manager_id'          => (int) $studio['manager_id'],
            'show_date'           => $date,
            'start_time'          => $startDt->format('H:i:s'),
            'end_time'            => $endDt->format('H:i:s'),
            'base_price'          => 45000,
            'max_seats_per_order' => 6,
            'status'              => $status,
        ], true);

        return $model->find($id);
    }

    private function futureDate(int $days): string
    {
        return date('Y-m-d', strtotime('+' . $days . ' days'));
    }

    private function seatByCode(array $seats, string $code): ?array
    {
        foreach ($seats as $seat) {
            if ($seat['seat_code'] === $code) {
                return $seat;
            }
        }

        return null;
    }

    private function showtimePost(array $session, array $data)
    {
        return $this->withSession($session)->call('post', '/admin/showtimes', $this->csrf() + $data);
    }

    // ---------- public catalog ----------

    public function testPublicCatalogFiltersAndHidesArchivedAndDeleted(): void
    {
        $this->seedDemo();
        $manager = $this->userByEmail('manager@cinevault.id');
        $drama   = $this->makeGenre('Drama Uji');
        $action  = $this->makeGenre('Action Uji');

        $this->makeMovie((int) $manager['id'], (int) $drama['id'], [
            'title' => 'Film Tayang', 'age_rating' => '13+', 'director' => 'Sutradara Ana', 'status' => 'now_showing',
        ]);
        $this->makeMovie((int) $manager['id'], (int) $action['id'], [
            'title' => 'Film Segera', 'age_rating' => '21+', 'director' => 'Bimo', 'status' => 'coming_soon',
        ]);
        $this->makeMovie((int) $manager['id'], (int) $drama['id'], [
            'title' => 'Film Dewasa', 'age_rating' => '21+', 'status' => 'now_showing',
        ]);
        $this->makeMovie((int) $manager['id'], (int) $drama['id'], [
            'title' => 'Film Arsip', 'status' => 'archived',
        ]);
        $deleted = $this->makeMovie((int) $manager['id'], (int) $drama['id'], [
            'title' => 'Film Terhapus', 'status' => 'now_showing',
        ]);
        (new MovieModel())->delete((int) $deleted['id']);
        $this->makeStudio((int) $manager['id'], 2, 3, ['studio_name' => 'Studio Publik Aktif', 'status' => 'active']);
        $this->makeStudio((int) $manager['id'], 2, 3, ['studio_name' => 'Studio Publik Nonaktif', 'status' => 'inactive']);

        $all = $this->call('get', '/movies');
        $all->assertOK();
        $all->assertSee('Film Tayang');
        $all->assertSee('Film Segera');
        $all->assertSee('Film Dewasa');
        $all->assertDontSee('Film Arsip');
        $all->assertDontSee('Film Terhapus');

        $toggle = $this->call('get', '/movies?status=coming_soon');
        $toggle->assertSee('Film Segera');
        $toggle->assertDontSee('Film Tayang');

        $search = $this->call('get', '/movies?q=Sutradara+Ana');
        $search->assertSee('Film Tayang');
        $search->assertDontSee('Film Segera');

        $rating = $this->call('get', '/movies?rating=21%2B');
        $rating->assertSee('Film Segera');
        $rating->assertSee('Film Dewasa');
        $rating->assertDontSee('Film Tayang');

        $genre = $this->call('get', '/movies?genre=' . $action['id']);
        $genre->assertSee('Film Segera');
        $genre->assertDontSee('Film Tayang');

        $home = $this->call('get', '/');
        $home->assertOK();
        $home->assertSee('Film Tayang');
        $home->assertDontSee('Film Arsip');

        $studios = $this->call('get', '/studios');
        $studios->assertOK();
        $studios->assertSee('Studio Publik Aktif');
        $studios->assertDontSee('Studio Publik Nonaktif');
    }

    public function testMovieDetailShowsOnlyUpcomingScheduledInActiveStudios(): void
    {
        $this->seedDemo();
        $manager = $this->userByEmail('manager@cinevault.id');
        $genre   = $this->makeGenre('Drama Detail');
        $movie   = $this->makeMovie((int) $manager['id'], (int) $genre['id'], ['title' => 'Film Detail']);
        $active  = $this->makeStudio((int) $manager['id'], 2, 2, ['studio_name' => 'Detail Studio Aktif']);
        $inactive = $this->makeStudio((int) $manager['id'], 2, 2, ['studio_name' => 'Detail Studio Mati', 'status' => 'inactive']);

        $this->makeShowtime($movie, $active, $this->futureDate(5), '10:00');                   // upcoming, active studio
        $this->makeShowtime($movie, $active, $this->futureDate(6), '10:00', 'cancelled');     // cancelled
        $this->makeShowtime($movie, $inactive, $this->futureDate(7), '10:00');                // inactive studio
        $this->makeShowtime($movie, $active, date('Y-m-d', strtotime('-1 day')), '10:00');    // yesterday

        $result = $this->call('get', '/movies/' . $movie['slug']);
        $result->assertOK();
        $result->assertSee('Film Detail');
        $result->assertSee($this->futureDate(5));
        $result->assertSee('Detail Studio Aktif');
        $result->assertDontSee($this->futureDate(6));
        $result->assertDontSee('Detail Studio Mati');
        $result->assertDontSee(date('Y-m-d', strtotime('-1 day')));
    }

    public function testArchivedMovieDetailIsNotFound(): void
    {
        $this->seedDemo();
        $manager = $this->userByEmail('manager@cinevault.id');
        $genre   = $this->makeGenre('Drama Arsip');
        $movie   = $this->makeMovie((int) $manager['id'], (int) $genre['id'], [
            'title' => 'Film Detail Arsip', 'status' => 'archived',
        ]);

        $this->expectException(PageNotFoundException::class);
        $this->call('get', '/movies/' . $movie['slug']);
    }

    // ---------- genre & movie CRUD ----------

    public function testAdminCreatesGenreAndMovieSlugRules(): void
    {
        $this->seedDemo();
        $manager = $this->userByEmail('manager@cinevault.id');
        $admin   = $this->adminSession();

        $this->withSession($admin)->call('post', '/admin/genres', $this->csrf() + [
            'genre_name' => 'Petualangan', 'description' => 'Uji',
        ])->assertRedirectTo(route_to('admin_genres'));

        $genre = (new GenreModel())->where('genre_name', 'Petualangan')->first();
        $this->assertNotNull($genre);
        $this->assertSame('petualangan', $genre['slug']);

        $movieData = [
            'title'            => 'Petualangan Baru',
            'manager_id'       => (string) $manager['id'],
            'genre_id'         => (string) $genre['id'],
            'synopsis'         => 'Sinopsis uji',
            'duration_minutes' => '120',
            'age_rating'       => '13+',
            'director'         => 'Ana',
            'release_date'     => '2026-12-11',
            'status'           => 'now_showing',
        ];
        $this->withSession($admin)->call('post', '/admin/movies', $this->csrf() + $movieData)
            ->assertRedirectTo(route_to('admin_movies'));

        $movie = (new MovieModel())->where('title', 'Petualangan Baru')->first();
        $this->assertNotNull($movie);
        $this->assertSame('petualangan-baru', $movie['slug']);
        $this->assertSame((int) $manager['id'], (int) $movie['manager_id']);

        // Edit keeps the slug even when the title changes.
        $this->withSession($admin)->call('post', '/admin/movies/' . $movie['id'] . '/update', $this->csrf() + array_merge($movieData, [
            'title' => 'Petualangan Berubah',
        ]))->assertRedirectTo(route_to('admin_movies'));
        $renamed = (new MovieModel())->find($movie['id']);
        $this->assertSame('Petualangan Berubah', $renamed['title']);
        $this->assertSame('petualangan-baru', $renamed['slug'], 'Slug must stay stable while editing');

        // Reusing the title gets a unique slug.
        $this->withSession($this->managerSession())->call('post', '/admin/movies', $this->csrf() + array_merge($movieData, [
            'title' => 'Petualangan Baru',
        ]))->assertRedirectTo(route_to('admin_movies'));
        $second = (new MovieModel())->where('slug', 'petualangan-baru-2')->first();
        $this->assertNotNull($second, 'Reused title must receive a unique slug');

        // Soft-deleted slugs stay reserved: the next reuse gets -3.
        $this->withSession($this->managerSession())->call('post', '/admin/movies/' . $second['id'] . '/delete', $this->csrf())
            ->assertRedirectTo(route_to('admin_movies'));
        $this->withSession($this->managerSession())->call('post', '/admin/movies', $this->csrf() + array_merge($movieData, [
            'title' => 'Petualangan Baru',
        ]))->assertRedirectTo(route_to('admin_movies'));
        $this->assertNotNull((new MovieModel())->where('slug', 'petualangan-baru-3')->first());

        // Genre edit also keeps its slug.
        $this->withSession($admin)->call('post', '/admin/genres/' . $genre['id'] . '/update', $this->csrf() + [
            'genre_name' => 'Petualangan Seru', 'description' => 'Ubah',
        ])->assertRedirectTo(route_to('admin_genres'));
        $this->assertSame('petualangan', (new GenreModel())->find($genre['id'])['slug']);
    }

    public function testManagerMovieOwnerForcedAndListScoped(): void
    {
        $this->seedDemo();
        $managerA = $this->userByEmail('manager@cinevault.id');
        $managerB = $this->secondManager();
        $genre    = $this->makeGenre('Drama Scope');
        $this->makeMovie((int) $managerA['id'], (int) $genre['id'], ['title' => 'Film Milik A']);

        $sessionB = $this->sessionFor($managerB);
        $this->withSession($sessionB)->call('post', '/admin/movies', $this->csrf() + [
            'title'            => 'Film Milik B',
            'manager_id'       => (string) $managerA['id'], // must be ignored
            'genre_id'         => (string) $genre['id'],
            'duration_minutes' => '90',
            'age_rating'       => 'SU',
            'status'           => 'coming_soon',
        ])->assertRedirectTo(route_to('admin_movies'));

        $movieB = (new MovieModel())->where('title', 'Film Milik B')->first();
        $this->assertNotNull($movieB);
        $this->assertSame((int) $managerB['id'], (int) $movieB['manager_id'], 'Manager owner must be forced to themselves');

        $list = $this->withSession($sessionB)->call('get', '/admin/movies');
        $list->assertOK();
        $list->assertSee('Film Milik B');
        $list->assertDontSee('Film Milik A');
    }

    public function testManagerCannotOpenOtherManagersMovieEdit(): void
    {
        $this->seedDemo();
        $managerA = $this->userByEmail('manager@cinevault.id');
        $managerB = $this->secondManager();
        $genre    = $this->makeGenre('Drama Edit');
        $movie    = $this->makeMovie((int) $managerA['id'], (int) $genre['id'], ['title' => 'Film A Edit']);

        $this->expectException(PageNotFoundException::class);
        $this->withSession($this->sessionFor($managerB))->call('get', '/admin/movies/' . $movie['id'] . '/edit');
    }

    public function testManagerCannotUpdateOtherManagersMovie(): void
    {
        $this->seedDemo();
        $managerA = $this->userByEmail('manager@cinevault.id');
        $managerB = $this->secondManager();
        $genre    = $this->makeGenre('Drama Update');
        $movie    = $this->makeMovie((int) $managerA['id'], (int) $genre['id'], ['title' => 'Film A Update']);

        $this->expectException(PageNotFoundException::class);
        $this->withSession($this->sessionFor($managerB))->call('post', '/admin/movies/' . $movie['id'] . '/update', $this->csrf() + [
            'title'            => 'Dibajak B',
            'genre_id'         => (string) $genre['id'],
            'duration_minutes' => '90',
            'age_rating'       => 'SU',
            'status'           => 'now_showing',
        ]);
    }

    public function testGenreDeleteBlockedWhileUsedAndAllowedWhenUnused(): void
    {
        $this->seedDemo();
        $manager = $this->userByEmail('manager@cinevault.id');
        $used    = $this->makeGenre('Genre Terpakai');
        $free    = $this->makeGenre('Genre Bebas');
        $this->makeMovie((int) $manager['id'], (int) $used['id'], ['title' => 'Film Genre']);

        $this->withSession($this->adminSession())->call('post', '/admin/genres/' . $used['id'] . '/delete', $this->csrf());
        $this->assertNotNull((new GenreModel())->find($used['id']), 'Used genre must not be deleted');

        $this->withSession($this->adminSession())->call('post', '/admin/genres/' . $free['id'] . '/delete', $this->csrf())
            ->assertRedirectTo(route_to('admin_genres'));
        $this->assertNull((new GenreModel())->find($free['id']));
    }

    // ---------- studio & seats ----------

    public function testAdminCreatesSixByEightStudioWithTieredSeats(): void
    {
        $this->seedDemo();
        $manager = $this->userByEmail('manager@cinevault.id');

        $this->withSession($this->adminSession())->call('post', '/admin/studios', $this->csrf() + [
            'studio_name' => 'Studio Uji 6x8',
            'branch_name' => 'Cabang Uji',
            'manager_id'  => (string) $manager['id'],
            'studio_type' => 'IMAX',
            'rows_count'  => '6',
            'cols_count'  => '8',
        ])->assertRedirectTo(route_to('admin_studios'));

        $studio = (new StudioModel())->where('studio_name', 'Studio Uji 6x8')->first();
        $this->assertNotNull($studio);
        $this->assertSame((int) $manager['id'], (int) $studio['manager_id']);

        $seats = (new StudioSeatModel())->seatsForStudio((int) $studio['id']);
        $this->assertCount(48, $seats, '6x8 studio must have exactly 48 seats');
        $codes = array_map(static fn ($s) => $s['seat_code'], $seats);
        $this->assertCount(48, array_unique($codes), 'Seat codes must be unique');
        $expected = [];
        foreach (range('A', 'F') as $row) {
            for ($col = 1; $col <= 8; $col++) {
                $expected[] = $row . $col;
            }
        }
        sort($expected);
        $sorted = $codes;
        sort($sorted);
        $this->assertSame($expected, $sorted);

        $a1 = $this->seatByCode($seats, 'A1');
        $e1 = $this->seatByCode($seats, 'E1');
        $f1 = $this->seatByCode($seats, 'F1');
        $f8 = $this->seatByCode($seats, 'F8');
        $this->assertSame('Regular', $a1['seat_tier']);
        $this->assertSame(0, (int) $a1['price_modifier']);
        $this->assertStringContainsString('Sweetbox', (string) $e1['seat_tier'], 'Second-to-last row is Sweetbox');
        $this->assertSame(15000, (int) $e1['price_modifier']);
        $this->assertStringContainsString('VIP', (string) $f1['seat_tier'], 'Last row is VIP');
        $this->assertSame(25000, (int) $f1['price_modifier']);
        $this->assertSame(25000, (int) $f8['price_modifier']);
    }

    public function testManagerStudioOwnerForcedAndResizeKeepsSeatIds(): void
    {
        $this->seedDemo();
        $managerA = $this->userByEmail('manager@cinevault.id');
        $managerB = $this->secondManager();
        $sessionA = $this->managerSession();

        $this->withSession($sessionA)->call('post', '/admin/studios', $this->csrf() + [
            'studio_name' => 'Studio Resize',
            'branch_name' => 'Cabang Resize',
            'manager_id'  => (string) $managerB['id'], // must be ignored
            'studio_type' => 'Regular',
            'rows_count'  => '3',
            'cols_count'  => '4',
        ])->assertRedirectTo(route_to('admin_studios'));

        $studio = (new StudioModel())->where('studio_name', 'Studio Resize')->first();
        $this->assertNotNull($studio);
        $this->assertSame((int) $managerA['id'], (int) $studio['manager_id']);
        $seats = (new StudioSeatModel())->seatsForStudio((int) $studio['id']);
        $this->assertCount(12, $seats);
        $a1Id = (int) $this->seatByCode($seats, 'A1')['id'];
        $c4Id = (int) $this->seatByCode($seats, 'C4')['id'];

        $resize = [
            'studio_name' => 'Studio Resize',
            'branch_name' => 'Cabang Resize',
            'studio_type' => 'Regular',
            'status'      => 'active',
        ];

        // Shrink 3x4 -> 2x3: outside seats deactivate, ids kept, no Sweetbox at 2 rows.
        $this->withSession($sessionA)->call('post', '/admin/studios/' . $studio['id'] . '/update', $this->csrf() + $resize + [
            'rows_count' => '2', 'cols_count' => '3',
        ])->assertRedirectTo(route_to('admin_studios'));

        $seats = (new StudioSeatModel())->seatsForStudio((int) $studio['id']);
        $this->assertCount(12, $seats, 'Resize must not delete seat rows');
        $a1 = $this->seatByCode($seats, 'A1');
        $b1 = $this->seatByCode($seats, 'B1');
        $c4 = $this->seatByCode($seats, 'C4');
        $this->assertSame($a1Id, (int) $a1['id']);
        $this->assertSame(1, (int) $a1['is_active']);
        $this->assertSame('VIP Sweetbox', (string) $b1['seat_tier']);
        $this->assertSame(25000, (int) $b1['price_modifier']);
        $this->assertSame($c4Id, (int) $c4['id']);
        $this->assertSame(0, (int) $c4['is_active'], 'Seats outside the new layout must be deactivated');
        $active = array_filter($seats, static fn ($s) => (int) $s['is_active'] === 1);
        $this->assertCount(6, $active);

        // Grow back 2x3 -> 3x4: deactivated seats reactivate with the same ids.
        $this->withSession($sessionA)->call('post', '/admin/studios/' . $studio['id'] . '/update', $this->csrf() + $resize + [
            'rows_count' => '3', 'cols_count' => '4',
        ])->assertRedirectTo(route_to('admin_studios'));
        $seats = (new StudioSeatModel())->seatsForStudio((int) $studio['id']);
        $this->assertCount(12, $seats, 'Growing back must not duplicate seats');
        $c4 = $this->seatByCode($seats, 'C4');
        $this->assertSame($c4Id, (int) $c4['id']);
        $this->assertSame(1, (int) $c4['is_active']);
    }

    public function testStudioResizeRejectedWhileUnfinishedShowtimeExists(): void
    {
        $this->seedDemo();
        $manager = $this->userByEmail('manager@cinevault.id');
        $genre   = $this->makeGenre('Drama Resize');
        $movie   = $this->makeMovie((int) $manager['id'], (int) $genre['id']);
        $studio  = $this->makeStudio((int) $manager['id'], 4, 5, ['studio_name' => 'Studio Terjadwal']);
        $this->makeShowtime($movie, $studio, $this->futureDate(3), '10:00');

        $this->withSession($this->managerSession())->call('post', '/admin/studios/' . $studio['id'] . '/update', $this->csrf() + [
            'studio_name' => 'Studio Terjadwal',
            'branch_name' => 'Cabang Uji',
            'studio_type' => 'Regular',
            'rows_count'  => '6',
            'cols_count'  => '8',
            'status'      => 'active',
        ])->assertSessionHas('error');

        $fresh = (new StudioModel())->find($studio['id']);
        $this->assertSame(4, (int) $fresh['rows_count']);
        $this->assertSame(5, (int) $fresh['cols_count']);
        $this->assertCount(20, (new StudioSeatModel())->seatsForStudio((int) $studio['id']));
    }

    public function testStudioDeleteGuardFutureBlockedHistoryArchived(): void
    {
        $this->seedDemo();
        $manager = $this->userByEmail('manager@cinevault.id');
        $genre   = $this->makeGenre('Drama Hapus Studio');
        $movie   = $this->makeMovie((int) $manager['id'], (int) $genre['id']);
        $future  = $this->makeStudio((int) $manager['id'], 2, 2, ['studio_name' => 'Studio Masa Depan']);
        $past    = $this->makeStudio((int) $manager['id'], 2, 2, ['studio_name' => 'Studio Masa Lalu']);
        $this->makeShowtime($movie, $future, $this->futureDate(2), '10:00');
        $this->makeShowtime($movie, $past, date('Y-m-d', strtotime('-2 days')), '10:00');

        $session = $this->managerSession();
        $this->withSession($session)->call('post', '/admin/studios/' . $future['id'] . '/delete', $this->csrf());
        $this->assertNotNull((new StudioModel())->find($future['id']), 'Studio with a future showtime must not be deleted');

        $this->withSession($session)->call('post', '/admin/studios/' . $past['id'] . '/delete', $this->csrf())
            ->assertRedirectTo(route_to('admin_studios'));
        $archived = (new StudioModel())->find($past['id']);
        $this->assertNotNull($archived, 'Studio with history is archived, kept, not deleted');
        $this->assertSame('inactive', $archived['status']);
    }

    // ---------- showtimes ----------

    public function testShowtimeEndComputedDefaultSeatsAndExactBoundaryAllowed(): void
    {
        $this->seedDemo();
        $manager = $this->userByEmail('manager@cinevault.id');
        $genre   = $this->makeGenre('Drama Jadwal');
        $movie   = $this->makeMovie((int) $manager['id'], (int) $genre['id'], ['title' => 'Film Jadwal', 'duration_minutes' => 120]);
        $studio  = $this->makeStudio((int) $manager['id'], 4, 6, ['studio_name' => 'Studio Jadwal']);
        $date    = $this->futureDate(10);
        $session = $this->managerSession();

        // Posted end_time is a decoy: the server must compute 10:00 + 120 + 15 = 12:15.
        $this->showtimePost($session, [
            'movie_id' => (string) $movie['id'], 'studio_id' => (string) $studio['id'],
            'show_date' => $date, 'start_time' => '10:00', 'end_time' => '23:59',
            'base_price' => '45000', 'max_seats_per_order' => '', 'status' => 'scheduled',
        ])->assertRedirectTo(route_to('admin_showtimes'));

        $first = (new ShowtimeModel())->where('studio_id', $studio['id'])->first();
        $this->assertNotNull($first);
        $this->assertSame('12:15:00', $first['end_time']);
        $this->assertSame(6, (int) $first['max_seats_per_order'], 'Empty max seats defaults to 6');
        $this->assertSame((int) $manager['id'], (int) $first['manager_id'], 'Showtime owner comes from the studio');

        // Exact boundary: starting the moment the previous show (incl. cleaning) ends is allowed.
        $this->showtimePost($session, [
            'movie_id' => (string) $movie['id'], 'studio_id' => (string) $studio['id'],
            'show_date' => $date, 'start_time' => '12:15',
            'base_price' => '45000', 'max_seats_per_order' => '4', 'status' => 'scheduled',
        ])->assertRedirectTo(route_to('admin_showtimes'));

        // One minute earlier overlaps the cleaning gap and must be rejected.
        $this->showtimePost($session, [
            'movie_id' => (string) $movie['id'], 'studio_id' => (string) $studio['id'],
            'show_date' => $date, 'start_time' => '12:14',
            'base_price' => '45000', 'status' => 'scheduled',
        ])->assertSessionHas('error');
        $this->assertStringContainsString('bentrok', strtolower((string) session('error')));

        $this->showtimePost($session, [
            'movie_id' => (string) $movie['id'], 'studio_id' => (string) $studio['id'],
            'show_date' => $date, 'start_time' => '11:00',
            'base_price' => '45000', 'status' => 'scheduled',
        ])->assertSessionHas('error');

        $this->assertSame(2, Database::connect()->table('showtimes')->where('studio_id', $studio['id'])->where('deleted_at', null)->countAllResults());
    }

    public function testShowtimePastMidnightBlocksNextDayAndBoundaryAllowed(): void
    {
        $this->seedDemo();
        $manager = $this->userByEmail('manager@cinevault.id');
        $genre   = $this->makeGenre('Drama Tengah Malam');
        $movie   = $this->makeMovie((int) $manager['id'], (int) $genre['id'], ['title' => 'Film Malam', 'duration_minutes' => 150]);
        $studio  = $this->makeStudio((int) $manager['id'], 4, 6);
        $session = $this->managerSession();
        $day     = $this->futureDate(12);
        $nextDay = date('Y-m-d', strtotime($day . ' +1 day'));

        // 22:30 + 150 minutes + 15 cleaning = 01:15 the next day.
        $this->showtimePost($session, [
            'movie_id' => (string) $movie['id'], 'studio_id' => (string) $studio['id'],
            'show_date' => $day, 'start_time' => '22:30', 'base_price' => '50000', 'status' => 'scheduled',
        ])->assertRedirectTo(route_to('admin_showtimes'));

        $overnight = (new ShowtimeModel())->where('studio_id', $studio['id'])->first();
        $this->assertSame('01:15:00', $overnight['end_time'], 'End time wraps past midnight as a bare TIME');

        // 00:30 next day runs into the overnight show and must be rejected.
        $this->showtimePost($session, [
            'movie_id' => (string) $movie['id'], 'studio_id' => (string) $studio['id'],
            'show_date' => $nextDay, 'start_time' => '00:30', 'base_price' => '50000', 'status' => 'scheduled',
        ])->assertSessionHas('error');

        // Exactly 01:15 next day is the boundary and is allowed.
        $this->showtimePost($session, [
            'movie_id' => (string) $movie['id'], 'studio_id' => (string) $studio['id'],
            'show_date' => $nextDay, 'start_time' => '01:15', 'base_price' => '50000', 'status' => 'scheduled',
        ])->assertRedirectTo(route_to('admin_showtimes'));

        // Reverse direction on a second studio: an early show exists, then a
        // previous-evening show that would run into it must be rejected.
        $studio2 = $this->makeStudio((int) $manager['id'], 4, 6);
        $this->makeShowtime($movie, $studio2, $nextDay, '00:30'); // 00:30 + 165m = 03:15
        $this->showtimePost($session, [
            'movie_id' => (string) $movie['id'], 'studio_id' => (string) $studio2['id'],
            'show_date' => $day, 'start_time' => '23:00', 'base_price' => '50000', 'status' => 'scheduled',
        ])->assertSessionHas('error');
    }

    public function testCancelledAndDeletedShowtimesDoNotBlock(): void
    {
        $this->seedDemo();
        $manager = $this->userByEmail('manager@cinevault.id');
        $genre   = $this->makeGenre('Drama Bebas Bentrok');
        $movie   = $this->makeMovie((int) $manager['id'], (int) $genre['id'], ['duration_minutes' => 60]);
        $studio  = $this->makeStudio((int) $manager['id'], 3, 4);
        $date    = $this->futureDate(14);
        $session = $this->managerSession();

        $this->makeShowtime($movie, $studio, $date, '10:00', 'cancelled');
        $deleted = $this->makeShowtime($movie, $studio, $date, '13:00');
        (new ShowtimeModel())->delete((int) $deleted['id']);

        $this->showtimePost($session, [
            'movie_id' => (string) $movie['id'], 'studio_id' => (string) $studio['id'],
            'show_date' => $date, 'start_time' => '10:00', 'base_price' => '30000', 'status' => 'scheduled',
        ])->assertRedirectTo(route_to('admin_showtimes'));

        $this->showtimePost($session, [
            'movie_id' => (string) $movie['id'], 'studio_id' => (string) $studio['id'],
            'show_date' => $date, 'start_time' => '13:00', 'base_price' => '30000', 'status' => 'scheduled',
        ])->assertRedirectTo(route_to('admin_showtimes'));
    }

    public function testShowtimeRequiresSameOwnerForMovieAndStudio(): void
    {
        $this->seedDemo();
        $managerA = $this->userByEmail('manager@cinevault.id');
        $managerB = $this->secondManager();
        $genre    = $this->makeGenre('Drama Pemilik');
        $movieA   = $this->makeMovie((int) $managerA['id'], (int) $genre['id'], ['title' => 'Film Pemilik A']);
        $studioB  = $this->makeStudio((int) $managerB['id'], 2, 3, ['studio_name' => 'Studio Milik B']);

        $this->showtimePost($this->adminSession(), [
            'movie_id' => (string) $movieA['id'], 'studio_id' => (string) $studioB['id'],
            'show_date' => $this->futureDate(15), 'start_time' => '10:00', 'base_price' => '40000', 'status' => 'scheduled',
        ])->assertSessionHas('error');

        $this->assertSame(0, Database::connect()->table('showtimes')->countAllResults());
    }

    public function testShowtimeEditMovingStudioAndConflictInNewStudio(): void
    {
        $this->seedDemo();
        $manager = $this->userByEmail('manager@cinevault.id');
        $genre   = $this->makeGenre('Drama Pindah Studio');
        $movie   = $this->makeMovie((int) $manager['id'], (int) $genre['id'], ['duration_minutes' => 60]);
        $s1      = $this->makeStudio((int) $manager['id'], 2, 3, ['studio_name' => 'Pindah Satu']);
        $s2      = $this->makeStudio((int) $manager['id'], 2, 3, ['studio_name' => 'Pindah Dua']);
        $s3      = $this->makeStudio((int) $manager['id'], 2, 3, ['studio_name' => 'Pindah Tiga']);
        $date    = $this->futureDate(16);
        $session = $this->managerSession();

        $this->showtimePost($session, [
            'movie_id' => (string) $movie['id'], 'studio_id' => (string) $s1['id'],
            'show_date' => $date, 'start_time' => '10:00', 'base_price' => '40000', 'status' => 'scheduled',
        ])->assertRedirectTo(route_to('admin_showtimes'));
        $showtime = (new ShowtimeModel())->where('studio_id', $s1['id'])->first();
        $this->makeShowtime($movie, $s3, $date, '10:30'); // occupies the slot in studio 3

        // Move to a free studio: succeeds and stays with the same owner.
        $this->withSession($session)->call('post', '/admin/showtimes/' . $showtime['id'] . '/update', $this->csrf() + [
            'movie_id' => (string) $movie['id'], 'studio_id' => (string) $s2['id'],
            'show_date' => $date, 'start_time' => '10:00', 'base_price' => '40000', 'status' => 'scheduled',
        ])->assertRedirectTo(route_to('admin_showtimes'));
        $this->assertSame((int) $s2['id'], (int) (new ShowtimeModel())->find($showtime['id'])['studio_id']);

        // Move into the occupied studio/slot: rejected, row unchanged.
        $this->withSession($session)->call('post', '/admin/showtimes/' . $showtime['id'] . '/update', $this->csrf() + [
            'movie_id' => (string) $movie['id'], 'studio_id' => (string) $s3['id'],
            'show_date' => $date, 'start_time' => '10:00', 'base_price' => '40000', 'status' => 'scheduled',
        ])->assertSessionHas('error');
        $this->assertSame((int) $s2['id'], (int) (new ShowtimeModel())->find($showtime['id'])['studio_id']);
    }

    public function testManagerShowtimeListScopedToOwn(): void
    {
        $this->seedDemo();
        $managerA = $this->userByEmail('manager@cinevault.id');
        $managerB = $this->secondManager();
        $genre    = $this->makeGenre('Drama Scope Jadwal');
        $movieA   = $this->makeMovie((int) $managerA['id'], (int) $genre['id'], ['title' => 'Film Jadwal A']);
        $studioA  = $this->makeStudio((int) $managerA['id'], 2, 3);
        $this->makeShowtime($movieA, $studioA, $this->futureDate(17), '19:00');

        $list = $this->withSession($this->sessionFor($managerB))->call('get', '/admin/showtimes');
        $list->assertOK();
        $list->assertDontSee('Film Jadwal A');
    }

    public function testManagerCannotOpenOtherManagersShowtimeEdit(): void
    {
        $this->seedDemo();
        $managerA = $this->userByEmail('manager@cinevault.id');
        $managerB = $this->secondManager();
        $genre    = $this->makeGenre('Drama Edit Jadwal');
        $movieA   = $this->makeMovie((int) $managerA['id'], (int) $genre['id']);
        $studioA  = $this->makeStudio((int) $managerA['id'], 2, 3);
        $showtime = $this->makeShowtime($movieA, $studioA, $this->futureDate(18), '19:00');

        $this->expectException(PageNotFoundException::class);
        $this->withSession($this->sessionFor($managerB))->call('get', '/admin/showtimes/' . $showtime['id'] . '/edit');
    }

    public function testMovieDeleteBlockedByFutureShowtimeAllowedWhenCancelled(): void
    {
        $this->seedDemo();
        $manager = $this->userByEmail('manager@cinevault.id');
        $genre   = $this->makeGenre('Drama Hapus Film');
        $movie   = $this->makeMovie((int) $manager['id'], (int) $genre['id'], ['title' => 'Film Terjadwal']);
        $studio  = $this->makeStudio((int) $manager['id'], 2, 3);
        $this->makeShowtime($movie, $studio, $this->futureDate(19), '10:00');
        $session = $this->managerSession();

        $this->withSession($session)->call('post', '/admin/movies/' . $movie['id'] . '/delete', $this->csrf());
        $this->assertNotNull((new MovieModel())->find($movie['id']), 'Movie with a future showtime must not be deleted');

        $movie2 = $this->makeMovie((int) $manager['id'], (int) $genre['id'], ['title' => 'Film Batal Jadwal']);
        $this->makeShowtime($movie2, $studio, $this->futureDate(20), '10:00', 'cancelled');
        $this->withSession($session)->call('post', '/admin/movies/' . $movie2['id'] . '/delete', $this->csrf())
            ->assertRedirectTo(route_to('admin_movies'));
        $this->assertNull((new MovieModel())->find($movie2['id']));
    }

    // ---------- review fixes: owner transfer, seeder seats, duration cap, archived cancel ----------

    public function testSeederFillsStudio1SeatsIdempotently(): void
    {
        $this->seedDemo();
        $studio = (new StudioModel())->where('studio_name', 'Studio 1')->first();
        $this->assertNotNull($studio);

        $seats = (new StudioSeatModel())->seatsForStudio((int) $studio['id']);
        $this->assertCount(48, $seats, 'Seeded Studio 1 (6x8) must have exactly 48 seats');
        $idsByCode = [];
        foreach ($seats as $seat) {
            $idsByCode[$seat['seat_code']] = (int) $seat['id'];
        }
        $this->assertArrayHasKey('A1', $idsByCode);
        $this->assertArrayHasKey('F8', $idsByCode);

        $this->seedDemo();
        $seatsAfter = (new StudioSeatModel())->seatsForStudio((int) $studio['id']);
        $this->assertCount(48, $seatsAfter, 'Re-seeding must not duplicate seats');
        foreach ($seatsAfter as $seat) {
            $this->assertSame($idsByCode[$seat['seat_code']], (int) $seat['id'], 'Re-seeding must keep seat ids');
        }
    }

    public function testAdminCannotTransferMovieOwnerWhileFutureShowtimeExists(): void
    {
        $this->seedDemo();
        $managerA = $this->userByEmail('manager@cinevault.id');
        $managerB = $this->secondManager();
        $genre    = $this->makeGenre('Drama Pindah Pemilik Film');
        $movie    = $this->makeMovie((int) $managerA['id'], (int) $genre['id'], ['title' => 'Film Tetap Pemilik']);
        $studio   = $this->makeStudio((int) $managerA['id'], 2, 3);
        $showtime = $this->makeShowtime($movie, $studio, $this->futureDate(21), '10:00');

        $this->withSession($this->adminSession())->call('post', '/admin/movies/' . $movie['id'] . '/update', $this->csrf() + [
            'title'            => 'Film Tetap Pemilik',
            'manager_id'       => (string) $managerB['id'],
            'genre_id'         => (string) $genre['id'],
            'duration_minutes' => '120',
            'age_rating'       => '13+',
            'status'           => 'now_showing',
        ])->assertSessionHas('error');
        $this->assertStringContainsString('Pemilik film tidak dapat dipindahkan', (string) session('error'));
        $this->assertSame((int) $managerA['id'], (int) (new MovieModel())->find($movie['id'])['manager_id']);

        // The showtime stays visible to its rightful manager meanwhile.
        $list = $this->withSession($this->managerSession())->call('get', '/admin/showtimes');
        $list->assertSee('Film Tetap Pemilik');

        // Once no unfinished scheduled showtime remains, transfer works.
        (new ShowtimeModel())->update((int) $showtime['id'], ['status' => 'cancelled']);
        $this->withSession($this->adminSession())->call('post', '/admin/movies/' . $movie['id'] . '/update', $this->csrf() + [
            'title'            => 'Film Tetap Pemilik',
            'manager_id'       => (string) $managerB['id'],
            'genre_id'         => (string) $genre['id'],
            'duration_minutes' => '120',
            'age_rating'       => '13+',
            'status'           => 'now_showing',
        ])->assertRedirectTo(route_to('admin_movies'));
        $this->assertSame((int) $managerB['id'], (int) (new MovieModel())->find($movie['id'])['manager_id']);
    }

    public function testAdminCannotTransferStudioOwnerWhileFutureShowtimeExists(): void
    {
        $this->seedDemo();
        $managerA = $this->userByEmail('manager@cinevault.id');
        $managerB = $this->secondManager();
        $genre    = $this->makeGenre('Drama Pindah Pemilik Studio');
        $movie    = $this->makeMovie((int) $managerA['id'], (int) $genre['id'], ['title' => 'Film Studio Tetap']);
        $studio   = $this->makeStudio((int) $managerA['id'], 3, 4, ['studio_name' => 'Studio Tetap Pemilik']);
        $showtime = $this->makeShowtime($movie, $studio, $this->futureDate(22), '10:00');

        $transfer = [
            'studio_name' => 'Studio Tetap Pemilik',
            'branch_name' => 'Cabang Uji',
            'manager_id'  => (string) $managerB['id'],
            'studio_type' => 'Regular',
            'rows_count'  => '3',
            'cols_count'  => '4',
            'status'      => 'active',
        ];
        $this->withSession($this->adminSession())->call('post', '/admin/studios/' . $studio['id'] . '/update', $this->csrf() + $transfer)
            ->assertSessionHas('error');
        $this->assertStringContainsString('Pemilik studio tidak dapat dipindahkan', (string) session('error'));
        $this->assertSame((int) $managerA['id'], (int) (new StudioModel())->find($studio['id'])['manager_id']);

        (new ShowtimeModel())->update((int) $showtime['id'], ['status' => 'cancelled']);
        $this->withSession($this->adminSession())->call('post', '/admin/studios/' . $studio['id'] . '/update', $this->csrf() + $transfer)
            ->assertRedirectTo(route_to('admin_studios'));
        $this->assertSame((int) $managerB['id'], (int) (new StudioModel())->find($studio['id'])['manager_id']);
    }

    public function testMovieDurationCapAndLegacySchedulingGuard(): void
    {
        $this->seedDemo();
        $manager = $this->userByEmail('manager@cinevault.id');
        $genre   = $this->makeGenre('Drama Durasi Panjang');
        $session = $this->adminSession();
        $base    = [
            'manager_id' => (string) $manager['id'],
            'genre_id'   => (string) $genre['id'],
            'age_rating' => 'SU',
            'status'     => 'now_showing',
        ];

        // 1425 + 15 cleaning reaches 24h; ambiguous end TIME, must be rejected.
        $this->withSession($session)->call('post', '/admin/movies', $this->csrf() + $base + [
            'title' => 'Film Terlalu Panjang', 'duration_minutes' => '1425',
        ])->assertSessionHas('error');
        $this->assertNull((new MovieModel())->where('title', 'Film Terlalu Panjang')->first());

        // 1424 + 15 = 1439 minutes is still representable and accepted.
        $this->withSession($session)->call('post', '/admin/movies', $this->csrf() + $base + [
            'title' => 'Film Nyaris Sehari', 'duration_minutes' => '1424',
        ])->assertRedirectTo(route_to('admin_movies'));
        $this->assertNotNull((new MovieModel())->where('title', 'Film Nyaris Sehari')->first());

        // Legacy row inserted directly: scheduling must still refuse it.
        $legacy = $this->makeMovie((int) $manager['id'], (int) $genre['id'], [
            'title' => 'Film Warisan Panjang', 'duration_minutes' => 2000,
        ]);
        $studio = $this->makeStudio((int) $manager['id'], 2, 3);
        $this->showtimePost($this->managerSession(), [
            'movie_id' => (string) $legacy['id'], 'studio_id' => (string) $studio['id'],
            'show_date' => $this->futureDate(23), 'start_time' => '10:00', 'base_price' => '1000', 'status' => 'scheduled',
        ])->assertSessionHas('error');
        $this->assertStringContainsString('24 jam', (string) session('error'));
        $this->assertSame(0, Database::connect()->table('showtimes')->where('movie_id', $legacy['id'])->countAllResults());
    }

    public function testCancellingShowtimeOfArchivedMovieIsAllowed(): void
    {
        $this->seedDemo();
        $manager = $this->userByEmail('manager@cinevault.id');
        $genre   = $this->makeGenre('Drama Arsip Jadwal');
        $movie   = $this->makeMovie((int) $manager['id'], (int) $genre['id'], [
            'title' => 'Film Arsip Jadwal', 'status' => 'archived',
        ]);
        $studio   = $this->makeStudio((int) $manager['id'], 2, 3);
        $showtime = $this->makeShowtime($movie, $studio, $this->futureDate(24), '10:00');

        $this->withSession($this->managerSession())->call('post', '/admin/showtimes/' . $showtime['id'] . '/update', $this->csrf() + [
            'movie_id' => (string) $movie['id'], 'studio_id' => (string) $studio['id'],
            'show_date' => $this->futureDate(24), 'start_time' => '10:00', 'base_price' => '45000', 'status' => 'cancelled',
        ])->assertRedirectTo(route_to('admin_showtimes'));
        $this->assertSame('cancelled', (new ShowtimeModel())->find($showtime['id'])['status']);
    }

    // ---------- posters ----------

    private function pngBytes(): string
    {
        return base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8Xw8AAwMCAO+ip1sAAAAASUVORK5CYII=');
    }

    private function uploadFile(string $bytes, string $clientName): array
    {
        $path = sys_get_temp_dir() . '/cv-poster-' . uniqid() . '.bin';
        file_put_contents($path, $bytes);

        return [
            'name'     => $clientName,
            'type'     => '',
            'tmp_name' => $path,
            'error'    => UPLOAD_ERR_OK,
            'size'     => strlen($bytes),
        ];
    }

    private function callWithPoster(array $session, string $path, array $data, array $file)
    {
        // FeatureTestTrait builds the request from the Superglobals
        // service (snapshotted at bootstrap), and the framework lazily
        // turns that files array into UploadedFile objects on first use.
        $_FILES['poster'] = $file;
        service('superglobals')->setFilesArray(['poster' => $file]);
        try {
            return $this->withSession($session)->call('post', $path, $this->csrf() + $data);
        } finally {
            unset($_FILES['poster']);
            service('superglobals')->setFilesArray([]);
            if (is_file($file['tmp_name'])) {
                unlink($file['tmp_name']);
            }
        }
    }

    private function moviePostData(array $manager, array $genre): array
    {
        return [
            'title'            => 'Film Poster',
            'manager_id'       => (string) $manager['id'],
            'genre_id'         => (string) $genre['id'],
            'duration_minutes' => '100',
            'age_rating'       => '13+',
            'status'           => 'now_showing',
        ];
    }

    public function testFakeOversizeAndMismatchedPostersRejectedValidServed(): void
    {
        $this->seedDemo();
        $manager = $this->userByEmail('manager@cinevault.id');
        $genre   = $this->makeGenre('Drama Poster');
        $session = $this->adminSession();
        $data    = $this->moviePostData($manager, $genre);

        $count = static fn () => Database::connect()->table('movies')->countAllResults();

        // Fake image: right extension, contents are not an image.
        $this->callWithPoster($session, '/admin/movies', $data, $this->uploadFile('ini bukan gambar sama sekali', 'poster.png'))
            ->assertSessionHas('error');

        // Real PNG but oversize (> 2 MB).
        $big = $this->pngBytes() . str_repeat('a', 2097152);
        $this->callWithPoster($session, '/admin/movies', $data, $this->uploadFile($big, 'poster.png'))
            ->assertSessionHas('error');

        // Real PNG with a .gif name: extension is not allowed.
        $this->callWithPoster($session, '/admin/movies', $data, $this->uploadFile($this->pngBytes(), 'poster.gif'))
            ->assertSessionHas('error');

        // Real PNG named .jpg: detected type does not match the extension.
        $this->callWithPoster($session, '/admin/movies', $data, $this->uploadFile($this->pngBytes(), 'poster.jpg'))
            ->assertSessionHas('error');

        $this->assertSame(0, $count(), 'Rejected posters must not create movies');

        // Valid PNG: stored under a random safe name and served by slug lookup.
        $this->callWithPoster($session, '/admin/movies', $data, $this->uploadFile($this->pngBytes(), 'poster.png'))
            ->assertRedirectTo(route_to('admin_movies'));

        $movie = (new MovieModel())->where('title', 'Film Poster')->first();
        $this->assertNotNull($movie);
        $this->assertStringEndsWith('.png', (string) $movie['poster']);
        $this->assertStringNotContainsString('poster.png', (string) $movie['poster'], 'Stored name must be random, not the client name');
        $path = WRITEPATH . 'uploads/' . $movie['poster'];
        $this->assertFileExists($path);

        try {
            $result = $this->call('get', '/movies/' . $movie['slug'] . '/poster');
            $result->assertOK();
            $this->assertStringContainsString('image/png', (string) $result->response()->getHeaderLine('Content-Type'));
            $this->assertSame($this->pngBytes(), $result->response()->getBody());
        } finally {
            unlink($path);
        }
    }

    public function testPosterReplacementDeletesOldFileOnlyAfterSave(): void
    {
        $this->seedDemo();
        $manager = $this->userByEmail('manager@cinevault.id');
        $genre   = $this->makeGenre('Drama Ganti Poster');
        $oldName = 'lama-' . uniqid() . '.png';
        file_put_contents(WRITEPATH . 'uploads/' . $oldName, $this->pngBytes());
        $movie = $this->makeMovie((int) $manager['id'], (int) $genre['id'], [
            'title' => 'Film Ganti Poster', 'poster' => $oldName,
        ]);

        try {
            $this->callWithPoster($this->managerSession(), '/admin/movies/' . $movie['id'] . '/update', [
                'title'            => 'Film Ganti Poster',
                'genre_id'         => (string) $genre['id'],
                'duration_minutes' => '100',
                'age_rating'       => '13+',
                'status'           => 'now_showing',
            ], $this->uploadFile($this->pngBytes(), 'baru.png'))->assertRedirectTo(route_to('admin_movies'));

            $fresh = (new MovieModel())->find($movie['id']);
            $this->assertNotSame($oldName, $fresh['poster']);
            $this->assertFileDoesNotExist(WRITEPATH . 'uploads/' . $oldName, 'Old poster file removed after the row switched');
            $this->assertFileExists(WRITEPATH . 'uploads/' . $fresh['poster']);
            unlink(WRITEPATH . 'uploads/' . $fresh['poster']);
        } finally {
            if (is_file(WRITEPATH . 'uploads/' . $oldName)) {
                unlink(WRITEPATH . 'uploads/' . $oldName);
            }
        }
    }
}
