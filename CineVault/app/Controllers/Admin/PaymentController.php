<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Models\BookingModel;
use App\Models\MovieModel;
use App\Models\PaymentModel;
use App\Models\ShowtimeModel;
use App\Models\StudioModel;
use App\Services\PaymentService;
use CodeIgniter\Exceptions\PageNotFoundException;

/**
 * Sprint 4 manual verification queue (FR-05). Admin is global; a
 * cinema_manager only sees/verifies payments of showtimes they own
 * (showtime, studio, and movie ownership, the Sprint 2 rule), others
 * answer 404. Verification itself is the shared PaymentService path:
 * same amount check, same 15-minute deadline, same atomic tickets.
 */
class PaymentController extends BaseController
{
    use ActorTrait;

    protected $helpers = ['form'];

    public function index(): string
    {
        $payments = new PaymentModel();
        $builder  = $payments
            ->select('payments.*, bookings.booking_code AS booking_code, bookings.customer_name AS customer_name, movies.title AS movie_title, showtimes.show_date AS show_date, showtimes.start_time AS start_time, studios.studio_name AS studio_name')
            ->join('bookings', 'bookings.id = payments.booking_id', 'left')
            ->join('showtimes', 'showtimes.id = bookings.showtime_id', 'left')
            ->join('movies', 'movies.id = showtimes.movie_id', 'left')
            ->join('studios', 'studios.id = showtimes.studio_id', 'left');
        if (! $this->isAdminActor()) {
            $builder->where('showtimes.manager_id', $this->actorId());
        }

        $pending = (clone $builder)->where('payments.payment_status', PaymentModel::STATUS_PENDING)
            ->orderBy('payments.created_at', 'ASC')->findAll();
        $review = (clone $builder)->where('payments.payment_status', PaymentModel::STATUS_REVIEW)
            ->orderBy('payments.created_at', 'DESC')->findAll();

        return view('admin/payments/index', [
            'title'   => 'Verifikasi Pembayaran',
            'pending' => $pending,
            'review'  => $review,
            'methods' => PaymentModel::METHODS,
        ]);
    }

    public function verify(int $id)
    {
        $payment = (new PaymentModel())->find($id);
        $booking = $payment === null ? null : (new BookingModel())->find((int) $payment['booking_id']);
        $showtime = $booking === null ? null : (new ShowtimeModel())->find((int) $booking['showtime_id']);
        if ($payment === null || $booking === null || $showtime === null
            || (! $this->isAdminActor() && ! $this->ownsShowtime($showtime))) {
            throw PageNotFoundException::forPageNotFound('Pembayaran tidak ditemukan.');
        }

        $actorId = $this->actorId();
        $isAdmin = $this->isAdminActor();
        $owns = function (array $freshShowtime) use ($actorId, $isAdmin): bool {
            if ($isAdmin) {
                return true;
            }
            $studio = (new StudioModel())->find((int) $freshShowtime['studio_id']);
            $movie  = (new MovieModel())->find((int) $freshShowtime['movie_id']);

            return $studio !== null && $movie !== null
                && (int) $freshShowtime['manager_id'] === $actorId
                && (int) $studio['manager_id'] === $actorId
                && (int) $movie['manager_id'] === $actorId;
        };

        $result = (new PaymentService())->finalizePayment($id, $owns);
        if ($result['code'] === 'not_found' || $result['code'] === 'forbidden') {
            throw PageNotFoundException::forPageNotFound('Pembayaran tidak ditemukan.');
        }
        if (! $result['ok']) {
            return redirect()->route('admin_payments')->with('error', $result['error']);
        }

        $this->logActivity('payment_verified_manual', 'Verified payment ' . $payment['payment_reference']);

        return redirect()->route('admin_payments')->with(
            'success',
            'Pembayaran ' . $payment['payment_reference'] . ' terverifikasi. '
            . count($result['tickets']) . ' e-tiket diterbitkan.'
        );
    }

    private function ownsShowtime(array $showtime): bool
    {
        $actorId = $this->actorId();
        if ((int) $showtime['manager_id'] !== $actorId) {
            return false;
        }
        $studio = (new StudioModel())->find((int) $showtime['studio_id']);
        $movie  = (new MovieModel())->find((int) $showtime['movie_id']);

        return $studio !== null && $movie !== null
            && (int) $studio['manager_id'] === $actorId
            && (int) $movie['manager_id'] === $actorId;
    }
}
