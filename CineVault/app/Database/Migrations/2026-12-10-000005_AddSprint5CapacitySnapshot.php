<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Sprint 5 (FR-08): frozen seat capacity per showtime.
 *
 * Occupancy needs the capacity that existed when the showtime was
 * scheduled, not the studio's current layout: a studio resized after
 * the screening must not rewrite its history (and could otherwise
 * push occupancy past 100%). New showtimes (and studio moves) store
 * the active seat count at save time; later resizes or price edits
 * leave the snapshot untouched.
 *
 * Backfill for pre-existing showtimes is an estimate, by necessity:
 * it uses the currently active seats of the showtime's studio, but
 * never less than the seats actually Sold on that showtime. Rows
 * created before this migration therefore approximate the original
 * layout with today's layout (bounded below by reality).
 */
class AddSprint5CapacitySnapshot extends Migration
{
    public function up(): void
    {
        $this->forge->addColumn('showtimes', [
            'capacity_snapshot' => [
                'type'       => 'INT',
                'constraint' => 11,
                'default'    => 0,
            ],
        ]);

        $showtimes = $this->db->table('showtimes')->select('id, studio_id')->get()->getResultArray();
        foreach ($showtimes as $showtime) {
            $active = $this->db->table('studio_seats')
                ->where('studio_id', (int) $showtime['studio_id'])
                ->where('is_active', 1)
                ->countAllResults();
            $sold = $this->db->table('booking_seats')
                ->where('showtime_id', (int) $showtime['id'])
                ->where('seat_status', 'Sold')
                ->countAllResults();

            $this->db->table('showtimes')->where('id', (int) $showtime['id'])->update([
                'capacity_snapshot' => max($active, $sold),
            ]);
        }
    }

    public function down(): void
    {
        if ($this->db->getPlatform() === 'SQLite3') {
            // CI4's SQLite table rebuild cannot drop a column while
            // child rows (bookings, booking_seats) reference showtimes.
            // Native DROP COLUMN (SQLite >= 3.35) with FK checks off
            // inside this migration transaction is equivalent and
            // keeps every other column/index untouched.
            $table = $this->db->prefixTable('showtimes');
            $this->db->query('PRAGMA foreign_keys = OFF');
            $this->db->query('ALTER TABLE ' . $table . ' DROP COLUMN capacity_snapshot');
            $this->db->query('PRAGMA foreign_keys = ON');

            return;
        }

        $this->forge->dropColumn('showtimes', 'capacity_snapshot');
    }
}
