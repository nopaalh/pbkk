<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Sprint 3: indexes for the two hot booking queries — held/sold seats
 * of one showtime (seat map, double-booking check) and expiring
 * Pending bookings (releaseExpiredBookings sweep). No unique index on
 * booking_seats(showtime_id, studio_seat_id): Released rows stay as
 * history after a seat is rebooked. Indexes only, reversible.
 */
class AddSprint3BookingIndexes extends Migration
{
    public function up(): void
    {
        $this->forge->addKey(['showtime_id', 'seat_status'], false, false, 'idx_booking_seats_showtime_status');
        $this->forge->processIndexes('booking_seats');

        $this->forge->addKey(['status', 'expired_at'], false, false, 'idx_bookings_status_expired');
        $this->forge->processIndexes('bookings');
    }

    public function down(): void
    {
        // On MySQL the composite index may be the one backing the
        // showtime_id foreign key, so it cannot be dropped until a
        // replacement single-column index on showtime_id exists (same
        // pattern as the Sprint 2 rollback fix). The replacement is
        // kept after rollback; harmless next to the composite on re-up.
        $hasReplacement = false;
        foreach ($this->db->getIndexData('booking_seats') as $name => $index) {
            $indexName = (string) ($index->name ?? $name);
            if (str_ends_with($indexName, 'idx_booking_seats_showtime_id')) {
                $hasReplacement = true;
                break;
            }
        }
        if (! $hasReplacement) {
            $this->forge->addKey(['showtime_id'], false, false, 'idx_booking_seats_showtime_id');
            $this->forge->processIndexes('booking_seats');
        }

        // Index names were created verbatim (no DB prefix), so do not
        // let forge prepend the connection prefix in dropKey().
        $this->forge->dropKey('booking_seats', 'idx_booking_seats_showtime_status', false);
        $this->forge->dropKey('bookings', 'idx_bookings_status_expired', false);
    }
}
