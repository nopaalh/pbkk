<?php

namespace App\Services;

use App\Models\BookingModel;
use App\Models\BookingSeatModel;
use App\Models\ETicketModel;
use App\Models\PaymentLogModel;
use App\Models\PaymentModel;
use App\Models\ShowtimeModel;
use App\Models\UserModel;
use CodeIgniter\Database\BaseConnection;
use DateTimeImmutable;

/**
 * Sprint 4 (FR-05/06): ONE finalization path shared by customer sandbox
 * simulation, manual admin/manager verification, and the HMAC webhook.
 * Simulation only: no gateway, card data, or transfer-proof upload is
 * ever accepted.
 *
 * Lock order on every mutating path: showtimes, then bookings, then
 * booking_seats, then payments, then e_tickets. Expiry is swept in its
 * own committed transaction first (BookingService pattern), then the
 * decision repeats under the showtime lock with a fresh Jakarta time
 * and fresh status reads. Paid + Sold + one confirmed payment + one
 * ticket per seat commit atomically or not at all.
 *
 * Payment states: Pending (created from the UI, amount = the booking's
 * server-side total snapshot), Paid (confirmed exactly once), Review
 * (a confirmed payment that arrived after the booking expired/was
 * cancelled/already paid by another payment: recorded for humans,
 * never revenue, never tickets), Failed (reserved, unused in Sprint 4).
 */
class PaymentService
{
    public const STATUS_PENDING = PaymentModel::STATUS_PENDING;
    public const STATUS_PAID    = PaymentModel::STATUS_PAID;
    public const STATUS_REVIEW  = PaymentModel::STATUS_REVIEW;

    private BookingService $bookingService;
    private PaymentModel $payments;
    private PaymentLogModel $paymentLogs;
    private ETicketModel $tickets;

    public function __construct()
    {
        $this->bookingService = new BookingService();
        $this->payments       = new PaymentModel();
        $this->paymentLogs    = new PaymentLogModel();
        $this->tickets        = new ETicketModel();
    }

    /**
     * Webhook HMAC secret (env `cinevault.webhookSecret`, template in
     * .env.example). Empty means unconfigured: webhook handling fails
     * closed and never verifies anything.
     */
    public static function webhookSecret(): string
    {
        foreach ([$_ENV['cinevault.webhookSecret'] ?? null, $_SERVER['cinevault.webhookSecret'] ?? null] as $value) {
            if (is_string($value) && trim($value) !== '') {
                return trim($value);
            }
        }
        $value = getenv('cinevault.webhookSecret');

        return is_string($value) ? trim($value) : '';
    }

    /** Reduced, secret-free representation stored in payment_logs. */
    public static function canonicalPayload(mixed $decoded): string
    {
        $safe = self::safePayloadFields($decoded);

        return (string) json_encode($safe, JSON_UNESCAPED_SLASHES);
    }

    /** @return array{amount: ?int, gateway_event_id: ?string, payment_reference: ?string, status: ?string} */
    public static function safePayloadFields(mixed $decoded): array
    {
        $string = static function ($value): ?string {
            return is_string($value) && $value !== '' ? $value : null;
        };
        $amount = null;
        if (is_array($decoded)) {
            $raw = $decoded['amount'] ?? null;
            if (is_int($raw)) {
                $amount = $raw;
            } elseif (is_string($raw) && ctype_digit(ltrim($raw, '-'))) {
                $amount = (int) $raw;
            }
        }

        return [
            'amount'            => $amount,
            'gateway_event_id'  => is_array($decoded) ? $string($decoded['gateway_event_id'] ?? null) : null,
            'payment_reference' => is_array($decoded) ? $string($decoded['payment_reference'] ?? null) : null,
            'status'            => is_array($decoded) ? $string($decoded['status'] ?? null) : null,
        ];
    }

    /**
     * Create (or reuse) the Pending payment for the caller's own live
     * Pending booking. Amount always comes from the booking snapshot;
     * any client-sent amount is ignored. Method must be a PRD method.
     */
    public function createPendingPayment(int $userId, int $bookingId, string $method, ?DateTimeImmutable $now = null): array
    {
        $fail = static fn (string $code, string $message) => [
            'ok' => false, 'code' => $code, 'error' => $message, 'payment' => null,
        ];

        if (! in_array($method, PaymentModel::METHODS, true)) {
            return $fail('invalid_method', 'Metode pembayaran tidak valid.');
        }
        $existing = (new BookingModel())->find($bookingId);
        if ($existing === null || (int) $existing['user_id'] !== $userId) {
            return $fail('not_found', 'Booking tidak ditemukan.');
        }
        $showtimeId = (int) $existing['showtime_id'];
        $this->bookingService->releaseExpiredBookings($showtimeId, $now);

        $db = $this->payments->db;
        $db->transBegin();
        try {
            $this->lockRow($db, 'showtimes', $showtimeId);
            $nowAfterLock = $this->normalizeNow($now);
            $this->bookingService->releaseExpiredBookingsLocked($showtimeId, $nowAfterLock);

            $this->lockRow($db, 'bookings', $bookingId);
            $fresh = $db->table('bookings')->where('id', $bookingId)->get()->getRowArray();
            if ($fresh === null || (int) $fresh['user_id'] !== $userId) {
                $db->transRollback();

                return $fail('not_found', 'Booking tidak ditemukan.');
            }
            if ($fresh['status'] === BookingModel::STATUS_PAID) {
                $db->transRollback();

                return $fail('already_paid', 'Booking ini sudah terbayar.');
            }
            if ($fresh['status'] !== BookingModel::STATUS_PENDING
                || ($fresh['expired_at'] !== null && (string) $fresh['expired_at'] <= $nowAfterLock->format('Y-m-d H:i:s'))) {
                $db->transRollback();

                return $fail('not_pending', 'Pembayaran hanya dapat dibuat untuk booking Pending yang masih hidup.');
            }

            $amount = (int) $fresh['total_amount'];
            if ($amount <= 0) {
                $db->transRollback();

                return $fail('amount_invalid', 'Total booking tidak valid untuk pembayaran.');
            }

            $this->lockRowsBy($db, 'payments', 'booking_id', $bookingId);
            $pending = $this->payments->pendingForBooking($bookingId);
            if ($pending !== null) {
                $db->transCommit();

                return ['ok' => true, 'code' => 'existing', 'error' => '', 'payment' => $pending];
            }

            $paymentId = (int) $this->payments->insert([
                'booking_id'       => $bookingId,
                'payment_reference' => $this->uniqueReference($nowAfterLock),
                'payment_method'   => $method,
                'amount'           => $amount,
                'payment_status'   => self::STATUS_PENDING,
                'proof_file'       => null,
                'paid_at'          => null,
            ], true);
            $payment = $this->payments->find($paymentId);
            $db->transCommit();

            return ['ok' => true, 'code' => 'created', 'error' => '', 'payment' => $payment];
        } catch (\Throwable $e) {
            $db->transRollback();
            throw $e;
        }
    }

    /**
     * Shared confirmation path for sandbox simulation and manual
     * verification. $authorizeFreshShowtime, when given, runs inside
     * the transaction after the showtime lock with the fresh row
     * (manual manager scoping); returning false answers forbidden.
     */
    public function finalizePayment(int $paymentId, ?callable $authorizeFreshShowtime = null, ?DateTimeImmutable $now = null): array
    {
        $fail = static fn (string $code, string $message, ?array $payment = null) => [
            'ok' => false, 'code' => $code, 'error' => $message,
            'payment' => $payment, 'booking' => null, 'tickets' => [],
        ];

        $probe = $this->payments->find($paymentId);
        if ($probe === null) {
            return $fail('not_found', 'Pembayaran tidak ditemukan.');
        }
        $bookingProbe = (new BookingModel())->find((int) $probe['booking_id']);
        if ($bookingProbe === null) {
            return $fail('not_found', 'Booking pembayaran tidak ditemukan.');
        }
        $showtimeId = (int) $bookingProbe['showtime_id'];
        $bookingId  = (int) $probe['booking_id'];
        $this->bookingService->releaseExpiredBookings($showtimeId, $now);

        $db = $this->payments->db;
        $db->transBegin();
        try {
            $this->lockRow($db, 'showtimes', $showtimeId);
            $nowAfterLock = $this->normalizeNow($now);
            $this->bookingService->releaseExpiredBookingsLocked($showtimeId, $nowAfterLock);

            $freshShowtime = (new ShowtimeModel())->find($showtimeId);
            if ($freshShowtime === null) {
                $db->transRollback();

                return $fail('not_found', 'Jadwal tayang tidak ditemukan.');
            }
            if ($authorizeFreshShowtime !== null && ! $authorizeFreshShowtime($freshShowtime)) {
                $db->transRollback();

                return $fail('forbidden', 'Anda tidak berhak memverifikasi pembayaran jadwal ini.');
            }

            $result = $this->finalizeWithinTransaction($bookingId, $paymentId, $nowAfterLock);
            if ($result['code'] === 'amount_mismatch' || $result['code'] === 'conflict' || $result['code'] === 'not_pending_payment') {
                $db->transRollback();

                return $fail($result['code'], $result['error'], $result['payment']);
            }
            $db->transCommit();
            $result['ok'] = $result['code'] === 'paid' || $result['code'] === 'already_paid';

            return $result;
        } catch (\Throwable $e) {
            $db->transRollback();
            throw $e;
        }
    }

    /**
     * Valid-signature webhook processing (signature was verified by the
     * caller over the raw body). Returns the HTTP status to answer.
     * The gateway event id is claimed by inserting its payment_logs row
     * inside the same transaction as the outcome, so a replay can never
     * double-issue and a recorded outcome is never lost.
     *
     * @return array{http: int, code: string, error: string, payment: ?array}
     */
    public function processWebhookEvent(mixed $decoded, ?DateTimeImmutable $now = null): array
    {
        $nowAtEntry = $this->normalizeNow($now);
        $fields     = self::safePayloadFields($decoded);
        $canonical  = self::canonicalPayload($decoded);
        $payment    = $fields['payment_reference'] !== null
            ? $this->payments->findByReference($fields['payment_reference'])
            : null;
        $paymentId  = $payment !== null ? (int) $payment['id'] : null;
        $eventId    = $fields['gateway_event_id'];

        $recordAndReturn = function (int $http, string $code, string $error) use ($paymentId, $eventId, $canonical, $nowAtEntry, $payment) {
            // Recorded rejections consume the (valid) event id exactly
            // once, atomically with nothing else to roll back.
            $this->paymentLogs->record($paymentId, $eventId, $canonical, true, $nowAtEntry->format('Y-m-d H:i:s'));

            return ['http' => $http, 'code' => $code, 'error' => $error, 'payment' => $payment];
        };

        // Replay fast path: an already-processed valid event answers
        // 200 when the content is identical, 409 when it differs.
        if ($eventId !== null) {
            $existingLog = $this->paymentLogs->findByEventId($eventId);
            if ($existingLog !== null) {
                return $this->replayAnswer($existingLog, $canonical);
            }
        }

        if (! is_array($decoded)
            || $fields['payment_reference'] === null
            || $fields['gateway_event_id'] === null
            || $fields['status'] === null
            || $fields['amount'] === null) {
            try {
                return $recordAndReturn(400, 'invalid_payload', 'Payload webhook tidak lengkap atau tidak valid.');
            } catch (\Throwable $e) {
                if (UserModel::isUniqueViolation($e) && $eventId !== null) {
                    return $this->replayAnswer($this->paymentLogs->findByEventId($eventId), $canonical);
                }
                throw $e;
            }
        }

        if ($fields['status'] !== 'Paid') {
            try {
                return $recordAndReturn(400, 'status_rejected', 'Status pembayaran dari gateway bukan Paid.');
            } catch (\Throwable $e) {
                if (UserModel::isUniqueViolation($e)) {
                    return $this->replayAnswer($this->paymentLogs->findByEventId($eventId), $canonical);
                }
                throw $e;
            }
        }

        if ($fields['amount'] <= 0) {
            try {
                return $recordAndReturn(400, 'amount_invalid', 'Jumlah pembayaran harus positif.');
            } catch (\Throwable $e) {
                if (UserModel::isUniqueViolation($e)) {
                    return $this->replayAnswer($this->paymentLogs->findByEventId($eventId), $canonical);
                }
                throw $e;
            }
        }

        if ($payment === null) {
            try {
                return $recordAndReturn(404, 'unknown_reference', 'Referensi pembayaran tidak dikenal.');
            } catch (\Throwable $e) {
                if (UserModel::isUniqueViolation($e)) {
                    return $this->replayAnswer($this->paymentLogs->findByEventId($eventId), $canonical);
                }
                throw $e;
            }
        }

        if ($fields['amount'] !== (int) $payment['amount']) {
            try {
                return $recordAndReturn(400, 'amount_mismatch', 'Jumlah pembayaran tidak sama dengan tagihan.');
            } catch (\Throwable $e) {
                if (UserModel::isUniqueViolation($e)) {
                    return $this->replayAnswer($this->paymentLogs->findByEventId($eventId), $canonical);
                }
                throw $e;
            }
        }

        $bookingProbe = (new BookingModel())->find((int) $payment['booking_id']);
        if ($bookingProbe === null) {
            return ['http' => 404, 'code' => 'unknown_reference', 'error' => 'Booking pembayaran tidak ditemukan.', 'payment' => $payment];
        }
        $showtimeId = (int) $bookingProbe['showtime_id'];
        $bookingId  = (int) $payment['booking_id'];
        $this->bookingService->releaseExpiredBookings($showtimeId, $now);

        $db = $this->payments->db;
        $db->transBegin();
        try {
            $this->lockRow($db, 'showtimes', $showtimeId);
            $nowAfterLock = $this->normalizeNow($now);
            $this->bookingService->releaseExpiredBookingsLocked($showtimeId, $nowAfterLock);

            $result = $this->finalizeWithinTransaction($bookingId, $paymentId, $nowAfterLock, $fields['amount']);
            $nowStr = $nowAfterLock->format('Y-m-d H:i:s');

            // Claim the event inside this transaction, together with
            // the outcome decided above (transitions already applied
            // by finalizeWithinTransaction; nothing is committed yet).
            $this->paymentLogs->record($paymentId, $eventId, $canonical, true, $nowStr);
            $db->transCommit();

            return match ($result['code']) {
                'paid', 'already_paid' => ['http' => 200, 'code' => $result['code'], 'error' => '', 'payment' => $result['payment']],
                'review' => ['http' => 200, 'code' => 'review', 'error' => $result['error'], 'payment' => $result['payment']],
                'amount_mismatch' => ['http' => 400, 'code' => 'amount_mismatch', 'error' => $result['error'], 'payment' => $result['payment']],
                default => ['http' => 400, 'code' => $result['code'], 'error' => $result['error'], 'payment' => $result['payment']],
            };
        } catch (\Throwable $e) {
            $db->transRollback();
            if (UserModel::isUniqueViolation($e) && $eventId !== null) {
                // A concurrent delivery of the same event won the claim.
                $winner = $this->paymentLogs->findByEventId($eventId);

                return $this->replayAnswer($winner, $canonical);
            }
            throw $e;
        }
    }

    /**
     * Core decision + transitions. Caller holds the transaction and the
     * showtime lock (and has swept expiry). Locks booking, then its
     * seats, then the payment row, re-reads everything fresh, and only
     * then writes. Returns without committing; the caller decides
     * commit vs rollback (webhook commits recorded rejections too).
     *
     * @return array{ok: bool, code: string, error: string, payment: ?array, booking: ?array, tickets: array}
     */
    private function finalizeWithinTransaction(int $bookingId, int $paymentId, DateTimeImmutable $now, ?int $expectedAmount = null): array
    {
        $db     = $this->payments->db;
        $nowStr = $now->format('Y-m-d H:i:s');

        $this->lockRow($db, 'bookings', $bookingId);
        $booking = $db->table('bookings')->where('id', $bookingId)->get()->getRowArray();
        if ($booking === null) {
            return ['ok' => false, 'code' => 'not_found', 'error' => 'Booking tidak ditemukan.', 'payment' => null, 'booking' => null, 'tickets' => []];
        }

        $this->lockRowsBy($db, 'booking_seats', 'booking_id', $bookingId);
        $seats = (new BookingSeatModel())->forBooking($bookingId);

        $this->lockRow($db, 'payments', $paymentId);
        $payment = $db->table('payments')->where('id', $paymentId)->get()->getRowArray();
        if ($payment === null || (int) $payment['booking_id'] !== $bookingId) {
            return ['ok' => false, 'code' => 'not_found', 'error' => 'Pembayaran tidak ditemukan untuk booking ini.', 'payment' => $payment, 'booking' => $booking, 'tickets' => []];
        }

        if ($payment['payment_status'] === self::STATUS_PAID) {
            // This very payment already finalized the booking: answer
            // with the existing outcome, issue nothing again.
            return [
                'ok' => true, 'code' => 'already_paid', 'error' => '',
                'payment' => $payment, 'booking' => $booking,
                'tickets' => $this->existingTickets($seats),
            ];
        }
        if ($payment['payment_status'] !== self::STATUS_PENDING) {
            return [
                'ok' => false, 'code' => 'not_pending_payment', 'error' => 'Pembayaran ini sudah tercatat sebagai ' . $payment['payment_status'] . ' dan tidak dapat dikonfirmasi ulang.',
                'payment' => $payment, 'booking' => $booking, 'tickets' => [],
            ];
        }

        $amountToCheck = $expectedAmount ?? (int) $payment['amount'];
        if ($amountToCheck <= 0 || (int) $payment['amount'] <= 0
            || (int) $payment['amount'] !== (int) $booking['total_amount']
            || $amountToCheck !== (int) $booking['total_amount']) {
            return [
                'ok' => false, 'code' => 'amount_mismatch', 'error' => 'Jumlah pembayaran tidak sama dengan total booking.',
                'payment' => $payment, 'booking' => $booking, 'tickets' => [],
            ];
        }

        // A genuinely separate confirmed payment that arrives after the
        // booking already ended (or was paid by another payment) is
        // recorded for review only: no Paid, no tickets, seats untouched.
        $bookingEnded = $booking['status'] !== BookingModel::STATUS_PENDING
            || ($booking['expired_at'] !== null && (string) $booking['expired_at'] <= $nowStr);
        if ($bookingEnded) {
            $db->table('payments')->where('id', $paymentId)->update([
                'payment_status' => self::STATUS_REVIEW,
                'paid_at'        => $nowStr,
                'updated_at'     => $nowStr,
            ]);
            $payment['payment_status'] = self::STATUS_REVIEW;
            $payment['paid_at']        = $nowStr;

            $reason = $booking['status'] === BookingModel::STATUS_PAID
                ? 'Booking sudah terbayar melalui pembayaran lain.'
                : 'Booking sudah ' . strtolower((string) $booking['status']) . ' sebelum pembayaran diterima.';

            return [
                'ok' => false, 'code' => 'review', 'error' => $reason . ' Pembayaran dicatat untuk ditinjau; tiket tidak diterbitkan.',
                'payment' => $payment, 'booking' => $booking, 'tickets' => [],
            ];
        }

        foreach ($seats as $seat) {
            if ($seat['seat_status'] !== BookingSeatModel::STATUS_RESERVED) {
                return [
                    'ok' => false, 'code' => 'conflict', 'error' => 'Kursi booking ini sudah tidak lagi berstatus Reserved.',
                    'payment' => $payment, 'booking' => $booking, 'tickets' => [],
                ];
            }
        }

        // Atomic success: seats Sold, booking Paid, payment Paid, one
        // ticket per seat. Any failure rolls the whole transaction back.
        $db->table('booking_seats')->where('booking_id', $bookingId)
            ->where('seat_status', BookingSeatModel::STATUS_RESERVED)
            ->update(['seat_status' => BookingSeatModel::STATUS_SOLD, 'updated_at' => $nowStr]);
        $db->table('bookings')->where('id', $bookingId)->update([
            'status' => BookingModel::STATUS_PAID, 'updated_at' => $nowStr,
        ]);
        $db->table('payments')->where('id', $paymentId)->update([
            'payment_status' => self::STATUS_PAID, 'paid_at' => $nowStr, 'updated_at' => $nowStr,
        ]);

        $tickets = $this->issueTickets($booking, $seats, $nowStr);

        $payment['payment_status'] = self::STATUS_PAID;
        $payment['paid_at']        = $nowStr;
        $booking['status']         = BookingModel::STATUS_PAID;

        return ['ok' => true, 'code' => 'paid', 'error' => '', 'payment' => $payment, 'booking' => $booking, 'tickets' => $tickets];
    }

    /** @param array[] $seats fresh booking_seats rows of the booking */
    private function issueTickets(array $booking, array $seats, string $issuedAt): array
    {
        $tickets = [];
        foreach ($seats as $seat) {
            $ticketId = (int) $this->tickets->insert([
                'booking_seat_id' => (int) $seat['id'],
                'ticket_code'     => $this->uniqueTicketCode(),
                'seat_code'       => (string) $seat['seat_code'],
                'attendee_name'   => (string) ($booking['customer_name'] ?? ''),
                'attendee_email'  => (string) ($booking['customer_email'] ?? ''),
                'qr_token'        => bin2hex(random_bytes(32)),
                'status'          => ETicketModel::STATUS_VALID,
                'issued_at'       => $issuedAt,
            ], true);
            $tickets[] = $this->tickets->find($ticketId);
        }

        return $tickets;
    }

    private function existingTickets(array $seats): array
    {
        $tickets = [];
        foreach ($seats as $seat) {
            $ticket = $this->tickets->where('booking_seat_id', (int) $seat['id'])->first();
            if ($ticket !== null) {
                $tickets[] = $ticket;
            }
        }

        return $tickets;
    }

    private function replayAnswer(?array $existingLog, string $canonical): array
    {
        if ($existingLog !== null && (string) ($existingLog['payload'] ?? '') === $canonical) {
            return ['http' => 200, 'code' => 'replay', 'error' => '', 'payment' => null];
        }

        return ['http' => 409, 'code' => 'event_conflict', 'error' => 'Gateway event id sudah digunakan dengan isi yang berbeda.', 'payment' => null];
    }

    private function uniqueReference(DateTimeImmutable $now): string
    {
        $db = $this->payments->db;
        for ($attempt = 0; $attempt < 10; $attempt++) {
            $reference = 'PAY-' . $now->format('Ymd') . '-' . strtoupper(bin2hex(random_bytes(8)));
            if ($db->table('payments')->where('payment_reference', $reference)->countAllResults() === 0) {
                return $reference;
            }
        }

        return 'PAY-' . $now->format('Ymd') . '-' . strtoupper(bin2hex(random_bytes(12)));
    }

    private function uniqueTicketCode(): string
    {
        $db = $this->tickets->db;
        for ($attempt = 0; $attempt < 10; $attempt++) {
            $code = 'TCK-' . strtoupper(bin2hex(random_bytes(8)));
            if ($db->table('e_tickets')->where('ticket_code', $code)->countAllResults() === 0) {
                return $code;
            }
        }

        return 'TCK-' . strtoupper(bin2hex(random_bytes(12)));
    }

    private function normalizeNow(?DateTimeImmutable $now): DateTimeImmutable
    {
        return $now === null ? BookingService::jakartaNow() : $now->setTimezone(new \DateTimeZone(BookingService::TIMEZONE));
    }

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
