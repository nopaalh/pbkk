<?php

namespace App\Models;

use CodeIgniter\Model;

class BookingModel extends Model
{
    protected $table            = 'bookings';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $allowedFields    = ['booking_code', 'user_id', 'showtime_id', 'subtotal', 'convenience_fee', 'discount', 'total_amount', 'status', 'expired_at', 'customer_name', 'customer_email', 'customer_phone'];
    protected $useTimestamps    = true;
    protected $skipValidation = true;

    public const STATUS_PENDING   = 'Pending';
    public const STATUS_PAID      = 'Paid';
    public const STATUS_EXPIRED   = 'Expired';
    public const STATUS_CANCELLED = 'Cancelled';
    public const STATUSES         = [self::STATUS_PENDING, self::STATUS_PAID, self::STATUS_EXPIRED, self::STATUS_CANCELLED];

    /**
     * One customer's booking history, newest first. Joins are LEFT and
     * unfiltered on purpose: an archived movie, an inactive studio, or a
     * later-cancelled showtime must never hide a booking the customer
     * already made (its deadline/cancel path must stay reachable).
     */
    public function forUser(int $userId): array
    {
        return $this->select('bookings.*, showtimes.show_date AS show_date, showtimes.start_time AS start_time, showtimes.end_time AS end_time, showtimes.base_price AS base_price, movies.title AS movie_title, studios.studio_name AS studio_name, studios.branch_name AS branch_name')
            ->join('showtimes', 'showtimes.id = bookings.showtime_id', 'left')
            ->join('movies', 'movies.id = showtimes.movie_id', 'left')
            ->join('studios', 'studios.id = showtimes.studio_id', 'left')
            ->where('bookings.user_id', $userId)
            ->orderBy('bookings.created_at', 'DESC')
            ->orderBy('bookings.id', 'DESC')
            ->findAll();
    }
}
