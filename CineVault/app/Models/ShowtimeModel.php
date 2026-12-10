<?php

namespace App\Models;

use CodeIgniter\Model;
use DateTimeImmutable;

class ShowtimeModel extends Model
{
    protected $table            = 'showtimes';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $allowedFields    = ['movie_id', 'studio_id', 'manager_id', 'show_date', 'start_time', 'end_time', 'base_price', 'max_seats_per_order', 'status', 'capacity_snapshot'];
    protected $useTimestamps    = true;
    protected $useSoftDeletes   = true;
    protected $deletedField     = 'deleted_at';
    protected $skipValidation   = true;

    // Sprint 5: freeze the studio's active seat count on the showtime
    // at creation, and re-freeze it only when the studio changes.
    // ShowtimeController does the same under its studio lock; these
    // callbacks cover direct model calls (fixtures, seeders via model).
    protected $beforeInsert = ['fillCapacitySnapshot'];
    protected $beforeUpdate = ['refreshCapacitySnapshotOnStudioChange'];

    public const STATUSES = ['scheduled', 'cancelled'];
    /** Cleaning gap added after every screening, in minutes. */
    public const CLEANING_MINUTES = 15;

    /** Screening end (including cleaning) for a start datetime + film duration. */
    public static function endDateTime(DateTimeImmutable $start, int $durationMinutes): DateTimeImmutable
    {
        return $start->modify('+' . max(0, $durationMinutes) . ' minutes')
            ->modify('+' . self::CLEANING_MINUTES . ' minutes');
    }

    /**
     * Real [start, end] datetimes for a stored row. end_time is a bare
     * TIME, so an end earlier than the start means the screening runs
     * past midnight into the next day.
     *
     * @return array{0: DateTimeImmutable, 1: DateTimeImmutable}
     */
    public static function rangeForRow(array $row): array
    {
        // show_date/start_time are Asia/Jakarta wall-clock readings
        // (Sprint 3 decision); parse them in that zone as stored.
        $tz    = new \DateTimeZone('Asia/Jakarta');
        $start = new DateTimeImmutable((string) $row['show_date'] . ' ' . (string) $row['start_time'], $tz);
        $end   = new DateTimeImmutable((string) $row['show_date'] . ' ' . (string) $row['end_time'], $tz);
        if ((string) $row['end_time'] < (string) $row['start_time']) {
            $end = $end->modify('+1 day');
        }

        return [$start, $end];
    }

    /**
     * True when [newStart, newEnd) overlaps a scheduled, not-deleted
     * showtime in the same studio. Touching boundaries (new start exactly
     * at a previous end) do not overlap. Candidate rows are limited to a
     * window around the new range so overnight shows on neighbouring
     * days are included; the real overlap check then uses datetimes.
     * Caller must hold the studio row lock (see ShowtimeController).
     */
    public function conflictsWith(int $studioId, DateTimeImmutable $newStart, DateTimeImmutable $newEnd, ?int $excludeId = null): bool
    {
        $fromDate = $newStart->modify('-2 days')->format('Y-m-d');
        $toDate   = $newEnd->format('Y-m-d');

        $builder = $this->db->table('showtimes')
            ->where('studio_id', $studioId)
            ->where('deleted_at', null)
            ->where('status', 'scheduled')
            ->where('show_date >=', $fromDate)
            ->where('show_date <=', $toDate);
        if ($excludeId !== null) {
            $builder->where('id !=', $excludeId);
        }

        foreach ($builder->get()->getResultArray() as $row) {
            [$existingStart, $existingEnd] = self::rangeForRow($row);
            if ($newStart < $existingEnd && $existingStart < $newEnd) {
                return true;
            }
        }

        return false;
    }

    /** Number of currently active seats of a studio (layout snapshot source). */
    public function activeSeatCount(int $studioId): int
    {
        return $this->db->table('studio_seats')
            ->where('studio_id', $studioId)
            ->where('is_active', 1)
            ->countAllResults();
    }

    protected function fillCapacitySnapshot(array $data): array
    {
        if (empty($data['data']['capacity_snapshot']) && isset($data['data']['studio_id'])) {
            $data['data']['capacity_snapshot'] = $this->activeSeatCount((int) $data['data']['studio_id']);
        }

        return $data;
    }

    protected function refreshCapacitySnapshotOnStudioChange(array $data): array
    {
        if (! isset($data['data']['studio_id'], $data['id'])) {
            return $data;
        }
        $existing = $this->db->table('showtimes')->where('id', (int) $data['id'])->get()->getRowArray();
        if ($existing !== null && (int) $existing['studio_id'] !== (int) $data['data']['studio_id']) {
            $data['data']['capacity_snapshot'] = $this->activeSeatCount((int) $data['data']['studio_id']);
        }

        return $data;
    }

    /** Scheduled showtimes of a studio whose end is still in the future. */
    public function hasUnfinishedForStudio(int $studioId): bool
    {
        return $this->hasUnfinishedWhere('studio_id', $studioId);
    }

    /** Scheduled showtimes of a movie whose end is still in the future. */
    public function hasUnfinishedForMovie(int $movieId): bool
    {
        return $this->hasUnfinishedWhere('movie_id', $movieId);
    }

    private function hasUnfinishedWhere(string $column, int $value): bool
    {
        $now   = new DateTimeImmutable('now', new \DateTimeZone('Asia/Jakarta'));
        $rows  = $this->db->table('showtimes')
            ->where($column, $value)
            ->where('deleted_at', null)
            ->where('status', 'scheduled')
            ->get()->getResultArray();

        foreach ($rows as $row) {
            [, $end] = self::rangeForRow($row);
            if ($end > $now) {
                return true;
            }
        }

        return false;
    }

    /**
     * Showtime list scoped to the actor. A manager only sees showtimes
     * whose studio AND movie currently belong to them; the owner stored
     * on the showtime row comes from the studio at save time.
     */
    public function forActor(int $userId, string $roleName): array
    {
        $builder = $this->select('showtimes.*, movies.title AS movie_title, studios.studio_name AS studio_name')
            ->join('movies', 'movies.id = showtimes.movie_id', 'left')
            ->join('studios', 'studios.id = showtimes.studio_id', 'left')
            ->where('showtimes.deleted_at', null);

        if ($roleName === 'cinema_manager') {
            $builder->where('showtimes.manager_id', $userId)
                ->where('studios.manager_id', $userId)
                ->where('movies.manager_id', $userId);
        }

        return $builder->orderBy('showtimes.show_date', 'ASC')
            ->orderBy('showtimes.start_time', 'ASC')
            ->findAll();
    }

    /** One showtime the actor may manage (admin: any), or null. */
    public function findOwned(int $id, int $userId, string $roleName): ?array
    {
        $builder = $this->where('id', $id);
        if ($roleName === 'cinema_manager') {
            $builder->where('manager_id', $userId);
        }

        return $builder->first();
    }

    /** Upcoming scheduled showtimes of one movie in active studios. */
    public function upcomingForMovie(int $movieId): array
    {
        $rows = $this->select('showtimes.*, studios.studio_name AS studio_name, studios.branch_name AS branch_name')
            ->join('studios', 'studios.id = showtimes.studio_id', 'left')
            ->where('showtimes.movie_id', $movieId)
            ->where('showtimes.status', 'scheduled')
            ->where('showtimes.deleted_at', null)
            ->where('studios.status', 'active')
            ->where('showtimes.show_date >=', date('Y-m-d'))
            ->orderBy('showtimes.show_date', 'ASC')
            ->orderBy('showtimes.start_time', 'ASC')
            ->findAll();

        $now      = new DateTimeImmutable('now', new \DateTimeZone('Asia/Jakarta'));
        $upcoming = [];
        foreach ($rows as $row) {
            [$start] = self::rangeForRow($row);
            if ($start >= $now) {
                $upcoming[] = $row;
            }
        }

        return $upcoming;
    }
}
