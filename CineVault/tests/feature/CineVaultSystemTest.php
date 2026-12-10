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

/**
 * CineVaultSystemTest (PRD §7, UAT 10 closing flow): one dummy user
 * registers, books 2 seats, pays by sandbox simulation, downloads a
 * ticket PDF, is checked in by the assigned usher, and the manager's
 * KPI/export numbers move by exactly the fixture amounts:
 * 2 seats x Rp45.000 + Rp8.000 fee = Rp98.000 revenue, 1 of 2 tickets
 * used (50,00%), and occupancy 2 / (48 + 48) = 2,08% across two
 * 48-seat showtimes on the show date. Simulation only, no gateway.
 */
class CineVaultSystemTest extends CIUnitTestCase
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

    private function dbRow(string $table, int $id): array
    {
        return Database::connect()->table($table)->where('id', $id)->get()->getRowArray();
    }

    public function testEndToEndRegisterBookPayTicketCheckInKpiAndExport(): void
    {
        $this->seed('CineVaultSeeder');
        $manager = $this->userByEmail('manager@cinevault.id');
        $managerSession = $this->sessionFor($manager);
        $today = BookingService::jakartaNow()->format('Y-m-d');
        $showDate = BookingService::jakartaNow()->modify('+3 days')->format('Y-m-d');

        // --- 1. Register a brand-new customer (dummy data) ---
        $this->call('post', '/register', $this->csrf() + [
            'name' => 'Pelanggan Sistem',
            'email' => 'sistem-uji@cinevault.id',
            'password' => 'SistemPass!',
            'password_confirm' => 'SistemPass!',
            'phone' => '081200000010',
            'role_name' => 'admin', // must be ignored: registration is always customer
        ])->assertRedirectTo(route_to('login'));

        $customer = $this->userByEmail('sistem-uji@cinevault.id');
        $this->assertNotNull($customer);
        $this->assertSame('customer', (new UserModel())->roleNameFor($customer));
        $this->assertTrue(password_verify('SistemPass!', (string) $customer['password']));
        $customerSession = $this->sessionFor($customer);

        // --- 2. Manager prepares film + 48-seat studio + 2 showtimes ---
        $genreModel = new GenreModel();
        $genreId = $genreModel->insert([
            'genre_name' => 'Drama Sistem',
            'slug' => $genreModel->uniqueSlug('Drama Sistem'),
            'description' => null,
        ], true);

        $movieModel = new MovieModel();
        $movieId = $movieModel->insert([
            'manager_id' => (int) $manager['id'],
            'genre_id' => (int) $genreId,
            'title' => 'Film Sistem',
            'slug' => $movieModel->uniqueSlug('Film Sistem'),
            'synopsis' => null,
            'duration_minutes' => 120,
            'age_rating' => '13+',
            'director' => null,
            'poster' => null,
            'release_date' => null,
            'status' => 'now_showing',
        ], true);
        $movie = $movieModel->find($movieId);

        $studioModel = new StudioModel();
        $studioId = $studioModel->insert([
            'studio_name' => 'Studio Sistem',
            'branch_name' => 'Cabang Sistem',
            'studio_type' => 'Regular',
            'rows_count' => 6,
            'cols_count' => 8,
            'manager_id' => (int) $manager['id'],
            'status' => 'active',
        ], true);
        (new StudioSeatModel())->syncLayout((int) $studioId, 6, 8);
        $studio = $studioModel->find($studioId);

        $createShowtime = function (string $start) use ($managerSession, $movie, $studio, $showDate): array {
            $this->withSession($managerSession)->call('post', '/admin/showtimes', $this->csrf() + [
                'movie_id' => (string) $movie['id'],
                'studio_id' => (string) $studio['id'],
                'show_date' => $showDate,
                'start_time' => $start,
                'base_price' => '45000',
                'max_seats_per_order' => '6',
                'status' => 'scheduled',
            ])->assertRedirectTo(route_to('admin_showtimes'));

            $row = (new ShowtimeModel())->where('movie_id', $movie['id'])
                ->where('show_date', $showDate)->where('start_time', $start . ':00')
                ->orderBy('id', 'DESC')->first();
            $this->assertNotNull($row);
            $this->assertSame(48, (int) $row['capacity_snapshot'], 'Controller freezes the 48-seat snapshot');

            return $row;
        };
        $showtime1 = $createShowtime('10:00');
        $showtime2 = $createShowtime('19:00'); // stays empty: occupancy denominator doubles

        // --- 3. Customer books C4+C5 on showtime 1: Rp98.000 ---
        $seatIds = [];
        foreach ((new StudioSeatModel())->seatsForStudio((int) $studio['id']) as $seat) {
            if (in_array($seat['seat_code'], ['C4', 'C5'], true)) {
                $seatIds[] = (string) $seat['id'];
            }
        }
        $this->assertCount(2, $seatIds);

        $this->withSession($customerSession)->call('post', '/customer/bookings', $this->csrf() + [
            'showtime_id' => (string) $showtime1['id'],
            'seats' => $seatIds,
        ])->assertRedirectTo(route_to('customer_dashboard'));

        $booking = (new BookingModel())->where('showtime_id', $showtime1['id'])
            ->where('user_id', $customer['id'])->where('status', 'Pending')->first();
        $this->assertNotNull($booking);
        $this->assertSame(98000, (int) $booking['total_amount'], '2 x 45000 + 2 x 4000 fee');

        // --- 4. Sandbox payment (simulation only) ---
        $this->withSession($customerSession)->call('post', '/customer/bookings/' . $booking['id'] . '/payments', $this->csrf() + [
            'payment_method' => 'QRIS',
        ])->assertRedirectTo(route_to('customer_dashboard'));
        $payment = (new PaymentModel())->pendingForBooking((int) $booking['id']);
        $this->assertNotNull($payment);
        $this->assertSame(98000, (int) $payment['amount']);

        $this->withSession($customerSession)
            ->call('post', '/customer/payments/' . $payment['id'] . '/simulate', $this->csrf())
            ->assertRedirectTo(route_to('customer_tickets'));

        $this->assertSame('Paid', $this->dbRow('bookings', (int) $booking['id'])['status']);
        $this->assertSame('Paid', $this->dbRow('payments', (int) $payment['id'])['payment_status']);
        foreach ((new BookingSeatModel())->forBooking((int) $booking['id']) as $seat) {
            $this->assertSame('Sold', $seat['seat_status']);
        }

        // --- 5. Two unique e-tickets, QR detail and PDF download ---
        $seatRowIds = array_map(
            static fn ($s) => (int) $s['id'],
            (new BookingSeatModel())->where('booking_id', $booking['id'])->findAll()
        );
        $tickets = (new ETicketModel())->whereIn('booking_seat_id', $seatRowIds)->orderBy('id', 'ASC')->findAll();
        $this->assertCount(2, $tickets);
        $this->assertNotSame($tickets[0]['ticket_code'], $tickets[1]['ticket_code']);
        $this->assertSame(1, preg_match('/^[0-9a-f]{64}$/', (string) $tickets[0]['qr_token']));

        $detail = $this->withSession($customerSession)->call('get', '/customer/tickets/' . $tickets[0]['ticket_code']);
        $detail->assertOK();
        $detail->assertSee('<svg');

        $pdf = $this->withSession($customerSession)->call('get', '/customer/tickets/' . $tickets[0]['ticket_code'] . '/pdf');
        $pdf->assertOK();
        $this->assertStringStartsWith('%PDF-1.4', $pdf->response()->getBody());
        $this->assertStringContainsString((string) $tickets[0]['ticket_code'], $pdf->response()->getBody());

        // --- 6. Assigned usher checks in exactly one ticket ---
        $usher = $this->userByEmail('usher@cinevault.id');
        $now = BookingService::jakartaNow()->format('Y-m-d H:i:s');
        Database::connect()->table('studio_ushers')->insert([
            'studio_id' => (int) $studio['id'],
            'usher_id' => (int) $usher['id'],
            'assigned_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $this->withSession($this->sessionFor($usher))->call('post', '/usher/checkin/scan', $this->csrf() + [
            'code' => $tickets[0]['qr_token'],
        ])->assertRedirect();
        $this->assertSame('Used', $this->dbRow('e_tickets', (int) $tickets[0]['id'])['status']);
        $this->assertSame('Valid', $this->dbRow('e_tickets', (int) $tickets[1]['id'])['status']);

        // --- 7. KPI numbers: 98000, Sold 2, occupancy 2/96, check-in 50% ---
        $report = (new ReportService())->report((int) $manager['id'], 'cinema_manager', $today, $showDate);
        $this->assertSame(98000, $report['revenue']);
        $this->assertSame(2, $report['tickets_sold']);
        $this->assertSame(2, $report['occupancy_sold']);
        $this->assertSame(96, $report['occupancy_capacity'], 'Both 48-seat showtimes on the show date');
        $this->assertEqualsWithDelta(2 / 96, $report['occupancy_ratio'], 0.0001);
        $this->assertSame(1, $report['tickets_used']);
        $this->assertSame(2, $report['tickets_issued']);
        $this->assertEqualsWithDelta(0.5, $report['checkin_ratio'], 0.0001);
        $this->assertSame([(int) $movie['id']], array_column($report['per_film'], 'movie_id'));

        // Dashboard shows the same formatted numbers.
        $dashboard = $this->withSession($managerSession)
            ->call('get', '/admin/dashboard?from=' . $today . '&to=' . $showDate);
        $dashboard->assertOK();
        $dashboard->assertSee('Rp 98.000');
        $dashboard->assertSee('2,08%');
        $dashboard->assertSee('50,00%');
        $dashboard->assertSee('chart.umd.min.js');

        // --- 8. Exports (UAT 10): CSV BOM + PDF 1.4, same totals ---
        $csv = $this->withSession($managerSession)
            ->call('get', '/admin/reports/export/csv?from=' . $today . '&to=' . $showDate);
        $csv->assertOK();
        $csvBody = $csv->response()->getBody();
        $this->assertStringStartsWith("\xEF\xBB\xBFpaid_at,", $csvBody);
        $this->assertStringContainsString("\nTOTAL,", $csvBody);
        $this->assertStringContainsString(',98000', $csvBody);
        $this->assertStringNotContainsString('sistem-uji@cinevault.id', $csvBody, 'No buyer data in exports');

        $reportPdf = $this->withSession($managerSession)
            ->call('get', '/admin/reports/export/pdf?from=' . $today . '&to=' . $showDate);
        $reportPdf->assertOK();
        $this->assertStringStartsWith('%PDF-1.4', $reportPdf->response()->getBody());
        $this->assertStringContainsString('Rp 98.000', $reportPdf->response()->getBody());
        $this->assertStringContainsString('Film Sistem', $reportPdf->response()->getBody());

        // Verify the generated reference and its details in the transaction section.
        $pdfContents = $reportPdf->response()->getBody();
        $referenceOffset = strpos($pdfContents, (string) $payment['payment_reference']);
        $this->assertNotFalse($referenceOffset);
        $transaction = substr($pdfContents, $referenceOffset);
        $this->assertStringContainsString((string) $booking['booking_code'], $transaction);
        $this->assertStringContainsString($showDate . ' 10:00', $transaction);
        $this->assertStringContainsString('C4', $transaction);
        $this->assertStringContainsString('C5', $transaction);
        $this->assertStringContainsString('Rp 98.000', $transaction);
    }

    public function testCustomerCannotReachDashboardReportsOrExports(): void
    {
        $this->seed('CineVaultSeeder');
        $customerSession = $this->sessionFor($this->userByEmail('customer@cinevault.id'));

        foreach (['/admin/dashboard', '/admin/reports', '/admin/reports/export/csv', '/admin/reports/export/pdf'] as $url) {
            $this->withSession($customerSession)->call('get', $url)->assertStatus(403);
        }
    }
}
