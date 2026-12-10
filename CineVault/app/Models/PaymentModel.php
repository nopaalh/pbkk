<?php

namespace App\Models;

use CodeIgniter\Model;

class PaymentModel extends Model
{
    protected $table            = 'payments';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $allowedFields    = ['booking_id', 'payment_reference', 'payment_method', 'amount', 'payment_status', 'proof_file', 'paid_at'];
    protected $useTimestamps    = true;
    protected $skipValidation = true;

    public const STATUS_PENDING = 'Pending';
    public const STATUS_PAID    = 'Paid';
    public const STATUS_FAILED  = 'Failed';
    /** A confirmed payment that arrived too late / for an already-paid
     *  booking: money recorded for manual review, never revenue. */
    public const STATUS_REVIEW  = 'Review';
    public const STATUSES       = [self::STATUS_PENDING, self::STATUS_PAID, self::STATUS_FAILED, self::STATUS_REVIEW];

    /** The five PRD methods. Sprint 4 is simulation only: no gateway,
     *  no card data, and no transfer-proof upload ever reach the server. */
    public const METHODS = ['QRIS', 'BCA VA', 'GoPay', 'OVO', 'Kartu Kredit'];

    public function findByReference(string $reference): ?array
    {
        return $this->where('payment_reference', $reference)->first();
    }

    /** The open (Pending) payment of a booking, if one exists. */
    public function pendingForBooking(int $bookingId): ?array
    {
        return $this->where('booking_id', $bookingId)
            ->where('payment_status', self::STATUS_PENDING)
            ->orderBy('id', 'ASC')
            ->first();
    }

    /** Newest payment of a booking (any status), for history display. */
    public function latestForBooking(int $bookingId): ?array
    {
        return $this->where('booking_id', $bookingId)
            ->orderBy('id', 'DESC')
            ->first();
    }
}
