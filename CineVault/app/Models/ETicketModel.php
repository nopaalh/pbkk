<?php

namespace App\Models;

use CodeIgniter\Model;

class ETicketModel extends Model
{
    protected $table            = 'e_tickets';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $allowedFields    = ['booking_seat_id', 'ticket_code', 'seat_code', 'attendee_name', 'attendee_email', 'qr_token', 'status', 'issued_at'];
    protected $useTimestamps    = true;
    protected $skipValidation = true;

    public const STATUS_VALID     = 'Valid';
    public const STATUS_USED      = 'Used';
    public const STATUS_CANCELLED = 'Cancelled';
    public const STATUSES         = [self::STATUS_VALID, self::STATUS_USED, self::STATUS_CANCELLED];

    /** Ticket by its human code, or null. */
    public function findByTicketCode(string $ticketCode): ?array
    {
        return $this->where('ticket_code', $ticketCode)->first();
    }

    /** Ticket by its 64-hex QR token, or null. */
    public function findByQrToken(string $qrToken): ?array
    {
        return $this->where('qr_token', $qrToken)->first();
    }

    /**
     * Tickets owned by one customer (through their bookings), newest
     * first, with booking/showtime/movie/studio context for display.
     * Joins are LEFT so history survives archival like Sprint 3.
     */
    public function forUser(int $userId): array
    {
        return $this->select('e_tickets.*, bookings.booking_code AS booking_code, showtimes.show_date AS show_date, showtimes.start_time AS start_time, movies.title AS movie_title, studios.studio_name AS studio_name, studios.branch_name AS branch_name')
            ->join('booking_seats', 'booking_seats.id = e_tickets.booking_seat_id', 'left')
            ->join('bookings', 'bookings.id = booking_seats.booking_id', 'left')
            ->join('showtimes', 'showtimes.id = booking_seats.showtime_id', 'left')
            ->join('movies', 'movies.id = showtimes.movie_id', 'left')
            ->join('studios', 'studios.id = showtimes.studio_id', 'left')
            ->where('bookings.user_id', $userId)
            ->orderBy('e_tickets.issued_at', 'DESC')
            ->orderBy('e_tickets.id', 'DESC')
            ->findAll();
    }

    /**
     * One owned ticket by code with everything the detail/PDF pages
     * print, or null when it does not exist or belongs to someone else
     * (callers answer 404 either way, never leaking ownership).
     */
    public function findOwnedByCode(string $ticketCode, int $userId): ?array
    {
        $row = $this->select('e_tickets.*, booking_seats.booking_id AS booking_id, bookings.booking_code AS booking_code, bookings.status AS booking_status, showtimes.show_date AS show_date, showtimes.start_time AS start_time, showtimes.end_time AS end_time, movies.title AS movie_title, studios.studio_name AS studio_name, studios.branch_name AS branch_name')
            ->join('booking_seats', 'booking_seats.id = e_tickets.booking_seat_id', 'left')
            ->join('bookings', 'bookings.id = booking_seats.booking_id', 'left')
            ->join('showtimes', 'showtimes.id = booking_seats.showtime_id', 'left')
            ->join('movies', 'movies.id = showtimes.movie_id', 'left')
            ->join('studios', 'studios.id = showtimes.studio_id', 'left')
            ->where('e_tickets.ticket_code', $ticketCode)
            ->where('bookings.user_id', $userId)
            ->first();

        return $row === null ? null : $row;
    }
}
