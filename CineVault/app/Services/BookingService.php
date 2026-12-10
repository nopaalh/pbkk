<?php

namespace App\Services;

use App\Models\BookingModel;
use App\Models\BookingSeatModel;
use App\Models\MovieModel;
use App\Models\ShowtimeModel;
use App\Models\StudioModel;
use App\Models\StudioSeatModel;
use CodeIgniter\Database\BaseConnection;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Sprint 3 (FR-04): atomic seat reservation.
 *
 * Business timezone is Asia/Jakarta: stored show_date/start_time values
 * are Jakarta wall-clock readings and are compared as-is (never
 * converted). The current time is taken AFTER the showtime row lock is
 * held (or the injected test time is used), so expiry decisions always
 * see the latest serialised state.
 *
 * Lock order on every mutating path: showtimes row, then bookings row(s),
 * then booking_seats rows. Booking paths never lock studios/movies rows
 * after the showtime; admin schedule writes lock studio (ascending id),
 * then movie, then showtime. Expiry sweeping runs before a seat map is
 * rendered and before any mutation decision; a rejected mutation rolls
 * back only its own work because the sweep already committed in its own
 * transaction first (see runSweep()).
 */
class BookingService
{
    public const TIMEZONE          = 'Asia/Jakarta';
    public const HOLD_MINUTES      = 15;
    public const FEE_PER_SEAT      = 4000;

    private BookingModel $bookings;
    private BookingSeatModel $bookingSeats;

    public function __construct()
    {
        $this->bookings     = new BookingModel();
        $this->bookingSeats = new BookingSeatModel();
    }

    public static function jakartaNow(): DateTimeImmutable
    {
        return new DateTimeImmutable('now', new DateTimeZone(self::TIMEZONE));
    }

    private function normalizeNow(?DateTimeImmutable $now): DateTimeImmutable
    {
        if ($now === null) {
            return self::jakartaNow();
        }

        return $now->setTimezone(new DateTimeZone(self::TIMEZONE));
    }

    /**
     * Release every expired Pending booking of one showtime.
     * Runs in its own transaction holding the showtime row lock, so the
     * release persists even if the caller's later mutation is rejected.
     */
    public function releaseExpiredBookings(int $showtimeId, ?DateTimeImmutable $now = null): int
    {
        if ($showtimeId <= 0) {
            return 0;
        }
        $db = $this->bookings->db;
        $db->transBegin();
        try {
            $this->lockRow($db, 'showtimes', $showtimeId);
            $nowAfterLock = $this->normalizeNow($now);
            $released     = $this->releaseExpiredBookingsLocked($showtimeId, $nowAfterLock);
            $db->transCommit();

            return $released;
        } catch (\Throwable $e) {
            $db->transRollback();
            throw $e;
        }
    }

    /**
     * Same sweep for a caller that already holds the showtime row lock
     * inside its own transaction. Takes $now as given (callers obtain it
     * after acquiring that lock).
     */
    public function releaseExpiredBookingsLocked(int $showtimeId, DateTimeImmutable $now): int
    {
        $nowStr = $now->format('Y-m-d H:i:s');
        $db     = $this->bookings->db;

        $candidateIds = array_map(
            static fn ($row) => (int) $row['id'],
            $db->table('bookings')
                ->select('id')
                ->where('showtime_id', $showtimeId)
                ->where('status', BookingModel::STATUS_PENDING)
                ->where('expired_at IS NOT NULL', null, false)
                ->where('expired_at <=', $nowStr)
                ->orderBy('id', 'ASC')
                ->get()->getResultArray()
        );

        $released = 0;
        foreach ($candidateIds as $bookingId) {
            // Lock order continues: booking row, then its seat rows.
            $this->lockRow($db, 'bookings', $bookingId);
            $fresh = $db->table('bookings')->where('id', $bookingId)->get()->getRowArray();
            if ($fresh === null
                || $fresh['status'] !== BookingModel::STATUS_PENDING
                || $fresh['expired_at'] === null
                || (string) $fresh['expired_at'] > $nowStr) {
                continue;
            }

            $this->lockRowsBy($db, 'booking_seats', 'booking_id', $bookingId);
            $db->table('booking_seats')
                ->where('booking_id', $bookingId)
                ->where('seat_status', BookingSeatModel::STATUS_RESERVED)
                ->update([
                    'seat_status' => BookingSeatModel::STATUS_RELEASED,
                    'updated_at'  => $nowStr,
                ]);
            $db->table('bookings')->where('id', $bookingId)->update([
                'status'     => BookingModel::STATUS_EXPIRED,
                'updated_at' => $nowStr,
            ]);
            $released++;
        }

        return $released;
    }

    /** Sweep every showtime that still has a Pending booking for this user. */
    public function releaseExpiredBookingsForUser(int $userId, ?DateTimeImmutable $now = null): void
    {
        $rows = $this->bookings->db->table('bookings')
            ->select('showtime_id')
            ->where('user_id', $userId)
            ->where('status', BookingModel::STATUS_PENDING)
            ->groupBy('showtime_id')
            ->get()->getResultArray();
        foreach ($rows as $row) {
            $this->releaseExpiredBookings((int) $row['showtime_id'], $now);
        }
    }

    /**
     * True when a live booking exists for the showtime: Paid, or Pending
     * that has not expired (a sweep runs first, so remaining Pending
     * rows are live). Public version sweeps in its own transaction.
     */
    public function hasLiveBooking(int $showtimeId, ?DateTimeImmutable $now = null): bool
    {
        $this->releaseExpiredBookings($showtimeId, $now);
        $db = $this->bookings->db;
        $db->transBegin();
        try {
            $this->lockRow($db, 'showtimes', $showtimeId);
            $nowAfterLock = $this->normalizeNow($now);
            $live         = $this->hasLiveBookingLocked($showtimeId, $nowAfterLock);
            $db->transCommit();

            return $live;
        } catch (\Throwable $e) {
            $db->transRollback();
            throw $e;
        }
    }

    /** hasLiveBooking() for a caller already holding the showtime lock. */
    public function hasLiveBookingLocked(int $showtimeId, DateTimeImmutable $now): bool
    {
        $this->releaseExpiredBookingsLocked($showtimeId, $now);

        return $this->bookings->db->table('bookings')
            ->where('showtime_id', $showtimeId)
            ->groupStart()
                ->where('status', BookingModel::STATUS_PAID)
                ->orGroupStart()
                    ->where('status', BookingModel::STATUS_PENDING)
                    ->where('expired_at >', $now->format('Y-m-d H:i:s'))
                ->groupEnd()
            ->groupEnd()
            ->countAllResults() > 0;
    }

    /**
     * Seat map data for a bookable showtime, or null when the showtime
     * does not exist. Contains no customer data. Expired holds are
     * released (committed) before the map is read.
     *
     * @return array{showtime: array, studio: ?array, movie: ?array, bookable: bool, reason: ?string, rows: array<string, array>, seats: array}|null
     */
    public function seatMap(int $showtimeId, ?DateTimeImmutable $now = null): ?array
    {
        if ($showtimeId <= 0) {
            return null;
        }
        $this->releaseExpiredBookings($showtimeId, $now);

        $db = $this->bookings->db;
        $db->transBegin();
        try {
            $this->lockRow($db, 'showtimes', $showtimeId);
            $nowAfterLock = $this->normalizeNow($now);
            $this->releaseExpiredBookingsLocked($showtimeId, $nowAfterLock);

            $showtime = (new ShowtimeModel())->find($showtimeId);
            if ($showtime === null) {
                $db->transRollback();

                return null;
            }
            $studio = (new StudioModel())->find((int) $showtime['studio_id']);
            $movie  = (new MovieModel())->find((int) $showtime['movie_id']);
            $reason = $this->bookabilityReason($showtime, $studio, $movie, $nowAfterLock);

            $occupied = [];
            foreach ($db->table('booking_seats')
                ->select('studio_seat_id, seat_status')
                ->where('showtime_id', $showtimeId)
                ->whereIn('seat_status', [BookingSeatModel::STATUS_RESERVED, BookingSeatModel::STATUS_SOLD])
                ->get()->getResultArray() as $held) {
                $occupied[(int) $held['studio_seat_id']] = (string) $held['seat_status'];
            }

            $rows  = [];
            $seats = [];
            foreach ((new StudioSeatModel())
                ->where('studio_id', (int) $showtime['studio_id'])
                ->where('is_active', 1)
                ->orderBy('row_label', 'ASC')
                ->orderBy('col_number', 'ASC')
                ->findAll() as $seat) {
                $seatId = (int) $seat['id'];
                $status = $occupied[$seatId] ?? 'Available';
                $seat['availability']       = $status;
                $seat['is_available']       = $status === 'Available';
                $seat['unit_price_preview'] = (int) $showtime['base_price'] + (int) $seat['price_modifier'];
                $rows[(string) $seat['row_label']][] = $seat;
                $seats[]                              = $seat;
            }

            $db->transCommit();

            return [
                'showtime' => $showtime,
                'studio'   => $studio,
                'movie'    => $movie,
                'bookable' => $reason === null,
                'reason'   => $reason,
                'rows'     => $rows,
                'seats'    => $seats,
            ];
        } catch (\Throwable $e) {
            $db->transRollback();
            throw $e;
        }
    }

    /**
     * Reserve seats for a customer. Prices are always computed here on
     * the server from the showtime base price and each seat's tier
     * modifier; any client-supplied amount is ignored by the caller.
     *
     * @param array $seatIds raw requested studio_seat ids
     * @return array{ok: bool, code: string, error: string, booking: ?array, booking_seats: array}
     */
    public function reserve(int $userId, int $showtimeId, array $seatIds, ?DateTimeImmutable $now = null): array
    {
        $fail = static fn (string $code, string $message) => [
            'ok' => false, 'code' => $code, 'error' => $message,
            'booking' => null, 'booking_seats' => [],
        ];

        if ($showtimeId <= 0) {
            return $fail('not_found', 'Jadwal tayang tidak ditemukan.');
        }
        // Persist expiry first: a rejected reservation below must not
        // undo a release that should already have happened.
        $this->releaseExpiredBookings($showtimeId, $now);

        $db = $this->bookings->db;
        $db->transBegin();
        try {
            $this->lockRow($db, 'showtimes', $showtimeId);
            $nowAfterLock = $this->normalizeNow($now);
            $this->releaseExpiredBookingsLocked($showtimeId, $nowAfterLock);

            $showtime = (new ShowtimeModel())->find($showtimeId);
            if ($showtime === null) {
                $db->transRollback();

                return $fail('not_found', 'Jadwal tayang tidak ditemukan.');
            }
            $studio = (new StudioModel())->find((int) $showtime['studio_id']);
            $movie  = (new MovieModel())->find((int) $showtime['movie_id']);
            $reason = $this->bookabilityReason($showtime, $studio, $movie, $nowAfterLock);
            if ($reason !== null) {
                $db->transRollback();

                return $fail($reason === 'closed' ? 'closed' : 'unavailable', $this->reasonMessage($reason));
            }

            // --- seat request validation (all-or-nothing) ---
            $ids = [];
            foreach ($seatIds as $raw) {
                if (is_int($raw)) {
                    $ids[] = $raw;
                } elseif (is_string($raw) && ctype_digit(trim($raw))) {
                    $ids[] = (int) trim($raw);
                } else {
                    $db->transRollback();

                    return $fail('invalid_seats', 'Kursi yang dipilih tidak valid.');
                }
            }
            if ($ids === []) {
                $db->transRollback();

                return $fail('invalid_seats', 'Pilih minimal satu kursi.');
            }
            if (count($ids) !== count(array_unique($ids))) {
                $db->transRollback();

                return $fail('duplicate', 'Kursi yang sama tidak dapat dipilih dua kali dalam satu pesanan.');
            }
            $maxSeats = (int) $showtime['max_seats_per_order'];
            if ($maxSeats < 1 || count($ids) > $maxSeats) {
                $db->transRollback();

                return $fail('quota', 'Jumlah kursi melebihi batas ' . $maxSeats . ' kursi per pesanan.');
            }

            $seatModel = new StudioSeatModel();
            $seats     = $seatModel
                ->where('studio_id', (int) $showtime['studio_id'])
                ->where('is_active', 1)
                ->whereIn('id', $ids)
                ->orderBy('row_label', 'ASC')
                ->orderBy('col_number', 'ASC')
                ->findAll();
            if (count($seats) !== count($ids)) {
                $db->transRollback();

                return $fail('invalid_seats', 'Semua kursi harus aktif dan milik studio jadwal ini.');
            }

            $heldSeatIds = array_map(
                static fn ($row) => (int) $row['studio_seat_id'],
                $db->table('booking_seats')
                    ->select('studio_seat_id')
                    ->where('showtime_id', $showtimeId)
                    ->whereIn('studio_seat_id', $ids)
                    ->whereIn('seat_status', [BookingSeatModel::STATUS_RESERVED, BookingSeatModel::STATUS_SOLD])
                    ->get()->getResultArray()
            );
            if ($heldSeatIds !== []) {
                $db->transRollback();

                return $fail('occupied', 'Kursi yang dipilih sudah terpesan atau terjual.');
            }

            $user = $db->table('users')->where('id', $userId)->get()->getRowArray();
            if ($user === null) {
                $db->transRollback();

                return $fail('not_found', 'Akun pelanggan tidak ditemukan.');
            }

            $subtotal = 0;
            foreach ($seats as $seat) {
                $subtotal += (int) $showtime['base_price'] + (int) $seat['price_modifier'];
            }
            $fee   = self::FEE_PER_SEAT * count($seats);
            $total = $subtotal + $fee; // discount is 0 in Sprint 3

            $bookingId = (int) $this->bookings->insert([
                'booking_code'    => $this->uniqueBookingCode($nowAfterLock),
                'user_id'         => $userId,
                'showtime_id'     => $showtimeId,
                'subtotal'        => $subtotal,
                'convenience_fee' => $fee,
                'discount'        => 0,
                'total_amount'    => $total,
                'status'          => BookingModel::STATUS_PENDING,
                'expired_at'      => $nowAfterLock->modify('+' . self::HOLD_MINUTES . ' minutes')->format('Y-m-d H:i:s'),
                'customer_name'   => $user['name'] ?? null,
                'customer_email'  => $user['email'] ?? null,
                'customer_phone'  => $user['phone'] ?? null,
            ], true);

            $bookingSeats = [];
            foreach ($seats as $seat) {
                $unitPrice      = (int) $showtime['base_price'] + (int) $seat['price_modifier'];
                $bookingSeatId  = (int) $this->bookingSeats->insert([
                    'booking_id'     => $bookingId,
                    'showtime_id'    => $showtimeId,
                    'studio_seat_id' => (int) $seat['id'],
                    'seat_code'      => (string) $seat['seat_code'],
                    'seat_tier'      => (string) $seat['seat_tier'],
                    'unit_price'     => $unitPrice,
                    'seat_status'    => BookingSeatModel::STATUS_RESERVED,
                ], true);
                $bookingSeats[] = $this->bookingSeats->find($bookingSeatId);
            }

            $booking = $this->bookings->find($bookingId);
            $db->transCommit();

            return [
                'ok' => true, 'code' => 'ok', 'error' => '',
                'booking' => $booking, 'booking_seats' => $bookingSeats,
            ];
        } catch (\Throwable $e) {
            $db->transRollback();
            throw $e;
        }
    }

    /**
     * Cancel the caller's own Pending booking. Other customers' bookings
     * answer as not found. Terminal bookings (Paid/Expired/Cancelled)
     * never change.
     *
     * @return array{ok: bool, code: string, error: string, booking: ?array}
     */
    public function cancel(int $userId, int $bookingId, ?DateTimeImmutable $now = null): array
    {
        $fail = static fn (string $code, string $message, ?array $booking = null) => [
            'ok' => false, 'code' => $code, 'error' => $message, 'booking' => $booking,
        ];

        $existing = $this->bookings->find($bookingId);
        if ($existing === null || (int) $existing['user_id'] !== $userId) {
            return $fail('not_found', 'Booking tidak ditemukan.');
        }
        $showtimeId = (int) $existing['showtime_id'];
        // Persist expiry first (also covers this booking when it has lapsed).
        $this->releaseExpiredBookings($showtimeId, $now);

        $db = $this->bookings->db;
        $db->transBegin();
        try {
            $this->lockRow($db, 'showtimes', $showtimeId);
            $nowAfterLock = $this->normalizeNow($now);
            $this->releaseExpiredBookingsLocked($showtimeId, $nowAfterLock);

            $this->lockRow($db, 'bookings', $bookingId);
            $fresh = $db->table('bookings')->where('id', $bookingId)->get()->getRowArray();
            if ($fresh === null || (int) $fresh['user_id'] !== $userId) {
                $db->transRollback();

                return $fail('not_found', 'Booking tidak ditemukan.');
            }
            if ($fresh['status'] !== BookingModel::STATUS_PENDING) {
                $db->transRollback();

                return $fail('not_pending', 'Hanya booking berstatus Pending yang dapat dibatalkan.', $fresh);
            }

            $nowStr = $nowAfterLock->format('Y-m-d H:i:s');
            $this->lockRowsBy($db, 'booking_seats', 'booking_id', $bookingId);
            $db->table('booking_seats')
                ->where('booking_id', $bookingId)
                ->where('seat_status', BookingSeatModel::STATUS_RESERVED)
                ->update([
                    'seat_status' => BookingSeatModel::STATUS_RELEASED,
                    'updated_at'  => $nowStr,
                ]);
            $db->table('bookings')->where('id', $bookingId)->update([
                'status'     => BookingModel::STATUS_CANCELLED,
                'updated_at' => $nowStr,
            ]);
            $cancelled = $db->table('bookings')->where('id', $bookingId)->get()->getRowArray();
            $db->transCommit();

            return ['ok' => true, 'code' => 'ok', 'error' => '', 'booking' => $cancelled];
        } catch (\Throwable $e) {
            $db->transRollback();
            throw $e;
        }
    }

    /**
     * Why new reservations are impossible for this showtime right now,
     * or null when bookable. Movie/studio state only gates NEW bookings;
     * it never gates access to bookings that already exist.
     */
    private function bookabilityReason(array $showtime, ?array $studio, ?array $movie, DateTimeImmutable $now): ?string
    {
        if (! empty($showtime['deleted_at']) || ($showtime['status'] ?? '') !== 'scheduled') {
            return 'closed';
        }
        [$start] = ShowtimeModel::rangeForRow($showtime);
        if ($start <= $now) {
            // Reservations close the moment the screening starts.
            return 'closed';
        }
        if ($studio === null || ($studio['status'] ?? '') !== 'active') {
            return 'unavailable';
        }
        if ($movie === null || ! in_array((string) ($movie['status'] ?? ''), MovieModel::PUBLIC_STATUSES, true)) {
            return 'unavailable';
        }

        return null;
    }

    private function reasonMessage(string $reason): string
    {
        return $reason === 'closed'
            ? 'Jadwal ini sudah tidak dapat dipesan (tayangan sudah mulai, dibatalkan, atau berakhir).'
            : 'Jadwal ini sedang tidak dapat dipesan (film atau studio tidak aktif).';
    }

    private function uniqueBookingCode(DateTimeImmutable $now): string
    {
        $db = $this->bookings->db;
        for ($attempt = 0; $attempt < 10; $attempt++) {
            $code = 'BK-' . $now->format('YmdHis') . '-' . strtoupper(bin2hex(random_bytes(4)));
            if ($db->table('bookings')->where('booking_code', $code)->countAllResults() === 0) {
                return $code;
            }
        }

        return 'BK-' . $now->format('YmdHis') . '-' . strtoupper(bin2hex(random_bytes(8)));
    }

    /**
     * Lock one row inside the current transaction. Table names are
     * hardcoded by callers here, never client input. FOR UPDATE is
     * MySQL; SQLite serialises writers, so a plain read keeps the path.
     */
    private function lockRow(BaseConnection $db, string $table, int $id): void
    {
        $sql = $db->getPlatform() === 'MySQLi'
            ? "SELECT id FROM {$table} WHERE id = ? FOR UPDATE"
            : "SELECT id FROM {$table} WHERE id = ?";

        $db->query($sql, [$id]);
    }

    private function lockRowsBy(BaseConnection $db, string $table, string $column, int $value): void
    {
        $sql = $db->getPlatform() === 'MySQLi'
            ? "SELECT id FROM {$table} WHERE {$column} = ? ORDER BY id FOR UPDATE"
            : "SELECT id FROM {$table} WHERE {$column} = ? ORDER BY id";

        $db->query($sql, [$value]);
    }
}
