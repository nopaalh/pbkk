<?php

namespace App\Controllers;

use App\Models\ActivityLogModel;
use App\Services\BookingService;
use CodeIgniter\Exceptions\PageNotFoundException;

/**
 * Sprint 3 customer booking flow (FR-04). The seat map is public for
 * bookable showtimes and carries no customer data; reserving and
 * cancelling are customer-only routes (auth + role:customer, CSRF on
 * POST). All money and seat decisions are made by BookingService on
 * the server; posted price fields are never read here.
 */
class BookingController extends BaseController
{
    protected $helpers = ['form'];

    public function seatMap(int $id): string
    {
        $data = (new BookingService())->seatMap($id);
        if ($data === null || ! $data['bookable']) {
            throw PageNotFoundException::forPageNotFound('Jadwal tayang tidak ditemukan atau sudah tidak dapat dipesan.');
        }

        return view('booking/seatmap', $data + [
            'title' => 'Pilih Kursi',
            'role'  => (string) (session('role_name') ?? ''),
        ]);
    }

    public function reserve()
    {
        $showtimeId = (int) ($this->request->getPost('showtime_id') ?? 0);
        $userId     = (int) session('user_id');

        $result = (new BookingService())->reserve($userId, $showtimeId, $this->requestedSeatIds());
        if (! $result['ok']) {
            if ($result['code'] === 'not_found') {
                throw PageNotFoundException::forPageNotFound('Jadwal tayang tidak ditemukan.');
            }

            return redirect()->back()->withInput()
                ->with('error', $result['error']);
        }

        $booking = $result['booking'];
        (new ActivityLogModel())->record(
            $userId,
            'booking_created',
            'Created booking ' . $booking['booking_code'],
            $this->request->getIPAddress()
        );

        return redirect()->route('customer_dashboard')->with(
            'success',
            'Kursi berhasil direservasi. Kode booking ' . $booking['booking_code']
            . '. Selesaikan pembayaran sebelum ' . $booking['expired_at'] . '.'
        );
    }

    public function cancel(int $id)
    {
        $userId = (int) session('user_id');
        $result = (new BookingService())->cancel($userId, $id);
        if (! $result['ok']) {
            if ($result['code'] === 'not_found') {
                throw PageNotFoundException::forPageNotFound('Booking tidak ditemukan.');
            }

            return redirect()->route('customer_dashboard')->with('error', $result['error']);
        }

        (new ActivityLogModel())->record(
            $userId,
            'booking_cancelled',
            'Cancelled booking ' . ($result['booking']['booking_code'] ?? $id),
            $this->request->getIPAddress()
        );

        return redirect()->route('customer_dashboard')
            ->with('success', 'Booking berhasil dibatalkan dan kursinya sudah bebas lagi.');
    }

    /**
     * Normalise the posted seat selection. Accepts seats[] checkboxes
     * or a comma-separated seat_ids field; validation (duplicates,
     * quota, ownership of studio) is BookingService's job.
     */
    private function requestedSeatIds(): array
    {
        $raw = $this->request->getPost('seats');
        if ($raw === null) {
            $raw = $this->request->getPost('seat_ids');
        }
        if (is_string($raw)) {
            $raw = $raw === '' ? [] : explode(',', $raw);
        }

        return is_array($raw) ? $raw : [];
    }
}
