<?php

namespace Tests\Feature;

use App\Models\BookingModel;
use App\Models\BookingSeatModel;
use App\Models\ETicketModel;
use App\Models\GenreModel;
use App\Models\MovieModel;
use App\Models\PaymentModel;
use App\Models\ShowtimeModel;
use App\Models\StudioModel;
use App\Models\StudioSeatModel;
use App\Models\UserModel;
use App\Services\BookingService;
use App\Services\ReportService;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;
use Config\Database;
use DateTimeImmutable;
use InvalidArgumentException;

/**
 * Sprint 5 acceptance (FR-08, UAT 10): one ReportService dataset for
 * dashboard/chart/reports/exports. Revenue comes only from Paid
 * payments by paid_at; occupancy follows show_date over scheduled,
 * non-deleted showtimes and their capacity_snapshot. Dummy data and
 * sandbox payments only; SQLite in-memory.
 */
class CineVaultSprint5Test extends CIUnitTestCase
{
    use FeatureTestTrait;
    use DatabaseTestTrait;

    protected $refresh   = true;
    protected $namespace = 'App';

    protected function setUp(): void
    {
        parent::setUp();
        service('throttler')->remove('login-0.0.0.0');
    }

    // ---------- helpers (mirrors Sprint 4 suite) ----------

    private function csrf(): array
    {
        $name = (new \Config\Security())->tokenName;

        return [$name => service('security')->generateHash()];
    }

    private function userByEmail(string $email): ?array
    {
        return (new UserModel())->findByEmail($email);
    }

    private function sessionFor(array $user): array
    {
        return [
            'user_id' => (int) $user['id'],
            'role_name' => (new UserModel())->roleNameFor($user),
            'user_name' => $user['name'],
        ];
    }

    private function today(): string
    {
        return BookingService::jakartaNow()->format('Y-m-d');
    }

    private function futureDate(int $days): string
    {
        return BookingService::jakartaNow()->modify('+' . $days . ' days')->format('Y-m-d');
    }

    private function makeGenre(string $name): array
    {
        $model = new GenreModel();
        $id = $model->insert([
            'genre_name' => $name,
            'slug' => $model->uniqueSlug($name),
            'description' => null,
        ], true);

        return $model->find($id);
    }

    private function makeMovie(int $ownerId, int $genreId, array $overrides = []): array
    {
        $model = new MovieModel();
        $title = $overrides['title'] ?? 'Film Uji Sprint5 ' . uniqid();
        $data = array_merge([
            'manager_id' => $ownerId,
            'genre_id' => $genreId,
            'title' => $title,
            'synopsis' => null,
            'duration_minutes' => 120,
            'age_rating' => '13+',
            'director' => null,
            'poster' => null,
            'release_date' => null,
            'status' => 'now_showing',
        ], $overrides);
        $data['slug'] = $model->uniqueSlug($title);
        $id = $model->insert($data, true);

        return $model->find($id);
    }

    private function makeStudio(int $ownerId, int $rows = 6, int $cols = 8, array $overrides = []): array
    {
        $model = new StudioModel();
        $data = array_merge([
            'studio_name' => 'Studio Uji ' . uniqid(),
            'branch_name' => 'Cabang Uji',
            'studio_type' => 'Regular',
            'rows_count' => $rows,
            'cols_count' => $cols,
            'manager_id' => $ownerId,
            'status' => 'active',
        ], $overrides);
        $id = $model->insert($data, true);
        (new StudioSeatModel())->syncLayout((int) $id, $rows, $cols);

        return $model->find($id);
    }

    private function makeShowtime(array $movie, array $studio, string $date, string $start, string $status = 'scheduled', int $basePrice = 45000): array
    {
        $startDt = new DateTimeImmutable($date . ' ' . $start);
        $endDt = ShowtimeModel::endDateTime($startDt, (int) $movie['duration_minutes']);
        $model = new ShowtimeModel();
        $id = $model->insert([
            'movie_id' => (int) $movie['id'],
            'studio_id' => (int) $studio['id'],
            'manager_id' => (int) $studio['manager_id'],
            'show_date' => $date,
            'start_time' => $startDt->format('H:i:s'),
            'end_time' => $endDt->format('H:i:s'),
            'base_price' => $basePrice,
            'max_seats_per_order' => 6,
            'status' => $status,
        ], true);

        return $model->find($id);
    }

    private function secondManager(): array
    {
        $id = (new UserModel())->createWithRole([
            'name' => 'Manager Kedua',
            'email' => 'manager2@cinevault.id',
            'password' => 'Manager2Pass!',
            'status' => 'active',
        ], 'cinema_manager');

        return (new UserModel())->find($id);
    }

    /** Standard world owned by the demo manager, showtime in 3 days. */
    private function world(string $title = 'Film Sprint Lima'): array
    {
        $this->seed('CineVaultSeeder');
        $manager = $this->userByEmail('manager@cinevault.id');
        $genre = $this->makeGenre('Drama Sprint5');
        $movie = $this->makeMovie((int) $manager['id'], (int) $genre['id'], ['title' => $title]);
        $studio = $this->makeStudio((int) $manager['id'], 6, 8);
        $showtime = $this->makeShowtime($movie, $studio, $this->futureDate(3), '10:00');

        return [$manager, $movie, $studio, $showtime];
    }

    private function seatByCode(array $studio, string $code): array
    {
        foreach ((new StudioSeatModel())->seatsForStudio((int) $studio['id']) as $seat) {
            if ($seat['seat_code'] === $code) {
                return $seat;
            }
        }
        $this->fail('Seat ' . $code . ' not found');
    }

    private function bookSeats(array $session, array $showtime, array $studio, array $codes): array
    {
        $seatIds = array_map(fn ($c) => (string) $this->seatByCode($studio, $c)['id'], $codes);
        $this->withSession($session)->call('post', '/customer/bookings', $this->csrf() + [
            'showtime_id' => (string) $showtime['id'],
            'seats' => $seatIds,
        ])->assertRedirectTo(route_to('customer_dashboard'));

        $booking = (new BookingModel())->where('showtime_id', $showtime['id'])
            ->where('status', 'Pending')->orderBy('id', 'DESC')->first();
        $this->assertNotNull($booking);

        return $booking;
    }

    private function createPayment(array $session, array $booking, string $method = 'QRIS'): array
    {
        $this->withSession($session)->call('post', '/customer/bookings/' . $booking['id'] . '/payments', $this->csrf() + [
            'payment_method' => $method,
        ])->assertRedirectTo(route_to('customer_dashboard'));

        $payment = (new PaymentModel())->pendingForBooking((int) $booking['id']);
        $this->assertNotNull($payment);

        return $payment;
    }

    /** Books the seats and pays by sandbox. Returns [booking, payment]. */
    private function paySeats(array $session, array $showtime, array $studio, array $codes): array
    {
        $booking = $this->bookSeats($session, $showtime, $studio, $codes);
        $payment = $this->createPayment($session, $booking);
        $this->withSession($session)
            ->call('post', '/customer/payments/' . $payment['id'] . '/simulate', $this->csrf())
            ->assertRedirectTo(route_to('customer_tickets'));

        return [$booking, $payment];
    }

    private function ticketsForBooking(int $bookingId): array
    {
        $seatIds = array_map(
            static fn ($s) => (int) $s['id'],
            (new BookingSeatModel())->where('booking_id', $bookingId)->findAll()
        );
        if ($seatIds === []) {
            return [];
        }

        return (new ETicketModel())->whereIn('booking_seat_id', $seatIds)->orderBy('id', 'ASC')->findAll();
    }

    private function assignUsher(array $studio): array
    {
        $usher = $this->userByEmail('usher@cinevault.id');
        $now = BookingService::jakartaNow()->format('Y-m-d H:i:s');
        Database::connect()->table('studio_ushers')->insert([
            'studio_id' => (int) $studio['id'],
            'usher_id' => (int) $usher['id'],
            'assigned_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return $usher;
    }

    private function checkIn(array $usherSession, array $ticket): void
    {
        $this->withSession($usherSession)->call('post', '/usher/checkin/scan', $this->csrf() + [
            'code' => $ticket['qr_token'],
        ])->assertRedirect();
    }

    private function dbRow(string $table, int $id): array
    {
        return Database::connect()->table($table)->where('id', $id)->get()->getRowArray();
    }

    private function reportFor(array $user, ?string $from = null, ?string $to = null): array
    {
        return (new ReportService())->report(
            (int) $user['id'],
            (new UserModel())->roleNameFor($user),
            $from,
            $to
        );
    }

    private function createShowtimeViaHttp(array $session, array $movie, array $studio, string $date, string $start, int $price = 45000): array
    {
        $this->withSession($session)->call('post', '/admin/showtimes', $this->csrf() + [
            'movie_id' => (string) $movie['id'],
            'studio_id' => (string) $studio['id'],
            'show_date' => $date,
            'start_time' => $start,
            'base_price' => (string) $price,
            'max_seats_per_order' => '6',
            'status' => 'scheduled',
        ])->assertRedirectTo(route_to('admin_showtimes'));

        $row = (new ShowtimeModel())->where('movie_id', $movie['id'])
            ->where('show_date', $date)->where('start_time', $start . ':00')
            ->orderBy('id', 'DESC')->first();
        $this->assertNotNull($row);

        return $row;
    }

    // ---------- KPI definitions ----------

    public function testKpiPaidOnlyExcludesReviewPendingAndFailed(): void
    {
        [$manager, $movie, $studio, $showtime] = $this->world('Film KPI Paid');
        $customer = $this->sessionFor($this->userByEmail('customer@cinevault.id'));
        $today = $this->today();

        // Paid: 2 Regular seats = 2*45000 + 2*4000 = Rp98.000.
        [$booking, $payment] = $this->paySeats($customer, $showtime, $studio, ['C4', 'C5']);
        $this->assertSame(98000, (int) $booking['total_amount']);

        // Review: pay attempt after cancelling is recorded, never revenue.
        $lateBooking = $this->bookSeats($customer, $showtime, $studio, ['D1']);
        $latePayment = $this->createPayment($customer, $lateBooking);
        $this->withSession($customer)->call('post', '/customer/bookings/' . $lateBooking['id'] . '/cancel', $this->csrf())
            ->assertRedirectTo(route_to('customer_dashboard'));
        $this->withSession($customer)->call('post', '/customer/payments/' . $latePayment['id'] . '/simulate', $this->csrf())
            ->assertSessionHas('error');
        $this->assertSame('Review', $this->dbRow('payments', (int) $latePayment['id'])['payment_status']);

        // Pending: booked and payment created, never simulated.
        $pendingBooking = $this->bookSeats($customer, $showtime, $studio, ['D2']);
        $this->createPayment($customer, $pendingBooking);

        // Failed row with a huge amount and a paid_at inside the period.
        $now = BookingService::jakartaNow()->format('Y-m-d H:i:s');
        Database::connect()->table('payments')->insert([
            'booking_id' => (int) $booking['id'],
            'payment_reference' => 'PAY-FAILED-DUMMY-1',
            'payment_method' => 'QRIS',
            'amount' => 999999999,
            'payment_status' => 'Failed',
            'paid_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        // One of the two paid tickets is checked in.
        $usher = $this->assignUsher($studio);
        $tickets = $this->ticketsForBooking((int) $booking['id']);
        $this->assertCount(2, $tickets);
        $this->checkIn($this->sessionFor($usher), $tickets[0]);

        $report = $this->reportFor($manager, $today, $today);
        $this->assertSame(98000, $report['revenue'], 'Only the Paid amount (fee included) counts');
        $this->assertSame(2, $report['tickets_sold']);
        $this->assertSame(2, $report['tickets_issued']);
        $this->assertSame(1, $report['tickets_used']);
        $this->assertEqualsWithDelta(0.5, $report['checkin_ratio'], 0.0001);
        $this->assertCount(1, $report['transactions']);
        $this->assertSame($payment['payment_reference'], $report['transactions'][0]['payment_reference']);
        $this->assertCount(1, $report['per_film']);
        $this->assertSame((int) $movie['id'], $report['per_film'][0]['movie_id']);
        $this->assertSame(98000, $report['per_film'][0]['revenue']);
        $this->assertSame(1, $report['per_film'][0]['transactions']);
        // Buyer identity is never part of the dataset.
        $this->assertArrayNotHasKey('customer_email', $report['transactions'][0]);
        $this->assertArrayNotHasKey('user_id', $report['transactions'][0]);
    }

    public function testTwoDateBasesRevenueByPaidAtOccupancyByShowDate(): void
    {
        [$manager, $movie, $studio, $showtime] = $this->world('Film Dua Basis');
        $customer = $this->sessionFor($this->userByEmail('customer@cinevault.id'));
        $today = $this->today();
        $showDate = $this->futureDate(3);

        $this->paySeats($customer, $showtime, $studio, ['C4', 'C5']);
        // A second, completely empty showtime on the same show date.
        $this->makeShowtime($movie, $studio, $showDate, '19:00');

        // Period covering only the show date: no revenue (paid earlier),
        // but occupancy sees both Sold seats over 2 x 48 capacity.
        $byShowDate = $this->reportFor($manager, $showDate, $showDate);
        $this->assertSame(0, $byShowDate['revenue']);
        $this->assertSame(0, $byShowDate['tickets_sold']);
        $this->assertSame(2, $byShowDate['occupancy_sold']);
        $this->assertSame(96, $byShowDate['occupancy_capacity']);
        $this->assertEqualsWithDelta(2 / 96, $byShowDate['occupancy_ratio'], 0.0001);

        // Period covering only the payment day: revenue lands here,
        // occupancy is empty because the screening date is outside.
        $byPaidDate = $this->reportFor($manager, $today, $today);
        $this->assertSame(98000, $byPaidDate['revenue']);
        $this->assertSame(2, $byPaidDate['tickets_sold']);
        $this->assertSame(0, $byPaidDate['occupancy_capacity']);
        $this->assertSame(0.0, $byPaidDate['occupancy_ratio']);

        // Span covering both days reconciles both bases.
        $span = $this->reportFor($manager, $today, $showDate);
        $this->assertSame(98000, $span['revenue']);
        $this->assertSame(96, $span['occupancy_capacity']);
    }

    public function testDateBoundariesInclusiveAndInvalidRangesRejected(): void
    {
        [$manager, , $studio, $showtime] = $this->world('Film Batas Tanggal');
        $customer = $this->sessionFor($this->userByEmail('customer@cinevault.id'));
        $today = $this->today();
        $yesterday = BookingService::jakartaNow()->modify('-1 day')->format('Y-m-d');
        $tomorrow = BookingService::jakartaNow()->modify('+1 day')->format('Y-m-d');

        $paymentIds = [];
        foreach (['A1', 'A2', 'A3', 'A4'] as $code) {
            [, $payment] = $this->paySeats($customer, $showtime, $studio, [$code]);
            $paymentIds[] = (int) $payment['id'];
        }
        $boundaries = [
            $yesterday . ' 23:59:59', // just before: excluded
            $today . ' 00:00:00',     // first second: included
            $today . ' 23:59:59',     // last second: included
            $tomorrow . ' 00:00:00',  // just after: excluded
        ];
        foreach ($paymentIds as $i => $id) {
            Database::connect()->table('payments')->where('id', $id)->update(['paid_at' => $boundaries[$i]]);
        }

        $report = $this->reportFor($manager, $today, $today);
        $this->assertSame(2 * 49000, $report['revenue']);
        $this->assertSame(2, $report['tickets_sold']);

        // Default period = today-29 .. today (Jakarta, inclusive).
        $default = (new ReportService())->report((int) $manager['id'], 'cinema_manager', null, null);
        $this->assertSame(BookingService::jakartaNow()->modify('-29 days')->format('Y-m-d'), $default['from']);
        $this->assertSame($today, $default['to']);

        // Invalid input is rejected with a clear message, in service...
        foreach ([['2026-12-10', '2026-12-01'], ['2026-02-30', '2026-03-01'], ['10/12/2026', '2026-12-12'], ['2026-13-01', '2026-12-12']] as [$from, $to]) {
            try {
                (new ReportService())->report((int) $manager['id'], 'cinema_manager', $from, $to);
                $this->fail('Invalid period ' . $from . '..' . $to . ' must be rejected');
            } catch (InvalidArgumentException $e) {
                $this->assertNotSame('', $e->getMessage());
            }
        }

        // ...and on the download endpoint (400, plain message, no file).
        $managerSession = $this->sessionFor($manager);
        $csv = $this->withSession($managerSession)->call('get', '/admin/reports/export/csv?from=2026-12-10&to=2026-12-01');
        $csv->assertStatus(400);
        $this->assertStringContainsString('tidak boleh sesudah', $csv->response()->getBody());
        $this->assertStringStartsNotWith("\xEF\xBB\xBF", $csv->response()->getBody());

        $pdf = $this->withSession($managerSession)->call('get', '/admin/reports/export/pdf?from=bukan-tanggal&to=2026-12-01');
        $pdf->assertStatus(400);
        $this->assertStringContainsString('tidak valid', $pdf->response()->getBody());

        // Dashboard page: invalid range redirects back with an error.
        $dash = $this->withSession($managerSession)->call('get', '/admin/dashboard?from=2026-12-10&to=2026-12-01');
        $dash->assertRedirect();
        $dash->assertSessionHas('error');
    }

    // ---------- scope & history ----------

    public function testScopeManagerUsesHistoricalShowtimeManagerAndRolesGet403(): void
    {
        [$managerA, $movieA, $studioA, $showtimeA] = $this->world('Film Milik A');
        $customer = $this->sessionFor($this->userByEmail('customer@cinevault.id'));
        $today = $this->today();

        [, $paymentA] = $this->paySeats($customer, $showtimeA, $studioA, ['C4', 'C5']);

        $managerB = $this->secondManager();
        $genreB = $this->makeGenre('Drama B S5');
        $movieB = $this->makeMovie((int) $managerB['id'], (int) $genreB['id'], ['title' => 'Film Milik B']);
        $studioB = $this->makeStudio((int) $managerB['id'], 6, 8);
        $showtimeB = $this->makeShowtime($movieB, $studioB, $this->futureDate(3), '10:00');
        [, $paymentB] = $this->paySeats($customer, $showtimeB, $studioB, ['A1']);

        $admin = $this->userByEmail('admin@cinevault.id');
        $global = $this->reportFor($admin, $today, $today);
        $this->assertSame(98000 + 49000, $global['revenue']);
        $this->assertCount(2, $global['per_film']);

        $reportA = $this->reportFor($managerA, $today, $today);
        $this->assertSame(98000, $reportA['revenue']);
        $this->assertSame([(int) $movieA['id']], array_column($reportA['per_film'], 'movie_id'));

        $reportB = $this->reportFor($managerB, $today, $today);
        $this->assertSame(49000, $reportB['revenue']);
        $this->assertSame([(int) $movieB['id']], array_column($reportB['per_film'], 'movie_id'));

        // Historical attribution: only showtimes.manager_id decides,
        // even when movie/studio still belong to manager A.
        Database::connect()->table('showtimes')->where('id', $showtimeA['id'])
            ->update(['manager_id' => (int) $managerB['id']]);
        $this->assertSame(0, $this->reportFor($managerA, $today, $today)['revenue']);
        $this->assertSame(98000 + 49000, $this->reportFor($managerB, $today, $today)['revenue']);
        Database::connect()->table('showtimes')->where('id', $showtimeA['id'])
            ->update(['manager_id' => (int) $managerA['id']]);

        // Customer and usher: 403 on every report surface.
        $customerSession = $customer;
        $usherSession = $this->sessionFor($this->userByEmail('usher@cinevault.id'));
        foreach (['/admin/dashboard', '/admin/reports', '/admin/reports/export/csv', '/admin/reports/export/pdf'] as $url) {
            $this->withSession($customerSession)->call('get', $url)->assertStatus(403);
            $this->withSession($usherSession)->call('get', $url)->assertStatus(403);
        }

        // A manager export never contains the other manager's data.
        $csvB = $this->withSession($this->sessionFor($managerB))->call('get', '/admin/reports/export/csv?from=' . $today . '&to=' . $today);
        $csvB->assertOK();
        $bodyB = $csvB->response()->getBody();
        $this->assertStringContainsString((string) $paymentB['payment_reference'], $bodyB);
        $this->assertStringNotContainsString((string) $paymentA['payment_reference'], $bodyB);
        $this->assertStringNotContainsString('Film Milik A', $bodyB);
        $this->assertStringNotContainsString('customer@cinevault.id', $bodyB);
    }

    public function testPaidHistorySurvivesArchivedMovieAndSoftDeletedShowtime(): void
    {
        [$manager, $movie, $studio, $showtime] = $this->world('Film Arsip');
        $customer = $this->sessionFor($this->userByEmail('customer@cinevault.id'));
        $today = $this->today();
        $showDate = (string) $showtime['show_date'];

        $this->paySeats($customer, $showtime, $studio, ['C4', 'C5']);

        // Archive the movie: its Paid revenue stays in history.
        Database::connect()->table('movies')->where('id', $movie['id'])->update(['status' => 'archived']);
        $report = $this->reportFor($manager, $today, $today);
        $this->assertSame(98000, $report['revenue']);
        $this->assertSame('Film Arsip', $report['per_film'][0]['title']);

        // Soft-delete the showtime: payment-basis numbers stay,
        // occupancy-basis deliberately drops the deleted showtime.
        Database::connect()->table('showtimes')->where('id', $showtime['id'])
            ->update(['deleted_at' => BookingService::jakartaNow()->format('Y-m-d H:i:s')]);
        $report = $this->reportFor($manager, $today, $today);
        $this->assertSame(98000, $report['revenue']);
        $this->assertSame(2, $report['tickets_sold']);
        $occ = $this->reportFor($manager, $showDate, $showDate);
        $this->assertSame(0, $occ['occupancy_capacity']);
        $this->assertSame(0, $occ['occupancy_sold']);
    }

    // ---------- capacity snapshot ----------

    public function testCapacitySnapshotFrozenPreservedOnPriceEditResizeAndRefrozenOnStudioMove(): void
    {
        [$manager, $movie, $studioA, $worldShowtime] = $this->world('Film Snapshot');
        $managerSession = $this->sessionFor($manager);
        $studioB = $this->makeStudio((int) $manager['id'], 4, 5); // 20 seats

        $future = $this->futureDate(5);
        $showtime = $this->createShowtimeViaHttp($managerSession, $movie, $studioA, $future, '10:00');
        $this->assertSame(48, (int) $showtime['capacity_snapshot'], 'Created via controller: snapshot = active seats');

        // Price-only edit keeps the snapshot.
        $this->withSession($managerSession)->call('post', '/admin/showtimes/' . $showtime['id'] . '/update', $this->csrf() + [
            'movie_id' => (string) $movie['id'],
            'studio_id' => (string) $studioA['id'],
            'show_date' => $future,
            'start_time' => '10:00',
            'base_price' => '50000',
            'max_seats_per_order' => '6',
            'status' => 'scheduled',
        ])->assertRedirectTo(route_to('admin_showtimes'));
        $row = $this->dbRow('showtimes', (int) $showtime['id']);
        $this->assertSame(50000, (int) $row['base_price']);
        $this->assertSame(48, (int) $row['capacity_snapshot'], 'Price edit must not touch the snapshot');

        // Moving the showtime to another studio re-freezes from that studio.
        $this->withSession($managerSession)->call('post', '/admin/showtimes/' . $showtime['id'] . '/update', $this->csrf() + [
            'movie_id' => (string) $movie['id'],
            'studio_id' => (string) $studioB['id'],
            'show_date' => $future,
            'start_time' => '10:00',
            'base_price' => '50000',
            'max_seats_per_order' => '6',
            'status' => 'scheduled',
        ])->assertRedirectTo(route_to('admin_showtimes'));
        $this->assertSame(20, (int) $this->dbRow('showtimes', (int) $showtime['id'])['capacity_snapshot']);

        // A past showtime in studio A keeps its 48 snapshot even after
        // studio A is resized down to 2x4 through the real CRUD path.
        $pastDate = BookingService::jakartaNow()->modify('-1 day')->format('Y-m-d');
        $past = $this->createShowtimeViaHttp($managerSession, $movie, $studioA, $pastDate, '10:00');
        $this->assertSame(48, (int) $past['capacity_snapshot']);

        // The world() fixture showtime is still unfinished in studio A
        // and would legitimately block a resize; cancel it first (the
        // moved future showtime now lives in studio B).
        Database::connect()->table('showtimes')->where('id', $worldShowtime['id'])
            ->update(['status' => 'cancelled']);

        $this->withSession($managerSession)->call('post', '/admin/studios/' . $studioA['id'] . '/update', $this->csrf() + [
            'studio_name' => (string) $studioA['studio_name'],
            'branch_name' => (string) $studioA['branch_name'],
            'studio_type' => 'Regular',
            'rows_count' => '2',
            'cols_count' => '4',
            'status' => 'active',
        ])->assertRedirectTo(route_to('admin_studios'));
        $this->assertSame(8, (new ShowtimeModel())->activeSeatCount((int) $studioA['id']));
        $this->assertSame(48, (int) $this->dbRow('showtimes', (int) $past['id'])['capacity_snapshot'], 'Resize must not rewrite scheduled capacity');

        // Occupancy therefore still divides by the frozen 48.
        $occ = $this->reportFor($manager, $pastDate, $pastDate);
        $this->assertSame(48, $occ['occupancy_capacity']);
    }

    public function testLegacyZeroSnapshotFallsBackToActiveSeatsButNeverBelowSold(): void
    {
        [$manager, $movie, $studio] = $this->world('Film Legacy');
        $customer = $this->userByEmail('customer@cinevault.id');
        $showDate = $this->futureDate(6);
        $now = BookingService::jakartaNow()->format('Y-m-d H:i:s');
        $db = Database::connect();

        // Showtime inserted via the raw builder (bypasses the model
        // callback), snapshot left at 0 like a pre-Sprint-5 row whose
        // backfill could not know the original layout.
        $db->table('showtimes')->insert([
            'movie_id' => (int) $movie['id'],
            'studio_id' => (int) $studio['id'],
            'manager_id' => (int) $manager['id'],
            'show_date' => $showDate,
            'start_time' => '10:00:00',
            'end_time' => '12:15:00',
            'base_price' => 45000,
            'capacity_snapshot' => 0,
            'max_seats_per_order' => 6,
            'status' => 'scheduled',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $showtimeId = (int) $db->insertID();

        $db->table('bookings')->insert([
            'booking_code' => 'BK-LEGACY-1',
            'user_id' => (int) $customer['id'],
            'showtime_id' => $showtimeId,
            'subtotal' => 90000,
            'convenience_fee' => 8000,
            'discount' => 0,
            'total_amount' => 98000,
            'status' => 'Paid',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $bookingId = (int) $db->insertID();
        foreach (['C4', 'C5'] as $code) {
            $seat = $this->seatByCode($studio, $code);
            $db->table('booking_seats')->insert([
                'booking_id' => $bookingId,
                'showtime_id' => $showtimeId,
                'studio_seat_id' => (int) $seat['id'],
                'seat_code' => $code,
                'seat_tier' => 'Regular',
                'unit_price' => 45000,
                'seat_status' => 'Sold',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $report = $this->reportFor($manager, $showDate, $showDate);
        $this->assertSame(2, $report['occupancy_sold']);
        $this->assertSame(48, $report['occupancy_capacity'], 'Zero snapshot falls back to active layout (estimate)');

        // Shrink the current layout below the Sold count: the floor
        // is the number of seats actually sold.
        (new StudioSeatModel())->syncLayout((int) $studio['id'], 1, 1);
        $report = $this->reportFor($manager, $showDate, $showDate);
        $this->assertSame(2, $report['occupancy_capacity'], 'Capacity estimate never drops below Sold');
        $this->assertEqualsWithDelta(1.0, $report['occupancy_ratio'], 0.0001);
    }

    // ---------- exports ----------

    public function testEmptyPeriodZerosAndExportsStillValid(): void
    {
        [$manager] = $this->world('Film Kosong');
        $service = new ReportService();
        $report = $this->reportFor($manager, '2020-01-01', '2020-01-02');

        $this->assertSame(0, $report['revenue']);
        $this->assertSame(0, $report['tickets_sold']);
        $this->assertSame(0.0, $report['checkin_ratio']);
        $this->assertSame(0, $report['occupancy_capacity']);
        $this->assertSame(0.0, $report['occupancy_ratio']);
        $this->assertSame([], $report['per_film']);
        $this->assertSame([], $report['transactions']);

        $csv = $service->toCsv($report, 'Semua studio (admin)');
        $this->assertStringStartsWith("\xEF\xBB\xBFpaid_at,", $csv);
        $this->assertStringContainsString("\nTOTAL,", $csv);
        $this->assertStringContainsString(',0' . "\n", $csv . "\n");

        $pdf = $service->toPdf($report, 'Semua studio (admin)');
        $this->assertStringStartsWith('%PDF-1.4', $pdf);
        $this->assertStringContainsString('Halaman 1 dari 1', $pdf);
        $this->assertStringContainsString('tidak ada pembayaran Paid', $pdf);

        // Through HTTP as well: the empty range is a valid download.
        $session = $this->sessionFor($manager);
        $this->withSession($session)->call('get', '/admin/reports/export/csv?from=2020-01-01&to=2020-01-02')->assertOK();
        $this->withSession($session)->call('get', '/admin/reports/export/pdf?from=2020-01-01&to=2020-01-02')->assertOK();
    }

    public function testCsvBomFormulaSafetyAndQuoting(): void
    {
        $title = '=2+5Film, "Palsu"';
        [$manager, , $studio, $showtime] = $this->world($title);
        $customer = $this->sessionFor($this->userByEmail('customer@cinevault.id'));
        $today = $this->today();

        $this->paySeats($customer, $showtime, $studio, ['C4', 'C5']);

        $csv = (new ReportService())->toCsv($this->reportFor($manager, $today, $today), 'Studio saya');
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv, 'CSV must start with the UTF-8 BOM');

        // Strip the BOM bytes before parsing cells (they are asserted above).
        $lines = explode("\n", trim(substr($csv, 3)));
        $rows = array_map(static fn ($line) => str_getcsv(rtrim($line, "\r")), array_slice($lines, 0, 3));
        $this->assertSame('paid_at', $rows[0][0]);
        // The formula-leading title survives as inert text (leading
        // apostrophe) and its comma/quotes do not break the columns.
        $this->assertSame("'" . $title, $rows[1][5]);
        $this->assertSame(98000, (int) $rows[1][11]);
        $this->assertSame('TOTAL', $rows[2][0]);
        $this->assertSame(98000, (int) $rows[2][11]);
        // Basis explanations travel inside the export.
        $this->assertStringContainsString('Catatan basis tanggal', $csv);
        $this->assertStringContainsString('tanggal bayar', $csv);
        $this->assertStringContainsString('tanggal tayang', $csv);
    }

    public function testPdfPaginationWithManyTransactions(): void
    {
        $transactions = [];
        for ($i = 1; $i <= 100; $i++) {
            $transactions[] = [
                'paid_at' => '2026-12-10 10:00:00',
                'payment_reference' => 'PAY-DUMMY-' . $i,
                'booking_code' => 'BK-DUMMY-' . $i,
                'payment_method' => 'QRIS',
                'movie_id' => 7,
                'movie_title' => 'Film Dummy',
                'show_date' => '2026-12-12',
                'start_time' => '10:00:00',
                'seat_count' => 2,
                'seat_codes' => 'C4,C5',
                'amount' => 98000,
            ];
        }
        $report = [
            'from' => '2026-12-01',
            'to' => '2026-12-10',
            'revenue' => 100 * 98000,
            'tickets_sold' => 200,
            'tickets_issued' => 200,
            'tickets_used' => 100,
            'checkin_ratio' => 0.5,
            'occupancy_sold' => 200,
            'occupancy_capacity' => 4800,
            'occupancy_ratio' => 200 / 4800,
            'per_film' => [['movie_id' => 7, 'title' => 'Film Dummy', 'revenue' => 100 * 98000, 'transactions' => 100]],
            'transactions' => $transactions,
            'recent_transactions' => array_slice($transactions, 0, 10),
        ];

        $pdf = (new ReportService())->toPdf($report, 'Semua studio (admin)');

        $this->assertStringStartsWith('%PDF-1.4', $pdf);
        $pageCount = substr_count($pdf, '/Type /Page ');
        $this->assertGreaterThan(3, $pageCount, 'Wrapped rows count toward pagination');
        $this->assertStringContainsString("Halaman 1 dari {$pageCount}", $pdf);
        $this->assertStringContainsString("Halaman {$pageCount} dari {$pageCount}", $pdf);
        $this->assertStringContainsString('PAY-DUMMY-100', $pdf);
        $this->assertSame(100, substr_count($pdf, 'Rp 98.000'), 'All transaction amounts are printed');
        $this->assertStringContainsString('Rp 9.800.000', $pdf);
    }

    public function testDashboardReportsAndExportsShareTheSameNumbers(): void
    {
        [$manager, $movie, $studio, $showtime] = $this->world('Film Sinkron');
        $today = $this->today();
        $customer = $this->sessionFor($this->userByEmail('customer@cinevault.id'));
        [$booking, $payment] = $this->paySeats($customer, $showtime, $studio, ['C4', 'C5']);
        $usher = $this->assignUsher($studio);
        $this->checkIn($this->sessionFor($usher), $this->ticketsForBooking((int) $booking['id'])[0]);

        $managerSession = $this->sessionFor($manager);
        $params = '?from=' . $today . '&to=' . $today;

        $dashboard = $this->withSession($managerSession)->call('get', '/admin/dashboard' . $params);
        $dashboard->assertOK();
        $dashboard->assertSee('Rp 98.000');
        $dashboard->assertSee('50,00%');
        $dashboard->assertSee('Film Sinkron');
        $dashboard->assertSee((string) $payment['payment_reference']);
        $dashboard->assertSee('chart.umd.min.js');
        $dashboard->assertSee('cv-film-chart');
        $dashboard->assertDontSee('customer@cinevault.id');

        $reports = $this->withSession($managerSession)->call('get', '/admin/reports' . $params);
        $reports->assertOK();
        $reports->assertSee('Rp 98.000');
        $reports->assertSee((string) $payment['payment_reference']);
        $reports->assertSee('Basis tanggal 1');
        $reports->assertSee('Basis tanggal 2');

        $csv = $this->withSession($managerSession)->call('get', '/admin/reports/export/csv' . $params);
        $csv->assertOK();
        $this->assertStringContainsString("\nTOTAL,", $csv->response()->getBody());
        $this->assertStringContainsString(',98000', $csv->response()->getBody());

        $pdf = $this->withSession($managerSession)->call('get', '/admin/reports/export/pdf' . $params);
        $pdf->assertOK();
        $this->assertStringStartsWith('%PDF-1.4', $pdf->response()->getBody());
        $this->assertStringContainsString('Rp 98.000', $pdf->response()->getBody());
        $this->assertStringContainsString((string) $payment['payment_reference'], $pdf->response()->getBody());
    }
}
