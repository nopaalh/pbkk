<?php

namespace Tests\Feature;

use App\Models\BookingModel;
use App\Models\BookingSeatModel;
use App\Models\GenreModel;
use App\Models\MovieModel;
use App\Models\ShowtimeModel;
use App\Models\StudioModel;
use App\Models\StudioSeatModel;
use App\Models\UserModel;
use App\Services\BookingService;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;
use Config\Database;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Sprint 3 acceptance (FR-04, UAT 4 & UAT 6): public seat map, atomic
 * customer reservation with server-side pricing, 15-minute holds with
 * the exact now >= expired_at boundary, owner-only cancellation, and
 * admin schedule guards against live bookings. Runs on SQLite in
 * memory; true two-connection contention is proven on MySQL separately.
 */
class CineVaultSprint3Test extends CIUnitTestCase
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

    // ---------- helpers (mirrors the Sprint 2 suite) ----------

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
        $title = $overrides['title'] ?? 'Film Uji Sprint3 ' . uniqid();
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

    /** Standard world: demo manager/studio/movie + one future showtime (base Rp45.000). */
    private function world(string $title = 'Film Sprint Tiga'): array
    {
        $this->seedDemo();
        $manager  = $this->userByEmail('manager@cinevault.id');
        $genre    = $this->makeGenre('Drama Sprint3');
        $movie    = $this->makeMovie((int) $manager['id'], (int) $genre['id'], ['title' => $title]);
        $studio   = $this->makeStudio((int) $manager['id'], 6, 8);
        $showtime = $this->makeShowtime($movie, $studio, $this->futureDate(3), '10:00');

        return [$manager, $movie, $studio, $showtime];
    }

    private function reservePost(array $session, int $showtimeId, array $seatIds, array $extra = [])
    {
        return $this->withSession($session)->call('post', '/customer/bookings', $this->csrf() + [
            'showtime_id' => (string) $showtimeId,
            'seats'       => array_map('strval', $seatIds),
        ] + $extra);
    }

    private function bookingRow(int $id): array
    {
        return Database::connect()->table('bookings')->where('id', $id)->get()->getRowArray();
    }

    private function bookingSeatsOf(int $bookingId): array
    {
        return (new BookingSeatModel())->forBooking($bookingId);
    }

    // ---------- UAT 4: reservation, pricing, anti-double-booking ----------

    public function testCustomerBooksC4C5WithServerPriceSnapshotAnd15MinuteHold(): void
    {
        [, , $studio, $showtime] = $this->world();
        $customer = $this->customerSession();
        $c4 = $this->seatByCode($studio, 'C4');
        $c5 = $this->seatByCode($studio, 'C5');

        $before = BookingService::jakartaNow();
        // Tampered amounts from the client must be ignored entirely.
        $this->reservePost($customer, (int) $showtime['id'], [$c4['id'], $c5['id']], [
            'total_amount' => '1', 'subtotal' => '1', 'unit_price' => '1', 'discount' => '-90000',
        ])->assertRedirectTo(route_to('customer_dashboard'));

        $booking = (new BookingModel())->where('showtime_id', $showtime['id'])->first();
        $this->assertNotNull($booking);
        $this->assertSame(BookingModel::STATUS_PENDING, $booking['status']);
        $this->assertSame(90000, (int) $booking['subtotal'], '2 x (base 45000 + Regular 0)');
        $this->assertSame(8000, (int) $booking['convenience_fee'], 'Rp4.000 per seat');
        $this->assertSame(0, (int) $booking['discount']);
        $this->assertSame(98000, (int) $booking['total_amount']);
        $this->assertNotSame('', (string) $booking['booking_code']);

        $holdSeconds = strtotime((string) $booking['expired_at']) - strtotime((string) $booking['created_at']);
        $this->assertGreaterThanOrEqual(899, $holdSeconds);
        $this->assertLessThanOrEqual(901, $holdSeconds, 'Hold is exactly 15 minutes from creation');
        $this->assertGreaterThanOrEqual(
            $before->modify('+15 minutes')->format('Y-m-d H:i:s'),
            (string) $booking['expired_at']
        );

        $seats = $this->bookingSeatsOf((int) $booking['id']);
        $this->assertCount(2, $seats);
        $this->assertSame(['C4', 'C5'], array_column($seats, 'seat_code'));
        foreach ($seats as $seat) {
            $this->assertSame(BookingSeatModel::STATUS_RESERVED, $seat['seat_status']);
            $this->assertSame(45000, (int) $seat['unit_price']);
            $this->assertSame('Regular', $seat['seat_tier']);
        }
    }

    public function testServerPriceUsesTierModifiersForEverySeat(): void
    {
        [, , $studio, $showtime] = $this->world('Film Tier Harga');
        $customer = $this->customerSession();
        $other    = $this->secondCustomer();

        $this->reservePost($customer, (int) $showtime['id'], [$this->seatByCode($studio, 'F1')['id']])
            ->assertRedirectTo(route_to('customer_dashboard'));
        $this->reservePost($this->sessionFor($other), (int) $showtime['id'], [$this->seatByCode($studio, 'E1')['id']])
            ->assertRedirectTo(route_to('customer_dashboard'));

        $vip = (new BookingModel())->where('user_id', $this->userByEmail('customer@cinevault.id')['id'])->first();
        $this->assertSame(70000, (int) $vip['subtotal'], 'VIP Sweetbox last row: 45000 + 25000');
        $this->assertSame(74000, (int) $vip['total_amount']);
        $this->assertSame('VIP Sweetbox', $this->bookingSeatsOf((int) $vip['id'])[0]['seat_tier']);
        $this->assertSame(70000, (int) $this->bookingSeatsOf((int) $vip['id'])[0]['unit_price']);

        $sweet = (new BookingModel())->where('user_id', $other['id'])->first();
        $this->assertSame(60000, (int) $sweet['subtotal'], 'Sweetbox row before last: 45000 + 15000');
        $this->assertSame(64000, (int) $sweet['total_amount']);
        $this->assertSame('Sweetbox', $this->bookingSeatsOf((int) $sweet['id'])[0]['seat_tier']);
    }

    public function testSeatMapIsPublicLinkedFromCatalogAndHidesCustomerData(): void
    {
        [, $movie, $studio, $showtime] = $this->world('Film Peta Kursi');
        $customer = $this->customerSession();
        $this->reservePost($customer, (int) $showtime['id'], [$this->seatByCode($studio, 'C4')['id']])
            ->assertRedirectTo(route_to('customer_dashboard'));
        $booking = (new BookingModel())->where('showtime_id', $showtime['id'])->first();

        $detail = $this->call('get', '/movies/' . $movie['slug']);
        $detail->assertOK();
        $detail->assertSee('/showtimes/' . $showtime['id'] . '/seats');

        // Session from the reservation above is cleared: this is the guest view.
        $map = $this->withSession([])->call('get', '/showtimes/' . $showtime['id'] . '/seats');
        $map->assertOK();
        $map->assertSee('LAYAR');
        $map->assertSee('C4');
        $map->assertSee('×'); // taken marker, not colour alone
        $map->assertDontSee('customer@cinevault.id');
        $map->assertDontSee('Demo Customer');
        $map->assertDontSee((string) $booking['booking_code']);
    }

    public function testSeatMapForNonBookableShowtimeAnswers404(): void
    {
        [, $movie, $studio] = $this->world('Film Peta Tertutup');
        $cancelled = $this->makeShowtime($movie, $studio, $this->futureDate(4), '10:00', 'cancelled');

        // FeatureTestTrait rethrows PageNotFoundException instead of
        // rendering the 404 response, so expect it directly.
        $this->expectException(\CodeIgniter\Exceptions\PageNotFoundException::class);
        $this->call('get', '/showtimes/' . $cancelled['id'] . '/seats');
    }

    public function testSeatMapServiceMarksStartedShowtimeNotBookable(): void
    {
        [, $movie, $studio] = $this->world('Film Peta Mulai');
        $started = $this->makeShowtime(
            $movie,
            $studio,
            BookingService::jakartaNow()->modify('-1 day')->format('Y-m-d'),
            '10:00'
        );
        $map = (new BookingService())->seatMap((int) $started['id']);
        $this->assertNotNull($map);
        $this->assertFalse($map['bookable']);
    }

    public function testSecondCustomerSameSeatRejectedWithoutPartialRowsDifferentSeatOk(): void
    {
        [, , $studio, $showtime] = $this->world('Film Rebutan Kursi');
        $first  = $this->customerSession();
        $second = $this->sessionFor($this->secondCustomer());
        $c4 = $this->seatByCode($studio, 'C4');
        $c6 = $this->seatByCode($studio, 'C6');

        $this->reservePost($first, (int) $showtime['id'], [$c4['id']])
            ->assertRedirectTo(route_to('customer_dashboard'));
        $bookingsBefore = Database::connect()->table('bookings')->countAllResults();

        // Mixed request (taken C4 + free C6) is rejected as a whole.
        $this->reservePost($second, (int) $showtime['id'], [$c4['id'], $c6['id']])
            ->assertSessionHas('error');
        $this->assertSame($bookingsBefore, Database::connect()->table('bookings')->countAllResults(), 'No partial booking');
        $this->assertSame(0, Database::connect()->table('booking_seats')
            ->where('studio_seat_id', $c6['id'])->where('showtime_id', $showtime['id'])->countAllResults());

        // A different free seat still works for the second customer.
        $this->reservePost($second, (int) $showtime['id'], [$c6['id']])
            ->assertRedirectTo(route_to('customer_dashboard'));
        $this->assertSame($bookingsBefore + 1, Database::connect()->table('bookings')->countAllResults());
    }

    public function testReserveRejectsEmptyDuplicateInactiveForeignOverQuotaStartedAndCancelled(): void
    {
        [, $movie, $studio, $showtime] = $this->world('Film Validasi Kursi');
        $customer = $this->customerSession();
        $c4 = $this->seatByCode($studio, 'C4');
        $otherStudio = $this->makeStudio((int) $this->userByEmail('manager@cinevault.id')['id'], 2, 2);
        $foreign = $this->seatByCode($otherStudio, 'A1');
        $inactive = $this->seatByCode($studio, 'B2');
        Database::connect()->table('studio_seats')->where('id', $inactive['id'])->update(['is_active' => 0]);

        $seven = [];
        foreach (['A1', 'A2', 'A3', 'A4', 'A5', 'A6', 'A7'] as $code) {
            $seven[] = $this->seatByCode($studio, $code)['id'];
        }

        $cases = [
            'empty request'        => [$showtime, []],
            'duplicate seat'       => [$showtime, [$c4['id'], $c4['id']]],
            'inactive seat'        => [$showtime, [$inactive['id']]],
            'seat of other studio' => [$showtime, [$foreign['id']]],
            'unknown seat id'      => [$showtime, [999999]],
            'over quota (7 > 6)'   => [$showtime, $seven],
        ];
        foreach ($cases as $label => [$target, $seatIds]) {
            $this->reservePost($customer, (int) $target['id'], $seatIds)->assertSessionHas('error');
            $this->assertSame(0, Database::connect()->table('bookings')->countAllResults(), $label . ' must create nothing');
        }

        $started = $this->makeShowtime($movie, $studio, BookingService::jakartaNow()->modify('-1 day')->format('Y-m-d'), '10:00');
        $this->reservePost($customer, (int) $started['id'], [$c4['id']])->assertSessionHas('error');

        $cancelled = $this->makeShowtime($movie, $studio, $this->futureDate(5), '10:00', 'cancelled');
        $this->reservePost($customer, (int) $cancelled['id'], [$c4['id']])->assertSessionHas('error');

        $this->assertSame(0, Database::connect()->table('bookings')->countAllResults());
        $this->assertSame(0, Database::connect()->table('booking_seats')->countAllResults());
    }

    public function testReserveRequiresLoggedInCustomerRole(): void
    {
        [, , $studio, $showtime] = $this->world('Film Peran Reservasi');
        $c4 = $this->seatByCode($studio, 'C4');

        $this->call('post', '/customer/bookings', $this->csrf() + [
            'showtime_id' => (string) $showtime['id'], 'seats' => [(string) $c4['id']],
        ])->assertRedirectTo(route_to('login'));

        $admin = $this->sessionFor($this->userByEmail('admin@cinevault.id'));
        $this->reservePost($admin, (int) $showtime['id'], [$c4['id']])->assertStatus(403);

        $manager = $this->sessionFor($this->userByEmail('manager@cinevault.id'));
        $this->reservePost($manager, (int) $showtime['id'], [$c4['id']])->assertStatus(403);

        $this->assertSame(0, Database::connect()->table('bookings')->countAllResults());
    }

    // ---------- UAT 6: expiry boundary and rebooking ----------

    public function testExpiryBoundary1459Keeps1500ReleasesAndSeatRebooksKeepingHistory(): void
    {
        [, , $studio, $showtime] = $this->world('Film Kedaluwarsa');
        $service  = new BookingService();
        $tz       = new DateTimeZone('Asia/Jakarta');
        $date     = (string) $showtime['show_date'];
        $t0       = new DateTimeImmutable($date . ' 08:00:00', $tz);
        $first    = $this->userByEmail('customer@cinevault.id');
        $second   = $this->secondCustomer();
        $c4       = $this->seatByCode($studio, 'C4');

        $result = $service->reserve((int) $first['id'], (int) $showtime['id'], [$c4['id']], $t0);
        $this->assertTrue($result['ok'], $result['error']);
        $bookingId = (int) $result['booking']['id'];
        $this->assertSame($t0->modify('+15 minutes')->format('Y-m-d H:i:s'), (string) $result['booking']['expired_at']);

        // 14:59: still held.
        $at1459 = $t0->modify('+14 minutes 59 seconds');
        $this->assertSame(0, $service->releaseExpiredBookings((int) $showtime['id'], $at1459));
        $this->assertSame(BookingModel::STATUS_PENDING, $this->bookingRow($bookingId)['status']);
        $map = $service->seatMap((int) $showtime['id'], $at1459);
        $this->assertTrue($map['bookable']);
        $avail = [];
        foreach ($map['seats'] as $seat) {
            $avail[$seat['seat_code']] = $seat['availability'];
        }
        $this->assertSame('Reserved', $avail['C4']);

        // Exactly 15:00 (now >= expired_at): released.
        $at1500 = $t0->modify('+15 minutes');
        $this->assertSame(1, $service->releaseExpiredBookings((int) $showtime['id'], $at1500));
        $this->assertSame(BookingModel::STATUS_EXPIRED, $this->bookingRow($bookingId)['status']);
        $oldSeats = $this->bookingSeatsOf($bookingId);
        $this->assertSame(BookingSeatModel::STATUS_RELEASED, $oldSeats[0]['seat_status'], 'Released history row stays');

        $map = $service->seatMap((int) $showtime['id'], $at1500);
        $avail = [];
        foreach ($map['seats'] as $seat) {
            $avail[$seat['seat_code']] = $seat['availability'];
        }
        $this->assertSame('Available', $avail['C4']);

        // Rebooked by someone else; old history row untouched.
        $rebook = $service->reserve((int) $second['id'], (int) $showtime['id'], [$c4['id']], $at1500);
        $this->assertTrue($rebook['ok'], $rebook['error']);
        $rows = Database::connect()->table('booking_seats')
            ->where('showtime_id', $showtime['id'])->where('studio_seat_id', $c4['id'])
            ->orderBy('id', 'ASC')->get()->getResultArray();
        $this->assertCount(2, $rows);
        $this->assertSame('Released', $rows[0]['seat_status']);
        $this->assertSame('Reserved', $rows[1]['seat_status']);
    }

    public function testSeatMapRenderReleasesExpiredHoldAndRejectedReserveKeepsRelease(): void
    {
        [, , $studio, $showtime] = $this->world('Film Lepas Otomatis');
        $first  = $this->customerSession();
        $second = $this->sessionFor($this->secondCustomer());
        $c4 = $this->seatByCode($studio, 'C4');

        $this->reservePost($first, (int) $showtime['id'], [$c4['id']])
            ->assertRedirectTo(route_to('customer_dashboard'));
        $booking = (new BookingModel())->where('showtime_id', $showtime['id'])->first();
        Database::connect()->table('bookings')->where('id', $booking['id'])
            ->update(['expired_at' => BookingService::jakartaNow()->modify('-1 minute')->format('Y-m-d H:i:s')]);

        // Rendering the map releases the lapsed hold first.
        $this->call('get', '/showtimes/' . $showtime['id'] . '/seats')->assertOK();
        $this->assertSame(BookingModel::STATUS_EXPIRED, $this->bookingRow((int) $booking['id'])['status']);
        $this->assertSame(BookingSeatModel::STATUS_RELEASED, $this->bookingSeatsOf((int) $booking['id'])[0]['seat_status']);

        // A rejected reservation must not undo a release that was due:
        // expire a fresh booking, then send an invalid (duplicate) request.
        $this->reservePost($first, (int) $showtime['id'], [$c4['id']])
            ->assertRedirectTo(route_to('customer_dashboard'));
        $fresh = (new BookingModel())->where('showtime_id', $showtime['id'])
            ->where('status', 'Pending')->first();
        Database::connect()->table('bookings')->where('id', $fresh['id'])
            ->update(['expired_at' => BookingService::jakartaNow()->modify('-1 minute')->format('Y-m-d H:i:s')]);

        $this->reservePost($second, (int) $showtime['id'], [$c4['id'], $c4['id']])
            ->assertSessionHas('error');
        $this->assertSame(BookingModel::STATUS_EXPIRED, $this->bookingRow((int) $fresh['id'])['status'],
            'Sweep stays committed even though the reservation was rejected');

        $this->reservePost($second, (int) $showtime['id'], [$c4['id']])
            ->assertRedirectTo(route_to('customer_dashboard'));
    }

    // ---------- Cancellation and ownership ----------

    public function testCancelOtherCustomersBookingAnswers404AndStaysPending(): void
    {
        [, , $studio, $showtime] = $this->world('Film Batal Orang Lain');
        $this->reservePost($this->customerSession(), (int) $showtime['id'], [$this->seatByCode($studio, 'C4')['id']])
            ->assertRedirectTo(route_to('customer_dashboard'));
        $booking = (new BookingModel())->where('showtime_id', $showtime['id'])->first();
        $second  = $this->sessionFor($this->secondCustomer());

        // FeatureTestTrait rethrows PageNotFoundException (see Sprint 2).
        try {
            $this->withSession($second)->call('post', '/customer/bookings/' . $booking['id'] . '/cancel', $this->csrf());
            $this->fail('Expected PageNotFoundException for another customer\'s booking');
        } catch (\CodeIgniter\Exceptions\PageNotFoundException) {
            $this->assertSame(BookingModel::STATUS_PENDING, $this->bookingRow((int) $booking['id'])['status']);
        }
    }

    public function testCancelOnlyByOwnerOnlyPendingAndSeatRebooks(): void
    {
        [, , $studio, $showtime] = $this->world('Film Pembatalan');
        $owner  = $this->customerSession();
        $second = $this->sessionFor($this->secondCustomer());
        $c4 = $this->seatByCode($studio, 'C4');
        $c5 = $this->seatByCode($studio, 'C5');

        $this->reservePost($owner, (int) $showtime['id'], [$c4['id'], $c5['id']])
            ->assertRedirectTo(route_to('customer_dashboard'));
        $booking = (new BookingModel())->where('showtime_id', $showtime['id'])->first();

        // Owner cancels: booking Cancelled, seats Released (history kept).
        $this->withSession($owner)->call('post', '/customer/bookings/' . $booking['id'] . '/cancel', $this->csrf())
            ->assertRedirectTo(route_to('customer_dashboard'));
        $this->assertSame(BookingModel::STATUS_CANCELLED, $this->bookingRow((int) $booking['id'])['status']);
        foreach ($this->bookingSeatsOf((int) $booking['id']) as $seat) {
            $this->assertSame(BookingSeatModel::STATUS_RELEASED, $seat['seat_status']);
        }

        // Cancelling again changes nothing.
        $rowsBefore = Database::connect()->table('booking_seats')->countAllResults();
        $this->withSession($owner)->call('post', '/customer/bookings/' . $booking['id'] . '/cancel', $this->csrf())
            ->assertSessionHas('error');
        $this->assertSame($rowsBefore, Database::connect()->table('booking_seats')->countAllResults());
        $this->assertSame(BookingModel::STATUS_CANCELLED, $this->bookingRow((int) $booking['id'])['status']);

        // The freed seat can be booked by the other customer.
        $this->reservePost($second, (int) $showtime['id'], [$c4['id']])
            ->assertRedirectTo(route_to('customer_dashboard'));
    }

    public function testPaidBookingIsTerminalForCancellation(): void
    {
        [, , $studio, $showtime] = $this->world('Film Terbayar');
        $owner = $this->customerSession();
        $c4 = $this->seatByCode($studio, 'C4');
        $this->reservePost($owner, (int) $showtime['id'], [$c4['id']])
            ->assertRedirectTo(route_to('customer_dashboard'));
        $booking = (new BookingModel())->where('showtime_id', $showtime['id'])->first();

        // Sprint 4 will produce Paid/Sold; simulate that terminal state.
        Database::connect()->table('bookings')->where('id', $booking['id'])->update(['status' => 'Paid']);
        Database::connect()->table('booking_seats')->where('booking_id', $booking['id'])->update(['seat_status' => 'Sold']);

        $this->withSession($owner)->call('post', '/customer/bookings/' . $booking['id'] . '/cancel', $this->csrf())
            ->assertSessionHas('error');
        $this->assertSame('Paid', $this->bookingRow((int) $booking['id'])['status']);
        $this->assertSame('Sold', $this->bookingSeatsOf((int) $booking['id'])[0]['seat_status']);

        // And its seat cannot be reserved again.
        $second = $this->sessionFor($this->secondCustomer());
        $this->reservePost($second, (int) $showtime['id'], [$c4['id']])->assertSessionHas('error');
    }

    // ---------- Admin schedule guards ----------

    public function testScheduleMaterialEditCancelDeleteBlockedByLiveBookingPriceOnlyAllowed(): void
    {
        $this->seedDemo();
        $manager = $this->userByEmail('manager@cinevault.id');
        $genre   = $this->makeGenre('Drama Penjaga Jadwal');
        $movie   = $this->makeMovie((int) $manager['id'], (int) $genre['id'], ['title' => 'Film Penjaga Jadwal']);
        $studio  = $this->makeStudio((int) $manager['id'], 6, 8);
        $date    = $this->futureDate(6);
        $showtime = $this->makeShowtime($movie, $studio, $date, '10:00');
        $managerSession = $this->sessionFor($manager);

        $customer = $this->customerSession();
        $c4 = $this->seatByCode($studio, 'C4');
        $this->reservePost($customer, (int) $showtime['id'], [$c4['id']])
            ->assertRedirectTo(route_to('customer_dashboard'));
        $booking = (new BookingModel())->where('showtime_id', $showtime['id'])->first();

        $postUpdate = fn (array $overrides) => $this->withSession($managerSession)
            ->call('post', '/admin/showtimes/' . $showtime['id'] . '/update', $this->csrf() + array_merge([
                'movie_id' => (string) $movie['id'], 'studio_id' => (string) $studio['id'],
                'show_date' => $date, 'start_time' => '10:00',
                'base_price' => '45000', 'max_seats_per_order' => '6', 'status' => 'scheduled',
            ], $overrides));

        $row = fn () => Database::connect()->table('showtimes')->where('id', $showtime['id'])->get()->getRowArray();

        // Material time change: refused, row unchanged.
        $postUpdate(['start_time' => '11:00'])->assertSessionHas('error');
        $this->assertSame('10:00:00', $row()['start_time']);

        // Cancellation via edit: refused while the hold is live.
        $postUpdate(['status' => 'cancelled'])->assertSessionHas('error');
        $this->assertSame('scheduled', $row()['status']);

        // Delete: refused, row not soft-deleted.
        $this->withSession($managerSession)
            ->call('post', '/admin/showtimes/' . $showtime['id'] . '/delete', $this->csrf())
            ->assertSessionHas('error');
        $this->assertNull($row()['deleted_at']);

        // Price-only change: allowed; snapshots of the old booking stay intact.
        $postUpdate(['base_price' => '51000'])->assertRedirectTo(route_to('admin_showtimes'));
        $this->assertSame(51000, (int) $row()['base_price']);
        $this->assertSame(45000, (int) $this->bookingSeatsOf((int) $booking['id'])[0]['unit_price']);
        $this->assertSame(49000, (int) $this->bookingRow((int) $booking['id'])['total_amount']);

        // After the customer cancels, material edits and deletion open up.
        $this->withSession($customer)->call('post', '/customer/bookings/' . $booking['id'] . '/cancel', $this->csrf())
            ->assertRedirectTo(route_to('customer_dashboard'));
        $postUpdate(['start_time' => '12:00'])->assertRedirectTo(route_to('admin_showtimes'));
        $this->assertSame('12:00:00', $row()['start_time']);

        $this->withSession($managerSession)
            ->call('post', '/admin/showtimes/' . $showtime['id'] . '/delete', $this->csrf())
            ->assertRedirectTo(route_to('admin_showtimes'));
        $this->assertNotNull($row()['deleted_at']);
    }

    public function testPriceOnlyEditAllowedButPaidBookingBlocksMaterialEdit(): void
    {
        $this->seedDemo();
        $manager = $this->userByEmail('manager@cinevault.id');
        $genre   = $this->makeGenre('Drama Penjaga Paid');
        $movie   = $this->makeMovie((int) $manager['id'], (int) $genre['id'], ['title' => 'Film Penjaga Paid']);
        $studio  = $this->makeStudio((int) $manager['id'], 6, 8);
        $date    = $this->futureDate(7);
        $showtime = $this->makeShowtime($movie, $studio, $date, '10:00');
        $managerSession = $this->sessionFor($manager);

        $this->reservePost($this->customerSession(), (int) $showtime['id'], [$this->seatByCode($studio, 'C4')['id']])
            ->assertRedirectTo(route_to('customer_dashboard'));
        $booking = (new BookingModel())->where('showtime_id', $showtime['id'])->first();
        Database::connect()->table('bookings')->where('id', $booking['id'])->update(['status' => 'Paid']);
        Database::connect()->table('booking_seats')->where('booking_id', $booking['id'])->update(['seat_status' => 'Sold']);

        $this->withSession($managerSession)
            ->call('post', '/admin/showtimes/' . $showtime['id'] . '/update', $this->csrf() + [
                'movie_id' => (string) $movie['id'], 'studio_id' => (string) $studio['id'],
                'show_date' => $date, 'start_time' => '13:00',
                'base_price' => '45000', 'max_seats_per_order' => '6', 'status' => 'scheduled',
            ])->assertSessionHas('error');
    }

    // ---------- Customer history & status changes ----------

    public function testCustomerHistoryShowsDeadlineAndSurvivesMovieStudioStatusChanges(): void
    {
        [, $movie, $studio, $showtime] = $this->world('Film Riwayat Pelanggan');
        $customer = $this->customerSession();
        $this->reservePost($customer, (int) $showtime['id'], [$this->seatByCode($studio, 'C4')['id'], $this->seatByCode($studio, 'C5')['id']])
            ->assertRedirectTo(route_to('customer_dashboard'));
        $booking = (new BookingModel())->where('showtime_id', $showtime['id'])->first();

        $dashboard = $this->withSession($customer)->call('get', '/customer/dashboard');
        $dashboard->assertOK();
        $dashboard->assertSee((string) $booking['booking_code']);
        $dashboard->assertSee('Film Riwayat Pelanggan');
        $dashboard->assertSee('C4');
        $dashboard->assertSee((string) $booking['expired_at']);
        $dashboard->assertSee('Pending');

        // Archive the movie and deactivate the studio: the existing
        // booking must stay visible and cancellable by its owner.
        Database::connect()->table('movies')->where('id', $movie['id'])->update(['status' => 'archived']);
        Database::connect()->table('studios')->where('id', $studio['id'])->update(['status' => 'inactive']);

        $this->withSession($customer)->call('get', '/customer/dashboard')
            ->assertSee((string) $booking['booking_code']);

        $this->withSession($customer)->call('post', '/customer/bookings/' . $booking['id'] . '/cancel', $this->csrf())
            ->assertRedirectTo(route_to('customer_dashboard'));
        $this->assertSame(BookingModel::STATUS_CANCELLED, $this->bookingRow((int) $booking['id'])['status']);
    }

    // ---------- Demo fixture ----------

    public function testSprint3DemoSeederIsIdempotentAndBookableTwice(): void
    {
        $this->seedDemo();
        $this->seed('CineVaultSprint3DemoSeeder');
        $this->seed('CineVaultSprint3DemoSeeder');

        $db = Database::connect();
        $movie = $db->table('movies')->where('slug', 'demo-film-sprint3')->get()->getRowArray();
        $this->assertNotNull($movie, 'Demo movie must exist');
        $studio1 = $db->table('studios')->where('studio_name', 'Studio 1')->get()->getRowArray();
        $this->assertCount(48, (new StudioSeatModel())->seatsForStudio((int) $studio1['id']));

        $today = BookingService::jakartaNow()->format('Y-m-d');
        $future = $db->table('showtimes')
            ->where('movie_id', $movie['id'])->where('studio_id', $studio1['id'])
            ->where('status', 'scheduled')->where('deleted_at', null)
            ->where('show_date >=', $today)->get()->getResultArray();
        $bookable = array_filter($future, static function ($row) {
            [$start] = ShowtimeModel::rangeForRow($row);

            return $start > BookingService::jakartaNow();
        });
        $this->assertCount(1, $bookable, 'Exactly one bookable demo showtime after seeding twice');

        $demoShowtime = array_values($bookable)[0];
        $this->call('get', '/movies/demo-film-sprint3')->assertSee('/showtimes/' . $demoShowtime['id'] . '/seats');
        $demoMap = $this->call('get', '/showtimes/' . $demoShowtime['id'] . '/seats');
        $demoMap->assertOK();
        $demoMap->assertSee('F8');
    }
}
