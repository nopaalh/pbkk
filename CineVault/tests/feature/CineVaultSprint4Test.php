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
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;
use Config\Database;
use DateTimeImmutable;

/**
 * Sprint 4 acceptance (FR-05/06/07, UAT 5/7/8/9): sandbox payment from
 * the UI, manual verification, HMAC webhook with replay protection,
 * atomic Paid+tickets, owner-only QR/PDF tickets, and assigned-usher
 * check-in. Dummy data and a dummy HMAC secret only; runs on SQLite
 * in-memory (true contention is proven on MySQL separately).
 */
class CineVaultSprint4Test extends CIUnitTestCase
{
    use FeatureTestTrait;
    use DatabaseTestTrait;

    protected $refresh   = true;
    protected $namespace = 'App';

    private const SECRET = 'sprint4-dummy-webhook-secret';

    protected function setUp(): void
    {
        parent::setUp();
        service('throttler')->remove('login-0.0.0.0');
        $this->setWebhookSecret(self::SECRET);
    }

    protected function tearDown(): void
    {
        $this->setWebhookSecret(null);
        parent::tearDown();
    }

    // ---------- helpers (mirrors Sprint 2/3 suites) ----------

    private function setWebhookSecret(?string $secret): void
    {
        foreach (['_ENV', '_SERVER'] as $bag) {
            if ($secret === null) {
                unset($GLOBALS[$bag]['cinevault.webhookSecret']);
            } else {
                $GLOBALS[$bag]['cinevault.webhookSecret'] = $secret;
            }
        }
        if ($secret === null) {
            putenv('cinevault.webhookSecret');
        } else {
            putenv('cinevault.webhookSecret=' . $secret);
        }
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

    private function sessionFor(array $user): array
    {
        return [
            'user_id'   => (int) $user['id'],
            'role_name' => (new UserModel())->roleNameFor($user),
            'user_name' => $user['name'],
        ];
    }

    private function customerSession(string $email = 'customer@cinevault.id'): array
    {
        return $this->sessionFor($this->userByEmail($email));
    }

    private function secondCustomer(): array
    {
        $id = (new UserModel())->createWithRole([
            'name'     => 'Pelanggan Kedua',
            'email'    => 'customer2@cinevault.id',
            'password' => 'Customer2Pass!',
            'phone'    => '081200000002',
            'status'   => 'active',
        ], 'customer');

        return (new UserModel())->find($id);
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
        $title = $overrides['title'] ?? 'Film Uji Sprint4 ' . uniqid();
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

    private function makeShowtime(array $movie, array $studio, string $date, string $start, string $status = 'scheduled', int $basePrice = 45000): array
    {
        $startDt = new DateTimeImmutable($date . ' ' . $start);
        $endDt   = ShowtimeModel::endDateTime($startDt, (int) $movie['duration_minutes']);
        $model   = new ShowtimeModel();
        $id      = $model->insert([
            'movie_id'            => (int) $movie['id'],
            'studio_id'           => (int) $studio['id'],
            'manager_id'          => (int) $studio['manager_id'],
            'show_date'           => $date,
            'start_time'          => $startDt->format('H:i:s'),
            'end_time'            => $endDt->format('H:i:s'),
            'base_price'          => $basePrice,
            'max_seats_per_order' => 6,
            'status'              => $status,
        ], true);

        return $model->find($id);
    }

    private function futureDate(int $days): string
    {
        return BookingService::jakartaNow()->modify('+' . $days . ' days')->format('Y-m-d');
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

    /** Standard world owned by the demo manager, showtime in 3 days. */
    private function world(string $title = 'Film Sprint Empat'): array
    {
        $this->seedDemo();
        $manager  = $this->userByEmail('manager@cinevault.id');
        $genre    = $this->makeGenre('Drama Sprint4');
        $movie    = $this->makeMovie((int) $manager['id'], (int) $genre['id'], ['title' => $title]);
        $studio   = $this->makeStudio((int) $manager['id'], 6, 8);
        $showtime = $this->makeShowtime($movie, $studio, $this->futureDate(3), '10:00');

        return [$manager, $movie, $studio, $showtime];
    }

    private function bookSeat(array $session, array $showtime, array $studio, string $code): array
    {
        $this->withSession($session)->call('post', '/customer/bookings', $this->csrf() + [
            'showtime_id' => (string) $showtime['id'],
            'seats'       => [(string) $this->seatByCode($studio, $code)['id']],
        ])->assertRedirectTo(route_to('customer_dashboard'));

        $booking = (new BookingModel())->where('showtime_id', $showtime['id'])
            ->where('status', 'Pending')->orderBy('id', 'DESC')->first();
        $this->assertNotNull($booking, 'Booking for seat ' . $code . ' must exist');

        return $booking;
    }

    private function createPayment(array $session, array $booking, string $method = 'QRIS', array $extra = []): array
    {
        $this->withSession($session)->call('post', '/customer/bookings/' . $booking['id'] . '/payments', $this->csrf() + [
            'payment_method' => $method,
        ] + $extra)->assertRedirectTo(route_to('customer_dashboard'));

        $payment = (new PaymentModel())->pendingForBooking((int) $booking['id']);
        $this->assertNotNull($payment, 'Pending payment must be created');

        return $payment;
    }

    private function simulate(array $session, array $payment)
    {
        return $this->withSession($session)
            ->call('post', '/customer/payments/' . $payment['id'] . '/simulate', $this->csrf());
    }

    private function payBySandbox(array $session, array $showtime, array $studio, string $code, string $method = 'QRIS'): array
    {
        $booking = $this->bookSeat($session, $showtime, $studio, $code);
        $payment = $this->createPayment($session, $booking, $method);
        $this->simulate($session, $payment)->assertRedirectTo(route_to('customer_tickets'));

        return [$booking, $payment];
    }

    private function dbRow(string $table, int $id): array
    {
        return Database::connect()->table($table)->where('id', $id)->get()->getRowArray();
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

    private function webhookPayload(array $payment, string $eventId, ?int $amount = null, string $status = 'Paid'): array
    {
        return [
            'payment_reference' => $payment['payment_reference'],
            'gateway_event_id'  => $eventId,
            'status'            => $status,
            'amount'            => $amount ?? (int) $payment['amount'],
        ];
    }

    private function webhookCall(array $payload, ?string $secret = self::SECRET, ?string $signature = null)
    {
        $raw    = (string) json_encode($payload);
        $signed = $signature ?? hash_hmac('sha256', $raw, $secret ?? '');

        return $this->withHeaders(['X-CineVault-Signature' => $signed])
            ->withBody($raw)
            ->call('post', '/webhooks/payment', []);
    }

    private function assertPageNotFound(callable $call): void
    {
        try {
            $call();
            $this->fail('Expected PageNotFoundException');
        } catch (PageNotFoundException) {
            $this->addToAssertionCount(1);
        }
    }

    private function assignUsher(array $studio): array
    {
        $usher = $this->userByEmail('usher@cinevault.id');
        Database::connect()->table('studio_ushers')->insert([
            'studio_id'   => (int) $studio['id'],
            'usher_id'    => (int) $usher['id'],
            'assigned_at' => BookingService::jakartaNow()->format('Y-m-d H:i:s'),
            'created_at'  => BookingService::jakartaNow()->format('Y-m-d H:i:s'),
            'updated_at'  => BookingService::jakartaNow()->format('Y-m-d H:i:s'),
        ]);

        return $usher;
    }

    // ---------- UAT 5: sandbox payment ----------

    public function testSandboxAllFiveMethodsPayAtomicallyWithServerAmount(): void
    {
        [, , $studio, $showtime] = $this->world('Film Lima Metode');
        $customer = $this->customerSession();

        foreach (PaymentModel::METHODS as $i => $method) {
            $code    = 'A' . ($i + 1);
            $booking = $this->bookSeat($customer, $showtime, $studio, $code);
            // Tampered client amount must be ignored: server snapshot wins.
            $payment = $this->createPayment($customer, $booking, $method, ['amount' => '1']);
            $this->assertSame((int) $booking['total_amount'], (int) $payment['amount'], $method);
            $this->assertSame($method, $payment['payment_method']);
            $this->assertStringStartsWith('PAY-', (string) $payment['payment_reference']);

            $this->simulate($customer, $payment)->assertRedirectTo(route_to('customer_tickets'));

            $this->assertSame('Paid', $this->dbRow('bookings', (int) $booking['id'])['status'], $method);
            $seats = (new BookingSeatModel())->forBooking((int) $booking['id']);
            $this->assertSame('Sold', $seats[0]['seat_status'], $method);
            $paidPayment = $this->dbRow('payments', (int) $payment['id']);
            $this->assertSame('Paid', $paidPayment['payment_status'], $method);
            $this->assertNotEmpty($paidPayment['paid_at'], $method);
            $this->assertCount(1, $this->ticketsForBooking((int) $booking['id']), $method . ' issues exactly one ticket per seat');
        }
        $this->assertCount(5, PaymentModel::METHODS);
    }

    public function testCreatePaymentReusesPendingValidatesMethodAndRequiresOwner(): void
    {
        [, , $studio, $showtime] = $this->world('Film Buat Pembayaran');
        $owner  = $this->customerSession();
        $second = $this->sessionFor($this->secondCustomer());
        $booking = $this->bookSeat($owner, $showtime, $studio, 'C4');

        $first = $this->createPayment($owner, $booking, 'GoPay');
        $again = $this->createPayment($owner, $booking, 'QRIS');
        $this->assertSame($first['id'], $again['id'], 'Second create reuses the open payment');
        $this->assertSame(1, Database::connect()->table('payments')->where('booking_id', $booking['id'])->countAllResults());

        $this->withSession($owner)->call('post', '/customer/bookings/' . $booking['id'] . '/payments', $this->csrf() + [
            'payment_method' => 'Bitcoin',
        ])->assertSessionHas('error');

        $this->assertPageNotFound(fn () => $this->withSession($second)
            ->call('post', '/customer/bookings/' . $booking['id'] . '/payments', $this->csrf() + ['payment_method' => 'QRIS']));

        $this->assertPageNotFound(fn () => $this->simulate($second, $first));
        $this->assertSame('Pending', $this->dbRow('bookings', (int) $booking['id'])['status']);
    }

    public function testSimulateDoubleClickStaysOnePaymentOneTicketSet(): void
    {
        [, , $studio, $showtime] = $this->world('Film Klik Ganda');
        $customer = $this->customerSession();
        $booking = $this->bookSeat($customer, $showtime, $studio, 'C4');
        $seat2 = $this->seatByCode($studio, 'C5');
        $this->withSession($customer)->call('post', '/customer/bookings', $this->csrf() + [
            'showtime_id' => (string) $showtime['id'], 'seats' => [(string) $seat2['id']],
        ])->assertRedirectTo(route_to('customer_dashboard'));

        $payment = $this->createPayment($customer, $booking, 'OVO');
        $this->simulate($customer, $payment)->assertRedirectTo(route_to('customer_tickets'));
        $this->assertCount(1, $this->ticketsForBooking((int) $booking['id']));

        // Double-click / retry of the very same payment: idempotent.
        $this->simulate($customer, $payment)->assertRedirectTo(route_to('customer_tickets'));
        $this->assertSame(1, Database::connect()->table('payments')->where('booking_id', $booking['id'])->countAllResults());
        $this->assertCount(1, $this->ticketsForBooking((int) $booking['id']));
    }

    public function testSimulateAfterCancelRecordsReviewAndIssuesNoTicket(): void
    {
        [, , $studio, $showtime] = $this->world('Film Bayar Batal');
        $customer = $this->customerSession();
        $booking = $this->bookSeat($customer, $showtime, $studio, 'C4');
        $payment = $this->createPayment($customer, $booking, 'Kartu Kredit');

        $this->withSession($customer)->call('post', '/customer/bookings/' . $booking['id'] . '/cancel', $this->csrf())
            ->assertRedirectTo(route_to('customer_dashboard'));

        $this->simulate($customer, $payment)->assertSessionHas('error');
        $this->assertStringContainsString('ditinjau', strtolower((string) session('error')));
        $this->assertSame('Review', $this->dbRow('payments', (int) $payment['id'])['payment_status']);
        $this->assertSame('Cancelled', $this->dbRow('bookings', (int) $booking['id'])['status']);
        $this->assertCount(0, $this->ticketsForBooking((int) $booking['id']));
    }

    // ---------- UAT 5: manual verification scoping ----------

    public function testManualVerifyAdminGlobalOwningManagerOnly(): void
    {
        [$managerA, , $studioA, $showtimeA] = $this->world('Film Verifikasi A');
        $customer = $this->customerSession();
        $bookingA = $this->bookSeat($customer, $showtimeA, $studioA, 'C4');
        $paymentA = $this->createPayment($customer, $bookingA, 'BCA VA');

        $managerB = $this->secondManager();
        $genreB   = $this->makeGenre('Drama B');
        $movieB   = $this->makeMovie((int) $managerB['id'], (int) $genreB['id'], ['title' => 'Film Verifikasi B']);
        $studioB  = $this->makeStudio((int) $managerB['id'], 6, 8);
        $showtimeB = $this->makeShowtime($movieB, $studioB, $this->futureDate(4), '10:00');
        $bookingB = $this->bookSeat($customer, $showtimeB, $studioB, 'C4');
        $paymentB = $this->createPayment($customer, $bookingB, 'QRIS');

        $sessionB = $this->sessionFor($managerB);
        // Other manager: 404 and nothing changes.
        $this->assertPageNotFound(fn () => $this->withSession($sessionB)
            ->call('post', '/admin/payments/' . $paymentA['id'] . '/verify', $this->csrf()));
        $this->assertSame('Pending', $this->dbRow('payments', (int) $paymentA['id'])['payment_status']);

        // Customer role cannot reach the admin queue at all.
        $this->withSession($customer)
            ->call('post', '/admin/payments/' . $paymentA['id'] . '/verify', $this->csrf())
            ->assertStatus(403);

        // Owning manager verifies their own; admin verifies the rest.
        $this->withSession($sessionB)
            ->call('post', '/admin/payments/' . $paymentB['id'] . '/verify', $this->csrf())
            ->assertRedirectTo(route_to('admin_payments'));
        $this->assertSame('Paid', $this->dbRow('payments', (int) $paymentB['id'])['payment_status']);
        $this->assertCount(1, $this->ticketsForBooking((int) $bookingB['id']));

        $admin = $this->sessionFor($this->userByEmail('admin@cinevault.id'));
        $this->withSession($admin)
            ->call('post', '/admin/payments/' . $paymentA['id'] . '/verify', $this->csrf())
            ->assertRedirectTo(route_to('admin_payments'));
        $this->assertSame('Paid', $this->dbRow('payments', (int) $paymentA['id'])['payment_status']);
        $this->assertCount(1, $this->ticketsForBooking((int) $bookingA['id']));

        $queue = $this->withSession($this->sessionFor($managerA))->call('get', '/admin/payments');
        $queue->assertOK();
        $queue->assertDontSee((string) $paymentB['payment_reference']);
    }

    // ---------- UAT 5: webhook ----------

    public function testWebhookValidSignaturePaysAndLogs(): void
    {
        [, , $studio, $showtime] = $this->world('Film Webhook Sah');
        $customer = $this->customerSession();
        $booking  = $this->bookSeat($customer, $showtime, $studio, 'C4');
        $payment  = $this->createPayment($customer, $booking, 'QRIS');

        $this->webhookCall($this->webhookPayload($payment, 'GW-OK-1'))->assertStatus(200);

        $this->assertSame('Paid', $this->dbRow('bookings', (int) $booking['id'])['status']);
        $this->assertSame('Paid', $this->dbRow('payments', (int) $payment['id'])['payment_status']);
        $this->assertCount(1, $this->ticketsForBooking((int) $booking['id']));

        $log = Database::connect()->table('payment_logs')->where('gateway_event_id', 'GW-OK-1')->get()->getRowArray();
        $this->assertNotNull($log);
        $this->assertSame(1, (int) $log['signature_valid']);
        $this->assertSame((int) $payment['id'], (int) $log['payment_id']);
        $this->assertStringNotContainsString(self::SECRET, (string) $log['payload']);
    }

    public function testWebhookInvalidSignature401AndDoesNotBurnEventId(): void
    {
        [, , $studio, $showtime] = $this->world('Film Webhook Salah');
        $customer = $this->customerSession();
        $booking  = $this->bookSeat($customer, $showtime, $studio, 'C4');
        $payment  = $this->createPayment($customer, $booking, 'QRIS');
        $payload  = $this->webhookPayload($payment, 'GW-BAD-1');

        $this->webhookCall($payload, self::SECRET, 'deadbeef-not-the-hmac')->assertStatus(401);
        $this->assertSame('Pending', $this->dbRow('bookings', (int) $booking['id'])['status']);
        $this->assertCount(0, $this->ticketsForBooking((int) $booking['id']));

        $logs = Database::connect()->table('payment_logs')->get()->getResultArray();
        $this->assertCount(1, $logs);
        $this->assertSame(0, (int) $logs[0]['signature_valid']);
        $this->assertNull($logs[0]['gateway_event_id'], 'Invalid attempt must not consume the event id');

        // The genuine delivery with the same event id still works.
        $this->webhookCall($payload)->assertStatus(200);
        $this->assertSame('Paid', $this->dbRow('bookings', (int) $booking['id'])['status']);
    }

    public function testWebhookReplayIdentical200AndDifferentContent409(): void
    {
        [, , $studio, $showtime] = $this->world('Film Webhook Replay');
        $customer = $this->customerSession();
        $booking  = $this->bookSeat($customer, $showtime, $studio, 'C4');
        $payment  = $this->createPayment($customer, $booking, 'QRIS');
        $payload  = $this->webhookPayload($payment, 'GW-REPLAY-1');

        $this->webhookCall($payload)->assertStatus(200);
        $ticketsBefore = Database::connect()->table('e_tickets')->countAllResults();
        $logsBefore    = Database::connect()->table('payment_logs')->countAllResults();

        $this->webhookCall($payload)->assertStatus(200);
        $this->assertSame($ticketsBefore, Database::connect()->table('e_tickets')->countAllResults());
        $this->assertSame($logsBefore, Database::connect()->table('payment_logs')->countAllResults());

        $tampered = $payload;
        $tampered['amount'] = $payload['amount'] - 1000;
        $this->webhookCall($tampered)->assertStatus(409);
        $this->assertSame($ticketsBefore, Database::connect()->table('e_tickets')->countAllResults());
        $this->assertSame('Paid', $this->dbRow('bookings', (int) $booking['id'])['status']);
    }

    public function testWebhookRejectsAmountMismatchUnknownRefMissingEventAndNonPaidStatus(): void
    {
        [, , $studio, $showtime] = $this->world('Film Webhook Tolak');
        $customer = $this->customerSession();
        $booking  = $this->bookSeat($customer, $showtime, $studio, 'C4');
        $payment  = $this->createPayment($customer, $booking, 'QRIS');

        $this->webhookCall($this->webhookPayload($payment, 'GW-AMT-1', (int) $payment['amount'] - 1))->assertStatus(400);
        $unknown = $this->webhookPayload($payment, 'GW-UNK-1');
        $unknown['payment_reference'] = 'PAY-TIDAK-ADA-123';
        $this->webhookCall($unknown)->assertStatus(404);
        $missing = $this->webhookPayload($payment, 'GW-X');
        unset($missing['gateway_event_id']);
        $this->webhookCall($missing)->assertStatus(400);
        $this->webhookCall($this->webhookPayload($payment, 'GW-STAT-1', null, 'Pending'))->assertStatus(400);

        $this->assertSame('Pending', $this->dbRow('bookings', (int) $booking['id'])['status']);
        $this->assertSame('Pending', $this->dbRow('payments', (int) $payment['id'])['payment_status']);
        $this->assertCount(0, $this->ticketsForBooking((int) $booking['id']));
        $this->assertSame(4, Database::connect()->table('payment_logs')->countAllResults());
    }

    public function testWebhookLateAfterExpiryRecordsReview200AndKeepsRebookedSeat(): void
    {
        [, , $studio, $showtime] = $this->world('Film Webhook Telat');
        $customer = $this->customerSession();
        $booking  = $this->bookSeat($customer, $showtime, $studio, 'C4');
        $payment  = $this->createPayment($customer, $booking, 'QRIS');

        Database::connect()->table('bookings')->where('id', $booking['id'])
            ->update(['expired_at' => BookingService::jakartaNow()->modify('-1 minute')->format('Y-m-d H:i:s')]);

        // Another customer rebooks the released seat.
        $second = $this->sessionFor($this->secondCustomer());
        $rebooking = $this->bookSeat($second, $showtime, $studio, 'C4');
        $this->assertSame('Expired', $this->dbRow('bookings', (int) $booking['id'])['status']);

        $payload = $this->webhookPayload($payment, 'GW-LATE-1');
        $this->webhookCall($payload)->assertStatus(200);

        $late = $this->dbRow('payments', (int) $payment['id']);
        $this->assertSame('Review', $late['payment_status'], 'Late confirmed payment is review, never revenue');
        $this->assertCount(0, $this->ticketsForBooking((int) $booking['id']));
        $this->assertSame('Pending', $this->dbRow('bookings', (int) $rebooking['id'])['status']);
        $reSeat = (new BookingSeatModel())->forBooking((int) $rebooking['id'])[0];
        $this->assertSame('Reserved', $reSeat['seat_status']);

        // Replay of the late delivery stays a single recorded review.
        $this->webhookCall($payload)->assertStatus(200);
        $this->assertSame(1, Database::connect()->table('payments')->where('booking_id', $booking['id'])->countAllResults());
        $this->assertSame(1, Database::connect()->table('payment_logs')->where('gateway_event_id', 'GW-LATE-1')->countAllResults());
    }

    public function testSecondGenuinePaymentAfterPaidRecordsReviewWithoutNewTickets(): void
    {
        [, , $studio, $showtime] = $this->world('Film Bayar Kedua');
        $customer = $this->customerSession();
        [$booking, $payment] = $this->payBySandbox($customer, $showtime, $studio, 'C4');
        $this->assertCount(1, $this->ticketsForBooking((int) $booking['id']));

        // A second, genuinely separate Pending payment (e.g. created in
        // parallel before the first one confirmed) arrives afterwards.
        $nowStr = BookingService::jakartaNow()->format('Y-m-d H:i:s');
        Database::connect()->table('payments')->insert([
            'booking_id' => (int) $booking['id'], 'payment_reference' => 'PAY-SECOND-001',
            'payment_method' => 'QRIS', 'amount' => (int) $booking['total_amount'],
            'payment_status' => 'Pending', 'created_at' => $nowStr, 'updated_at' => $nowStr,
        ]);
        $secondPayment = (new PaymentModel())->findByReference('PAY-SECOND-001');
        $this->assertNotNull($secondPayment);

        $payload = $this->webhookPayload($secondPayment, 'GW-SECOND-1');
        $this->webhookCall($payload)->assertStatus(200);
        $this->assertSame('Review', $this->dbRow('payments', (int) $secondPayment['id'])['payment_status']);
        $this->assertSame('Paid', $this->dbRow('payments', (int) $payment['id'])['payment_status'], 'First payment stays the confirmed one');
        $this->assertCount(1, $this->ticketsForBooking((int) $booking['id']));

        // Replay of that second delivery, and a fresh event for the
        // original payment, both stay at one ticket set.
        $this->webhookCall($payload)->assertStatus(200);
        $this->webhookCall($this->webhookPayload($payment, 'GW-FIRST-2'))->assertStatus(200);
        $this->assertCount(1, $this->ticketsForBooking((int) $booking['id']));
        $this->assertSame(2, Database::connect()->table('payments')->where('booking_id', $booking['id'])->countAllResults());
    }

    // ---------- UAT 7: tickets ----------

    public function testTwoTicketsUniqueCodesTokensQrAndPdfOwnerOnly(): void
    {
        [, , $studio, $showtime] = $this->world('Film Dua Tiket');
        $customer = $this->customerSession();
        // One booking, two seats: exactly the UAT 7 shape.
        $this->withSession($customer)->call('post', '/customer/bookings', $this->csrf() + [
            'showtime_id' => (string) $showtime['id'],
            'seats'       => [
                (string) $this->seatByCode($studio, 'C4')['id'],
                (string) $this->seatByCode($studio, 'C5')['id'],
            ],
        ])->assertRedirectTo(route_to('customer_dashboard'));
        $booking = (new BookingModel())->where('showtime_id', $showtime['id'])->first();
        $this->assertNotNull($booking);
        $payment = $this->createPayment($customer, $booking, 'QRIS');
        $this->simulate($customer, $payment)->assertRedirectTo(route_to('customer_tickets'));

        $bothTickets = $this->ticketsForBooking((int) $booking['id']);
        $this->assertCount(2, $bothTickets);
        [$t1, $t2] = $bothTickets;
        $this->assertSame('C4', $t1['seat_code']);
        $this->assertSame('C5', $t2['seat_code']);
        $this->assertNotSame($t1['ticket_code'], $t2['ticket_code']);
        $this->assertStringStartsWith('TCK-', (string) $t1['ticket_code']);
        $this->assertSame(1, preg_match('/^[0-9a-f]{64}$/', (string) $t1['qr_token']));
        $this->assertSame(1, preg_match('/^[0-9a-f]{64}$/', (string) $t2['qr_token']));
        $this->assertNotSame($t1['qr_token'], $t2['qr_token']);
        $this->assertSame('Demo Customer', $t1['attendee_name']);

        $list = $this->withSession($customer)->call('get', '/customer/tickets');
        $list->assertOK();
        $list->assertSee((string) $t1['ticket_code']);
        $list->assertSee((string) $t2['ticket_code']);

        $detail = $this->withSession($customer)->call('get', '/customer/tickets/' . $t1['ticket_code']);
        $detail->assertOK();
        $detail->assertSee('<svg');
        $detail->assertSee((string) $t1['ticket_code']);
        $detail->assertSee('C4');

        $pdf = $this->withSession($customer)->call('get', '/customer/tickets/' . $t1['ticket_code'] . '/pdf');
        $pdf->assertOK();
        $body = $pdf->response()->getBody();
        $this->assertStringStartsWith('%PDF-1.4', $body);
        $this->assertStringContainsString((string) $t1['ticket_code'], $body);
        $this->assertStringContainsString('C4', $body);
        $this->assertStringContainsString('Film Dua Tiket', $body);

        $other = $this->sessionFor($this->secondCustomer());
        $this->assertPageNotFound(fn () => $this->withSession($other)->call('get', '/customer/tickets/' . $t1['ticket_code']));
    }

    // ---------- UAT 8/9: check-in ----------

    public function testCheckInAssignedUsherMarksUsedAndRescanIsAlreadyUsed(): void
    {
        [, , $studio, $showtime] = $this->world('Film CheckIn');
        $usher = $this->assignUsher($studio);
        [$booking] = $this->payBySandbox($this->customerSession(), $showtime, $studio, 'C4');
        $ticket = $this->ticketsForBooking((int) $booking['id'])[0];
        $usherSession = $this->sessionFor($usher);

        $this->withSession($usherSession)->call('post', '/usher/checkin/scan', $this->csrf() + [
            'code' => $ticket['qr_token'],
        ])->assertRedirect();

        $this->assertSame('Used', $this->dbRow('e_tickets', (int) $ticket['id'])['status']);
        $checkIns = Database::connect()->table('check_ins')->where('e_ticket_id', $ticket['id'])->get()->getResultArray();
        $this->assertCount(1, $checkIns);
        $this->assertSame((int) $usher['id'], (int) $checkIns[0]['usher_id']);
        $this->assertNotEmpty($checkIns[0]['checkin_time']);

        $this->withSession($usherSession)->call('post', '/usher/checkin/scan', $this->csrf() + [
            'code' => $ticket['ticket_code'],
        ])->assertSessionHas('error');
        $this->assertStringContainsString('ALREADY_USED', (string) session('error'));
        $this->assertSame(1, Database::connect()->table('check_ins')->where('e_ticket_id', $ticket['id'])->countAllResults());
    }

    public function testCheckInForeignStudioForbiddenAndStatusNotRevealed(): void
    {
        [, , $studio, $showtime] = $this->world('Film Studio Asing');
        $assigned = $this->assignUsher($studio);
        [$booking] = $this->payBySandbox($this->customerSession(), $showtime, $studio, 'C4');
        $ticket = $this->ticketsForBooking((int) $booking['id'])[0];

        $foreignStudio = $this->makeStudio((int) $this->userByEmail('manager@cinevault.id')['id'], 2, 2);
        $id = (new UserModel())->createWithRole([
            'name' => 'Usher Asing', 'email' => 'usher2@cinevault.id',
            'password' => 'Usher2Pass!', 'status' => 'active',
        ], 'usher');
        $foreign = (new UserModel())->find($id);
        Database::connect()->table('studio_ushers')->insert([
            'studio_id' => (int) $foreignStudio['id'], 'usher_id' => (int) $foreign['id'],
            'assigned_at' => BookingService::jakartaNow()->format('Y-m-d H:i:s'),
            'created_at' => BookingService::jakartaNow()->format('Y-m-d H:i:s'),
            'updated_at' => BookingService::jakartaNow()->format('Y-m-d H:i:s'),
        ]);

        $foreignSession = $this->sessionFor($foreign);
        $this->withSession($foreignSession)->call('post', '/usher/checkin/scan', $this->csrf() + [
            'code' => $ticket['qr_token'],
        ])->assertSessionHas('error');
        $this->assertStringContainsString('FORBIDDEN_STUDIO', (string) session('error'));
        $this->assertSame('Valid', $this->dbRow('e_tickets', (int) $ticket['id'])['status']);
        $this->assertSame(0, Database::connect()->table('check_ins')->countAllResults());

        // After the real usher checks it in, the foreign usher still
        // only learns FORBIDDEN_STUDIO, never ALREADY_USED.
        $this->withSession($this->sessionFor($assigned))->call('post', '/usher/checkin/scan', $this->csrf() + [
            'code' => $ticket['qr_token'],
        ])->assertSessionHas('success');
        $this->withSession($foreignSession)->call('post', '/usher/checkin/scan', $this->csrf() + [
            'code' => $ticket['qr_token'],
        ])->assertSessionHas('error');
        $this->assertStringContainsString('FORBIDDEN_STUDIO', (string) session('error'));
        $this->assertStringNotContainsString('ALREADY_USED', (string) session('error'));
    }

    public function testCheckInRolesRestrictedAndUnknownCodeClean(): void
    {
        [, , $studio, $showtime] = $this->world('Film Peran Scan');
        $usher = $this->assignUsher($studio);
        [$booking] = $this->payBySandbox($this->customerSession(), $showtime, $studio, 'C4');
        $ticket = $this->ticketsForBooking((int) $booking['id'])[0];

        $admin = $this->sessionFor($this->userByEmail('admin@cinevault.id'));
        $this->withSession($admin)->call('post', '/usher/checkin/scan', $this->csrf() + [
            'code' => $ticket['qr_token'],
        ])->assertStatus(403);

        $manager = $this->sessionFor($this->userByEmail('manager@cinevault.id'));
        $this->withSession($manager)->call('post', '/usher/checkin/scan', $this->csrf() + [
            'code' => $ticket['qr_token'],
        ])->assertStatus(403);

        $this->withSession($this->sessionFor($usher))->call('post', '/usher/checkin/scan', $this->csrf() + [
            'code' => 'TCK-TIDAK-ADA',
        ])->assertSessionHas('error');
        $this->assertSame('Valid', $this->dbRow('e_tickets', (int) $ticket['id'])['status']);
        $this->assertSame(0, Database::connect()->table('check_ins')->countAllResults());
    }

    // ---------- guards ----------

    public function testNegativeBasePriceRejectedOnCreateAndEdit(): void
    {
        [, $movie, $studio, $showtime] = $this->world('Film Harga Negatif');
        $managerSession = $this->sessionFor($this->userByEmail('manager@cinevault.id'));
        $date = $this->futureDate(9);

        $this->withSession($managerSession)->call('post', '/admin/showtimes', $this->csrf() + [
            'movie_id' => (string) $movie['id'], 'studio_id' => (string) $studio['id'],
            'show_date' => $date, 'start_time' => '10:00', 'base_price' => '-1000',
            'max_seats_per_order' => '6', 'status' => 'scheduled',
        ])->assertSessionHas('error');
        $this->assertSame(0, Database::connect()->table('showtimes')->where('show_date', $date)->countAllResults());

        $this->withSession($managerSession)->call('post', '/admin/showtimes/' . $showtime['id'] . '/update', $this->csrf() + [
            'movie_id' => (string) $movie['id'], 'studio_id' => (string) $studio['id'],
            'show_date' => (string) $showtime['show_date'], 'start_time' => '10:00',
            'base_price' => '-5', 'max_seats_per_order' => '6', 'status' => 'scheduled',
        ])->assertSessionHas('error');
        $this->assertSame(45000, (int) $this->dbRow('showtimes', (int) $showtime['id'])['base_price']);
    }

    public function testWebhookWithoutSecretFailsClosed(): void
    {
        [, , $studio, $showtime] = $this->world('Film Tanpa Secret');
        $customer = $this->customerSession();
        $booking  = $this->bookSeat($customer, $showtime, $studio, 'C4');
        $payment  = $this->createPayment($customer, $booking, 'QRIS');

        $this->setWebhookSecret(null);
        try {
            $this->webhookCall($this->webhookPayload($payment, 'GW-NOSECRET-1'))->assertStatus(500);
        } finally {
            $this->setWebhookSecret(self::SECRET);
        }

        $this->assertSame('Pending', $this->dbRow('bookings', (int) $booking['id'])['status']);
        $this->assertSame(0, Database::connect()->table('payment_logs')->where('gateway_event_id', 'GW-NOSECRET-1')->countAllResults());
    }
}
