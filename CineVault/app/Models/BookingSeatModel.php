<?php

namespace App\Models;

use CodeIgniter\Model;

class BookingSeatModel extends Model
{
    protected $table            = 'booking_seats';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $allowedFields    = ['booking_id', 'showtime_id', 'studio_seat_id', 'seat_code', 'seat_tier', 'unit_price', 'seat_status'];
    protected $useTimestamps    = true;
    protected $skipValidation = true;

    public const STATUS_RESERVED = 'Reserved';
    public const STATUS_SOLD     = 'Sold';
    public const STATUS_RELEASED = 'Released';
    public const SEAT_STATUSES   = [self::STATUS_RESERVED, self::STATUS_SOLD, self::STATUS_RELEASED];

    /** Seat rows of one booking in insertion (layout) order. */
    public function forBooking(int $bookingId): array
    {
        return $this->where('booking_id', $bookingId)
            ->orderBy('id', 'ASC')
            ->findAll();
    }
}
