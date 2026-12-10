<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Models\MovieModel;
use App\Models\ShowtimeModel;
use App\Models\StudioModel;
use App\Services\BookingService;
use Config\Database;
use DateTimeImmutable;

/**
 * Showtime CRUD (FR-03). The server computes end_time from the movie
 * duration plus a 15-minute cleaning gap, derives the owner from the
 * studio, and requires movie and studio to share that owner.
 *
 * Conflict checks compare real datetimes (show_date + start/end), so a
 * showtime running past midnight blocks early shows the next day and
 * vice versa; starting exactly when a previous show ends is allowed.
 * Check-and-save runs in one transaction holding a lock on the studio
 * row (SELECT ... FOR UPDATE on MySQL) — when an edit moves studios,
 * both studio rows are locked in ascending id order.
 */
class ShowtimeController extends BaseController
{
    use ActorTrait;

    protected $helpers = ['form'];

    private ShowtimeModel $showtimes;

    public function __construct()
    {
        $this->showtimes = new ShowtimeModel();
    }

    public function index(): string
    {
        return view('admin/showtimes/index', [
            'title'     => 'Jadwal Tayang',
            'showtimes' => $this->showtimes->forActor($this->actorId(), $this->actorRole()),
        ]);
    }

    public function create(): string
    {
        return view('admin/showtimes/form', $this->formData(null, 'Tambah Jadwal Tayang'));
    }

    public function store()
    {
        return $this->save(null);
    }

    public function edit(int $id): string
    {
        $showtime = $this->findOwnedOr404($id);

        return view('admin/showtimes/form', $this->formData($showtime, 'Ubah Jadwal Tayang'));
    }

    public function update(int $id)
    {
        $showtime = $this->findOwnedOr404($id);

        return $this->save($showtime);
    }

    public function delete(int $id)
    {
        $existing = $this->findOwnedOr404($id);
        $service  = new BookingService();
        // Expired holds are released (and stay released) before deciding.
        $service->releaseExpiredBookings($id);

        $db = Database::connect();
        $db->transBegin();
        try {
            // Lock order: studio -> movie -> showtime (same as save()),
            // so a reservation holding the showtime lock always finishes
            // first and is then seen by the live-booking check below.
            $this->lockRow($db, 'studios', (int) $existing['studio_id']);
            $this->lockRow($db, 'movies', (int) $existing['movie_id']);
            $this->lockRow($db, 'showtimes', $id);

            $fresh = $this->showtimes->find($id);
            if ($fresh === null) {
                $db->transRollback();
                throw $this->notFound('Jadwal tayang tidak ditemukan.');
            }
            if (! $this->isAdminActor()) {
                $studio = (new StudioModel())->find((int) $fresh['studio_id']);
                $movie  = (new MovieModel())->find((int) $fresh['movie_id']);
                if ($studio === null || $movie === null
                    || (int) $studio['manager_id'] !== $this->actorId()
                    || (int) $movie['manager_id'] !== $this->actorId()) {
                    $db->transRollback();
                    throw $this->notFound('Jadwal tayang tidak ditemukan.');
                }
            }

            $now = BookingService::jakartaNow();
            if ($service->hasLiveBookingLocked($id, $now)) {
                $db->transRollback();

                return redirect()->route('admin_showtimes')
                    ->with('error', 'Jadwal tidak dapat dihapus karena masih ada reservasi aktif (Pending yang belum kedaluwarsa) atau booking Paid.');
            }

            $this->showtimes->delete($id); // soft delete; cancelled/deleted shows never block others
            $db->transCommit();
        } catch (\Throwable $e) {
            try {
                $db->transRollback();
            } catch (\Throwable) {
                // Already rolled back above (e.g. PageNotFoundException).
            }
            throw $e;
        }

        $this->logActivity('admin_showtime_deleted', 'Deleted showtime ' . $id);

        return redirect()->route('admin_showtimes')->with('success', 'Jadwal tayang berhasil dihapus.');
    }

    private function save(?array $existing)
    {
        $fail = static fn (string $message) => redirect()->back()->withInput()->with('error', $message);

        $movieId  = (int) ($this->request->getPost('movie_id') ?? 0);
        $studioId = (int) ($this->request->getPost('studio_id') ?? 0);
        $date     = trim((string) $this->request->getPost('show_date'));
        $start    = trim((string) $this->request->getPost('start_time'));
        $baseRaw  = trim((string) $this->request->getPost('base_price'));
        $maxRaw   = trim((string) $this->request->getPost('max_seats_per_order'));
        $status   = trim((string) $this->request->getPost('status'));

        $dateObj = \DateTimeImmutable::createFromFormat('Y-m-d', $date);
        if ($date === '' || $dateObj === false || $dateObj->format('Y-m-d') !== $date) {
            return $fail('Tanggal tayang tidak valid.');
        }
        if (! preg_match('/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', $start)) {
            return $fail('Jam mulai tidak valid.');
        }
        $start = substr($start, 0, 5) . ':00';
        // Sprint 4: a negative base price can never produce a valid
        // (positive) payment amount, so refuse it on create and edit.
        if ($baseRaw !== '' && ! ctype_digit($baseRaw)) {
            return $fail('Harga dasar harus berupa bilangan bulat tidak negatif.');
        }
        if ($maxRaw !== '' && (! ctype_digit($maxRaw) || (int) $maxRaw < 1)) {
            return $fail('Maksimal kursi per pesanan harus bilangan bulat positif, atau kosongkan untuk default 6.');
        }
        if (! in_array($status, ShowtimeModel::STATUSES, true)) {
            return $fail('Status jadwal tidak valid.');
        }

        // Release lapsed holds first (committed on its own), so a booking
        // that should already be free never blocks — or is resurrected
        // by — this edit. The authoritative live check repeats under lock.
        $service = new BookingService();
        if ($existing !== null) {
            $service->releaseExpiredBookings((int) $existing['id']);
        }

        $db        = Database::connect();
        $lockStudios = [$studioId];
        if ($existing !== null && (int) $existing['studio_id'] !== $studioId) {
            $lockStudios[] = (int) $existing['studio_id'];
        }
        sort($lockStudios);

        $db->transBegin();
        try {
            // Lock order (the same everywhere): studio row(s) first in
            // ascending id order, then the movie row, all before any
            // fresh reads or validation. Studio resize/owner transfers
            // take the studio lock; movie owner transfers take the movie
            // lock, so every guard re-reads serialised state.
            foreach ($lockStudios as $lockedId) {
                $this->lockRow($db, 'studios', $lockedId);
            }
            $this->lockRow($db, 'movies', $movieId);
            if ($existing !== null) {
                // Booking paths lock the showtime first and never come
                // back for studio/movie rows, so taking the showtime
                // lock last here cannot deadlock against a reservation;
                // it serialises material edits against new bookings.
                $this->lockRow($db, 'showtimes', (int) $existing['id']);
            }

            $movie  = (new MovieModel())->find($movieId);
            $studio = (new StudioModel())->find($studioId);

            if ($existing !== null) {
                // Re-check ownership against the locked, fresh rows.
                $freshExisting = $this->showtimes->find((int) $existing['id']);
                if ($freshExisting === null) {
                    $db->transRollback();
                    throw $this->notFound('Jadwal tayang tidak ditemukan.');
                }
                $existing = $freshExisting;
            }

            if ($movie === null || $studio === null) {
                $db->transRollback();
                return $fail('Film atau studio tidak ditemukan.');
            }
            // Archiving a movie must not trap its future shows: cancelling
            // (or keeping them cancelled) stays allowed, scheduling does not.
            if ((string) $movie['status'] === 'archived' && $status === 'scheduled') {
                $db->transRollback();
                return $fail('Film yang diarsipkan tidak dapat dijadwalkan.');
            }
            // Legacy rows can hold durations the form now rejects. A total
            // runtime (film + cleaning) reaching 24h cannot be represented
            // unambiguously as a bare end TIME, so refuse to schedule it.
            if ((int) $movie['duration_minutes'] + ShowtimeModel::CLEANING_MINUTES >= 1440) {
                $db->transRollback();
                return $fail('Durasi film ditambah jeda bersih mencapai 24 jam, sehingga jadwal tidak dapat disimpan. Perbaiki durasi film dulu.');
            }
            if ($status === 'scheduled' && (string) $studio['status'] !== 'active') {
                $db->transRollback();
                return $fail('Studio nonaktif tidak dapat dijadwalkan.');
            }
            if ((int) $movie['manager_id'] !== (int) $studio['manager_id']) {
                $db->transRollback();
                return $fail('Film dan studio harus berada di bawah pemilik yang sama.');
            }
            $ownerId = (int) $studio['manager_id'];
            if (! $this->isAdminActor() && $ownerId !== $this->actorId()) {
                $db->transRollback();
                return $fail('Film atau studio bukan milik Anda.');
            }

            $startDt = new DateTimeImmutable($date . ' ' . $start);
            $endDt   = ShowtimeModel::endDateTime($startDt, (int) $movie['duration_minutes']);

            // Material edits (time, film, studio, or cancellation) are
            // refused while a live booking exists: Pending not yet
            // expired, or Paid. Price-only changes stay allowed and
            // never touch the per-seat price snapshots of old bookings.
            if ($existing !== null) {
                [$freshStart] = ShowtimeModel::rangeForRow($existing);
                $materialChanged = (int) $existing['movie_id'] !== $movieId
                    || (int) $existing['studio_id'] !== $studioId
                    || (string) $existing['show_date'] !== $date
                    || $freshStart->format('Y-m-d H:i:s') !== $startDt->format('Y-m-d H:i:s')
                    || (string) $existing['status'] !== $status;
                if ($materialChanged
                    && $service->hasLiveBookingLocked((int) $existing['id'], BookingService::jakartaNow())) {
                    $db->transRollback();

                    return $fail('Perubahan jadwal ini tidak dapat disimpan karena masih ada reservasi aktif (Pending yang belum kedaluwarsa) atau booking Paid. Batalkan reservasi atau tunggu kedaluwarsa dulu.');
                }
            }

            if ($status === 'scheduled'
                && $this->showtimes->conflictsWith($studioId, $startDt, $endDt, $existing['id'] ?? null)) {
                $db->transRollback();
                return $fail('Jadwal bentrok dengan jadwal aktif lain di studio dan rentang waktu yang sama.');
            }

            // Sprint 5: freeze capacity here, under the studio lock(s)
            // already held above. A fresh showtime or a studio move
            // snapshots the new studio's active seats; every other edit
            // (price, time, status, movie) preserves the snapshot, and
            // a later studio resize never rewrites it either.
            if ($existing === null || (int) $existing['studio_id'] !== $studioId) {
                $capacitySnapshot = $this->showtimes->activeSeatCount($studioId);
            } else {
                $capacitySnapshot = (int) ($existing['capacity_snapshot'] ?? 0);
                if ($capacitySnapshot <= 0) {
                    // Legacy row without a snapshot (pre-backfill): fill
                    // it from the current layout instead of keeping 0.
                    $capacitySnapshot = $this->showtimes->activeSeatCount($studioId);
                }
            }

            $data = [
                'movie_id'            => $movieId,
                'studio_id'           => $studioId,
                'manager_id'          => $ownerId, // owner always comes from the studio, server-side
                'capacity_snapshot'   => $capacitySnapshot,
                'show_date'           => $date,
                'start_time'          => $start,
                'end_time'            => $endDt->format('H:i:s'), // wraps past midnight as a bare TIME
                'base_price'          => $baseRaw === '' ? 0 : (int) $baseRaw,
                'max_seats_per_order' => $maxRaw === '' ? 6 : (int) $maxRaw,
                'status'              => $status,
            ];

            if ($existing === null) {
                $id = (int) $this->showtimes->insert($data, true);
            } else {
                $id = (int) $existing['id'];
                $this->showtimes->update($id, $data);
            }
            $db->transCommit();
        } catch (\Throwable $e) {
            try {
                $db->transRollback();
            } catch (\Throwable) {
                // Already rolled back above (e.g. PageNotFoundException).
            }
            throw $e;
        }

        $this->logActivity(
            $existing === null ? 'admin_showtime_created' : 'admin_showtime_updated',
            ($existing === null ? 'Created' : 'Updated') . ' showtime ' . $id
        );

        return redirect()->route('admin_showtimes')->with('success', 'Jadwal tayang berhasil disimpan.');
    }

    private function formData(?array $showtime, string $title): array
    {
        $movies  = new MovieModel();
        $movieQ  = $movies->where('status !=', 'archived')->where('deleted_at', null);
        $studioQ = (new StudioModel())->where('status', 'active');
        if (! $this->isAdminActor()) {
            $movieQ->where('manager_id', $this->actorId());
            $studioQ->where('manager_id', $this->actorId());
        }
        $movieOptions  = $movieQ->orderBy('title', 'ASC')->findAll();
        $studioOptions = $studioQ->orderBy('studio_name', 'ASC')->findAll();

        // Keep the current selection editable even if it is no longer
        // offered for new schedules (archived movie / inactive studio).
        if ($showtime !== null) {
            $ids = array_map(static fn ($m) => (int) $m['id'], $movieOptions);
            if (! in_array((int) $showtime['movie_id'], $ids, true)) {
                $current = (new MovieModel())->find((int) $showtime['movie_id']);
                if ($current !== null) {
                    $movieOptions[] = $current;
                }
            }
            $ids = array_map(static fn ($s) => (int) $s['id'], $studioOptions);
            if (! in_array((int) $showtime['studio_id'], $ids, true)) {
                $current = (new StudioModel())->find((int) $showtime['studio_id']);
                if ($current !== null) {
                    $studioOptions[] = $current;
                }
            }
        }

        return [
            'title'    => $title,
            'showtime' => $showtime,
            'movies'   => $movieOptions,
            'studios'  => $studioOptions,
            'statuses' => ShowtimeModel::STATUSES,
        ];
    }

    private function findOwnedOr404(int $id): array
    {
        $showtime = $this->showtimes->findOwned($id, $this->actorId(), $this->actorRole());
        if ($showtime === null) {
            throw $this->notFound('Jadwal tayang tidak ditemukan.');
        }

        if (! $this->isAdminActor()) {
            $studio = (new StudioModel())->find((int) $showtime['studio_id']);
            $movie  = (new MovieModel())->find((int) $showtime['movie_id']);
            if ($studio === null || $movie === null
                || (int) $studio['manager_id'] !== $this->actorId()
                || (int) $movie['manager_id'] !== $this->actorId()) {
                throw $this->notFound('Jadwal tayang tidak ditemukan.');
            }
        }

        return $showtime;
    }
}
