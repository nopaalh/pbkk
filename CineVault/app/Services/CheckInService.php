<?php

namespace App\Services;

use App\Models\BookingModel;
use App\Models\BookingSeatModel;
use App\Models\CheckInModel;
use App\Models\ETicketModel;
use App\Models\StudioUsherModel;
use CodeIgniter\Database\BaseConnection;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Sprint 4 (FR-07): usher check-in for an assigned studio only.
 *
 * Studio assignment is verified before the ticket status is ever
 * revealed: an unassigned usher only gets FORBIDDEN_STUDIO, whether
 * the ticket is Valid, Used, or anything else. The mutation locks the
 * e_tickets row, re-reads fresh state, re-checks assignment, requires
 * the parent booking to be Paid, then inserts the check-in and flips
 * Valid -> Used in one transaction. A second scan therefore always
 * sees Used and answers ALREADY_USED. No time window in Sprint 4.
 */
class CheckInService
{
    public const CODE_INVALID          = 'INVALID_CODE';
    public const CODE_FORBIDDEN_STUDIO = 'FORBIDDEN_STUDIO';
    public const CODE_ALREADY_USED     = 'ALREADY_USED';
    public const CODE_CANCELLED        = 'TICKET_CANCELLED';
    public const CODE_NOT_PAID         = 'BOOKING_NOT_PAID';

    /**
     * @return array{ok: bool, code: string, error: string, ticket: ?array, check_in: ?array}
     */
    public function scan(int $usherId, string $codeInput, ?DateTimeImmutable $now = null): array
    {
        $fail = static fn (string $code, string $message, ?array $ticket = null) => [
            'ok' => false, 'code' => $code, 'error' => $message, 'ticket' => $ticket, 'check_in' => null,
        ];

        $codeInput = trim($codeInput);
        if ($codeInput === '') {
            return $fail(self::CODE_INVALID, 'Kode tiket atau token QR kosong.');
        }

        $tickets = new ETicketModel();
        $ticket  = $tickets->findByTicketCode($codeInput) ?? $tickets->findByQrToken($codeInput);
        if ($ticket === null) {
            return $fail(self::CODE_INVALID, 'Kode tiket atau token QR tidak ditemukan.');
        }

        $context = $this->ticketContext($ticket);
        if ($context === null) {
            return $fail(self::CODE_INVALID, 'Kode tiket atau token QR tidak ditemukan.');
        }
        [$ticket, $booking, $showtime] = $context;

        $assignment = new StudioUsherModel();
        if (! $assignment->isUsherAssigned($usherId, (int) $showtime['studio_id'])) {
            return $fail(self::CODE_FORBIDDEN_STUDIO, 'Anda tidak ditugaskan pada studio tiket ini.');
        }

        $db = $tickets->db;
        $db->transBegin();
        try {
            $this->lockRow($db, 'e_tickets', (int) $ticket['id']);

            $freshTicketRow = $db->table('e_tickets')->where('id', $ticket['id'])->get()->getRowArray();
            if ($freshTicketRow === null) {
                $db->transRollback();

                return $fail(self::CODE_INVALID, 'Kode tiket atau token QR tidak ditemukan.');
            }
            $freshContext = $this->ticketContext($freshTicketRow);
            if ($freshContext === null) {
                $db->transRollback();

                return $fail(self::CODE_INVALID, 'Kode tiket atau token QR tidak ditemukan.');
            }
            [$freshTicket, $freshBooking, $freshShowtime] = $freshContext;

            // Re-verify assignment under the lock, still before any
            // status is revealed by the answer.
            if (! $assignment->isUsherAssigned($usherId, (int) $freshShowtime['studio_id'])) {
                $db->transRollback();

                return $fail(self::CODE_FORBIDDEN_STUDIO, 'Anda tidak ditugaskan pada studio tiket ini.');
            }
            if ($freshTicket['status'] === ETicketModel::STATUS_USED) {
                $db->transRollback();

                return $fail(self::CODE_ALREADY_USED, 'ALREADY_USED: tiket ini sudah pernah discan.', $freshTicket);
            }
            if ($freshTicket['status'] === ETicketModel::STATUS_CANCELLED) {
                $db->transRollback();

                return $fail(self::CODE_CANCELLED, 'Tiket ini sudah dibatalkan.', $freshTicket);
            }
            if ($freshTicket['status'] !== ETicketModel::STATUS_VALID) {
                $db->transRollback();

                return $fail(self::CODE_INVALID, 'Status tiket tidak dapat discan.', $freshTicket);
            }
            if ($freshBooking['status'] !== BookingModel::STATUS_PAID) {
                $db->transRollback();

                return $fail(self::CODE_NOT_PAID, 'Booking tiket ini belum Paid.', $freshTicket);
            }

            $nowStr = ($now ?? new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))
                ->setTimezone(new DateTimeZone('Asia/Jakarta'))
                ->format('Y-m-d H:i:s');

            $checkInId = (int) (new CheckInModel())->insert([
                'e_ticket_id'   => (int) $freshTicket['id'],
                'usher_id'      => $usherId,
                'checkin_time'  => $nowStr,
                'status'        => CheckInModel::STATUS_CHECKED_IN,
            ], true);
            $db->table('e_tickets')->where('id', $freshTicket['id'])->update([
                'status' => ETicketModel::STATUS_USED, 'updated_at' => $nowStr,
            ]);

            $checkIn = (new CheckInModel())->find($checkInId);
            $used    = $db->table('e_tickets')->where('id', $freshTicket['id'])->get()->getRowArray();
            $db->transCommit();

            return ['ok' => true, 'code' => 'checked_in', 'error' => '', 'ticket' => $used, 'check_in' => $checkIn];
        } catch (\Throwable $e) {
            $db->transRollback();
            throw $e;
        }
    }

    /**
     * Resolve ticket -> booking seat -> booking + showtime (for the
     * studio assignment check). Null when any link is missing.
     *
     * @return ?array{0: array, 1: array, 2: array} [ticket, booking, showtime]
     */
    private function ticketContext(array $ticket): ?array
    {
        $seat = (new BookingSeatModel())->find((int) $ticket['booking_seat_id']);
        if ($seat === null) {
            return null;
        }
        $booking = (new BookingModel())->find((int) $seat['booking_id']);
        $showtime = $booking === null ? null : (new \App\Models\ShowtimeModel())->find((int) $seat['showtime_id']);
        if ($booking === null || $showtime === null) {
            return null;
        }

        return [$ticket, $booking, $showtime];
    }

    private function lockRow(BaseConnection $db, string $table, int $id): void
    {
        $sql = $db->getPlatform() === 'MySQLi'
            ? "SELECT id FROM {$table} WHERE id = ? FOR UPDATE"
            : "SELECT id FROM {$table} WHERE id = ?";

        $db->query($sql, [$id]);
    }
}
