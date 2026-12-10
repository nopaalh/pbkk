<?php

namespace App\Database\Seeds;

use App\Models\ShowtimeModel;
use App\Models\StudioSeatModel;
use CodeIgniter\Database\Seeder;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Sprint 3 demo prerequisite (run after CineVaultSeeder):
 *   php spark db:seed CineVaultSprint3DemoSeeder
 *
 * Idempotently ensures one bookable demo movie + one upcoming showtime
 * in Studio 1, without overwriting active data: existing rows matched
 * by slug / movie+studio are reused, and a new showtime is only added
 * at a free slot tomorrow 19:00 Asia/Jakarta (skipped when occupied).
 * Kept separate from CineVaultSeeder so Sprint 1/2 demo counts stay
 * unchanged; the Sprint 3 test suite verifies it by seeding twice.
 */
class CineVaultSprint3DemoSeeder extends Seeder
{
    public function run(): void
    {
        $tz    = new DateTimeZone('Asia/Jakarta');
        $now   = new DateTimeImmutable('now', $tz);
        $stamp = $now->format('Y-m-d H:i:s');

        $manager = $this->db->table('users')
            ->join('roles', 'roles.id = users.role_id')
            ->where('roles.role_name', 'cinema_manager')
            ->where('users.email', 'manager@cinevault.id')
            ->get()->getRowArray();
        $genre = $this->db->table('genres')->where('slug', 'drama')->get()->getRowArray()
            ?? $this->db->table('genres')->orderBy('id', 'ASC')->get()->getRowArray();
        $studio = $this->db->table('studios')->where('studio_name', 'Studio 1')->get()->getRowArray();
        if ($manager === null || $genre === null || $studio === null) {
            throw new \RuntimeException('Jalankan CineVaultSeeder dulu, lalu CineVaultSprint3DemoSeeder.');
        }
        $managerId = (int) $manager['id'];
        $studioId  = (int) $studio['id'];

        // Seats for the demo studio (existing IDs preserved).
        (new StudioSeatModel())->syncLayout(
            $studioId,
            (int) ($studio['rows_count'] ?? 6),
            (int) ($studio['cols_count'] ?? 8)
        );
        // Sprint 5: snapshot frozen at scheduling time (this seeder
        // writes showtimes through the query builder, bypassing the
        // model's beforeInsert callback, so set it explicitly).
        $capacitySnapshot = (new ShowtimeModel())->activeSeatCount($studioId);

        $movie = $this->db->table('movies')->where('slug', 'demo-film-sprint3')->get()->getRowArray();
        if ($movie === null) {
            $this->db->table('movies')->insert([
                'manager_id'       => $managerId,
                'genre_id'         => (int) $genre['id'],
                'title'            => 'Film Demo Sprint 3',
                'slug'             => 'demo-film-sprint3',
                'synopsis'         => 'Film demo untuk alur peta kursi dan reservasi Sprint 3.',
                'duration_minutes' => 120,
                'age_rating'       => '13+',
                'director'         => 'Demo',
                'poster'           => null,
                'release_date'     => $now->format('Y-m-d'),
                'status'           => 'now_showing',
                'created_at'       => $stamp,
                'updated_at'       => $stamp,
            ]);
            $movieId = (int) $this->db->insertID();
        } else {
            $movieId = (int) $movie['id'];
        }

        // Reuse any upcoming scheduled showtime of this movie in Studio 1.
        $today = $now->format('Y-m-d');
        $existing = $this->db->table('showtimes')
            ->where('movie_id', $movieId)
            ->where('studio_id', $studioId)
            ->where('status', 'scheduled')
            ->where('deleted_at', null)
            ->where('show_date >=', $today)
            ->orderBy('show_date', 'ASC')
            ->orderBy('start_time', 'ASC')
            ->get()->getRowArray();
        if ($existing !== null) {
            [$start] = ShowtimeModel::rangeForRow($existing);
            if ($start > $now) {
                if (empty($existing['capacity_snapshot'])) {
                    $this->db->table('showtimes')->where('id', (int) $existing['id'])
                        ->update(['capacity_snapshot' => $capacitySnapshot]);
                }

                return; // already bookable; do not touch active data
            }
        }

        $startDt    = $now->modify('+1 day')->setTime(19, 0, 0);
        $duration   = 120;
        $endDt      = ShowtimeModel::endDateTime($startDt, $duration);
        $showtimes  = new ShowtimeModel();
        if ($showtimes->conflictsWith($studioId, $startDt, $endDt, $existing['id'] ?? null)) {
            return; // slot is taken by active data; leave it untouched
        }

        // A past showtime of this demo (same slot yesterday) is stale
        // history, not active data; the new row is the bookable demo.
        $this->db->table('showtimes')->insert([
            'movie_id'            => $movieId,
            'studio_id'           => $studioId,
            'manager_id'          => $managerId,
            'show_date'           => $startDt->format('Y-m-d'),
            'start_time'          => $startDt->format('H:i:s'),
            'end_time'            => $endDt->format('H:i:s'),
            'base_price'          => 45000,
            'capacity_snapshot'   => $capacitySnapshot,
            'max_seats_per_order' => 6,
            'status'              => 'scheduled',
            'created_at'          => $stamp,
            'updated_at'          => $stamp,
        ]);
    }
}
