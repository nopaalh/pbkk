<?php

namespace App\Controllers;

use App\Models\BookingModel;
use App\Models\BookingSeatModel;
use App\Models\PaymentModel;
use App\Models\StudioModel;
use App\Models\StudioUsherModel;
use App\Services\BookingService;
use App\Services\ReportService;
use InvalidArgumentException;

/** Role landing pages for Sprint 1. Full dashboards arrive in later sprints. */
class DashboardController extends BaseController
{
    public function customer(): string
    {
        $userId  = (int) session('user_id');
        $service = new BookingService();
        // Deadline display must be truthful: release lapsed holds first.
        $service->releaseExpiredBookingsForUser($userId);

        $bookings = (new BookingModel())->forUser($userId);
        $seatModel = new BookingSeatModel();
        $paymentModel = new PaymentModel();
        foreach ($bookings as &$booking) {
            $booking['seats'] = $seatModel->forBooking((int) $booking['id']);
            // Open payment first (the one the customer can still act
            // on), otherwise the newest payment for the record.
            $booking['payment'] = $paymentModel->pendingForBooking((int) $booking['id'])
                ?? $paymentModel->latestForBooking((int) $booking['id']);
        }
        unset($booking);

        return view('dashboard/customer', [
            'title'    => 'Dashboard Pelanggan',
            'bookings' => $bookings,
            'methods'  => PaymentModel::METHODS,
            'now'      => BookingService::jakartaNow()->format('Y-m-d H:i:s'),
        ]);
    }

    public function admin()
    {
        $roleName = (string) session('role_name');
        $userId   = (int) session('user_id');
        $studios  = (new StudioModel())->forActor($userId, $roleName);

        try {
            $report = (new ReportService())->report(
                $userId,
                $roleName,
                $this->request->getGet('from'),
                $this->request->getGet('to')
            );
        } catch (InvalidArgumentException $e) {
            return redirect()->route('admin_dashboard')->with('error', $e->getMessage());
        }

        return view('dashboard/admin', [
            'title'        => 'Dashboard Admin',
            'studioCount'  => count($studios),
            'isAdmin'      => $roleName === 'admin',
            'report'       => $report,
        ]);
    }

    public function usher(): string
    {
        $studioIds = (new StudioUsherModel())->studioIdsForUsher((int) session('user_id'));

        return view('dashboard/usher', [
            'title'          => 'Check-In Studio',
            'assignedCount'  => count($studioIds),
        ]);
    }
}
